<?php

namespace App\Console\Commands;

use App\Models\GponWorkOrderMailDelivery;
use App\Models\GponWorkOrderMailState;
use App\Models\RemedyIncidenciaMerge;
use App\Models\WoLocal;
use App\Models\WorkOrderMailDelivery;
use App\Models\WorkOrderMailState;
use App\Services\WorkOrderMailService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SendWorkOrderMail extends Command
{
    protected $signature = 'wo:avisar-mail {--dry-run : Preparar el correo sin enviar ni guardar} {--wo= : WO de la vista previa} {--estado=INICIO : INICIO, AVANCE o FIN para la vista previa} {--gpon : Mostrar la vista previa del aviso GPON de Metrotel}';
    protected $description = 'Enviar avisos de inicio, comentarios y cierre de RBS y GPON';

    public function handle(WorkOrderMailService $service): int
    {
        if ($this->option('dry-run')) {
            return $this->preview($service);
        }
        if (! config('wo_mail.enabled')) {
            $this->info('Avisos de WO por correo desactivados.');
            return self::SUCCESS;
        }
        if ($this->option('wo') || $this->option('estado') !== 'INICIO' || $this->option('gpon')) {
            $this->error('--wo, --estado y --gpon solo se permiten con --dry-run.');
            return self::FAILURE;
        }
        if (blank(config('wo_mail.start_at'))) {
            $this->error('Definí WO_MAIL_START_AT para evitar avisos históricos.');
            return self::FAILURE;
        }
        try {
            $startAt = Carbon::parse(config('wo_mail.start_at'), config('wo_mail.timezone'));
        } catch (\Throwable) {
            $this->error('WO_MAIL_START_AT debe ser una fecha y hora válida.');
            return self::FAILURE;
        }
        $accepted = 0;
        $failed = 0;
        $unconfirmed = 0;
        $rbsEnabled = (bool) config('wo_mail.rbs_enabled');
        $rbsStartAt = null;
        if ($rbsEnabled && filled(config('wo_mail.rbs_start_at'))) {
            try {
                $rbsStartAt = Carbon::parse(config('wo_mail.rbs_start_at'), config('wo_mail.timezone'));
            } catch (\Throwable) {
                $this->error('WO_MAIL_RBS_START_AT debe ser una fecha y hora válida.');
                $failed++;
            }
        }
        if ($rbsEnabled && $failed === 0) {
            if (! Schema::hasTable('work_order_mail_states') || ! Schema::hasTable('work_order_mail_deliveries')) {
                $this->error('Falta aplicar la migración de avisos de WO por correo.');
                return self::FAILURE;
            }

            $tracked = WorkOrderMailState::pluck('wo_id')->all();
            $query = RemedyIncidenciaMerge::query()->where(function ($query) use ($startAt, $tracked) {
                $query->where(function ($new) use ($startAt) {
                    $new->baseGDI()->where('Fecha_Envio', '>=', $startAt)
                        ->whereIn('Estado', ['Assigned', 'In Progress', 'Pending', 'Completed']);
                });
                if ($tracked !== []) {
                    $query->orWhereIn('Nro_WorkOrder', $tracked);
                }
            });
            if ($rbsStartAt !== null) {
                $query->where('Fecha_Envio', '>=', $rbsStartAt);
            }
            foreach ($query->lazyById(100, 'Nro_WorkOrder') as $row) {
                $wo = new WoLocal([
                    'nro_work_order' => $row->Nro_WorkOrder, 'estado' => $row->Estado, 'resumen' => $row->Resumen,
                    'impacto' => $row->Impacto, 'provincia' => $row->Provincia,
                    'nro_incidencia' => $row->Nro_Incidencia_Relacionada,
                    'fecha_programada_inicio' => $row->Fecha_Programada_Inicio,
                    'fecha_programada_fin' => $row->Fecha_Programada_Fin,
                ]);
                try {
                    $accepted += $service->process($wo);
                } catch (\Throwable $e) {
                    $failed++;
                    Log::warning('No se pudo procesar el aviso de WO por correo.', ['wo' => $wo->nro_work_order, 'error_type' => class_basename($e)]);
                }
            }
            $unconfirmed = WorkOrderMailDelivery::whereIn('status', ['pending', 'uncertain'])
                ->where('attempts', '>', 0)
                ->when($rbsStartAt !== null, fn ($deliveries) => $deliveries->where('created_at', '>=', $rbsStartAt))
                ->count();
        } elseif (! $rbsEnabled && Schema::hasTable('work_order_mail_deliveries')) {
            WorkOrderMailDelivery::where('status', 'pending')->update([
                'status' => 'cancelled', 'next_attempt_at' => null,
            ]);
        }

        if (config('wo_mail.gpon_enabled') && GponWorkOrderMailState::available()) {
            $gponWorkOrders = WoLocal::whereIn('nro_work_order', GponWorkOrderMailState::select('wo_id')->whereNotNull('gpons'))
                ->where(function ($query) {
                    $query->whereIn('estado', ['Assigned', 'In Progress', 'Pending'])
                        ->orWhereIn('nro_work_order', GponWorkOrderMailState::select('wo_id')->whereNull('closed_at'));
                });
            foreach ($gponWorkOrders->lazyById(100, 'nro_work_order') as $wo) {
                try {
                    $accepted += $service->processGpon($wo);
                } catch (\Throwable $e) {
                    $failed++;
                    Log::warning('No se pudo procesar el aviso GPON a Metrotel.', ['wo' => $wo->nro_work_order, 'error_type' => class_basename($e)]);
                }
            }
            $unconfirmed += GponWorkOrderMailDelivery::whereIn('status', ['pending', 'uncertain'])->where('attempts', '>', 0)->count();
        }
        $this->info("Avisos aceptados por Power Automate: {$accepted}. Intentos pendientes o sin confirmación: {$unconfirmed}. Errores de preparación: {$failed}.");
        return $failed > 0 || $unconfirmed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function preview(WorkOrderMailService $service): int
    {
        $digits = preg_replace('/\D+/', '', (string) $this->option('wo'));
        if ($digits === '') {
            $this->error('La vista previa requiere --wo con un número de WO.');
            return self::FAILURE;
        }
        $number = ltrim($digits, '0');
        $wo = WoLocal::where('nro_work_order', 'like', '%'.$digits)->get()
            ->first(fn ($wo) => ltrim(preg_replace('/\D+/', '', $wo->nro_work_order), '0') === $number);
        if ($wo === null) {
            $this->error('WO no encontrada en la tabla local.');
            return self::FAILURE;
        }
        $gpons = null;
        if ($this->option('gpon')) {
            $gpons = GponWorkOrderMailState::available() ? GponWorkOrderMailState::find($wo->nro_work_order)?->selectedGpons() : null;
            if (empty($gpons)) {
                $this->error('La WO no tiene una selección para el aviso GPON a Metrotel.');
                return self::FAILURE;
            }
        }
        $note = $service->latestWorkNote($wo);
        try {
            $payload = $service->preview($wo, strtoupper($this->option('estado')), $note, gpons: $gpons);
        } catch (\Throwable $e) {
            $this->error('No se pudo preparar la vista previa: '.class_basename($e));
            return self::FAILURE;
        }
        $impact = $gpons === null ? ['total_rbs' => $service->totalRbs($wo)] : ['gpons' => $gpons];
        $this->line(json_encode($impact + ['payload' => $payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        return self::SUCCESS;
    }
}
