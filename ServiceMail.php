<?php

namespace App\Services;

use App\Models\GponWorkOrderMailDelivery;
use App\Models\GponWorkOrderMailState;
use App\Models\User;
use App\Models\WoLocal;
use App\Models\WoNotaLocal;
use App\Models\WorkOrderMailState;
use App\Support\WorkOrderImpact;
use App\Support\WorkOrderMailLocations;
use App\Support\WorkOrderNoteFormatter;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WorkOrderMailService
{
    private const OPEN_STATES = ['Assigned', 'In Progress', 'Pending'];

    private ?array $operatorNames = null;

    public function __construct(
        private readonly PowerAutomateMailService $mail,
        private readonly WorkOrderMailContext $context
    ) {
    }

    public function totalRbs(WoLocal $wo): int
    {
        return (new WorkOrderImpact())->eligibleTotal($wo);
    }

    public function process(WoLocal $wo): int
    {
        return $this->processNotice($wo, false);
    }

    public function processGpon(WoLocal $wo): int
    {
        return $this->processNotice($wo, true);
    }

    private function processNotice(WoLocal $wo, bool $gpon): int
    {
        if (! config('wo_mail.enabled')
            || blank(config('wo_mail.start_at'))
            || ! config($gpon ? 'wo_mail.gpon_enabled' : 'wo_mail.rbs_enabled')
        ) {
            return 0;
        }

        try {
            $lock = $gpon
                ? GponWorkOrderMailState::lockFor($wo->nro_work_order)
                : Cache::lock('wo-mail:'.$wo->nro_work_order, 3600);

            return $lock->get(function () use ($wo, $gpon): int {
                $state = $gpon ? GponWorkOrderMailState::find($wo->nro_work_order) : WorkOrderMailState::find($wo->nro_work_order);
                $gpons = $gpon ? ($state?->selectedGpons() ?? []) : null;
                if ($gpons === [] && ($state?->started_at === null || $state->closed_at !== null)) {
                    if (! empty($state?->gpons) && ! $state->selectionLocked()) {
                        $state->replaceSelection([]);
                    }
                    return 0;
                }
                if ($gpon) {
                    $wo = $wo->fresh();
                    if ($wo === null || ($state->started_at === null && $state->closing_detected_at === null
                        && ! in_array($wo->estado, [...self::OPEN_STATES, 'Completed'], true))) {
                        return 0;
                    }
                }
                if ($state === null) {
                    if ($this->totalRbs($wo) < 5 || ! in_array($wo->estado, [...self::OPEN_STATES, 'Completed'], true)) {
                        return 0;
                    }
                    $state = WorkOrderMailState::create(['wo_id' => $wo->nro_work_order, 'seen_notes' => []]);
                }
                if ($state->closed_at) {
                    if (! in_array($wo->estado, self::OPEN_STATES, true) || (! $gpon && $this->totalRbs($wo) < 5)) {
                        return 0;
                    }
                    $state->update([
                        'cycle' => $state->cycle + 1, 'started_at' => null, 'closed_at' => null,
                        'closing_detected_at' => null, 'seen_notes' => [],
                    ]);
                }

                $closingJustDetected = $wo->estado === 'Completed' && $state->closing_detected_at === null;
                if ($closingJustDetected) {
                    $state->update(['closing_detected_at' => now()]);
                }

                if ($state->started_at === null) {
                    if (! $state->cycleDeliveries()->where('event_key', 'START')->exists()) {
                        $this->queue($state, 'INICIO', 'START', $this->preview($wo, 'INICIO', locations: $this->locations($wo, $state), gpons: $gpons));
                    }
                    return $this->deliver($wo, $state);
                }

                $pendingClose = $state->cycleDeliveries()->where('stage', 'FIN')->where('status', '!=', 'cancelled')->first();
                if ($pendingClose !== null) {
                    if (in_array($wo->estado, self::OPEN_STATES, true) && $pendingClose->status === 'pending') {
                        $pendingClose->update(['status' => 'cancelled', 'next_attempt_at' => null]);
                        $state->update(['closing_detected_at' => null]);
                    } else {
                        return $this->deliver($wo, $state);
                    }
                }

                $completed = $wo->estado === 'Completed'
                    || ($wo->estado === 'Closed' && $state->closing_detected_at !== null);
                if ($completed) {
                    if ($closingJustDetected) {
                        return $this->deliver($wo, $state);
                    }
                    $syncedAt = Cache::get('wo_mail.notes_synced_at');
                    if (! $syncedAt || Carbon::parse($syncedAt)->lte($state->closing_detected_at)) {
                        return $this->deliver($wo, $state);
                    }
                } elseif (! in_array($wo->estado, self::OPEN_STATES, true)) {
                    return $this->deliver($wo, $state);
                } elseif ($state->closing_detected_at !== null) {
                    $state->update(['closing_detected_at' => null]);
                }

                $notes = $this->notes($wo);
                $currentNoteIds = array_fill_keys($notes->pluck('id')->all(), true);
                $seen = $state->seen_notes ?? [];
                $new = [];
                foreach ($notes as $note) {
                    $fingerprint = $this->fingerprint($note);
                    if ($this->alreadySeen($seen, $fingerprint, $currentNoteIds)) {
                        continue;
                    }
                    $seen[] = $fingerprint;
                    if (
                        str_starts_with($fingerprint['log'], 'INIT_')
                        || ($note->submit_date !== null && $note->submit_date->lt($state->started_at))
                    ) {
                        continue;
                    }
                    $new[] = $note;
                }

                if ($new === [] && ! $completed) {
                    $state->update(['seen_notes' => $seen]);
                    return $this->deliver($wo, $state);
                }

                $locations = $this->locations($wo, $state);
                $finalNote = $completed ? $notes->last() : null;
                $payloads = [];
                foreach ($new as $note) {
                    if ($finalNote !== null && $note->id === $finalNote->id) {
                        continue;
                    }
                    $payloads[] = ['AVANCE', 'NOTE-'.$note->id, $this->preview($wo, 'AVANCE', $note, $locations, $gpons)];
                }
                if ($completed) {
                    $closeNumber = $state->cycleDeliveries()->where('stage', 'FIN')->count() + 1;
                    $payloads[] = ['FIN', 'FIN-'.$closeNumber, $this->preview($wo, 'FIN', $finalNote, $locations, $gpons)];
                }
                DB::transaction(function () use ($state, $seen, $payloads): void {
                    foreach ($payloads as [$stage, $key, $payload]) {
                        $this->queue($state, $stage, $key, $payload);
                    }
                    $state->update(['seen_notes' => $seen]);
                });

                return $this->deliver($wo, $state);
            }) ?? 0;
        } catch (\InvalidArgumentException $e) {
            Log::warning('Aviso WO por correo pendiente por datos incompletos.', ['wo' => $wo->nro_work_order, 'reason' => $e->getMessage()]);
            return 0;
        }
    }

    public function preview(WoLocal $wo, string $stage, ?WoNotaLocal $note = null, ?array $locations = null, ?array $gpons = null): array
    {
        if (! in_array($stage, ['INICIO', 'AVANCE', 'FIN'], true)) {
            throw new \InvalidArgumentException('Estado de aviso inválido.');
        }
        $timezone = config('wo_mail.timezone');
        $start = $wo->fecha_programada_inicio;
        if ($start === null) {
            throw new \InvalidArgumentException('Falta fecha_programada_inicio.');
        }
        $title = WorkOrderNoteFormatter::plainText($wo->resumen, false);
        $rows = ['TÍTULO' => $title];
        $incident = strtoupper(preg_replace('/\s+/u', '', (string) $wo->nro_incidencia));
        if (preg_match('/^INC\d+$/', $incident)) {
            $rows['TICKET ASOCIADO'] = $incident;
        }
        $rows['FECHA Y HORA INICIO'] = $start->copy()->setTimezone($timezone)->format('d/m/Y H:i:s');
        if ($stage === 'FIN') {
            $finish = $wo->fecha_programada_fin;
            if ($finish === null || $finish->lt($start)) {
                throw new \InvalidArgumentException('Fecha de fin ausente o anterior al inicio.');
            }
            $minutes = (int) floor($start->diffInMinutes($finish, true));
            $rows['FECHA Y HORA FIN'] = $finish->copy()->setTimezone($timezone)->format('d/m/Y H:i:s');
            $rows['DURACIÓN'] = intdiv($minutes, 60).' hs '.($minutes % 60).' min';
        }
        $rows['ESTADO'] = $stage;
        $rows['AFECTACIÓN'] = $gpons === null ? (new WorkOrderImpact())->formatRbsOnly($wo) : implode("\n", $gpons);
        $locations ??= $gpons === null
            ? (new WorkOrderMailLocations())->format($this->context->locations($wo), $wo->provincia)
            : $this->gponLocations($wo);
        $rows['UBICACIÓN'] = implode("\n", $locations) ?: 'Ubicación no disponible';
        if ($stage !== 'INICIO') {
            $rows['OBSERVACIONES'] = $note === null ? '-' : $this->noteText($note);
        }
        $number = ltrim(preg_replace('/\D+/', '', $wo->nro_work_order), '0') ?: '0';
        $subjectTitle = preg_replace('/\s+/u', ' ', $title);

        return [
            'subject' => '['.$stage.'] WO '.$number.' - '.($gpons === null ? '' : 'GPON - ').$subjectTitle,
            'to' => array_values(config($gpons === null ? 'wo_mail.to' : 'wo_mail.gpon_to', [])),
            'cc' => $gpons === null ? array_values(config('wo_mail.cc', [])) : [],
            'html' => view('emails.work_order_notice', ['notice' => ['title' => $title, 'stage' => $stage, 'rows' => $rows]])->render(),
            'importance' => 'High',
            'ts' => Carbon::now($timezone)->toIso8601String(),
        ];
    }

    private function notes(WoLocal $wo): Collection
    {
        return WoNotaLocal::where('work_order_id', $wo->nro_work_order)
            ->orderBy('submit_date')->orderBy('id')->get()
            ->filter(function (WoNotaLocal $note): bool {
                $automaticRelation = strtoupper((string) $note->submitter) === 'ASTROREMEDY'
                    && preg_match('/^Se relacionó el ticket INC\d+ al evento\.$/iu', WorkOrderNoteFormatter::formatForBot($note));

                return WorkOrderNoteFormatter::isOperatorWritten($note)
                    && ! str_starts_with((string) $note->work_log_id, 'SYS_')
                    && ! $automaticRelation
                    && ! $this->isStatusNote($note);
            })->values();
    }

    private function isStatusNote(WoNotaLocal $note): bool
    {
        $summary = mb_strtolower(trim((string) $note->resumen), 'UTF-8');

        return in_array($summary, ['cambio de estado', 'cambio de prioridad'], true)
            || preg_match('/^(status\s+(marked|changed)|priority\s+(marked|changed)|estado\s+cambi)/iu', $this->noteText($note, true)) === 1;
    }

    private function noteText(WoNotaLocal $note, bool $compact = false): string
    {
        $text = WorkOrderNoteFormatter::plainText($note->notas, $compact);
        if (preg_match('/^(status\s+(marked|changed)|priority\s+(marked|changed)|estado\s+cambi)/iu', $text)) {
            return $text;
        }
        if (preg_match('/^([^:\r\n]{1,80}):\s*(.+)$/us', $text, $matches) && $this->isOperatorName($matches[1], $note->submitter)) {
            return trim($matches[2]);
        }

        return $text;
    }

    private function isOperatorName(string $prefix, ?string $submitter): bool
    {
        if ($this->operatorNames === null) {
            $names = ['sistema', 'astroremedy'];
            foreach (User::getRemedyNamesMap() as $username => $fullName) {
                $names[] = $this->normalizeName((string) $username);
                $names[] = $this->normalizeName((string) $fullName);
            }
            $this->operatorNames = array_fill_keys(array_filter($names), true);
        }
        $looksLikeName = strlen(trim($prefix)) < 50
            && preg_match('/^[\pL]+(?:[ \'-][\pL]+){1,3}$/u', trim($prefix)) === 1
            && preg_match('/\b(se|genero|generó|lista|mensajes|evento|ticket|wo|incidencia|solicitud|cierre|alta|baja)\b/iu', $prefix) !== 1;
        $prefix = $this->normalizeName($prefix);

        return $prefix !== '' && ($looksLikeName || $prefix === $this->normalizeName((string) $submitter) || isset($this->operatorNames[$prefix]));
    }

    private function normalizeName(string $name): string
    {
        return preg_replace('/\s+/u', ' ', mb_strtolower(trim(Str::ascii($name)), 'UTF-8')) ?? '';
    }

    public function latestWorkNote(WoLocal $wo): ?WoNotaLocal
    {
        return $this->notes($wo)->last();
    }

    private function fingerprint(WoNotaLocal $note): array
    {
        return ['id' => $note->id, 'log' => (string) $note->work_log_id, 'hash' => hash('sha256', $this->noteText($note, true))];
    }

    private function alreadySeen(array &$seen, array $current, array $currentNoteIds): bool
    {
        foreach ($seen as $index => $previous) {
            $same = $previous['id'] === $current['id'] || ($current['log'] !== '' && $previous['log'] === $current['log']);
            if ($same) {
                $seen[$index] = $current;
                return true;
            }
        }
        foreach ($seen as $index => $previous) {
            $reconciled = str_starts_with($current['log'], 'CWL')
                && preg_match('/^(INIT_|LOCAL_)/', $previous['log'])
                && ! isset($currentNoteIds[$previous['id']])
                && $previous['hash'] === $current['hash'];
            if ($reconciled) {
                $seen[$index] = $current;
                return true;
            }
        }

        return false;
    }

    private function locations(WoLocal $wo, WorkOrderMailState $state): array
    {
        if ($state instanceof GponWorkOrderMailState) {
            return $this->gponLocations($wo);
        }

        try {
            $places = $this->context->locations($wo);
        } catch (\RuntimeException $e) {
            if (empty($state->locations)) {
                throw $e;
            }
            return $state->locations;
        }
        if ($places === [] && ! empty($state->locations)) {
            return $state->locations;
        }
        $locations = (new WorkOrderMailLocations())->format($places, $wo->provincia);
        $state->update(['locations' => $locations]);
        return $locations;
    }

    private function gponLocations(WoLocal $wo): array
    {
        return filled($wo->provincia) ? [$wo->provincia] : [];
    }

    private function queue(WorkOrderMailState $state, string $stage, string $key, array $payload): void
    {
        $state->cycleDeliveries()->firstOrCreate(['event_key' => $key], [
            'wo_id' => $state->wo_id, 'cycle' => $state->cycle, 'stage' => $stage, 'payload' => $payload,
        ]);
    }

    private function deliver(WoLocal $wo, WorkOrderMailState $state): int
    {
        $accepted = 0;
        foreach ($state->cycleDeliveries()->whereIn('status', ['pending', 'uncertain'])->orderBy('id')->get() as $delivery) {
            if ($delivery->status === 'uncertain' || $delivery->next_attempt_at?->isFuture()) {
                break;
            }
            $this->mail->assertConfigured();
            if ($state instanceof GponWorkOrderMailState) {
                $this->updateLegacyGponPayload($state, $delivery);
            }
            $claimed = $delivery->newQuery()->whereKey($delivery->id)->where('status', 'pending')->update([
                'attempts' => DB::raw('attempts + 1'), 'status' => 'uncertain',
            ]);
            if ($claimed === 0) {
                break;
            }
            $delivery->refresh();
            try {
                $response = $this->mail->send($delivery->payload);
            } catch (\Throwable $e) {
                $delivery->update(['last_error' => 'Respuesta no confirmada: '.class_basename($e)]);
                Log::warning('Aviso WO por correo sin confirmación; requiere revisión del Flow.', ['wo' => $wo->nro_work_order, 'delivery_id' => $delivery->id]);
                break;
            }
            if (! $response->successful()) {
                $delivery->update([
                    'status' => 'pending', 'next_attempt_at' => now()->addMinutes(min(30, 2 ** min($delivery->attempts, 5))),
                    'last_error' => 'HTTP '.$response->status(),
                ]);
                break;
            }
            DB::transaction(function () use ($wo, $state, $delivery): void {
                $delivery->update(['status' => 'accepted', 'accepted_at' => now(), 'last_error' => null, 'next_attempt_at' => null]);
                if ($delivery->stage === 'INICIO') {
                    $state->update(['started_at' => now(), 'seen_notes' => $this->notes($wo)->map(fn ($note) => $this->fingerprint($note))->all()]);
                } elseif ($delivery->stage === 'FIN') {
                    $state->update(['closed_at' => now()]);
                }
            });
            $accepted++;
        }

        return $accepted;
    }

    private function updateLegacyGponPayload(GponWorkOrderMailState $state, GponWorkOrderMailDelivery $delivery): void
    {
        $gpons = $state->selectedGpons();
        if ($gpons === $state->gpons) {
            return;
        }

        $payload = $delivery->payload;
        $previous = preg_quote(nl2br(e(implode("\n", $state->gpons ?? []))), '~');
        $current = nl2br(e(implode("\n", $gpons)));
        $html = preg_replace_callback(
            '~(>AFECTACIÓN</th>\s*<td\b[^>]*>)'.$previous.'(</td>)~u',
            static fn (array $match): string => $match[1].$current.$match[2],
            $payload['html'],
            1
        );
        if ($html !== null && $html !== $payload['html']) {
            $payload['html'] = $html;
            $delivery->update(['payload' => $payload]);
        }
    }
}
