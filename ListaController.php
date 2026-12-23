<?php

namespace App\Http\Controllers;

use App\Models\ListaMensaje;
use App\Models\RemedyIncidenciaMerge;
use App\Models\User;
use App\Services\ServiceMIR;
use App\Services\SupernovaWebReadService;
use App\Services\WahaSenderInterface;
use App\Support\ListaMensajePresetEligibility;
use App\Support\ListaMensajeMatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ListaMensajesController extends Controller
{
    use \App\Support\ParsesNocLocations;

    protected const PRESET_KEYS = [
        'rbs', 'roaming', 'telefonia_fija', 'tv_acceso', 'tv_audio', 'tv_audio_video', 'tv_entorno', 'tv_grilla',
        'tv_happiness_score', 'tv_imagen', 'tv_provision', 'tv_reproduccion', 'tv_stb',
        'tv_conexion_segura', 'tv_plataformas', 'gpon', 'swap', 'prioritized_sites', 'libre',
    ];

    protected WahaSenderInterface $waha;

    protected ?array $databaseReadStatus = null;

    protected ?array $gdiUsernamesCache = null;

    protected ?array $remedyNamesMapCache = null;

    public function __construct(WahaSenderInterface $waha)
    {
        $this->waha = $waha;
    }

    public const OLM_BASE = 'http://asintra44.tcp.com.ar:2085/olm/';

    public const OLM_ENDPOINTS = [
        7 => 'postMessageMIT.do',
        8 => 'postMessageMIA.do',
        9 => 'postMessageContingencia.do',
        65 => 'postMessageMIS.do',
        86 => 'postMessageMIS.do',
        76 => 'postMessageMIS.do',
    ];

    protected function getOlmUrl(int $category): string
    {
        $endpoint = self::OLM_ENDPOINTS[$category] ?? 'postMessageMIS.do';

        return self::OLM_BASE.$endpoint;
    }

    protected const USER_NAMES = [
        'RIALL' => 'Luis Rial',
        'LMUCHENI' => 'Luciana Muchenik',
        'VSANDOBA' => 'Victor Sandobal',
        'ALEDESMA' => 'Adriana Ledesma',
        'BRIZUELAA' => 'Alan Brizuela',
        'FMONTANO' => 'Fernando Montaño',
        'M_MORRICONI' => 'Marcelo Morriconi',
        'CARIMANDOG' => 'Guillermo Carimando',
        'PALLEROL' => 'Liliana Pallero',
        'LUFGOMEZ' => 'Luis Gomez',
        'MAXIGOME' => 'Maximo Gomez',
        'IALCALDE' => 'Idana Lacaze',
        'OSIMANIE' => 'Esteban Osimani',
        'AHFERNAN' => 'Andres Fernandez',
        'RODRIGUEZFA' => 'Facundo Rodriguez',
        'BAEZLU' => 'Lucas Baez',
        'MGALLICC' => 'Maximiliano Gallicchio',
        'COZZOLINOR' => 'Roberto Cozzolino',
        'MCOLLA' => 'Milena Colla',
        'SARAVIAM' => 'Mario Saravia',
        'AGFERNAN' => 'Adrian Fernandez',
        'GJMORENO' => 'Guillermo Moreno',
        'JARROCHA' => 'Jonathan Arrocha',
        'NIDIAZ' => 'Nicolas Diaz',
        'NARAUJO' => 'Natalia Araujo',
        'OBERTISO' => 'Sofia Oberti',
        'AYMARA' => 'Analia Aymar',
        'APUIG' => 'Ariadna Puig',
        'POZUMKOB' => 'Barbara Pozumko',
    ];

    protected const GDI_USERNAMES = [
        'RIALL' => true,
        'LMUCHENI' => true,
        'VSANDOBA' => true,
        'ALEDESMA' => true,
        'BRIZUELAA' => true,
        'FMONTANO' => true,
        'M_MORRICONI' => true,
        'CARIMANDOG' => true,
        'PALLEROL' => true,
        'LUFGOMEZ' => true,
        'MAXIGOME' => true,
        'IALCALDE' => true,
        'OSIMANIE' => true,
        'AHFERNAN' => true,
        'RODRIGUEZFA' => true,
        'BAEZLU' => true,
        'MGALLICC' => true,
        'COZZOLINOR' => true,
    ];

    protected const TV_SERVICE_NET_ELEMENT_KEYS = [
        'ACCESO',
        'AUDIO',
        'ENTORNO DE USUARIO',
        'GRILLA',
        'IMAGEN',
        'PROVISIONAMIENTO',
        'REPRODUCCION',
        'SET TOP BOX',
        'CONEXION SEGURA',
        'PLATAFORMAS EXTERNAS',
    ];

    protected const MOBILE_NET_ELEMENT_KEYS = [
        '2G',
        '3G',
        '4G',
        '5G',
    ];

    protected function normalizeUserIdentity(?string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim((string) $value));
        $value = strtr((string) $value, [
            'Ã¡' => 'a',
            'Ã©' => 'e',
            'Ã­' => 'i',
            'Ã³' => 'o',
            'Ãº' => 'u',
            'Ã±' => 'n',
            'Ã' => 'A',
            'Ã‰' => 'E',
            'Ã' => 'I',
            'Ã“' => 'O',
            'Ãš' => 'U',
            'Ã‘' => 'N',
        ]);

        return Str::upper(Str::ascii((string) $value));
    }

    protected function remedyNamesMap(): array
    {
        return $this->remedyNamesMapCache ??= User::getRemedyNamesMap();
    }

    protected function gdiRemedyUsernames(): array
    {
        return $this->gdiUsernamesCache ??= User::getGdiOnlyRemedyUsernames();
    }

    protected function isGdiListaMensajeUsername(?string $username): bool
    {
        $username = Str::upper(trim((string) $username));
        if ($username === '' || $username === 'MIT' || str_starts_with($username, 'MIT_') || str_starts_with($username, 'MIT-')) {
            return false;
        }

        return in_array($username, $this->gdiRemedyUsernames(), true) || isset(self::GDI_USERNAMES[$username]);
    }

    protected function isGdiListaMensajeCreator(?string $createdBy): bool
    {
        $normalized = $this->normalizeUserIdentity($createdBy);
        if ($normalized === '' || preg_match('/\bMIT\b/', $normalized) === 1) {
            return false;
        }

        if ($this->isAutomatedGdiListaMensaje($createdBy)) {
            return true;
        }

        $userMap = $this->remedyNamesMap();
        foreach ($userMap as $remUsername => $mappedName) {
            if ($this->normalizeUserIdentity($mappedName) === $normalized) {
                return $this->isGdiListaMensajeUsername($remUsername);
            }
        }

        return false;
    }

    protected function isAutomatedGdiListaMensaje(?string $createdBy): bool
    {
        return $this->normalizeUserIdentity($createdBy) === 'AUTOMATIZACION GDI';
    }

    protected function resolveLaravelUserFullName(?string $value): ?string
    {
        $normalized = $this->normalizeUserIdentity($value);

        if ($normalized === '') {
            return null;
        }

        static $usersByNormalized = null;

        if ($usersByNormalized === null) {
            $usersByNormalized = [];

            foreach (User::query()->get(['name', 'apellido']) as $user) {
                $fullName = trim((string) (($user->name ?? '').' '.($user->apellido ?? '')));

                if ($fullName === '') {
                    continue;
                }

                $usersByNormalized[$this->normalizeUserIdentity($fullName)] = $fullName;
            }
        }

        return $usersByNormalized[$normalized] ?? null;
    }

    protected function resolveUsernameDisplayName(?string $username): ?string
    {
        $username = Str::upper(trim((string) $username));

        if ($username === '') {
            return null;
        }

        $userMap = $this->remedyNamesMap();
        $mappedFullName = $userMap[$username] ?? null;

        if ($mappedFullName !== null) {
            return $this->resolveLaravelUserFullName($mappedFullName) ?? $mappedFullName;
        }

        return $this->resolveLaravelUserFullName($username) ?? $username;
    }

    protected function getUserFullName(): string
    {
        $user = Auth::user();
        if (! $user) {
            return 'Sistema';
        }

        $name = trim(($user->name ?? '').' '.($user->apellido ?? $user->last_name ?? ''));
        $canonicalName = $this->resolveLaravelUserFullName($name);

        return $canonicalName ?: ($name ?: ($user->name ?? 'Sistema'));
    }

    protected function getRemedyUsername(): ?string
    {
        $user = Auth::user();
        if ($user && !empty($user->remedy_username)) {
            return strtoupper(trim($user->remedy_username));
        }

        $fullName = $this->getUserFullName();
        $normalizedFullName = $this->normalizeUserIdentity($fullName);
        $userMap = $this->remedyNamesMap();

        foreach ($userMap as $username => $mappedName) {
            if ($this->normalizeUserIdentity($mappedName) === $normalizedFullName) {
                return $username;
            }
        }

        return null;
    }

    public function resolveCurrentOlmUsernameForAutomation(): ?string
    {
        return $this->getRemedyUsername();
    }

    public function resolveCurrentDisplayNameForAutomation(): string
    {
        return $this->getUserFullName();
    }

    protected function resolveListaMensajeDisplayUser(?ListaMensaje $mensaje): ?string
    {
        if (! $mensaje) {
            return null;
        }

        $createdBy = trim((string) ($mensaje->created_by ?? ''));
        if ($createdBy !== '') {
            return $this->resolveLaravelUserFullName($createdBy) ?? $createdBy;
        }

        $username = trim((string) ($mensaje->username ?? ''));
        if ($username === '') {
            return null;
        }

        return $this->resolveUsernameDisplayName($username);
    }

    protected function resolveCreatorAndUpdaterNames(ListaMensaje $mensaje): array
    {
        $creator = $this->resolveListaMensajeDisplayUser($mensaje) ?? 'Sistema';
        $updater = null;

        if (empty($mensaje->event_id)) {
            return [$creator, $updater];
        }

        $eventItems = ListaMensaje::where('event_id', $mensaje->event_id)
            ->orderBy('oracle_message_id', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        if ($eventItems->isEmpty()) {
            return [$creator, $updater];
        }

        $creator = $this->resolveListaMensajeDisplayUser($eventItems->first()) ?? $creator;

        if ($eventItems->count() > 1) {
            $updater = $this->resolveListaMensajeDisplayUser($eventItems->last());
            if ($updater !== null && $updater === $creator) {
                $updater .= ' ';
            }
        }

        return [$creator, $updater];
    }

    public function index(Request $request)
    {
        $mensajes = $this->getVisibleIndexMensajes();
        $errorOracle = $mensajes->isEmpty()
            ? 'No hay datos sincronizados. Ejecutá: php artisan olm:sync --full'
            : null;

        $lastSyncTime = $this->resolveListaMensajesLastSyncTime();
        $dataSignature = $this->buildVisibleListaMensajesSignature($mensajes);
        $signatures = $mensajes->mapWithKeys(fn ($m) => [$m->local_id => $this->buildSingleMensajeSignature($m)]);

        return view('lista_mensajes.index', compact('mensajes', 'errorOracle', 'lastSyncTime', 'dataSignature', 'signatures'));
    }

    protected function resolveAutomationOriginsByEvent(array $eventIds): array
    {
        $eventIds = array_values(array_filter(array_unique($eventIds)));
        if ($eventIds === []) {
            return [];
        }

        $origins = ListaMensaje::whereIn('event_id', $eventIds)
            ->where(function ($q) {
                $q->whereNotNull('swap_item_id')
                    ->orWhere('preset_key', 'swap')
                    ->orWhereNotNull('prioritized_site_item_id')
                    ->orWhere('preset_key', 'prioritized_sites');
            })
            ->get(['event_id', 'swap_item_id', 'prioritized_site_item_id', 'preset_key'])
            ->groupBy('event_id')
            ->map(function ($rows) {
                if ($rows->contains(fn ($r) => ! empty($r->prioritized_site_item_id) || $r->preset_key === 'prioritized_sites')) {
                    return 'SP';
                }
                if ($rows->contains(fn ($r) => ! empty($r->swap_item_id) || $r->preset_key === 'swap')) {
                    return 'SWAP';
                }

                return null;
            })
            ->filter()
            ->all();

        if (\Illuminate\Support\Facades\Schema::hasTable('lista_mensaje_swap_items')) {
            foreach (\App\Models\ListaMensajeSwapItem::whereIn('event_id', $eventIds)->pluck('event_id')->all() as $eid) {
                $origins[$eid] = $origins[$eid] ?? 'SWAP';
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('prioritized_site_message_items')) {
            foreach (\App\Models\PrioritizedSiteMessageItem::whereIn('event_id', $eventIds)->pluck('event_id')->all() as $eid) {
                $origins[$eid] = $origins[$eid] ?? 'SP';
            }
        }

        return $origins;
    }

    protected function getVisibleIndexMensajes(): \Illuminate\Support\Collection
    {
        $latestIds = ListaMensaje::whereNotNull('event_id')
            ->selectRaw('MAX(id) as id')
            ->groupBy('event_id')
            ->pluck('id');

        if ($latestIds->isEmpty()) {
            return collect();
        }

        $latestRecords = ListaMensaje::whereIn('id', $latestIds)
            ->whereNotIn('message_status', [34, 35])
            ->orderByDesc('id')
            ->get();

        $eventIdsToCheck = $latestRecords->pluck('event_id')->filter()->unique();
        $automationOriginsByEvent = $this->resolveAutomationOriginsByEvent($eventIdsToCheck->all());

        return $latestRecords->map(function ($m) use ($automationOriginsByEvent) {
            $msg = new \stdClass();
            $hasNoEstimate = $this->hasNoEstimateFlag($m);
            $msg->id = $m->oracle_message_id ?? $m->id;
            $msg->local_id = $m->id;
            $msg->event_id = $m->event_id;
            $msg->message_status = $m->message_status;
            $msg->category = $m->category ?? 7;
            $msg->message_scope = $m->message_scope ?? 94;
            $msg->speech = $m->speech ?? '';
            $msg->incidence = $m->incidence ?? '';
            $msg->start_time = $m->start_time ? $m->start_time->format('Y-m-d H:i') : '';
            $msg->created_at = $m->start_time ?? $m->created_at;
            $msg->symptom = $m->symptom ?? '';
            $msg->cause = $m->cause ?? '';
            $msg->product = $this->decodeHtmlEntities($m->product ?? '');
            $msg->net_element = $this->decodeHtmlEntities($m->net_element ?? '');
            $msg->place = $m->place ?? '';
            $msg->regions = $m->regions ?? [];
            $msg->finish_time = $m->finish_time ? $m->finish_time->format('Y-m-d H:i') : '';
            $msg->no_estimate = $hasNoEstimate;
            $msg->finish_time_label = $hasNoEstimate
                ? 'Sin fecha estimada'
                : ($m->finish_time ? $m->finish_time->format('d/m/Y H:i') : '—');

            $msg->needs_update = false;
            if (! $hasNoEstimate && $m->finish_time && ! in_array($m->message_status, [34, 35])) {
                $msg->needs_update = $m->finish_time->isPast();
            }

            $msg->created_by = $this->resolveListaMensajeDisplayUser($m) ?? ($m->username ?? '—');
            $msg->preset_key = $m->preset_key;
            $msg->automation_origin = $m->automation_origin ?? match ($m->preset_key) {
                'swap' => 'SWAP',
                'prioritized_sites' => 'SP',
                default => ($m->event_id ? ($automationOriginsByEvent[$m->event_id] ?? null) : null)
            };
            $msg->is_gdi = $msg->automation_origin !== null
                || $this->isGdiListaMensajeUsername($m->username ?? null)
                || $this->isGdiListaMensajeCreator($m->created_by ?? null);
            $msg->source_label = $msg->is_gdi ? 'GDI' : 'MIT';
            $msg->status_label = ListaMensaje::STATUSES[$msg->message_status] ?? 'Desconocido';

            return $msg;
        })->values();
    }

    public function create(Request $request, string $grupo = 'gdi')
    {
        $isModal = $request->query('modal') == '1';
        $returnWo = trim((string) $request->query('return_wo', ''));
        $returnToUrl = $this->resolveListaMensajeReturnWoUrl($returnWo);
        $returnWo = $returnToUrl ? $returnWo : null;

        $nocIncidentOptions = $this->getNocIncidentOptions($request->query('inc'));
        $woPrefill = $this->buildWoPrefill($request, $nocIncidentOptions);

        $resolvedGrupo = $request->query('grupo', $grupo);
        if ($request->is('mit/*') || (auth()->check() && strtolower(trim((string) auth()->user()->role)) === 'mit')) {
            $resolvedGrupo = 'mit';
        }

        return view('lista_mensajes.form', [
            'mensaje' => null,
            'modo' => 'crear',
            'grupo' => $resolvedGrupo,
            'isModal' => $isModal,
            'resolutionMode' => 'estimated_duration',
            'nocIncidentOptions' => $nocIncidentOptions,
            'databaseReadStatus' => $this->databaseReadStatus,
            'woPrefill' => $woPrefill,
            'returnWo' => $returnWo,
            'returnToUrl' => $returnToUrl,
        ]);
    }

    public function createMit(Request $request)
    {
        return $this->create($request, 'mit');
    }

    public function indexMit(Request $request)
    {
        $view = $this->index($request);
        if ($view instanceof \Illuminate\View\View) {
            return $view->with('grupo', 'mit');
        }

        return $view;
    }

    public function historicoMit(Request $request)
    {
        $view = $this->historico($request);
        if ($view instanceof \Illuminate\View\View) {
            return $view->with('grupo', 'mit');
        }

        return $view;
    }

    protected function buildWoPrefill(Request $request, array $nocIncidentOptions): array
    {
        if ($request->query('from_wo') != '1') {
            return [];
        }

        $requestedWo = trim((string) $request->query('wo', ''));
        $requestedWoShort = $this->shortWorkOrderNumber($requestedWo);
        $nocId = trim((string) $request->query('noc_id', ''));
        $relatedIncident = trim((string) $request->query('inc', ''));
        $requestedPreset = trim((string) $request->query('preset', ''));
        $requestedPreset = $requestedPreset === 'tv_happiness_score' ? $requestedPreset : '';
        $matchedNocIncident = null;
        $relatedTicketReference = $this->normalizeNocTicketReference($relatedIncident);

        if ($nocId === '' && $relatedIncident !== '') {
            foreach ($nocIncidentOptions as $option) {
                $optionTicket = trim((string) ($option['ticket'] ?? ''));
                $optionTicketReference = $this->normalizeNocTicketReference($optionTicket);
                $sameTicket = $relatedTicketReference !== '' && $optionTicketReference === $relatedTicketReference;

                if ($sameTicket || strcasecmp($optionTicket, $relatedIncident) === 0) {
                    $nocId = (string) ($option['id'] ?? '');
                    $matchedNocIncident = $option;
                    break;
                }
            }
        }

        if ($nocId === '' && $requestedWoShort !== '') {
            foreach ($nocIncidentOptions as $option) {
                $optionWoShort = $this->shortWorkOrderNumber($option['wo'] ?? '');
                if ($optionWoShort !== '' && $optionWoShort === $requestedWoShort) {
                    $nocId = (string) ($option['id'] ?? '');
                    $matchedNocIncident = $option;
                    break;
                }
            }
        }

        if ($matchedNocIncident === null && $nocId !== '') {
            foreach ($nocIncidentOptions as $option) {
                if ((string) ($option['id'] ?? '') === $nocId) {
                    $matchedNocIncident = $option;
                    break;
                }
            }
        }

        $lookupIncident = $relatedIncident !== ''
            ? $relatedIncident
            : trim((string) ($matchedNocIncident['ticket'] ?? ''));
        $associatedWo = $this->findAssociatedWoByNocReference($lookupIncident, $requestedWoShort);
        $validatedWoShort = $this->shortWorkOrderNumber($associatedWo?->Nro_WorkOrder);

        $presetSuggestion = $requestedPreset !== ''
            ? $requestedPreset
            : trim((string) ($matchedNocIncident['preset_suggestion'] ?? ''));

        if ($presetSuggestion === '') {
            $ticket = $this->normalizeNocTicketReference($lookupIncident);

            if (str_starts_with($ticket, 'UDO')) {
                $presetSuggestion = $associatedWo
                    ? $this->inferTvNocPreset([
                        'lugar_evento' => $associatedWo->Resumen,
                        'afectacion_servicio' => implode(' ', array_filter([
                            $associatedWo->Afectacion,
                            $associatedWo->Familia,
                            $associatedWo->Tipo,
                        ])),
                        'problema' => $associatedWo->Impacto,
                    ])
                    : 'tv_reproduccion';
            }
        }

        return [
            'from_wo' => true,
            'wo_short' => $validatedWoShort,
            'wo_display' => $validatedWoShort !== '' ? 'WO '.$validatedWoShort : '',
            'noc_id' => $nocId,
            'inc' => $this->formatListaMensajeUdoReference($relatedIncident),
            'preset_suggestion' => $presetSuggestion,
        ];
    }

    protected function findAssociatedWoByNocReference(?string $reference, string $preferredWoShort = ''): ?RemedyIncidenciaMerge
    {
        $ticket = $this->normalizeNocTicketReference($reference);
        if ($ticket === '') {
            return null;
        }

        try {
            $associatedWos = RemedyIncidenciaMerge::query()
                ->whereIn('Nro_Incidencia_Relacionada', $this->nocTicketLookupVariants($ticket))
                ->orderByDesc('Fecha_Envio')
                ->get()
                ->filter(fn ($wo) => $this->normalizeNocTicketReference($wo->Nro_Incidencia_Relacionada) === $ticket);

            if ($preferredWoShort !== '') {
                $preferredWo = $associatedWos->first(
                    fn ($wo) => $this->shortWorkOrderNumber($wo->Nro_WorkOrder) === $preferredWoShort
                );

                if ($preferredWo) {
                    return $preferredWo;
                }
            }

            return $associatedWos->first();
        } catch (\Throwable $e) {
            Log::warning('No se pudo resolver la WO asociada al ticket NOC desde la vista merge.', [
                'wo_solicitada' => $preferredWoShort,
                'ticket' => $ticket,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    protected function getAssociatedWoMapForNocTickets(array $tickets): array
    {
        $normalizedTickets = collect($tickets)
            ->map(fn ($ticket) => $this->normalizeNocTicketReference($ticket))
            ->filter()
            ->unique()
            ->values();

        if ($normalizedTickets->isEmpty()) {
            return [];
        }

        try {
            $rows = RemedyIncidenciaMerge::query()
                ->whereIn(
                    'Nro_Incidencia_Relacionada',
                    $normalizedTickets->flatMap(fn ($ticket) => $this->nocTicketLookupVariants($ticket))->unique()->all()
                )
                ->orderByDesc('Fecha_Envio')
                ->get(['Nro_WorkOrder', 'Nro_Incidencia_Relacionada']);
        } catch (\Throwable $e) {
            Log::warning('No se pudieron resolver las WOs de tickets NOC desde la vista merge.', [
                'error' => $e->getMessage(),
            ]);

            return [];
        }

        $requestedTickets = array_flip($normalizedTickets->all());
        $map = [];

        foreach ($rows as $row) {
            $ticket = $this->normalizeNocTicketReference($row->Nro_Incidencia_Relacionada);
            if ($ticket !== '' && isset($requestedTickets[$ticket]) && ! isset($map[$ticket])) {
                $map[$ticket] = (string) $row->Nro_WorkOrder;
            }
        }

        return $map;
    }

    protected function normalizeListaMensajeIdentifier($value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        $value = trim((string) ($value ?? ''));

        if ($value === '' || ! ctype_digit($value)) {
            return null;
        }

        $normalized = (int) $value;

        return $normalized > 0 ? $normalized : null;
    }

    protected function findListaMensajeByLocalId($localId): ?ListaMensaje
    {
        $localId = $this->normalizeListaMensajeIdentifier($localId);

        return $localId ? ListaMensaje::find($localId) : null;
    }

    protected function findLatestListaMensajeByEventId($eventId): ?ListaMensaje
    {
        $eventId = $this->normalizeListaMensajeIdentifier($eventId);

        if (! $eventId) {
            return null;
        }

        return ListaMensaje::where('event_id', $eventId)
            ->orderByDesc('oracle_message_id')
            ->orderByDesc('id')
            ->first();
    }

    protected function resolveListaMensajeFromLocalRoute($identifier): ?ListaMensaje
    {
        $mensaje = $this->findListaMensajeByLocalId($identifier);

        if ($mensaje) {
            return $mensaje;
        }

        $fallback = $this->findLatestListaMensajeByEventId($identifier);

        if ($fallback) {
            Log::warning('lista_mensajes.local_route_identifier_resolved_from_event_id', [
                'requested_identifier' => $identifier,
                'resolved_local_id' => $fallback->id,
                'event_id' => $fallback->event_id,
            ]);
        }

        return $fallback;
    }

    protected function resolveEventIdFromHistoryRoute($identifier): ?int
    {
        $resolvedIdentifier = $this->normalizeListaMensajeIdentifier($identifier);

        if (! $resolvedIdentifier) {
            return null;
        }

        if (ListaMensaje::where('event_id', $resolvedIdentifier)->exists()) {
            return $resolvedIdentifier;
        }

        $localMensaje = $this->findListaMensajeByLocalId($resolvedIdentifier);

        if ($localMensaje && ! empty($localMensaje->event_id)) {
            Log::warning('lista_mensajes.history_identifier_resolved_from_local_id', [
                'requested_identifier' => $identifier,
                'resolved_local_id' => $localMensaje->id,
                'event_id' => $localMensaje->event_id,
            ]);

            return (int) $localMensaje->event_id;
        }

        return $resolvedIdentifier;
    }

    protected function buildListaMensajeNotFoundMessage(string $identifierType, $identifier): string
    {
        $identifier = trim((string) ($identifier ?? ''));

        if ($identifierType === 'event') {
            return "No se encontró el historial del evento {$identifier}.";
        }

        return "No se encontró el registro local {$identifier} en Lista de Mensajes.";
    }

    public function history(Request $request, $eventId)
    {
        $resolvedEventId = $this->resolveEventIdFromHistoryRoute($eventId);

        if (! $resolvedEventId) {
            return response()->json([
                'success' => false,
                'error' => $this->buildListaMensajeNotFoundMessage('event', $eventId),
            ], 404);
        }

        $localItems = ListaMensaje::where('event_id', $resolvedEventId)
            ->orderBy('oracle_message_id', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        if ($localItems->isNotEmpty()) {
            $data = $localItems->map(function ($m) {
                $hasNoEstimate = $this->hasNoEstimateFlag($m);

                return [
                    'id' => $m->oracle_message_id ?? $m->id,
                    'event_id' => $m->event_id,
                    'message_status' => $m->message_status,
                    'category' => $m->category,
                    'message_scope' => $m->message_scope,
                    'speech' => $m->speech,
                    'cause' => $m->cause,
                    'incidence' => $m->incidence,
                    'product' => $m->product,
                    'symptom' => $m->symptom,
                    'netelement' => $m->net_element,
                    'place' => $m->place,
                    'username' => $m->username,
                    'start' => $m->start_time ? $m->start_time->format('d/m/Y H:i') : null,
                    'finish' => $hasNoEstimate
                        ? 'Sin fecha estimada'
                        : ($m->finish_time ? $m->finish_time->format('d/m/Y H:i') : null),
                    'no_estimate' => $hasNoEstimate,
                    'message_date' => $m->message_date ? $m->message_date->format('d/m/Y H:i') : null,
                    'date' => $m->created_at ? $m->created_at->format('d/m/Y H:i') : null,
                ];
            })->values()->toArray();

            return response()->json(['success' => true, 'data' => $data]);
        }

        $category = $request->get('category', 7);
        try {
            $bridgeUrl = config('services.olm.bridge_url', 'http://127.0.0.1:9095');
            $url = $bridgeUrl."/event-history?event_id={$resolvedEventId}&category={$category}";

            $ctx = stream_context_create(['http' => [
                'timeout' => 10,
                'header' => "Accept: application/json\r\n",
            ]]);

            $json = @file_get_contents($url, false, $ctx);
            if ($json === false) {
                return response()->json(['success' => false, 'error' => 'Bridge no responde']);
            }

            $data = json_decode($json, true);
            if (! $data || ! isset($data['ok']) || ! $data['ok']) {
                return response()->json(['success' => false, 'error' => 'Respuesta inválida del Bridge']);
            }

            return response()->json(['success' => true, 'data' => $data['items'] ?? []]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    public function edit(Request $request, $localId)
    {
        $returnWo = trim((string) $request->query('return_wo', ''));
        $returnToUrl = $this->resolveListaMensajeReturnWoUrl($returnWo);
        $returnWo = $returnToUrl ? $returnWo : null;
        $mensaje = $this->resolveListaMensajeFromLocalRoute($localId);

        if (! $mensaje) {
            $message = $this->buildListaMensajeNotFoundMessage('local', $localId);

            Log::warning('lista_mensajes.edit_not_found', [
                'requested_identifier' => $localId,
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 404);
            }

            return ($returnToUrl
                ? redirect()->to($returnToUrl)
                : redirect()->route('lista-mensajes.index'))
                ->with('error', $message);
        }

        if ($mensaje && $mensaje->event_id) {
            if (empty($mensaje->swap_item_id)) {
                $mensaje->swap_item_id = ListaMensaje::where('event_id', $mensaje->event_id)
                    ->whereNotNull('swap_item_id')
                    ->value('swap_item_id');
                if (empty($mensaje->swap_item_id) && \Illuminate\Support\Facades\Schema::hasTable('lista_mensaje_swap_items')) {
                    $mensaje->swap_item_id = \App\Models\ListaMensajeSwapItem::where('event_id', $mensaje->event_id)->value('id');
                }
            }
            if (empty($mensaje->prioritized_site_item_id)) {
                $mensaje->prioritized_site_item_id = ListaMensaje::where('event_id', $mensaje->event_id)
                    ->whereNotNull('prioritized_site_item_id')
                    ->value('prioritized_site_item_id');
                if (empty($mensaje->prioritized_site_item_id) && \Illuminate\Support\Facades\Schema::hasTable('prioritized_site_message_items')) {
                    $mensaje->prioritized_site_item_id = \App\Models\PrioritizedSiteMessageItem::where('event_id', $mensaje->event_id)->value('id');
                }
            }
            if (empty($mensaje->preset_key)) {
                $mensaje->preset_key = ListaMensaje::where('event_id', $mensaje->event_id)
                    ->whereNotNull('preset_key')
                    ->where('preset_key', '!=', '')
                    ->orderByDesc('id')
                    ->value('preset_key');
                if (empty($mensaje->preset_key)) {
                    if (! empty($mensaje->swap_item_id)) {
                        $mensaje->preset_key = 'swap';
                    } elseif (! empty($mensaje->prioritized_site_item_id)) {
                        $mensaje->preset_key = 'prioritized_sites';
                    }
                }
            }
        }

        $resolutionMode = $this->resolveStoredEstimatedTimeContext($mensaje)['resolution_mode'];

        if ($resolutionMode === 'no_estimate') {
            $mensaje->no_estimate = true;
            if ($this->isNoEstimateFinishTime($mensaje->finish_time)) {
                $mensaje->finish_time = null;
            }
        }

        if ($resolutionMode !== 'estimated_duration') {
            $mensaje->estimated_days = null;
            $mensaje->estimated_hours = null;
            $mensaje->estimated_minutes = null;
        }

        foreach (['product', 'symptom', 'cause', 'speech', 'incidence'] as $field) {
            $mensaje->{$field} = $this->decodeHtmlEntities($mensaje->{$field} ?? '');
        }

        $isModal = $request->query('modal') == '1';
        $action = $request->query('action', 'update');
        $nocIncidentOptions = $this->getNocIncidentOptions();

        $grupo = 'gdi';
        $isGdiMessage = ! empty($mensaje->automation_origin)
            || $this->isGdiListaMensajeUsername($mensaje->username ?? null)
            || $this->isGdiListaMensajeCreator($mensaje->created_by ?? null);
        if (! $isGdiMessage
            || preg_match('/(?:SDR|Service\s+Desk\s+Redes)\s*\(\s*MIT\s*\)/i', (string) ($mensaje->product ?? ''))
            || (auth()->check() && strtolower(trim((string) auth()->user()->role)) === 'mit')
            || $request->is('mit/*')) {
            $grupo = 'mit';
        }

        return view('lista_mensajes.form', [
            'mensaje' => $mensaje,
            'modo' => 'editar',
            'grupo' => $grupo,
            'isModal' => $isModal,
            'action' => $action,
            'resolutionMode' => $resolutionMode,
            'creatorName' => $this->resolveCreatorAndUpdaterNames($mensaje)[0],
            'updaterName' => $this->resolveCreatorAndUpdaterNames($mensaje)[1],
            'nocIncidentOptions' => $nocIncidentOptions,
            'databaseReadStatus' => $this->databaseReadStatus,
            'returnWo' => $returnWo,
            'returnToUrl' => $returnToUrl,
        ]);
    }

    protected function resolveListaMensajeReturnWoUrl(?string $returnWo): ?string
    {
        $returnWo = trim((string) $returnWo);

        if ($returnWo === '') {
            return null;
        }

        // Limpiar para obtener sólo los dígitos del número de WO
        $numeroLimpio = preg_replace('/[^0-9]/', '', $returnWo);
        if ($numeroLimpio === '') {
            return null;
        }

        // Formato corto de la WO (sin prefijo WO y sin ceros a la izquierda)
        $shortWo = ltrim($numeroLimpio, '0');
        $shortWo = $shortWo !== '' ? $shortWo : '0';

        return route('wo.show', ['nroWO' => $shortWo]);
    }

    public function editLegacy(Request $request, $id)
    {
        Log::warning('lista_mensajes.legacy_edit_route_hit', [
            'requested_identifier' => $id,
        ]);

        return $this->edit($request, $id);
    }

    public function historyLegacy(Request $request, $id)
    {
        Log::warning('lista_mensajes.legacy_history_route_hit', [
            'requested_identifier' => $id,
        ]);

        return $this->history($request, $id);
    }

    protected function getNocIncidentOptions(?string $requestedIncident = null): array
    {
        try {
            $requestedTicketReference = $this->normalizeNocTicketReference($requestedIncident);
            $requestedTicketLookupVariants = $requestedTicketReference !== ''
                ? array_values(array_unique(array_map(
                    static fn (string $ticket): string => strtoupper(str_replace(' ', '', $ticket)),
                    $this->nocTicketLookupVariants($requestedTicketReference)
                )))
                : [];
            $requestedTicketOrder = $requestedTicketLookupVariants !== []
                ? "CASE WHEN UPPER(REPLACE(LTRIM(RTRIM(COALESCE(i.num_tk, ''))), ' ', '')) IN (".implode(', ', array_fill(0, count($requestedTicketLookupVariants), '?')).") THEN 0 ELSE 1 END,"
                : '';
            $queryParams = $requestedTicketLookupVariants;
            $sql = "
                SELECT TOP 100
                    CAST(i.id_incidencia AS VARCHAR(50)) AS id_incidencia,
                    i.num_tk,
                    i.inc_gdi,
                    i.lugar_evento,
                    i.fecha_evento,
                    i.servicio_red,
                    i.afectacion_servicio,
                    i.problema,
                    CASE WHEN i.alarmas_mir IS NOT NULL THEN 1 ELSE 0 END AS has_mir_affectation
                FROM dbo.incidencias AS i
                WHERE i.eliminado IS NULL
                  AND (
                    i.alarmas_mir IS NOT NULL
                    OR (
                        UPPER(LTRIM(RTRIM(COALESCE(i.servicio_red, '')))) = 'TV'
                        AND (
                            UPPER(LTRIM(RTRIM(COALESCE(i.num_tk, '')))) LIKE 'UDO%'
                            OR LTRIM(RTRIM(COALESCE(i.num_tk, ''))) LIKE '[0-9][0-9][0-9][0-9][0-9][0-9]'
                        )
                    )
                    OR UPPER(COALESCE(CAST(i.problema AS NVARCHAR(MAX)), N'')) LIKE '%HAP%SCORE%'
                    OR PATINDEX('%[^A-Z0-9]HS[^A-Z0-9]%', N' ' + UPPER(COALESCE(CAST(i.problema AS NVARCHAR(MAX)), N'')) + N' ') > 0
                    OR UPPER(COALESCE(CAST(i.lugar_evento AS NVARCHAR(MAX)), N'')) LIKE '%HAP%SCORE%'
                    OR PATINDEX('%[^A-Z0-9]HS[^A-Z0-9]%', N' ' + UPPER(COALESCE(CAST(i.lugar_evento AS NVARCHAR(MAX)), N'')) + N' ') > 0
                  )
                ORDER BY {$requestedTicketOrder} i.id_incidencia DESC
            ";

            $supernova = app(SupernovaWebReadService::class);
            $readResult = $supernova->remember(
                'lista-mensajes:noc-options:'.sha1(implode('|', $requestedTicketLookupVariants)),
                function ($connection, SupernovaWebReadService $database) use ($sql, $queryParams): array {
                    $statement = $database->query($connection, $sql, $queryParams);
                    $rows = [];

                    try {
                        while ($row = sqlsrv_fetch_array($statement, SQLSRV_FETCH_ASSOC)) {
                            $rows[] = $row;
                        }
                    } finally {
                        sqlsrv_free_stmt($statement);
                    }

                    return $rows;
                },
                [],
                45,
                300
            );
            $this->trackDatabaseReadStatus($readResult);
            $rows = is_array($readResult['data'] ?? null) ? $readResult['data'] : [];
            $usingMirFallback = $rows === [] && ! empty($readResult['degraded']);
            if ($usingMirFallback) {
                $mirResult = app(ServiceMIR::class)->getListaMensajesRbsIncidents($requestedTicketLookupVariants);
                $this->trackDatabaseReadStatus($mirResult);
                $rows = is_array($mirResult['data'] ?? null) ? $mirResult['data'] : [];
            }

            // Registrar casuísticas activas por incidencia: prioridad WO, ticket NOC como fallback.
            $activeMessages = \App\Models\ListaMensaje::whereNotNull('incidence')
                ->whereNotIn('message_status', [34, 35])
                ->get(['incidence', 'preset_key'])
                ->map(fn (ListaMensaje $message) => array_merge(
                    $this->extractListaMensajeNocReferences((string) $message->incidence),
                    ['preset_key' => trim((string) $message->preset_key)]
                ));

            $options = [];
            $incTickets = [];

            foreach ($rows as $row) {
                $tk = $this->cleanNocIncidentValue($row['num_tk'] ?? '');
                if ($tk !== '') {
                    $incTickets[] = $tk;
                }
            }

            $associatedWosMap = $this->getAssociatedWoMapForNocTickets($incTickets);

            foreach ($rows as $row) {
                $id = (string) ($row['id_incidencia'] ?? '');
                $originalTicket = $this->cleanNocIncidentValue($row['num_tk'] ?? '');
                $lugarEvento = $this->cleanNocIncidentValue($row['lugar_evento'] ?? '');
                $incGdi = $this->cleanNocIncidentValue($row['inc_gdi'] ?? '');
                $servicioRed = $this->cleanNocIncidentValue($row['servicio_red'] ?? '');
                $isTvIncident = strcasecmp($servicioRed, 'TV') === 0;
                $hasMirAffectation = (int) ($row['has_mir_affectation'] ?? 0) === 1;
                $ticketToCheck = $this->normalizeNocTicketReference($originalTicket);
                $isUdoTvIncident = $isTvIncident && str_starts_with($ticketToCheck, 'UDO');
                $isHappinessScoreIncident = ListaMensajePresetEligibility::isHappinessScoreCandidate(
                    $this->cleanNocIncidentValue($row['problema'] ?? ''),
                    $lugarEvento
                );

                if (! $hasMirAffectation && ! $isUdoTvIncident && ! $isHappinessScoreIncident) {
                    continue;
                }

                if ($isTvIncident && ! $isHappinessScoreIncident && ! $isUdoTvIncident) {
                    continue;
                }

                $ticketDisplay = $this->formatListaMensajeUdoReference($originalTicket);
                $activeWoToCheck = null;
                $woDisplayNumber = null;

                // Para UDO, la asociación autoritativa es la relación validada en la vista merge.
                if ($incGdi !== '' && ! str_starts_with($ticketToCheck, 'UDO')) {
                    preg_match('/0*(\d+)/', $incGdi, $m);
                    $cleanWo = ltrim($m[1] ?? '', '0') ?: '0';
                    $ticketDisplay = 'WO '.$cleanWo;
                    $activeWoToCheck = $cleanWo;
                    $woDisplayNumber = $cleanWo;
                } elseif ($ticketToCheck !== '' && isset($associatedWosMap[$ticketToCheck])) {
                    $rawWo = $associatedWosMap[$ticketToCheck];
                    $cleanAssociatedWo = $this->shortWorkOrderNumber($rawWo);
                    $ticketDisplay = str_starts_with($ticketToCheck, 'UDO')
                        ? $this->appendWoToListaMensajeReference($ticketDisplay, $rawWo)
                        : 'WO '.$cleanAssociatedWo;
                    $activeWoToCheck = $cleanAssociatedWo;
                    $woDisplayNumber = $cleanAssociatedWo;
                }

                // La misma incidencia puede reutilizarse con otra casuística, pero no repetirla.
                $matchingActiveMessages = $activeMessages->filter(function (array $active) use ($activeWoToCheck, $ticketToCheck) {
                    if ($activeWoToCheck) {
                        return in_array($activeWoToCheck, $active['work_orders'], true);
                    }

                    return $ticketToCheck !== '' && in_array($ticketToCheck, $active['tickets'], true);
                });

                $labelParts = array_filter([$ticketDisplay, $lugarEvento], fn ($v) => $v !== '');
                $label = implode(' // ', $labelParts);
                if ($label === '') {
                    $label = $id;
                }

                // sqlsrv devuelve DateTime objects para columnas datetime
                $fechaEvento = $usingMirFallback ? null : ($row['fecha_evento'] ?? null);
                if ($fechaEvento instanceof \DateTime) {
                    $fechaEvento = Carbon::instance($fechaEvento)->format('Y-m-d H:i');
                } elseif (! $usingMirFallback) {
                    $fechaEvento = $this->formatNocIncidentDateTime($fechaEvento);
                }

                $options[] = [
                    'id' => $id,
                    'ticket' => $this->formatListaMensajeUdoReference($originalTicket),
                    'wo' => $woDisplayNumber,
                    'lugar' => $lugarEvento,
                    'label' => $label,
                    'fecha_evento' => $fechaEvento,
                    'autofill_start_time' => ! $usingMirFallback,
                    'source' => ($isTvIncident || $isHappinessScoreIncident) ? 'tv' : 'mir',
                    'preset_suggestion' => $isHappinessScoreIncident
                        ? 'tv_happiness_score'
                        : ($isTvIncident ? $this->inferTvNocPreset($row) : null),
                    'regions_suggestion' => ($isTvIncident && ! $isHappinessScoreIncident) ? [45] : [],
                    'place_suggestion' => ($isTvIncident && ! $isHappinessScoreIncident) ? 'PAÍS' : '',
                    'skip_mir_lookup' => $isTvIncident || $isHappinessScoreIncident,
                    'blocked_preset_keys' => $matchingActiveMessages
                        ->pluck('preset_key')->filter()->unique()->values()->all(),
                    'has_legacy_active_list' => $matchingActiveMessages
                        ->contains(fn (array $active) => $active['preset_key'] === ''),
                ];
            }

            return $options;
        } catch (\Throwable $e) {
            Log::error('SupernovaDB: error al consultar incidencias NOC: '.$e->getMessage());

            return [];
        }
    }

    protected function trackDatabaseReadStatus(array $result): void
    {
        if (empty($result['degraded'])) {
            return;
        }

        $this->databaseReadStatus = [
            'degraded' => true,
            'cached' => (bool) ($result['cached'] ?? false),
            'updated_at' => $result['updated_at'] ?? null,
            'message' => $result['message'] ?? 'La base de datos no está disponible temporalmente. Reintentaremos automáticamente.',
        ];
    }

    protected function cleanNocIncidentValue($value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->format('Y-m-d H:i');
        }

        $value = trim((string) ($value ?? ''));

        return in_array(strtoupper($value), ['', '\N', 'NULL'], true) ? '' : $value;
    }

    protected function normalizeNocTicketReference(?string $value): string
    {
        $value = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]+/u', '', (string) $value) ?? '';
        $value = strtoupper(trim($value));

        if (preg_match('/\b(INC|UDO)[\s\-_\/:#]*0*(\d+)/i', $value, $matches)) {
            return strtoupper($matches[1]).(ltrim($matches[2], '0') ?: '0');
        }

        $digitMatch = null;
        if (preg_match('/\b(?:TICKET|TK|NUM_TK)[\s\-_\/:#]*0*(\d{6})(?![A-Z0-9])/', $value, $matches, PREG_OFFSET_CAPTURE)) {
            $digitMatch = $matches[1] ?? null;
        } else {
            preg_match_all('/(?<![A-Z0-9])(\d{6})(?![A-Z0-9])/', $value, $matches, PREG_OFFSET_CAPTURE);
            $digitMatch = count($matches[1] ?? []) === 1 ? $matches[1][0] : null;
        }

        if ($digitMatch !== null) {
            $digits = $digitMatch[0] ?? '';
            $offset = $digitMatch[1] ?? 0;

            if (! $this->hasCrqNearTicketDigits($value, $offset, strlen($digits))) {
                $digits = ltrim($digits, '0');

                return $digits !== '' ? 'UDO'.$digits : '';
            }
        }

        return '';
    }

    protected function hasCrqNearTicketDigits(string $value, int $offset, int $length): bool
    {
        $start = max(0, $offset - 24);
        $window = substr($value, $start, $length + ($offset - $start) + 24);

        return preg_match('/CRQ/i', $window) === 1;
    }

    protected function nocTicketLookupVariants(?string $value): array
    {
        $ticket = $this->normalizeNocTicketReference($value);
        if ($ticket === '') {
            return [];
        }

        $prefix = substr($ticket, 0, 3);
        $digits = substr($ticket, 3);
        $paddedLength = $prefix === 'INC' ? 12 : 9;
        $paddedDigits = str_pad($digits, $paddedLength, '0', STR_PAD_LEFT);

        return array_values(array_unique([
            ...($prefix === 'UDO' ? [$digits, str_pad($digits, 6, '0', STR_PAD_LEFT)] : []),
            $prefix.$digits,
            $prefix.' '.$digits,
            $prefix.$paddedDigits,
            $prefix.' '.$paddedDigits,
        ]));
    }

    protected function shortWorkOrderNumber($value): string
    {
        $digits = preg_replace('/\D+/', '', trim((string) $value)) ?? '';

        return $digits === '' ? '' : (ltrim($digits, '0') ?: '0');
    }

    protected function inferTvNocPreset(array $row): string
    {
        $text = Str::lower(Str::ascii(implode(' ', [
            $row['lugar_evento'] ?? '',
            $row['afectacion_servicio'] ?? '',
            $row['problema'] ?? '',
        ])));

        $hasAudio = str_contains($text, 'audio');
        $hasVideo = str_contains($text, 'video');

        return match (true) {
            ($hasAudio && $hasVideo) || str_contains($text, 'audiovisual') => 'tv_audio_video',
            $hasAudio => 'tv_audio',
            str_contains($text, 'grilla') => 'tv_grilla',
            str_contains($text, 'imagen'),
            str_contains($text, 'pantalla'),
            str_contains($text, 'pixel') => 'tv_imagen',
            str_contains($text, 'provision') => 'tv_provision',
            str_contains($text, 'stb'),
            str_contains($text, 'set top') => 'tv_stb',
            str_contains($text, 'acceso'),
            str_contains($text, 'login'),
            str_contains($text, 'autentic') => 'tv_acceso',
            default => 'tv_reproduccion',
        };
    }

    protected function formatNocIncidentDateTime($value): string
    {
        if ($value instanceof Carbon) {
            return $value->format('Y-m-d H:i');
        }

        $text = trim((string) ($value ?? ''));

        if ($text === '') {
            return '';
        }

        try {
            return Carbon::parse($text)->format('Y-m-d H:i');
        } catch (\Throwable $e) {
            return $text;
        }
    }

    /**
     * Extrae pares [province, locality] desde las celdas de tablas en el HTML de detalle NOC.
     * Usa el mismo parseNocMirLocation para normalizar nombres de provincias.
     */
    protected function extractLocationsFromNocHtml(string $html): array
    {
        if (empty($html)) {
            return [];
        }

        $locations = [];
        $seen = [];

        // Busca el contenido textual de celdas con clase table-info (tablas ELECTRÓNICA / TXYBA)
        preg_match_all('/<td[^>]*class="[^"]*table-info[^"]*"[^>]*>\s*([^<]+?)\s*<\/td>/si', $html, $matches);

        foreach ($matches[1] as $raw) {
            $raw = trim($raw);

            if ($raw === '') {
                continue;
            }

            $parsedList = $this->parseNocMirLocations($raw);

            foreach ($parsedList as $parsed) {
                $key = $parsed['province'].'|'.($parsed['locality'] ?? '');

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $locations[] = $parsed;
            }
        }

        return $locations;
    }

    /**
     * Construye el string de sugerencia de lugar a partir del detalle_html.
     * Formato de salida: "BUENOS AIRES (LOCALIDADES: VERONICA, PUNTA INDIO)" — compatible con setLocationRowsFromPlace() en el JS.
     */
    protected function buildPlaceSuggestionFromNocHtml(string $html, string $lugarFallback = ''): string
    {
        $locations = $this->extractLocationsFromNocHtml($html);

        if (empty($locations)) {
            return $lugarFallback;
        }

        $groupedLocations = [];

        foreach ($locations as $location) {
            $province = $location['province'] ?? '';
            $locality = $location['locality'] ?? '';

            if ($province === '') {
                continue;
            }

            if (! array_key_exists($province, $groupedLocations)) {
                $groupedLocations[$province] = [];
            }

            if ($locality !== '' && ! in_array($locality, $groupedLocations[$province], true)) {
                $groupedLocations[$province][] = $locality;
            }
        }

        $parts = [];

        foreach ($groupedLocations as $province => $localities) {
            if (count($localities) > 0) {
                $label = count($localities) > 1 ? 'LOCALIDADES' : 'LOCALIDAD';
                $parts[] = $province.' ('.$label.': '.implode(', ', $localities).')';

                continue;
            }

            $parts[] = $province;
        }

        return $this->formatNaturalList($parts);
    }

    /**
     * Infiere los IDs de región a partir de las ubicaciones extraídas del detalle_html.
     * Fallback: intenta parsear el campo lugar directo si no hay ubicaciones en el HTML.
     */
    protected function buildRegionSuggestionFromNocHtml(string $html, string $lugarFallback = ''): array
    {
        $locations = $this->extractLocationsFromNocHtml($html);

        if (empty($locations)) {
            if ($lugarFallback !== '') {
                $parsedList = $this->parseNocMirLocations($lugarFallback);
                $regionIds = [];

                foreach ($parsedList as $parsed) {
                    $regionId = $this->inferListaMensajeRegionIdFromLocation(
                        $parsed['province'] ?? '',
                        $parsed['locality'] ?? ''
                    );

                    if ($regionId === null) {
                        continue;
                    }

                    if ($regionId === 45) {
                        return [45];
                    }

                    $regionIds[$regionId] = $regionId;
                }

                return array_values($regionIds);
            }

            return [];
        }

        $regionIds = [];

        foreach ($locations as $location) {
            $regionId = $this->inferListaMensajeRegionIdFromLocation(
                $location['province'] ?? '',
                $location['locality'] ?? ''
            );

            if ($regionId === null) {
                continue;
            }

            if ($regionId === 45) {
                return [45];
            }

            $regionIds[$regionId] = $regionId;
        }

        return array_values($regionIds);
    }

    /**
     * Detecta qué tecnologías (2G/3G/4G/5G) aparecen con count > 0
     * en la sección "DATOS ELECTRÓNICA" del detalle_html.
     */
    protected function buildNetElementsFromNocHtml(string $html): array
    {
        if (empty($html)) {
            return [];
        }

        $netElements = [];

        // El HTML de DATOS ELECTRÓNICA usa este patrón:
        //   <label for="edicion"> 3G </label>
        //   ...
        //   <strong>4</strong>
        // El label tiene atributo for="edicion" y puede tener espacios alrededor del nombre de tech.
        foreach (['2G', '3G', '4G', '5G'] as $tech) {
            $pattern = '/<label[^>]*>\s*'.preg_quote($tech, '/').'\s*<\/label>.*?<strong[^>]*>(\d+)<\/strong>/si';

            if (preg_match($pattern, $html, $matches) && (int) $matches[1] > 0) {
                $netElements[] = $tech;
            }
        }

        return $netElements;
    }

    protected function parseNocMirLocation($value): ?array
    {
        $locations = $this->parseNocMirLocations($value);

        return $locations[0] ?? null;
    }

    protected function inferListaMensajeRegionIdFromLocation(string $province, string $locality = ''): ?int
    {
        $normalizedProvince = $this->normalizeProvinceKey($province);

        if ($normalizedProvince === '') {
            return null;
        }

        if ($normalizedProvince === 'PAIS') {
            return 45;
        }

        if ($normalizedProvince === 'CABA') {
            return 37;
        }

        if ($normalizedProvince === 'BUENOS AIRES') {
            return $this->inferBuenosAiresRegionId($locality);
        }

        if ($normalizedProvince === 'LA PAMPA') {
            return 44;
        }

        return match ($normalizedProvince) {
            'MENDOZA', 'SAN JUAN', 'SAN LUIS' => 39,
            'CORDOBA', 'SALTA', 'JUJUY', 'TUCUMAN', 'CATAMARCA', 'SANTIAGO DEL ESTERO', 'LA RIOJA' => 41,
            'CHACO', 'CORRIENTES', 'FORMOSA', 'MISIONES', 'SANTA FE', 'ENTRE RIOS' => 42,
            'NEUQUEN', 'RIO NEGRO' => 38,
            'CHUBUT', 'SANTA CRUZ', 'TIERRA DEL FUEGO' => 40,
            default => null,
        };
    }

    protected function inferBuenosAiresRegionId(string $locality = ''): ?int
    {
        $normalizedLocality = $this->normalizeProvinceKey($locality);

        if ($normalizedLocality === '') {
            return 44;
        }

        $ambaLocalities = [
            'CABA', 'CAPITAL FEDERAL', 'LA PLATA', 'AVELLANEDA', 'LANUS', 'LOMAS DE ZAMORA',
            'QUILMES', 'BERAZATEGUI', 'FLORENCIO VARELA', 'ALMIRANTE BROWN', 'ESTEBAN ECHEVERRIA',
            'EZEIZA', 'MORON', 'MERLO', 'MORENO', 'ITUZAINGO', 'HURLINGHAM', 'SAN MARTIN',
            'TRES DE FEBRERO', 'MALVINAS ARGENTINAS', 'SAN MIGUEL', 'JOSE C PAZ', 'PILAR',
            'ESCOBAR', 'TIGRE', 'SAN FERNANDO', 'SAN ISIDRO', 'VICENTE LOPEZ', 'CAMPANA',
            'ZARATE', 'LUJAN', 'LA MATANZA', 'MATANZA', 'ENSENADA', 'BERISSO', 'MARCOS PAZ',
            'GENERAL RODRIGUEZ', 'PRESIDENTE PERON', 'SAN VICENTE', 'AMBA', 'A.M.B.A.',
            'A.M.B.A', 'AREA METROPOLITANA', 'CONURBANO', 'GBA', 'GRAN BUENOS AIRES',
            'JUAN MARIA GUTIERREZ', 'GENERAL SAN MARTIN',
        ];
        $atlanticaLocalities = [
            'MAR DEL PLATA', 'CHASCOMUS', 'AZUL', 'OLAVARRIA', 'PINAMAR', 'VILLA GESELL',
            'PARTIDO DE LA COSTA', 'SAN CLEMENTE', 'SANTA TERESITA', 'MAR DE AJO', 'MAR DEL TUYU',
            'AGUAS VERDES', 'LUCILA DEL MAR', 'SAN BERNARDO', 'DOLORES', 'COSTA ATLANTICA',
        ];
        $centroLocalities = [
            'CHIVILCOY', 'TRENQUE LAUQUEN', 'JUNIN', 'PEHUAJO', '9 DE JULIO', 'BRAGADO',
            'BAHIA BLANCA',
        ];
        $surLocalities = [
            'PUNTA ALTA', 'TRES ARROYOS', 'PATAGONES',
            'BAHIA SAN BLAS', 'BALNEARIO LOS POCITOS', 'CARDENAL CAGLIERO',
            'CARMEN DE PATAGONES', 'JUAN A PRADERE', 'JUAN A. PRADERE', 'STROEDER', 'VILLALONGA',
        ];

        if ($this->matchesAnyNocLocality($normalizedLocality, $ambaLocalities)) {
            return 37;
        }

        if ($this->matchesAnyNocLocality($normalizedLocality, $atlanticaLocalities)) {
            return 43;
        }

        if ($this->matchesAnyNocLocality($normalizedLocality, $centroLocalities)) {
            return 44;
        }

        if ($this->matchesAnyNocLocality($normalizedLocality, $surLocalities)) {
            return 40;
        }

        return 44;
    }

    protected function inferLaPampaRegionId(string $locality = ''): ?int
    {
        $normalizedLocality = $this->normalizeProvinceKey($locality);

        if ($normalizedLocality === '') {
            return null;
        }

        if ($this->matchesAnyNocLocality($normalizedLocality, ['SANTA ROSA', 'MACACHIN'])) {
            return 44;
        }

        return null;
    }

    protected function matchesAnyNocLocality(string $locality, array $candidates): bool
    {
        foreach ($candidates as $candidate) {
            if (str_contains($locality, $this->normalizeProvinceKey($candidate))) {
                return true;
            }
        }

        return false;
    }




    protected function formatNaturalList(array $items): string
    {
        $cleanItems = array_values(array_filter(array_map(
            static fn ($item) => trim((string) $item),
            $items
        )));

        if (count($cleanItems) === 0) {
            return '';
        }

        if (count($cleanItems) === 1) {
            return $cleanItems[0];
        }

        if (count($cleanItems) === 2) {
            $last = $cleanItems[1];
            $conjunction = preg_match('/^(i|hi(?!e|a))/i', $last) ? 'e' : 'y';

            return $cleanItems[0]." $conjunction ".$last;
        }

        $last = end($cleanItems);
        $conjunction = preg_match('/^(i|hi(?!e|a))/i', $last) ? 'e' : 'y';

        return implode(', ', array_slice($cleanItems, 0, -1))." $conjunction ".$last;
    }

    protected function parseListaMensajeNetElementValues(?string $value): array
    {
        // Strippear HTML antes de dividir — los valores de Oracle pueden contener tags
        // como </b> cuya barra interna rompería el split por "/" produciendo artefactos.
        $value = strip_tags((string) ($value ?? ''));

        $parts = preg_split('/\s*(?:\/|,|\by\b)\s*/iu', $value) ?: [];
        $values = [];

        foreach ($parts as $part) {
            $cleanPart = trim((string) $part);

            if ($cleanPart === '' || in_array($cleanPart, $values, true)) {
                continue;
            }

            $values[] = $cleanPart;
        }

        return $values;
    }

    protected function normalizeListaMensajeNetElementKey(string $value): string
    {
        return Str::upper(trim(Str::ascii($value)));
    }

    protected function formatListaMensajeNetElementValue(array $values): string
    {
        $cleanValues = array_values(array_filter(array_map(
            static fn ($value) => trim((string) $value),
            $values
        )));

        return implode(' / ', $cleanValues);
    }

    protected function normalizeListaMensajeNetElement(?string $value): string
    {
        return $this->formatListaMensajeNetElementValue(
            $this->parseListaMensajeNetElementValues($value)
        );
    }

    protected function isListaMensajeRbsNetElement(?string $value): bool
    {
        $values = $this->parseListaMensajeNetElementValues($value);

        if ($values === []) {
            return false;
        }

        foreach ($values as $value) {
            if (! in_array($this->normalizeListaMensajeNetElementKey($value), self::MOBILE_NET_ELEMENT_KEYS, true)) {
                return false;
            }
        }

        return true;
    }

    protected function splitListaMensajeProductPrefix(?string $product, ?string $netElement): ?array
    {
        $productText = trim(strip_tags((string) $product));
        $netElementText = $this->normalizeListaMensajeNetElement($netElement);

        if ($productText === '' || $netElementText === '') {
            return null;
        }

        $escapedNetElement = preg_quote($netElementText, '/');

        if (! preg_match('/^'.$escapedNetElement.'(?:\s*-\s*(.+)|\s+(\(.+))$/iu', $productText, $matches)) {
            return null;
        }

        $suffix = trim((string) ($matches[1] !== '' ? $matches[1] : ($matches[2] ?? '')));

        if ($suffix === '') {
            return null;
        }

        return [
            'prefix' => $netElementText,
            'suffix' => $suffix,
        ];
    }

    protected function normalizeListaMensajeProductPrefix(?string $product, ?string $netElement): string
    {
        $productText = trim((string) $product);
        $netElementText = $this->normalizeListaMensajeNetElement($netElement);

        if ($productText === '' || $netElementText === '') {
            return $productText;
        }

        $parts = $this->splitListaMensajeProductPrefix($productText, $netElementText);

        if ($parts === null) {
            return $productText;
        }

        $suffix = $parts['suffix'];
        $separator = str_starts_with($suffix, '(') ? ' ' : ' - ';

        return $netElementText.$separator.$suffix;
    }

    protected function stripListaMensajeNetElementFromProduct(?string $product, ?string $netElement): string
    {
        $productText = $this->normalizeListaMensajeProductPrefix($product, $netElement);
        $netElementText = $this->normalizeListaMensajeNetElement($netElement);

        if ($productText === '' || $netElementText === '') {
            return $productText;
        }

        $parts = $this->splitListaMensajeProductPrefix($productText, $netElementText);

        if ($parts === null) {
            return $productText;
        }

        return $parts['suffix'];
    }

    protected function isListaMensajeTvService(?string $netElement, ?string $product = null): bool
    {
        $netElementValues = $this->parseListaMensajeNetElementValues($netElement);

        if (count($netElementValues) === 1) {
            $normalizedNetElement = $this->normalizeListaMensajeNetElementKey($netElementValues[0]);

            if (in_array($normalizedNetElement, self::TV_SERVICE_NET_ELEMENT_KEYS, true)) {
                return true;
            }
        }

        $productText = $this->normalizeListaMensajeNetElementKey(trim(strip_tags((string) ($product ?? ''))));

        if ($productText === '') {
            return false;
        }

        return str_contains($productText, 'MOVISTAR TV')
            || str_contains($productText, 'PLATAFORMA EXTERNA')
            || str_contains($productText, 'CONEXION SEGURA');
    }

    protected function resolveListaMensajeNetElementPresentation(?string $netElement, ?string $product = null): array
    {
        $isTvService = $this->isListaMensajeTvService($netElement, $product);
        $normalizedNetKey = $this->normalizeListaMensajeNetElementKey($netElement ?? '');
        $productText = $this->normalizeListaMensajeNetElementKey(trim(strip_tags((string) ($product ?? ''))));

        $isPlataformas = str_contains($productText, 'PLATAFORMA');
        $hasMultiplePlataformas = $isPlataformas && str_contains($productText, '/');

        $icon = '📶';
        if ($isPlataformas) {
            $icon = '🧩';
        } elseif ($isTvService) {
            $icon = '🧩';
        } elseif (str_contains($normalizedNetKey, 'VOIP')) {
            $icon = '📞';
        } elseif (str_contains($normalizedNetKey, 'GPON')) {
            $icon = '🛜';
        }

        $label = 'Elemento de red / Plataforma';
        if ($isPlataformas) {
            $label = $hasMultiplePlataformas ? 'Plataformas' : 'Plataforma';
        }

        return [
            'label' => $label,
            'icon' => $icon,
            'place_after_product' => $isTvService,
            'is_plataformas' => $isPlataformas,
            'has_multiple_plataformas' => $hasMultiplePlataformas,
        ];
    }

    protected function normalizePlaceTitleCase(string $place): string
    {
        if ($place === '') {
            return '';
        }

        // Aplica title case a cada token de texto, respetando paréntesis y separadores
        return preg_replace_callback(
            '/[^\s(,]+(?:\s+[^\s(,]+)*/u',
            static fn ($m) => mb_convert_case($m[0], MB_CASE_TITLE, 'UTF-8'),
            $place,
        );
    }

    protected function normalizeListaMensajeRequestPayload(Request $request): array
    {
        $normalizedNetElement = $this->normalizeListaMensajeNetElement($request->input('net_element'));
        $presetKey = Str::lower(trim((string) $request->input('preset_key')));

        return [
            'preset_key' => $presetKey,
            'net_element' => $normalizedNetElement,
            'product' => $this->normalizeListaMensajeProductPrefix($request->input('product'), $normalizedNetElement),
            'place' => $this->normalizePlaceTitleCase(preg_replace('/\s+/u', ' ', trim((string) $request->input('place', '')))),
            'incidence' => $this->appendAssociatedWoToUdoReference($request->input('incidence')),
        ];
    }

    protected function extractListaMensajeNocReferences(string $incidence): array
    {
        $text = html_entity_decode(strip_tags($incidence), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        preg_match_all('/(?:\bWO|\bNo\s+generar\s+Remedy\b[\s\-_\/:#]*(?:WO)?)[\s\-_\/:#]*0*(\d+)/i', $text, $woMatches);
        preg_match_all('/\b(INC|UDO)[\s\-_\/:#]*0*(\d+)/i', $text, $ticketMatches, PREG_SET_ORDER);

        $workOrders = collect($woMatches[1] ?? [])
            ->map(fn ($workOrder) => ltrim($workOrder, '0') ?: '0')
            ->unique()
            ->values()
            ->all();
        $tickets = collect($ticketMatches ?? [])
            ->map(fn ($match) => $this->normalizeNocTicketReference(($match[1] ?? '').($match[2] ?? '')))
            ->filter()
            ->unique()
            ->values();
        $normalizedTicket = $this->normalizeNocTicketReference($text);
        if ($normalizedTicket !== '') {
            $tickets->push($normalizedTicket);
        }

        return [
            'work_orders' => $workOrders,
            'tickets' => $tickets->unique()->values()->all(),
        ];
    }

    protected function validateActiveNocPresetUniqueness(Request $request): void
    {
        if ((int) $request->input('event_id', -1) !== -1) {
            return;
        }

        $presetKey = trim((string) $request->input('preset_key'));
        if (
            $presetKey === 'prioritized_sites'
            && trim((string) $request->attributes->get('prioritized_site_item_id', '')) !== ''
        ) {
            return;
        }

        if (! in_array($presetKey, self::PRESET_KEYS, true)) {
            throw ValidationException::withMessages([
                'preset_key' => 'Seleccioná una casuística válida para generar la lista.',
            ]);
        }

        $references = $this->extractListaMensajeNocReferences((string) $request->input('incidence'));
        if ($references['work_orders'] === [] && $references['tickets'] === []) {
            return;
        }

        $activeMessages = ListaMensaje::query()
            ->whereNotNull('incidence')
            ->whereNotIn('message_status', [34, 35])
            ->get(['incidence', 'preset_key']);

        if ($this->hasActiveNocPresetConflict($activeMessages, $presetKey, $references)) {
            throw ValidationException::withMessages([
                'preset_key' => 'Este evento NOC ya tiene una lista activa para la casuística seleccionada.',
            ]);
        }
    }

    protected function hasActiveNocPresetConflict(iterable $activeMessages, string $presetKey, array $references): bool
    {
        return collect($activeMessages)
            ->contains(function (ListaMensaje $message) use ($presetKey, $references) {
                $activePresetKey = trim((string) $message->preset_key);
                if ($activePresetKey !== '' && $activePresetKey !== $presetKey) {
                    return false;
                }

                $activeReferences = $this->extractListaMensajeNocReferences((string) $message->incidence);
                if ($references['work_orders'] !== []) {
                    return array_intersect($references['work_orders'], $activeReferences['work_orders']) !== [];
                }

                return array_intersect($references['tickets'], $activeReferences['tickets']) !== [];
            });
    }

    protected function appendAssociatedWoToUdoReference(?string $incidence): string
    {
        $incidence = $this->formatListaMensajeUdoReference($incidence);

        if (
            $incidence === ''
            || preg_match('/\bUDO[\s\-_\/:#]*0*(\d+)/i', $incidence, $udoMatch) !== 1
        ) {
            return $incidence;
        }

        $udo = 'UDO'.($udoMatch[1] ?? '');
        $incidenceWithoutWo = preg_replace(
            '/\s*\/\/\s*WO[\s\-_\/:#]*0*\d+\b/i',
            '',
            $incidence
        ) ?? $incidence;
        $wo = $this->findAssociatedWoByNocReference($udo);

        if (! $wo) {
            return trim($incidenceWithoutWo);
        }

        return $this->appendWoToListaMensajeReference($incidenceWithoutWo, $wo->Nro_WorkOrder);
    }

    protected function appendWoToListaMensajeReference(string $incidence, ?string $wo): string
    {
        $incidence = $this->formatListaMensajeUdoReference($incidence);
        $shortWo = $this->shortWorkOrderNumber($wo);

        if ($shortWo === '' || preg_match('/\bWO[\s\-_\/:#]*0*\d+/i', $incidence) === 1) {
            return trim($incidence);
        }

        return trim($incidence).' // WO '.$shortWo;
    }

    protected function formatListaMensajeUdoReference(?string $incidence): string
    {
        $incidence = trim((string) $incidence);

        $formatted = preg_replace_callback(
            '/\bUDO[\s\-_\/:#]*0*(\d+)/i',
            static fn (array $matches): string => 'UDO '.(ltrim($matches[1] ?? '', '0') ?: '0'),
            $incidence
        ) ?? $incidence;

        $ticketReference = $this->normalizeNocTicketReference($formatted);
        if (! str_starts_with($ticketReference, 'UDO') || preg_match('/\bUDO[\s\-_\/:#]*\d+/i', $formatted) === 1) {
            return $formatted;
        }

        return preg_replace_callback(
            '/(?<![A-Z0-9])0*(\d{6})(?![A-Z0-9])/i',
            static fn (array $matches): string => 'UDO '.(ltrim($matches[1] ?? '', '0') ?: '0'),
            $formatted,
            1
        ) ?? $formatted;
    }

    protected function resolveOlmUsername(): string
    {
        return $this->getRemedyUsername() ?? 'BRIZUELAA';
    }

    protected function parseRequestDateTimeToCarbon(?string $value): ?Carbon
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function parseNullableNonNegativeInteger($value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $value = trim($value);
        }

        if ($value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return max(0, (int) $value);
    }

    protected function resolveStoredEstimatedTimeContext(?ListaMensaje $mensaje): array
    {
        if (! $mensaje) {
            return [
                'no_estimate' => false,
                'manual_finish_override' => false,
                'should_send_estimated_time' => false,
                'should_send_finish_time' => false,
                'estimated_days' => null,
                'estimated_hours' => null,
                'estimated_minutes' => null,
                'estimated_total_minutes' => null,
                'resolution_mode' => 'estimated_duration',
            ];
        }

        $noEstimate = $this->hasNoEstimateFlag($mensaje);
        $estimatedDays = $this->parseNullableNonNegativeInteger($mensaje->estimated_days);
        $estimatedHours = $this->parseNullableNonNegativeInteger($mensaje->estimated_hours);
        $estimatedMinutes = $this->parseNullableNonNegativeInteger($mensaje->estimated_minutes);
        $hasEstimatedInput = $estimatedDays !== null || $estimatedHours !== null || $estimatedMinutes !== null;
        $normalizedDays = $estimatedDays ?? 0;
        $normalizedHours = $estimatedHours ?? 0;
        $normalizedMinutes = $estimatedMinutes ?? 0;
        $estimatedTotalMinutes = ($normalizedDays * 1440) + ($normalizedHours * 60) + $normalizedMinutes;

        $startTime = null;
        if (! empty($mensaje->start_time)) {
            try {
                $startTime = $mensaje->start_time instanceof Carbon
                    ? $mensaje->start_time->copy()
                    : Carbon::parse($mensaje->start_time);
            } catch (\Throwable $e) {
                $startTime = null;
            }
        }

        $finishTime = null;
        if (! empty($mensaje->finish_time) && ! $noEstimate) {
            try {
                $finishTime = $mensaje->finish_time instanceof Carbon
                    ? $mensaje->finish_time->copy()
                    : Carbon::parse($mensaje->finish_time);
            } catch (\Throwable $e) {
                $finishTime = null;
            }
        }

        $manualFinishOverride = false;

        if (! $noEstimate && $finishTime !== null) {
            if (! $hasEstimatedInput || $startTime === null || $estimatedTotalMinutes === 0) {
                $manualFinishOverride = true;
            } else {
                $expectedFinish = $startTime->copy()
                    ->addDays($normalizedDays)
                    ->addHours($normalizedHours)
                    ->addMinutes($normalizedMinutes);

                $manualFinishOverride = $expectedFinish->format('Y-m-d H:i') !== $finishTime->format('Y-m-d H:i');
            }
        }

        $shouldSendEstimatedTime = ! $noEstimate
            && ! $manualFinishOverride
            && $hasEstimatedInput
            && $estimatedTotalMinutes > 0;

        return [
            'no_estimate' => $noEstimate,
            'manual_finish_override' => $manualFinishOverride,
            'should_send_estimated_time' => $shouldSendEstimatedTime,
            'should_send_finish_time' => ! $noEstimate && $finishTime !== null,
            'estimated_days' => $shouldSendEstimatedTime ? $normalizedDays : null,
            'estimated_hours' => $shouldSendEstimatedTime ? $normalizedHours : null,
            'estimated_minutes' => $shouldSendEstimatedTime ? $normalizedMinutes : null,
            'estimated_total_minutes' => $shouldSendEstimatedTime ? $estimatedTotalMinutes : null,
            'resolution_mode' => $noEstimate
                ? 'no_estimate'
                : ($manualFinishOverride ? 'manual_finish' : 'estimated_duration'),
        ];
    }

    protected function resolveEstimatedTimeContext(Request $request): array
    {
        $noEstimate = $request->boolean('no_estimate');
        $estimatedDays = $this->parseNullableNonNegativeInteger($request->input('estimated_days'));
        $estimatedHours = $this->parseNullableNonNegativeInteger($request->input('estimated_hours'));
        $estimatedMinutes = $this->parseNullableNonNegativeInteger($request->input('estimated_minutes'));
        $hasEstimatedInput = $estimatedDays !== null || $estimatedHours !== null || $estimatedMinutes !== null;
        $normalizedDays = $estimatedDays ?? 0;
        $normalizedHours = $estimatedHours ?? 0;
        $normalizedMinutes = $estimatedMinutes ?? 0;
        $estimatedTotalMinutes = ($normalizedDays * 1440) + ($normalizedHours * 60) + $normalizedMinutes;

        $startTime = $this->parseRequestDateTimeToCarbon($request->input('start_time'));
        $finishTime = $noEstimate
            ? null
            : $this->parseRequestDateTimeToCarbon($request->input('finish_time'));

        $manualFinishOverride = false;

        if (! $noEstimate && $finishTime !== null) {
            if (! $hasEstimatedInput || $startTime === null || $estimatedTotalMinutes === 0) {
                $manualFinishOverride = true;
            } else {
                $expectedFinish = $startTime->copy()
                    ->addDays($normalizedDays)
                    ->addHours($normalizedHours)
                    ->addMinutes($normalizedMinutes);

                $manualFinishOverride = $expectedFinish->format('Y-m-d H:i') !== $finishTime->format('Y-m-d H:i');
            }
        }

        $shouldSendEstimatedTime = ! $noEstimate
            && ! $manualFinishOverride
            && $hasEstimatedInput
            && $estimatedTotalMinutes > 0;

        return [
            'no_estimate' => $noEstimate,
            'manual_finish_override' => $manualFinishOverride,
            'should_send_estimated_time' => $shouldSendEstimatedTime,
            'should_send_finish_time' => ! $noEstimate && $finishTime !== null,
            'estimated_days' => $shouldSendEstimatedTime ? $normalizedDays : null,
            'estimated_hours' => $shouldSendEstimatedTime ? $normalizedHours : null,
            'estimated_minutes' => $shouldSendEstimatedTime ? $normalizedMinutes : null,
            'estimated_total_minutes' => $shouldSendEstimatedTime ? $estimatedTotalMinutes : null,
            'resolution_mode' => $noEstimate
                ? 'no_estimate'
                : ($manualFinishOverride ? 'manual_finish' : 'estimated_duration'),
        ];
    }

    protected function buildOlmFieldsFromRequest(Request $request): array
    {
        $usernameOverride = trim((string) $request->attributes->get('olm_username_override', ''));
        $username = $usernameOverride !== '' ? $usernameOverride : $this->resolveOlmUsername();
        $normalizedPayload = $this->normalizeListaMensajeRequestPayload($request);
        $normalizedNetElement = $normalizedPayload['net_element'];
        $normalizedProduct = $normalizedPayload['product'];
        $normalizedPlace = $normalizedPayload['place'];
        $formattedPlace = $this->formatPlaceForOlm($normalizedPlace);
        $estimatedContext = $this->resolveEstimatedTimeContext($request);
        $isNoEstimate = $estimatedContext['no_estimate'];
        $estimatedDays = $this->parseNullableNonNegativeInteger($request->input('estimated_days')) ?? 0;
        $estimatedHours = $this->parseNullableNonNegativeInteger($request->input('estimated_hours')) ?? 0;
        $estimatedMinutes = $this->parseNullableNonNegativeInteger($request->input('estimated_minutes')) ?? 0;
        $formattedProduct = $this->formatProductForOlm(
            $normalizedProduct,
            $normalizedNetElement
        );

        $startTime = $request->input('start_time');
        $startParts = $this->parseDateTime($startTime);

        $finishTime = $request->input('finish_time');
        $finishParts = (! $isNoEstimate && ! empty($finishTime))
            ? $this->parseDateTime($finishTime)
            : null;

        $regions = $request->input('region', []);
        $voiceNet = $request->input('voiceNet', []);
        $dataNet = $request->input('dataNet', []);

        $fields = [
            ['category', $request->input('category')],
            ['scopes', $request->input('message_scope', '')],
            ['functionalGroup', $request->input('functional_group', '')],
            ['status', $request->input('message_status')],
            ['priority', $request->input('priority', '')],
            ['region', is_array($regions) ? $regions : [$regions]],
            ['voiceNet', is_array($voiceNet) ? $voiceNet : [$voiceNet]],
            ['dataNet', is_array($dataNet) ? $dataNet : [$dataNet]],
        ];

        if ($this->resolveListaMensajeNetElementPresentation($normalizedNetElement, $normalizedProduct)['place_after_product']) {
            $fields[] = ['product', $formattedProduct];
            $fields[] = ['netElement', $normalizedNetElement];
        } else {
            $fields[] = ['netElement', $normalizedNetElement];
            $fields[] = ['product', $formattedProduct];
        }

        $fields[] = ['symptom', $request->input('symptom', '')];
        $fields[] = ['place', $formattedPlace];
        $fields[] = ['start_dd', $startParts['dd']];
        $fields[] = ['start_mm', $startParts['mm']];
        $fields[] = ['start_yy', $startParts['yy']];
        $fields[] = ['start_hh', $startParts['hh']];
        $fields[] = ['start_mi', $startParts['mi']];

        $fields[] = ['estimatedTime_dd', (string) $estimatedDays];
        $fields[] = ['estimatedTime_hh', (string) $estimatedHours];
        $fields[] = ['estimatedTime_mi', (string) $estimatedMinutes];

        $fields[] = ['speech', $request->input('speech', '')];
        $fields[] = ['cause', $request->input('cause', '')];
        $fields[] = ['incidenceCheck', '83'];
        $fields[] = ['incidence', $request->input('incidence', '')];
        $fields[] = ['channel', ''];
        $fields[] = ['eventId', $request->input('event_id', '-1')];
        $fields[] = ['username', $username];
        $fields[] = ['origin', 'manual'];
        $fields[] = ['service', '80'];
        $fields[] = ['notEstimate', $isNoEstimate ? 'on' : 'off'];

        if ($isNoEstimate) {
            $fields[] = ['finish_dd', '1'];
            $fields[] = ['finish_mm', '1'];
            $fields[] = ['finish_yy', '2000'];
            $fields[] = ['finish_hh', '0'];
            $fields[] = ['finish_mi', '0'];
            $fields[] = ['product', '****'];

            return $fields;
        }

        if ($estimatedContext['should_send_finish_time'] && $finishParts) {
            $fields[] = ['finish_dd', $finishParts['dd']];
            $fields[] = ['finish_mm', $finishParts['mm']];
            $fields[] = ['finish_yy', $finishParts['yy']];
            $fields[] = ['finish_hh', $finishParts['hh']];
            $fields[] = ['finish_mi', $finishParts['mi']];
        }

        $fields[] = ['product', '****'];

        return $fields;
    }

    protected function buildListaMensajeLogContext(?ListaMensaje $mensaje, array $extra = []): array
    {
        $context = [
            'local_id' => $mensaje?->id,
            'event_id' => $mensaje?->event_id,
            'oracle_message_id' => $mensaje?->oracle_message_id,
            'category' => $mensaje?->category,
            'message_scope' => $mensaje?->message_scope,
            'message_status' => $mensaje?->message_status,
            'username' => $mensaje?->username,
            'created_by' => $mensaje?->created_by,
            'no_estimate' => $mensaje ? $this->hasNoEstimateFlag($mensaje) : null,
            'estimated_days' => $mensaje?->estimated_days,
            'estimated_hours' => $mensaje?->estimated_hours,
            'estimated_minutes' => $mensaje?->estimated_minutes,
            'start_time' => $mensaje?->start_time instanceof Carbon
                ? $mensaje->start_time->format('Y-m-d H:i')
                : (string) ($mensaje?->start_time ?? ''),
            'finish_time' => $mensaje?->finish_time instanceof Carbon
                ? $mensaje->finish_time->format('Y-m-d H:i')
                : (string) ($mensaje?->finish_time ?? ''),
        ];

        return array_merge($context, $extra);
    }

    protected function logListaMensajeEvent(string $event, ?ListaMensaje $mensaje, array $extra = []): void
    {
        Log::info('lista_mensajes.'.$event, $this->buildListaMensajeLogContext($mensaje, $extra));
    }

    protected function resolveListaMensajeAfterSync(ListaMensaje $mensaje, ?int $eventId = null): ?ListaMensaje
    {
        $persistedMensaje = $this->findListaMensajeByLocalId($mensaje->id);

        if ($persistedMensaje) {
            return $persistedMensaje;
        }

        $resolvedEventId = $eventId ?: $this->normalizeListaMensajeIdentifier($mensaje->event_id);

        if (! $resolvedEventId) {
            return null;
        }

        $replacement = $this->findLatestListaMensajeByEventId($resolvedEventId);

        if ($replacement) {
            Log::info('lista_mensajes.local_row_replaced_after_sync', [
                'original_local_id' => $mensaje->id,
                'resolved_local_id' => $replacement->id,
                'event_id' => $resolvedEventId,
            ]);
        }

        return $replacement;
    }

    public function enviar(Request $request)
    {
        $request->validate([
            'category' => 'required|integer',
            'message_status' => 'required|integer',
            'region' => 'required|array|min:1',
        ], [
            'region.required' => 'Debe seleccionar al menos una región.',
            'region.min' => 'Debe seleccionar al menos una región.',
        ]);

        if ($finishTimeValidation = $this->validateListaMensajeFinishTimeSequence($request)) {
            return $finishTimeValidation;
        }

        if ($causeValidation = $this->validateListaMensajeClosureCause($request)) {
            return $causeValidation;
        }

        $request->merge($this->normalizeListaMensajeRequestPayload($request));
        $this->validateActiveNocPresetUniqueness($request);

        $estimatedContext = $this->resolveEstimatedTimeContext($request);
        $returnToUrl = $this->resolveListaMensajeReturnWoUrl($request->input('return_wo'));
        $alreadyHadEventId = (int) $request->input('event_id', -1) !== -1;
        $action = ! $alreadyHadEventId
            ? 'creacion'
            : ($this->isClosingListaMensajeStatus($request->input('message_status')) ? 'cierre' : 'actualizacion');

        $fields = $this->buildOlmFieldsFromRequest($request);
        $olmResponse = $this->sendToOlm($fields, (int) $request->input('category'));

        $eventId = $request->input('event_id', -1);
        if ($eventId == -1) {
            $parsedEventId = $this->extractEventIdFromOlmResponse($olmResponse);
            if ($parsedEventId) {
                $eventId = $parsedEventId;
            }
        }

        if ($eventId != -1 && ! $this->isOlmResponseError($olmResponse)) {
            try {
                \Illuminate\Support\Facades\Artisan::call('olm:sync', ['--event' => $eventId]);
                $syncedMsg = ListaMensaje::where('event_id', $eventId)->orderByDesc('id')->first();
                if ($syncedMsg) {
                    $this->enviarWahaLocal($syncedMsg, 'creacion');
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Error sincronizando (o enviando WAHA) tras guardar OLM: '.$e->getMessage());
            }
        }

        if ($this->isOlmResponseError($olmResponse)) {
            Log::error('lista_mensajes.fallback_lmsj_send_failed', [
                'action' => $action,
                'event_id' => $eventId != -1 ? (int) $eventId : null,
                'category' => (int) $request->input('category'),
                'message_scope' => (int) $request->input('message_scope', 0),
                'message_status' => (int) $request->input('message_status'),
                'username' => $this->resolveOlmUsername(),
                'created_by' => $this->getUserFullName(),
                'resolution_mode' => $estimatedContext['resolution_mode'],
                'estimated_days' => $estimatedContext['estimated_days'],
                'estimated_hours' => $estimatedContext['estimated_hours'],
                'estimated_minutes' => $estimatedContext['estimated_minutes'],
                'olm_response_excerpt' => Str::limit($olmResponse, 300),
            ]);

            return ($returnToUrl
                ? redirect()->to($returnToUrl)
                : redirect()->route('lista-mensajes.index'))
                ->with('error', 'Error al enviar al OLM: '.$olmResponse);
        }

        Log::info('lista_mensajes.fallback_processed', [
            'action' => $action,
            'event_id' => $eventId != -1 ? (int) $eventId : null,
            'category' => (int) $request->input('category'),
            'message_scope' => (int) $request->input('message_scope', 0),
            'message_status' => (int) $request->input('message_status'),
            'username' => $this->resolveOlmUsername(),
            'created_by' => $this->getUserFullName(),
            'resolution_mode' => $estimatedContext['resolution_mode'],
            'estimated_days' => $estimatedContext['estimated_days'],
            'estimated_hours' => $estimatedContext['estimated_hours'],
            'estimated_minutes' => $estimatedContext['estimated_minutes'],
        ]);

        return ($returnToUrl
            ? redirect()->to($returnToUrl)
            : redirect()->route('lista-mensajes.index'))
            ->with('success', 'Mensaje enviado correctamente'.($eventId != -1 ? " (Event ID: {$eventId})" : ''));
    }

    protected function parseDateTime(?string $datetime): array
    {
        $default = ['dd' => '1', 'mm' => '1', 'yy' => date('Y'), 'hh' => '0', 'mi' => '0'];

        if (empty($datetime)) {
            return $default;
        }

        try {
            $dt = new \DateTime($datetime);

            return [
                'dd' => $dt->format('j'),
                'mm' => $dt->format('n'),
                'yy' => $dt->format('Y'),
                'hh' => $dt->format('G'),
                'mi' => $dt->format('i'),
            ];
        } catch (\Exception $e) {
            return $default;
        }
    }

    protected function normalizeUtf8String(?string $value): string
    {
        $value = (string) ($value ?? '');

        if ($value === '') {
            return '';
        }

        if (@preg_match('//u', $value)) {
            return $value;
        }

        foreach (['Windows-1252', 'ISO-8859-1'] as $encoding) {
            $converted = @mb_convert_encoding($value, 'UTF-8', $encoding);

            if ($converted !== false && @preg_match('//u', $converted)) {
                return $converted;
            }
        }

        $converted = @iconv('Windows-1252', 'UTF-8//IGNORE', $value);

        return $converted !== false ? $converted : $value;
    }

    protected function hasNoEstimateFlag($mensaje): bool
    {
        if (! $mensaje) {
            return false;
        }

        if ((bool) ($mensaje->no_estimate ?? false)) {
            return true;
        }

        return $this->isNoEstimateFinishTime($mensaje->finish_time ?? null);
    }

    protected function isNoEstimateFinishTime($finishTime): bool
    {
        if (! $finishTime) {
            return false;
        }

        try {
            $finish = $finishTime instanceof \Carbon\Carbon
                ? $finishTime->copy()
                : \Carbon\Carbon::parse($finishTime);

            return $finish->year === 2000
                && $finish->month === 1
                && $finish->day === 1
                && $finish->hour === 0
                && $finish->minute === 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    protected function formatProductForOlm(?string $product, ?string $netElement): string
    {
        $productText = $this->normalizeListaMensajeProductPrefix($product, $netElement);
        $netElementText = $this->normalizeListaMensajeNetElement($netElement);

        if ($productText === '' || $netElementText === '') {
            return $productText;
        }

        $escapedNetElement = preg_quote($netElementText, '/');
        if (preg_match('/^<(?:b|strong)>\s*'.$escapedNetElement.'\s*<\/(?:b|strong)>(?:\s*-\s*|\s+(?=\())/i', $productText)) {
            return $productText;
        }

        $parts = $this->splitListaMensajeProductPrefix($productText, $netElementText);

        if ($parts === null) {
            return $productText;
        }

        $suffix = $parts['suffix'];
        $separator = str_starts_with($suffix, '(') ? ' ' : ' - ';

        return '<b>'.$netElementText.'</b>'.$separator.$suffix;
    }

    protected function formatPlaceForOlm(?string $place): string
    {
        $place = trim(strip_tags((string) ($place ?? '')));

        if ($place === '') {
            return '';
        }

        $parts = $this->splitListaMensajePlaceParts($place);

        $formatted = $this->formatNaturalList(array_map(
            fn (string $part): string => $this->boldListaMensajePlaceProvince($part),
            $parts
        ));

        return $this->truncatePlaceForOlm($formatted, 1000);
    }

    protected function truncatePlaceForOlm(string $place, int $maxChars = 1000): string
    {
        if (mb_strlen($place) <= $maxChars) {
            return $place;
        }

        $targetLen = $maxChars - 4;
        $truncated = mb_substr($place, 0, $targetLen);

        $lastComma = mb_strrpos($truncated, ',');
        if ($lastComma !== false && $lastComma > ($maxChars * 0.5)) {
            $truncated = mb_substr($truncated, 0, $lastComma);
        }

        $truncated = rtrim($truncated, " \t\n\r\0\x0B,");

        $openCount = substr_count($truncated, '(');
        $closeCount = substr_count($truncated, ')');
        if ($openCount > $closeCount) {
            return $truncated.'...)';
        }

        return $truncated.'...';
    }

    protected function splitListaMensajePlaceParts(string $value): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $length = strlen($value);

        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];

            if ($depth === 0 && in_array(substr($value, $i, 3), [' y ', ' Y '], true)) {
                if (trim($current) !== '') {
                    $parts[] = trim($current);
                }
                $current = '';
                $i += 2;
                continue;
            }

            if ($depth === 0 && $char === ',') {
                if (trim($current) !== '') {
                    $parts[] = trim($current);
                }
                $current = '';
                continue;
            }

            if ($char === '(') {
                $depth++;
            }
            if ($char === ')' && $depth > 0) {
                $depth--;
            }

            $current .= $char;
        }

        if (trim($current) !== '') {
            $parts[] = trim($current);
        }

        return $parts ?: [$value];
    }

    protected function boldListaMensajePlaceProvince(string $part): string
    {
        $part = trim($part);

        if ($part === '') {
            return '';
        }

        if (preg_match('/^(.+?)(\s*\(.*)$/us', $part, $matches)) {
            return '<b>'.$this->formatListaMensajePlaceProvinceLabel((string) $matches[1]).'</b>'.($matches[2] ?? '');
        }

        if (preg_match('/^([^:]+)(\s*:\s*.+)$/us', $part, $matches)) {
            return '<b>'.$this->formatListaMensajePlaceProvinceLabel((string) $matches[1]).'</b>'.($matches[2] ?? '');
        }

        return '<b>'.$this->formatListaMensajePlaceProvinceLabel($part).'</b>';
    }

    protected function normalizeListaMensajePlaceProvince(string $part): string
    {
        $part = trim($part);

        if ($part === '') {
            return '';
        }

        if (preg_match('/^(.+?)(\s*\(.*)$/us', $part, $matches)) {
            return $this->formatListaMensajePlaceProvinceLabel((string) $matches[1]).($matches[2] ?? '');
        }

        if (preg_match('/^([^:]+)(\s*:\s*.+)$/us', $part, $matches)) {
            return $this->formatListaMensajePlaceProvinceLabel((string) $matches[1]).($matches[2] ?? '');
        }

        return $this->formatListaMensajePlaceProvinceLabel($part);
    }

    protected function formatListaMensajePlaceProvinceLabel(string $province): string
    {
        $province = trim($province);

        return $this->normalizeProvinceKey($province) === 'CABA' ? 'CABA' : $province;
    }

    protected function sendToOlm(array $fields, int $category, int $timeout = 60): string
    {
        $url = $this->getOlmUrl($category);
        $request = self::buildOlmQueryString($fields);

        $header = [
            'Accept: image/gif, image/x-xbitmap, image/jpeg, image/pjpeg, application/vnd.ms-powerpoint, application/vnd.ms-excel, application/msword, application/x-shockwave-flash, */*',
            'Accept-Language: es-ar',
            'Content-Type: application/x-www-form-urlencoded; charset=ISO-8859-1',
            'Host: intranet-sac.movistar.com.ar',
            'Accept-Encoding: gzip, deflate',
            'User-Agent: Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.0)',
            'Content-length: '.strlen($request),
            'Connection: Keep-Alive',
            'Cache-Control: no-cache',
        ];

        $ch = curl_init();

        curl_setopt($ch, CURLOPT_HTTP_VERSION, 0);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        curl_setopt($ch, CURLOPT_NOPROXY, 'asintra44.tcp.com.ar');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $request);
        curl_setopt($ch, CURLOPT_ENCODING, '');

        $output = curl_exec($ch);

        if (curl_errno($ch)) {
            $error = curl_error($ch);
            Log::error("OLM cURL error: {$error}");
            curl_close($ch);

            return "ERROR: {$error}";
        }

        curl_close($ch);

        return $this->normalizeUtf8String($output ?: '');
    }

    protected function isOlmResponseError(string $response): bool
    {
        return str_starts_with($response, 'ERROR:')
            || stripos($response, 'error enviando mensaje') !== false;
    }

    protected static function normalizeOlmOutboundValueSafe($value): string
    {
        $value = (string) ($value ?? '');

        if ($value === '') {
            return '';
        }

        $looksLikeUtf8 = @preg_match('//u', $value) === 1;
        $mojibakePattern = '/(?:\x{00C3}.|\x{00C2}.|\x{00E2}.|\x{00F0}.|\x{00D0}.|\x{00D1}.|\x{FFFD})/u';
        $looksMojibaked = preg_match($mojibakePattern, $value) === 1;

        if (! $looksLikeUtf8 || $looksMojibaked) {
            foreach (['Windows-1252', 'ISO-8859-1'] as $encoding) {
                $converted = @mb_convert_encoding($value, 'UTF-8', $encoding);

                if ($converted === false || @preg_match('//u', $converted) !== 1) {
                    continue;
                }

                if (preg_match($mojibakePattern, $converted) !== 1) {
                    return $converted;
                }
            }
        }

        return $value;
    }

    protected static function encodeOlmUnsupportedCharsAsEntities(string $value): string
    {
        $chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);

        if ($chars === false) {
            return $value;
        }

        $normalized = '';

        foreach ($chars as $char) {
            if (@iconv('UTF-8', 'Windows-1252', $char) !== false) {
                $normalized .= $char;

                continue;
            }

            $codePoint = function_exists('mb_ord')
                ? mb_ord($char, 'UTF-8')
                : (unpack('N', mb_convert_encoding($char, 'UCS-4BE', 'UTF-8'))[1] ?? null);

            $normalized .= $codePoint ? '&#'.$codePoint.';' : '?';
        }

        return $normalized;
    }

    protected static function encodeOlmValue($value): string
    {
        $value = self::normalizeOlmOutboundValueSafe($value);
        $value = self::encodeOlmUnsupportedCharsAsEntities($value);

        if ($value === '') {
            return '';
        }

        $converted = @iconv('UTF-8', 'Windows-1252', $value);

        if ($converted !== false) {
            return $converted;
        }

        $converted = @mb_convert_encoding($value, 'Windows-1252', 'UTF-8');

        if ($converted !== false) {
            return $converted;
        }

        $converted = @iconv('UTF-8', 'ISO-8859-1', $value);

        if ($converted !== false) {
            return $converted;
        }

        $converted = @mb_convert_encoding($value, 'ISO-8859-1', 'UTF-8');

        if ($converted !== false) {
            return $converted;
        }

        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value);

        return $converted !== false ? $converted : $value;
    }

    protected static function buildOlmQueryString(array $fields): string
    {
        $parts = [];
        foreach ($fields as $key => $value) {
            if (
                is_int($key)
                && is_array($value)
                && count($value) === 2
                && array_key_exists(0, $value)
                && array_key_exists(1, $value)
                && is_string($value[0])
            ) {
                [$pairKey, $pairValue] = $value;
                self::appendOlmQueryStringPart($parts, $pairKey, $pairValue);

                continue;
            }

            self::appendOlmQueryStringPart($parts, (string) $key, $value);
        }

        return implode('&', $parts);
    }

    protected static function appendOlmQueryStringPart(array &$parts, string $key, $value): void
    {
        if (is_array($value)) {
            foreach ($value as $v) {
                if ($v !== '' && $v !== null) {
                    $parts[] = urlencode($key).'='.urlencode(self::encodeOlmValue($v));
                }
            }

            return;
        }

        $parts[] = urlencode($key).'='.urlencode(self::encodeOlmValue($value));
    }

    protected function extractEventIdFromOlmResponse(string $response): ?int
    {
        $decodedResponse = $this->decodeHtmlEntities($response);
        $patterns = [
            '/Evento\s*n(?:u|ú)mero\s*[:#]?\s*(\d+)/iu',
            '/N(?:u|ú)mero\s+de\s+evento\s*[:#]?\s*(\d+)/iu',
            '/eventId[^0-9]{0,50}value\s*=\s*["\']?(\d+)/iu',
            '/name\s*=\s*["\']eventId["\'][^>]*value\s*=\s*["\'](\d+)["\']/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $decodedResponse, $matches)) {
                return (int) $matches[1];
            }
        }

        return $this->parseEventIdFromResponse($decodedResponse);
    }

    protected function determineListaMensajeAction(ListaMensaje $mensaje, bool $alreadyHadEventId): string
    {
        if (! $alreadyHadEventId) {
            return 'creacion';
        }

        if (in_array((int) $mensaje->message_status, [34, 35], true)) {
            return 'cierre';
        }

        return 'actualizacion';
    }

    protected function isClosingListaMensajeStatus($status): bool
    {
        return in_array((int) $status, [34, 35], true);
    }

    protected function normalizeListaMensajeCauseForValidation(?string $value): string
    {
        $value = Str::lower(trim((string) ($value ?? '')));
        $value = Str::ascii($value);
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value);

        return trim((string) $value);
    }

    protected function isListaMensajeCauseIndeterminate(?string $value): bool
    {
        $normalized = $this->normalizeListaMensajeCauseForValidation($value);

        if ($normalized === '') {
            return false;
        }

        return str_contains($normalized, 'determinar')
            || str_contains($normalized, 'indeterminad');
    }

    protected function validateListaMensajeClosureCause(Request $request)
    {
        if (! $this->isClosingListaMensajeStatus($request->input('message_status'))) {
            return null;
        }

        if (! $this->isListaMensajeCauseIndeterminate($request->input('cause'))) {
            return null;
        }

        $message = 'Antes de cerrar el mensaje, actualizá la causa. No puede quedar como "A determinar".';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
            ], 422);
        }

        return redirect()
            ->route('lista-mensajes.index')
            ->with('error', $message);
    }

    protected function validateListaMensajeFinishTimeSequence(Request $request)
    {
        if (! $this->isClosingListaMensajeStatus($request->input('message_status'))) {
            return null;
        }

        if ($request->boolean('no_estimate')) {
            return null;
        }

        $startTime = $this->parseRequestDateTimeToCarbon($request->input('start_time'));
        $finishTime = $this->parseRequestDateTimeToCarbon($request->input('finish_time'));

        if (! $startTime || ! $finishTime || ! $finishTime->lt($startTime)) {
            return null;
        }

        $message = 'La fecha y hora de cierre no puede ser anterior a la fecha y hora de inicio.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
            ], 422);
        }

        return redirect()
            ->route('lista-mensajes.index')
            ->with('error', $message);
    }

    protected function syncAndNotifyMensaje(ListaMensaje $mensaje, ?bool $alreadyHadEventId = null): array
    {
        $alreadyHadEventId = $alreadyHadEventId ?? ! empty($mensaje->event_id);
        $eventId = $mensaje->event_id ? (int) $mensaje->event_id : null;

        if (! $eventId) {
            $maxAttempts = (int) config('services.olm.capture_attempts', 6);
            $sleepMs = (int) config('services.olm.capture_sleep_ms', 5000);

            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                $mensaje->refresh();

                if (! empty($mensaje->event_id)) {
                    $eventId = (int) $mensaje->event_id;
                    Log::info('syncAndNotify: event_id ya presente localmente', [
                        'local_id' => $mensaje->id,
                        'event_id' => $eventId,
                        'attempt' => $attempt,
                    ]);
                    break;
                }

                $eventId = $this->tryCaptureEventIdFromLocalSyncedRows($mensaje, $attempt);

                if ($eventId) {
                    $this->storeCapturedEventId($mensaje, $eventId, 'local-sync', $attempt);
                    break;
                }

                if ($attempt < $maxAttempts) {
                    usleep($sleepMs * 1000);
                }
            }
        }

        if (! $eventId) {
            return [
                'success' => false,
                'event_id' => null,
                'message' => 'El evento fue enviado, pero todavía no apareció en Oracle para capturarlo automáticamente. Revisá la lista en unos segundos.',
            ];
        }

        try {
            \Illuminate\Support\Facades\Artisan::call('olm:sync', ['--event' => $eventId]);

            $syncedMsg = ListaMensaje::where('event_id', $eventId)->orderByDesc('id')->first();
            $action = $this->determineListaMensajeAction($mensaje, $alreadyHadEventId);
            $isGroupedAutomationNotification = (
                ! empty($mensaje->swap_item_id)
                || ! empty($mensaje->prioritized_site_item_id)
            )
                && in_array($action, ['creacion', 'cierre'], true);
            if ($syncedMsg && ! $isGroupedAutomationNotification) {
                $this->enviarWahaLocal($syncedMsg, $action);
            }

            return [
                'success' => true,
                'event_id' => $eventId,
                'message' => 'Evento capturado y sincronizado',
            ];
        } catch (\Exception $e) {
            Log::error('Error en syncAndNotify (sync/WAHA): '.$e->getMessage(), [
                'local_id' => $mensaje->id,
                'event_id' => $eventId,
            ]);

            return [
                'success' => true,
                'event_id' => $eventId,
                'message' => 'Evento capturado, pero falló la sincronización o la notificación',
            ];
        }
    }

    protected function parseEventIdFromResponse(string $response): ?int
    {
        if (preg_match('/Evento\s*n[uú]mero\s*:\s*(\d+)/i', $response, $matches)) {
            return (int) $matches[1];
        }
        if (preg_match('/eventId.*?value="(\d+)"/i', $response, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * AJAX — guarda en DB local y envía al OLM desde el backend.
     */
    public function guardarLocal(Request $request)
    {
        $request->validate([
            'category' => 'required|integer',
            'message_status' => 'required|integer',
            'region' => 'required|array|min:1',
        ], [
            'region.required' => 'Debe seleccionar al menos una región.',
            'region.min' => 'Debe seleccionar al menos una región.',
        ]);

        if ($finishTimeValidation = $this->validateListaMensajeFinishTimeSequence($request)) {
            return $finishTimeValidation;
        }

        if ($causeValidation = $this->validateListaMensajeClosureCause($request)) {
            return $causeValidation;
        }

        $request->merge($this->normalizeListaMensajeRequestPayload($request));
        $this->validateActiveNocPresetUniqueness($request);

        $usernameOverride = trim((string) $request->attributes->get('olm_username_override', ''));
        $username = $usernameOverride !== '' ? $usernameOverride : $this->resolveOlmUsername();
        $createdByOverride = trim((string) $request->attributes->get('created_by_override', ''));
        $createdBy = $createdByOverride !== '' ? $createdByOverride : $this->getUserFullName();
        $swapItemId = trim((string) ($request->input('swap_item_id') ?: $request->attributes->get('swap_item_id', ''))) ?: null;
        $prioritizedSiteItemId = trim((string) ($request->input('prioritized_site_item_id') ?: $request->attributes->get('prioritized_site_item_id', ''))) ?: null;
        $regions = $request->input('region', []);
        $voiceNet = $request->input('voiceNet', []);
        $dataNet = $request->input('dataNet', []);

        $startTime = $request->input('start_time');
        $finishTime = $request->input('finish_time');
        $eventId = $request->input('event_id', -1);
        $alreadyHadEventId = (int) $eventId !== -1;
        $presetKey = $request->input('preset_key');

        if ($alreadyHadEventId) {
            $prevMsg = ListaMensaje::where('event_id', $eventId)
                ->where(function ($q) {
                    $q->whereNotNull('swap_item_id')
                        ->orWhereNotNull('prioritized_site_item_id')
                        ->orWhereNotNull('preset_key');
                })
                ->orderByDesc('id')
                ->first();

            if ($prevMsg) {
                $swapItemId = $swapItemId ?: $prevMsg->swap_item_id;
                $prioritizedSiteItemId = $prioritizedSiteItemId ?: $prevMsg->prioritized_site_item_id;
                if (empty($presetKey) || $presetKey === 'rbs') {
                    $presetKey = $prevMsg->preset_key ?: $presetKey;
                }
            }

            if (! $swapItemId && \Illuminate\Support\Facades\Schema::hasTable('lista_mensaje_swap_items')) {
                $swapItemId = \App\Models\ListaMensajeSwapItem::where('event_id', $eventId)->value('id');
            }

            if (! $prioritizedSiteItemId && \Illuminate\Support\Facades\Schema::hasTable('prioritized_site_message_items')) {
                $prioritizedSiteItemId = \App\Models\PrioritizedSiteMessageItem::where('event_id', $eventId)->value('id');
            }

            if (empty($presetKey) || $presetKey === 'rbs') {
                if ($swapItemId) {
                    $presetKey = 'swap';
                } elseif ($prioritizedSiteItemId) {
                    $presetKey = 'prioritized_sites';
                }
            }
        }

        $estimatedContext = $this->resolveEstimatedTimeContext($request);
        $action = ! $alreadyHadEventId
            ? 'creacion'
            : ($this->isClosingListaMensajeStatus($request->input('message_status')) ? 'cierre' : 'actualizacion');

        $mensaje = ListaMensaje::create([
            'event_id' => $eventId != -1 ? $eventId : null,
            'preset_key' => $presetKey,
            'swap_item_id' => $swapItemId,
            'prioritized_site_item_id' => $prioritizedSiteItemId,
            'category' => $request->input('category'),
            'message_scope' => $request->input('message_scope'),
            'message_status' => $request->input('message_status'),
            'functional_group' => $request->input('functional_group'),
            'priority' => $request->input('priority'),
            'regions' => is_array($regions) ? $regions : [],
            'voice_net' => is_array($voiceNet) ? $voiceNet : [],
            'data_net' => is_array($dataNet) ? $dataNet : [],
            'net_element' => $request->input('net_element'),
            'product' => $request->input('product'),
            'symptom' => $request->input('symptom'),
            'place' => $request->input('place'),
            'start_time' => $startTime,
            'finish_time' => $estimatedContext['no_estimate']
                ? null
                : (! empty($finishTime) ? $finishTime : null),
            'estimated_days' => $estimatedContext['estimated_days'],
            'estimated_hours' => $estimatedContext['estimated_hours'],
            'estimated_minutes' => $estimatedContext['estimated_minutes'],
            'no_estimate' => $estimatedContext['no_estimate'],
            'speech' => $request->input('speech'),
            'cause' => $request->input('cause'),
            'incidence' => $request->input('incidence'),
            'username' => $username,
            'created_by' => $createdBy,
        ]);

        $this->logListaMensajeEvent('local_saved', $mensaje, [
            'action' => $action,
            'resolution_mode' => $estimatedContext['resolution_mode'],
        ]);

        $fields = $this->buildOlmFieldsFromRequest($request);
        $olmResponse = $this->sendToOlm($fields, (int) $request->input('category'));

        $mensaje->olm_response = $olmResponse;

        if ($this->isOlmResponseError($olmResponse)) {
            $mensaje->save();
            Log::error('lista_mensajes.lmsj_send_failed', $this->buildListaMensajeLogContext($mensaje, [
                'action' => $action,
                'resolution_mode' => $estimatedContext['resolution_mode'],
                'olm_response_excerpt' => Str::limit($olmResponse, 300),
            ]));

            $errorMessage = stripos($olmResponse, 'error enviando mensaje') !== false
                ? 'Oracle OLM rechazó el mensaje (error enviando mensaje). Verificá el largo de los campos.'
                : 'Error al enviar al OLM: '.$olmResponse;

            return response()->json([
                'success' => false,
                'id' => $mensaje->id,
                'event_id' => null,
                'message' => $errorMessage,
            ], 502);
        }

        if (! $alreadyHadEventId) {
            $parsedEventId = $this->extractEventIdFromOlmResponse($olmResponse);

            if ($parsedEventId) {
                $mensaje->event_id = $parsedEventId;
            }
        }

        $mensaje->save();

        $syncResult = $this->syncAndNotifyMensaje($mensaje, $alreadyHadEventId);
        $persistedMensaje = $this->resolveListaMensajeAfterSync(
            $mensaje,
            isset($syncResult['event_id']) ? (int) $syncResult['event_id'] : null
        );

        $this->logListaMensajeEvent('processed', $persistedMensaje ?? $mensaje, [
            'action' => $action,
            'resolution_mode' => $estimatedContext['resolution_mode'],
            'captured' => (bool) ($syncResult['success'] ?? false),
            'sync_message' => $syncResult['message'] ?? null,
            'original_local_id' => $mensaje->id,
            'resolved_local_id' => $persistedMensaje?->id,
        ]);

        return response()->json([
            'success' => true,
            'id' => $persistedMensaje?->id ?? $mensaje->id,
            'local_id' => $persistedMensaje?->id ?? $mensaje->id,
            'original_local_id' => $mensaje->id,
            'event_id' => $syncResult['event_id'] ?? null,
            'captured' => (bool) ($syncResult['success'] ?? false),
            'message' => $syncResult['message'] ?? 'Evento enviado',
        ], ($syncResult['success'] ?? false) ? 200 : 202);
    }

    public function syncAndNotify(Request $request, $localId)
    {
        $mensaje = $this->resolveListaMensajeFromLocalRoute($localId);

        if (! $mensaje) {
            $message = $this->buildListaMensajeNotFoundMessage('local', $localId);

            Log::warning('lista_mensajes.sync_not_found', [
                'requested_identifier' => $localId,
            ]);

            return response()->json([
                'success' => false,
                'message' => $message,
            ], 404);
        }

        $result = $this->syncAndNotifyMensaje($mensaje);

        return response()->json($result, ($result['success'] ?? false) ? 200 : 202);
    }

    public function syncAndNotifyLegacy(Request $request, $id)
    {
        Log::warning('lista_mensajes.legacy_sync_route_hit', [
            'requested_identifier' => $id,
        ]);

        return $this->syncAndNotify($request, $id);
    }

    protected function storeCapturedEventId(ListaMensaje $mensaje, int $eventId, string $source, int $attempt): void
    {
        $mensaje->event_id = $eventId;
        $mensaje->save();

        Log::info('syncAndNotify: event_id capturado', [
            'local_id' => $mensaje->id,
            'event_id' => $eventId,
            'source' => $source,
            'attempt' => $attempt,
        ]);
    }

    protected function tryCaptureEventIdFromLocalSyncedRows(ListaMensaje $mensaje, int $attempt = 1): ?int
    {
        $referenceTime = $mensaje->created_at ? $mensaje->created_at->copy() : now();
        $windowMinutes = max(10, (int) config('services.olm.capture_local_window_minutes', 10));
        $windowStart = $referenceTime->copy()->subMinutes($windowMinutes);
        $windowEnd = $referenceTime->copy()->addMinutes($windowMinutes);

        $excludedEventIds = ListaMensaje::query()
            ->whereNotNull('event_id')
            ->where(function ($query) use ($mensaje) {
                $query->where(function ($q) use ($mensaje) {
                    $q->where('synced_from_oracle', 0)
                      ->where('id', '!=', $mensaje->id);
                })->orWhere('message_status', 31);
            })
            ->pluck('event_id')
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();

        $candidates = ListaMensaje::query()
            ->where('synced_from_oracle', 1)
            ->whereNotNull('event_id')
            ->where('category', $mensaje->category ?? 7)
            ->when(! empty($excludedEventIds), function ($query) use ($excludedEventIds) {
                $query->whereNotIn('event_id', $excludedEventIds);
            })
            ->where(function ($query) use ($mensaje) {
                $query->where('message_status', $mensaje->message_status ?? 30);

                if (! empty($mensaje->message_scope)) {
                    $query->orWhere('message_scope', $mensaje->message_scope);
                }
            })
            ->where(function ($query) use ($windowStart, $windowEnd) {
                $query->whereBetween('created_at', [$windowStart, $windowEnd])
                    ->orWhereBetween('message_date', [$windowStart, $windowEnd])
                    ->orWhereBetween('start_time', [$windowStart, $windowEnd]);
            })
            ->orderByDesc('id')
            ->limit(60)
            ->get();

        return $this->resolveEventIdFromCandidates(
            $mensaje,
            $candidates,
            'tryCaptureEventIdFromLocalSync',
            $attempt,
            72,
            10
        );
    }

    protected function resolveEventIdFromCandidates(
        ListaMensaje $mensaje,
        iterable $candidates,
        string $logChannel,
        int $attempt,
        int $minimumScore,
        int $minimumGap
    ): ?int {
        $result = ListaMensajeMatcher::findBestMatch($mensaje, $candidates, $minimumScore, $minimumGap);

        Log::info($logChannel.': resultado de matching', [
            'local_id' => $mensaje->id,
            'attempt' => $attempt,
            'best' => $result['best'],
        ]);

        if (! $result['matched']) {
            return null;
        }

        $matched = ListaMensajeMatcher::makeComparable($result['matched']);

        return $matched['event_id'] ?: null;
    }

    protected function decodeHtmlEntities(?string $value): string
    {
        $decoded = $this->normalizeUtf8String($value);

        for ($i = 0; $i < 4; $i++) {
            $next = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if ($next === $decoded) {
                break;
            }

            $decoded = $next;
        }

        return $decoded;
    }

    protected function cleanTextForWaha(?string $value): string
    {
        $value = $this->decodeHtmlEntities($value);
        // Convertir etiquetas HTML de negrita a formato Waha (*texto*).
        // Se usa callback para hacer trim() del contenido y evitar "*texto *" que WhatsApp no renderiza.
        $value = preg_replace_callback(
            '/<\s*(b|strong)\b[^>]*>(.*?)<\/\s*\1\s*>/is',
            static function (array $m): string {
                $inner = trim($m[2]);

                return $inner !== '' ? "*{$inner}*" : '';
            },
            (string) $value
        ) ?? (string) $value;
        $value = trim(strip_tags($value));
        
        // Normalizar saltos de linea
        $value = str_replace("\r\n", "\n", $value);
        // Colapsar espacios horizontales
        $value = preg_replace('/[ \t\x{00A0}]+/u', ' ', $value) ?? $value;
        // Limitar saltos de linea consecutivos
        $value = preg_replace('/\n{3,}/u', "\n\n", $value) ?? $value;

        return trim((string) $value);
    }

    protected function formatProductForWaha(?string $product, ?string $netElement): string
    {
        $boldMovistarTv = preg_match(
            '/<(?:b|strong)>\s*Movistar\s+TV\s*<\/(?:b|strong)>/iu',
            (string) $product
        ) === 1;
        $boldGdiGroup = preg_match(
            '/<(?:b|strong)>\s*Gestión de incidentes Red\.?\s*<\/(?:b|strong)>/iu',
            (string) $product
        ) === 1;
        $boldMitGroup = preg_match(
            '/<(?:b|strong)>\s*(?:SDR|Service\s+Desk\s+Redes)\s*\(\s*MIT\s*\)\s*<\/(?:b|strong)>/iu',
            (string) $product
        ) === 1;
        $productValue = preg_replace(
            '/<br\s*\/?>/iu',
            ' __PRODUCT_LINE_BREAK__ ',
            $this->stripListaMensajeNetElementFromProduct($product, $netElement)
        ) ?? '';
        $productText = trim($this->cleanTextForWaha($productValue));
        $netElementText = trim($this->cleanTextForWaha(
            $this->normalizeListaMensajeNetElement($netElement)
        ));

        if (
            $productText !== ''
            && $netElementText !== ''
            && preg_match('/^(.*?)\s*\((.+)\)$/u', $productText, $matches)
            && $this->normalizeListaMensajeNetElementKey($matches[2]) === $this->normalizeListaMensajeNetElementKey($netElementText)
        ) {
            $productText = trim((string) ($matches[1] ?? ''));
        } elseif ($productText !== '' && preg_match('/^Plataformas?\s+externas?\s*\((.+)\)$/iu', $productText, $matches)) {
            $productText = trim((string) ($matches[1] ?? ''));
        } elseif (str_starts_with($productText, '(') && str_ends_with($productText, ')')) {
            $productText = trim(substr($productText, 1, -1));
        }

        $productText = $this->stripWahaInlineFormatting($productText);

        if ($boldMovistarTv) {
            $productText = preg_replace('/\bMovistar\s+TV\b/u', '*Movistar TV*', $productText, 1) ?? $productText;
        }
        if ($boldGdiGroup) {
            $productText = preg_replace('/\bGestión de incidentes Red\.?/u', '*Gestión de incidentes Red.*', $productText, 1) ?? $productText;
        }
        if ($boldMitGroup) {
            $productText = preg_replace(
                '/\b(?:SDR|Service\s+Desk\s+Redes)\s*\(\s*MIT\s*\)/u',
                '*Service Desk Redes (MIT)*',
                $productText,
                1
            ) ?? $productText;
        }

        $productText = preg_replace('/\s*__PRODUCT_LINE_BREAK__\s*/u', ' ', $productText) ?? $productText;

        return $productText;
    }

    protected function stripWahaInlineFormatting(string $value): string
    {
        $value = preg_replace('/\*([^*\r\n]+)\*/u', '$1', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    protected function formatPlaceForWaha(?string $place): string
    {
        $place = $this->stripWahaInlineFormatting($this->cleanTextForWaha($place));

        if ($place === '') {
            return '';
        }

        $parts = $this->splitListaMensajePlaceParts($place);

        return $this->formatNaturalList(array_map(
            fn (string $part): string => $this->normalizeListaMensajePlaceProvince($part),
            $parts
        ));
    }

    protected function resolveListaMensajeServicesLabel(string $value, ?string $netElement = null): string
    {
        if ($this->isListaMensajeRbsNetElement($netElement)) {
            return 'Servicios';
        }

        $services = $this->parseListaMensajeNetElementValues(
            $this->stripWahaInlineFormatting($value)
        );

        return count($services) === 1 ? 'Servicio' : 'Servicios';
    }

    protected function enviarWahaLocal(ListaMensaje $mensaje, string $accion)
    {
        try {
            $chatIds = explode(',', config('services.waha.lista_mensajes_groups', ''));
            $chatIds = array_filter(array_map('trim', $chatIds));
            if (empty($chatIds)) {
                return;
            }

            $isClose = in_array($mensaje->message_status, [34, 35]);
            $hasNoEstimate = $this->hasNoEstimateFlag($mensaje);

            $tipoNotif = '🔄 *Actualización de evento en lista de mensajes*';
            if ($accion === 'creacion') {
                $tipoNotif = '📢 *Nuevo evento en lista de mensajes*';
            }
            if ($accion === 'cierre' || $isClose) {
                $tipoNotif = '✅ *Cierre de evento en lista de mensajes*';
            }

            $regLabel = count($mensaje->regions ?? []) > 1 ? 'Regiones' : 'Región';
            $placeStr = $this->formatPlaceForWaha($mensaje->place ?? '');
            $regionesStr = empty($mensaje->regions) ? '—' : implode(', ', array_map(function ($r) {
                return \App\Models\ListaMensaje::REGIONS[$r] ?? $r;
            }, $mensaje->regions));
            $productStr = $this->formatProductForWaha($mensaje->product ?? '', $mensaje->net_element ?? '');
            $netElementPresentation = $this->resolveListaMensajeNetElementPresentation(
                $mensaje->net_element ?? '',
                $mensaje->product ?? ''
            );

            $netElementStr = $this->cleanTextForWaha(
                $this->normalizeListaMensajeNetElement($mensaje->net_element ?? '')
            );

            if ($netElementPresentation['is_plataformas'] ?? false) {
                $netElementStr = $netElementPresentation['has_multiple_plataformas'] ? 'Externas' : 'Externa';
            }
            $symptomStr = $this->cleanTextForWaha($mensaje->symptom ?? '');
            $speechStr = $this->cleanTextForWaha($mensaje->speech ?? '');
            $causeStr = $this->cleanTextForWaha($mensaje->cause ?? '');
            $refStr = $this->cleanTextForWaha(str_replace(
                ['NO GENERAR REMEDY // ', 'No generar Remedy - '],
                '',
                $this->formatListaMensajeUdoReference((string) ($mensaje->incidence ?? ''))
            ));

            $finStr = $hasNoEstimate ? 'Sin fecha estimada' : ($mensaje->finish_time ? $mensaje->finish_time->format('d/m/Y H:i').' hs' : '—');
            $finLabel = ($accion === 'cierre' || $isClose) ? 'Fin' : 'Fin estimado';

            $naturalStatus = $mensaje->status_label ?? '—';
            if ($accion === 'creacion') {
                $naturalStatus = 'Notificado';
            }
            if ($accion === 'actualizacion') {
                $naturalStatus = 'Actualizado';
            }
            if ($accion === 'cierre' || $isClose) {
                $naturalStatus = 'Cerrado';
            }

            $texto = "{$tipoNotif}\n\n"
                  .'🎫 *Evento:* #'.($mensaje->event_id ?: 'Pendiente')."\n"
                  .'📌 *Estado:* '.$naturalStatus."\n";

            if (! $netElementPresentation['place_after_product'] && $netElementStr !== '') {
                $texto .= $netElementPresentation['icon']." *{$netElementPresentation['label']}:* {$netElementStr}\n";
            }

            if ($productStr !== '') {
                $serviceLabel = $this->resolveListaMensajeServicesLabel($productStr, $mensaje->net_element ?? '');
                $texto .= "⚠️ *{$serviceLabel}:* {$productStr}\n";
            }

            if ($netElementPresentation['place_after_product'] && $netElementStr !== '') {
                $texto .= $netElementPresentation['icon']." *{$netElementPresentation['label']}:* {$netElementStr}\n";
            }

            $texto .= "🌎 *{$regLabel}:* {$regionesStr}\n"
                  .'📍 *Ubicación:* '.($placeStr !== '' ? $placeStr : '—')."\n";

            $texto .= '🕓 *Inicio:* '.($mensaje->start_time ? $mensaje->start_time->format('d/m/Y H:i').' hs' : '—')."\n"
                  ."🏁 *{$finLabel}:* {$finStr}\n";

            if ($symptomStr !== '') {
                $texto .= "🩺 *Síntoma:* {$symptomStr}\n";
            }

            if ($causeStr !== '') {
                $texto .= "🔍 *Causa:* {$causeStr}\n";
            }

            if ($speechStr !== '') {
                $texto .= "🗣️ *Speech:* {$speechStr}\n";
            }

            if ($refStr !== '') {
                $texto .= "🎟️ *Ticket / Referencia:* {$refStr}\n";
            }

            $texto .= "\n👤 *Informante:* ".($this->resolveListaMensajeDisplayUser($mensaje) ?? 'Sistema');

            $this->waha->sendBulkFast($chatIds, $texto);
        } catch (\Throwable $e) {
            Log::warning('Error enviando WAHA de Lista Mensajes: '.$e->getMessage());
        }
    }

    /**
     * Construye el bloque de texto Waha para un ListaMensaje, con el mismo formato
     * que enviarWahaLocal() pero sin el header de tipo de notificación ni overrides
     * de estado por acción. Usado por el comando !listas del bot.
     */
    public function buildWahaTextForMensaje(ListaMensaje $mensaje): string
    {
        $hasNoEstimate = $this->hasNoEstimateFlag($mensaje);
        $isClose = in_array($mensaje->message_status, [34, 35]);

        $regLabel = count($mensaje->regions ?? []) > 1 ? 'Regiones' : 'Región';
        $placeStr = $this->formatPlaceForWaha($mensaje->place ?? '');
        $regionesStr = empty($mensaje->regions) ? '—' : implode(', ', array_map(function ($r) {
            return \App\Models\ListaMensaje::REGIONS[$r] ?? $r;
        }, $mensaje->regions));

        $productStr = $this->formatProductForWaha($mensaje->product ?? '', $mensaje->net_element ?? '');

        // Ocultar texto legacy si solo contenía la etiqueta sin información de servicios
        if (preg_match('/^\s*service\s+desk\s+redes\s*\(\s*MIT\s*\)\s*$/i', $productStr)) {
            $productStr = '';
        }

        $netElementPresentation = $this->resolveListaMensajeNetElementPresentation(
            $mensaje->net_element ?? '',
            $mensaje->product ?? ''
        );

        // Para usuarios fuera de la lista de operadores conocidos, mostrar el elemento como servicio.
        $username = strtoupper(trim((string) ($mensaje->username ?? '')));
        $userNamesMap = User::getRemedyNamesMap();
        $isKnownOperator = isset($userNamesMap[$username]) || ! empty($mensaje->created_by);
        $netElementAsService = false;

        if (! $isKnownOperator) {
            $netElementAsService = true;
            $netElementPresentation['icon'] = '⚠️';
            $netElementPresentation['place_after_product'] = false;
        }

        $netElementStr = $this->cleanTextForWaha(
            $this->normalizeListaMensajeNetElement($mensaje->net_element ?? '')
        );

        if ($netElementPresentation['is_plataformas'] ?? false) {
            $netElementStr = ($netElementPresentation['has_multiple_plataformas'] ?? false) ? 'Externas' : 'Externa';
        }

        // Si la etiqueta es de servicio (operador no conocido), quitar "Service desk Redes (MIT)"
        // del valor ya que es ruido y el usuario pidió no mostrarlo en esa línea.
        if ($netElementAsService) {
            $netElementStr = trim(preg_replace(
                '/^service\s+desk\s+redes\s*\(\s*MIT\s*\)\s*/i',
                '',
                $netElementStr
            ) ?? $netElementStr);
            $netElementPresentation['label'] = $this->resolveListaMensajeServicesLabel($netElementStr, $mensaje->net_element ?? '');
        }

        $symptomStr = $this->cleanTextForWaha($mensaje->symptom ?? '');
        $speechStr = $this->cleanTextForWaha($mensaje->speech ?? '');
        $causeStr = $this->cleanTextForWaha($mensaje->cause ?? '');
        $refStr = $this->cleanTextForWaha(
            str_replace(
                ['NO GENERAR REMEDY // ', 'No generar Remedy - '],
                '',
                $this->formatListaMensajeUdoReference((string) ($mensaje->incidence ?? ''))
            )
        );

        $finStr = $hasNoEstimate
            ? 'Sin fecha estimada'
            : ($mensaje->finish_time ? $mensaje->finish_time->format('d/m/Y H:i').' hs' : '—');
        $finLabel = $isClose ? 'Fin' : 'Fin estimado';

        $naturalStatus = $mensaje->status_label ?? '—';

        $categoryLabel = \App\Models\ListaMensaje::CATEGORIES[$mensaje->category] ?? null;
        $scopeLabel = \App\Models\ListaMensaje::SCOPES[$mensaje->message_scope] ?? null;
        $eventSuffix = ($categoryLabel !== null && $scopeLabel !== null)
            ? " - *{$categoryLabel} | {$scopeLabel}*"
            : ($categoryLabel !== null ? " - *{$categoryLabel}*" : '');

        $texto = '🎫 *Evento:* #'.($mensaje->event_id ?: 'Pendiente').$eventSuffix."\n"
               ."📌 *Estado:* {$naturalStatus}\n";

        if (! ($netElementPresentation['place_after_product'] ?? false) && $netElementStr !== '') {
            $texto .= $netElementPresentation['icon']." *{$netElementPresentation['label']}:* {$netElementStr}\n";
        }

        if ($productStr !== '') {
            $serviceLabel = $this->resolveListaMensajeServicesLabel($productStr, $mensaje->net_element ?? '');
            $texto .= "⚠️ *{$serviceLabel}:* {$productStr}\n";
        }

        if (($netElementPresentation['place_after_product'] ?? false) && $netElementStr !== '') {
            $texto .= $netElementPresentation['icon']." *{$netElementPresentation['label']}:* {$netElementStr}\n";
        }

        $texto .= "🌎 *{$regLabel}:* {$regionesStr}\n"
               .'📍 *Ubicación:* '.($placeStr !== '' ? $placeStr : '—')."\n";

        $texto .= '🕓 *Inicio:* '.($mensaje->start_time ? $mensaje->start_time->format('d/m/Y H:i').' hs' : '—')."\n"
               ."🏁 *{$finLabel}:* {$finStr}\n";

        if ($symptomStr !== '') {
            $texto .= "🩺 *Síntoma:* {$symptomStr}\n";
        }

        if ($causeStr !== '') {
            $texto .= "🔍 *Causa:* {$causeStr}\n";
        }

        if ($speechStr !== '') {
            $texto .= "🗣️ *Speech:* {$speechStr}\n";
        }

        if ($refStr !== '') {
            $texto .= "🎟️ *Ticket / Referencia:* {$refStr}\n";
        }

        $texto .= "\n👤 *Informante:* ".($this->resolveListaMensajeDisplayUser($mensaje) ?? 'Sistema');

        return $texto;
    }

    public function checkUpdate()
    {
        $lastSyncTime = $this->resolveListaMensajesLastSyncTime();
        $visibleMensajes = $this->getVisibleIndexMensajes();

        $signatures = $visibleMensajes->mapWithKeys(function ($m) {
            return [$m->local_id => $this->buildSingleMensajeSignature($m)];
        });

        return response()->json([
            'lastSyncTime' => $lastSyncTime->format('H:i'),
            'checkedAt' => now()->format('H:i'),
            'dataSignature' => $this->buildVisibleListaMensajesSignature($visibleMensajes),
            'messageCount' => $visibleMensajes->count(),
            'signatures' => $signatures,
        ]);
    }

    protected function resolveListaMensajesLastSyncTime(): \Carbon\Carbon
    {
        $lastSyncTime = \Illuminate\Support\Facades\Cache::get('last_olm_sync');
        if (! $lastSyncTime) {
            $lastSyncTime = \App\Models\ListaMensaje::max('updated_at');
            if (! $lastSyncTime) {
                return now();
            }
        }

        return \Carbon\Carbon::parse($lastSyncTime);
    }

    protected function latestVisibleListaMensajesForIndex(): \Illuminate\Support\Collection
    {
        return $this->getVisibleIndexMensajes();
    }

    protected function buildVisibleListaMensajesSignature(\Illuminate\Support\Collection $mensajes): string
    {
        $signatureSource = $mensajes
            ->map(fn ($mensaje) => $this->buildSingleMensajeSignature($mensaje))
            ->implode('|');

        return sha1($signatureSource !== '' ? $signatureSource : 'lista-mensajes-empty');
    }

    protected function buildSingleMensajeSignature($mensaje): string
    {
        $payload = [
            'id' => data_get($mensaje, 'local_id', data_get($mensaje, 'id')),
            'event_id' => data_get($mensaje, 'event_id'),
            'category' => data_get($mensaje, 'category'),
            'message_scope' => data_get($mensaje, 'message_scope'),
            'message_status' => data_get($mensaje, 'message_status'),
            'net_element' => $this->normalizeListaMensajesSignatureText(data_get($mensaje, 'net_element')),
            'product' => $this->normalizeListaMensajesSignatureText(data_get($mensaje, 'product')),
            'symptom' => $this->normalizeListaMensajesSignatureText(data_get($mensaje, 'symptom')),
            'place' => $this->normalizeListaMensajesSignatureText(data_get($mensaje, 'place')),
            'start_time' => $this->normalizeListaMensajesSignatureDate(data_get($mensaje, 'start_time')),
            'finish_time' => $this->normalizeListaMensajesSignatureDate(data_get($mensaje, 'finish_time')),
            'no_estimate' => $this->hasNoEstimateFlag($mensaje),
            'speech' => $this->normalizeListaMensajesSignatureText(data_get($mensaje, 'speech')),
            'cause' => $this->normalizeListaMensajesSignatureText(data_get($mensaje, 'cause')),
            'incidence' => $this->normalizeListaMensajesSignatureText(data_get($mensaje, 'incidence')),
            'automation_origin' => data_get($mensaje, 'automation_origin'),
        ];

        return sha1(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    protected function normalizeListaMensajesSignatureDate($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return ($value instanceof \Carbon\Carbon ? $value : \Carbon\Carbon::parse($value))
                ->format('Y-m-d H:i');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    protected function normalizeListaMensajesSignatureText($value): string
    {
        return $this->decodeHtmlEntities((string) ($value ?? ''));
    }

    public function mirAfectacion(Request $request, ServiceMIR $serviceMIR, $incidenciaId): \Illuminate\Http\JsonResponse
    {
        $id = (int) $incidenciaId;

        if ($id <= 0) {
            return response()->json(['success' => false, 'error' => 'ID inválido'], 422);
        }

        $userId = auth()->id() ?? 'Desconocido';
        Log::info('Consulta de afectación MIR web iniciada', [
            'incidencia_id' => $id,
            'user_id' => $userId,
        ]);

        try {
            $detail = $serviceMIR->getAlarmasForWeb($id);
        } catch (\Throwable $e) {
            Log::error('mir_afectacion.error', ['id' => $id, 'msg' => $e->getMessage()]);

            return response()->json(['success' => false, 'error' => 'Error al consultar el NOC'], 500);
        }

        $databaseStatus = data_get($detail, 'meta.database_status');

        if (! empty($databaseStatus['degraded']) && empty($detail['alarmas'])) {
            return response()->json([
                'success' => false,
                'error' => $databaseStatus['message'] ?? 'La base de datos no está disponible temporalmente. Reintentaremos automáticamente.',
                'database_status' => $databaseStatus,
            ]);
        }

        if (empty($detail)) {
            return response()->json(['success' => false, 'error' => 'Sin respuesta del NOC'], 502);
        }

        // Extraer lugares de las alarmas devueltas por ServiceMIR
        $allRows = [];
        foreach ($detail['alarmas'] ?? [] as $alarma) {
            if (! empty($alarma['lugar'])) {
                $allRows[] = $alarma['lugar'];
            }
        }

        // Parsear ubicaciones agrupadas por provincia, deduplicando localidades
        $grouped = [];
        $seen = [];
        foreach ($allRows as $lugarRaw) {
            $parsedList = $this->parseNocMirLocations($lugarRaw);
            foreach ($parsedList as $parsed) {
                $province = $parsed['province'] ?? '';
                $locality = $parsed['locality'] ?? '';
                if ($province === '') {
                    continue;
                }
                $key = $province.'|'.$locality;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                if ($locality !== '') {
                    $grouped[$province][] = $locality;
                } elseif (! isset($grouped[$province])) {
                    $grouped[$province] = [];
                }
            }
        }

        // Construir place string compatible con setLocationRowsFromPlace()
        $parts = [];
        foreach ($grouped as $province => $localities) {
            $locs = array_values(array_unique(array_filter($localities)));
            if (! empty($locs)) {
                $label = count($locs) > 1 ? 'LOCALIDADES' : 'LOCALIDAD';
                $parts[] = $province.' ('.$label.': '.implode(', ', $locs).')';
            } else {
                $parts[] = $province;
            }
        }
        $place = $this->formatNaturalList($parts);

        // Inferir regiones desde las ubicaciones
        $regionIds = [];
        foreach ($grouped as $province => $localities) {
            foreach ($localities as $locality) {
                $regionId = $this->inferListaMensajeRegionIdFromLocation($province, $locality);
                if ($regionId === null) {
                    continue;
                }
                if ($regionId === 45) {
                    $regionIds = [45];
                    break 2;
                }
                $regionIds[$regionId] = $regionId;
            }
        }
        $regions = array_values($regionIds);

        // Inferir tecnologías desde los contadores de la sección ELECTRÓNICA
        $netElements = [];
        foreach (['2G', '3G', '4G', '5G', 'TP'] as $tech) {
            $count = (int) ($detail['impacto']['impacto_'.strtolower($tech)] ?? 0);
            if ($count > 0) {
                $netElements[] = $tech === 'TP' ? '4G' : $tech;
            }
        }

        // Limpiamos duplicados en caso de que hubiese alarmas tanto de 4G como de TP
        $netElements = array_values(array_unique($netElements));

        // Obtener la fecha de inicio del evento directamente desde la tabla de incidencias de MIR
        $startTime = $detail['fecha_evento'] ?? null;

        // Si fecha_evento viene vacía desde la BBDD, hacemos fallback a la alarma más vieja
        if (empty($startTime) && ! empty($detail['alarmas'])) {
            $lastIndex = count($detail['alarmas']) - 1;
            $startTime = $detail['alarmas'][$lastIndex]['fecha_alarma'] ?? null;
        }

        return response()->json([
            'success' => true,
            'place' => $place,
            'regions' => $regions,
            'net_elements' => $netElements,
            'start_time' => $startTime,
            'database_status' => $databaseStatus,
        ]);
    }

    public function historico(Request $request)
    {
        $estado = $request->get('estado', 'todos');

        // Traemos el MAX(id) por event_id para obtener la versión más reciente de cada evento
        $subquery = ListaMensaje::selectRaw('MAX(id) as id')
            ->whereNotNull('event_id')
            ->groupBy('event_id');

        $query = ListaMensaje::whereIn('id', $subquery);

        $this->excluirPruebas($query);

        if ($estado === 'abiertos') {
            $query->whereIn('message_status', [30, 31]);
        } elseif ($estado === 'cerrados') {
            $query->whereIn('message_status', [34, 35]);
        }

        // Filtro por rango usando start_time del evento
        if ($request->filled('desde')) {
            $query->where('start_time', '>=', Carbon::parse($request->desde)->startOfDay());
        }
        if ($request->filled('hasta')) {
            $query->where('start_time', '<=', Carbon::parse($request->hasta)->endOfDay());
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('event_id', 'like', "%{$s}%")
                  ->orWhere('place', 'like', "%{$s}%")
                  ->orWhere('product', 'like', "%{$s}%")
                  ->orWhere('incidence', 'like', "%{$s}%")
                  ->orWhere('username', 'like', "%{$s}%");
            });
        }

        $mensajes = $query->orderByDesc('start_time')->paginate(50)->appends(request()->query());
        $originsByEvent = $this->resolveAutomationOriginsByEvent(
            $mensajes->getCollection()->pluck('event_id')->all()
        );
        $mensajes->getCollection()->transform(function ($mensaje) use ($originsByEvent) {
            $automationOrigin = $mensaje->automation_origin
                ?? ($mensaje->event_id ? ($originsByEvent[$mensaje->event_id] ?? null) : null);
            $isGdi = $automationOrigin !== null
                || $this->isGdiListaMensajeUsername($mensaje->username ?? null)
                || $this->isGdiListaMensajeCreator($mensaje->created_by ?? null);
            $hasNoEstimate = $this->hasNoEstimateFlag($mensaje);
            $mensaje->is_gdi = $isGdi;
            $mensaje->source_label = $isGdi ? 'GDI' : 'MIT';
            $mensaje->needs_update = false;
            $mensaje->finish_time_label = $hasNoEstimate
                ? 'Sin fecha estimada'
                : ($mensaje->finish_time ? $mensaje->finish_time->format('d/m/Y H:i') : '&mdash;');
            $mensaje->duration_label = (! $hasNoEstimate && $mensaje->start_time && $mensaje->finish_time)
                ? $this->formatDurationLabel($mensaje->start_time, $mensaje->finish_time)
                : '—';

            if (! $hasNoEstimate && $mensaje->finish_time && ! in_array($mensaje->message_status, [34, 35])) {
                $mensaje->needs_update = $mensaje->finish_time->isPast();
            }

            return $mensaje;
        });

        $total = $mensajes->total();

        return view('lista_mensajes.historico', [
            'mensajes' => $mensajes,
            'estado' => $estado,
            'total' => $mensajes->total(),
        ]);
    }

    public function exportHistorico(Request $request)
    {
        $estado = $request->get('estado', 'todos');

        $subquery = ListaMensaje::selectRaw('MAX(id) as id')
            ->whereNotNull('event_id')
            ->groupBy('event_id');

        $query = ListaMensaje::whereIn('id', $subquery);

        $this->excluirPruebas($query);

        if ($estado === 'abiertos') {
            $query->whereIn('message_status', [30, 31]);
        } elseif ($estado === 'cerrados') {
            $query->whereIn('message_status', [34, 35]);
        }

        if ($request->filled('desde')) {
            $query->where('start_time', '>=', Carbon::parse($request->desde)->startOfDay());
        }
        if ($request->filled('hasta')) {
            $query->where('start_time', '<=', Carbon::parse($request->hasta)->endOfDay());
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('event_id', 'like', "%{$s}%")
                  ->orWhere('place', 'like', "%{$s}%")
                  ->orWhere('product', 'like', "%{$s}%")
                  ->orWhere('incidence', 'like', "%{$s}%")
                  ->orWhere('username', 'like', "%{$s}%");
            });
        }

        $rows = $query->orderByDesc('start_time')->get();

        $filename = 'historico-lista-mensajes-'.now()->format('Ymd-His').'.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF"); // BOM UTF-8 para Excel

            fputcsv($handle, [
                'Event ID', 'Estado', 'Alcance',
                'Ubicación', 'Servicio / Producto', 'Síntoma', 'Causa',
                'Incidencia', 'Inicio evento', 'Fin evento', 'Duración', 'Registrado', 'Usuario',
            ], ';');

            foreach ($rows as $m) {
                $hasNoEstimate = $this->hasNoEstimateFlag($m);
                $finLabel = $hasNoEstimate
                    ? 'Sin fecha estimada'
                    : ($m->finish_time ? $m->finish_time->format('d/m/Y H:i') : '');
                $durationLabel = (! $hasNoEstimate && $m->start_time && $m->finish_time)
                    ? $this->formatDurationLabel($m->start_time, $m->finish_time)
                    : '';

                fputcsv($handle, [
                    $m->event_id ?? '',
                    ListaMensaje::STATUSES[$m->message_status] ?? $m->message_status,
                    ListaMensaje::SCOPES[$m->message_scope] ?? '',
                    strip_tags($m->place ?? ''),
                    strip_tags($m->product ?? ''),
                    strip_tags($m->symptom ?? ''),
                    strip_tags($m->cause ?? ''),
                    strip_tags($m->incidence ?? ''),
                    $m->start_time ? $m->start_time->format('d/m/Y H:i') : '',
                    $finLabel,
                    $durationLabel,
                    $m->created_at ? $m->created_at->format('d/m/Y H:i') : '',
                    $m->username ?? '',
                ], ';');
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function formatDurationLabel($start, $finish): string
    {
        if (! $start || ! $finish) {
            return '';
        }

        try {
            $startDate = $start instanceof \Carbon\CarbonInterface ? $start : Carbon::parse($start);
            $finishDate = $finish instanceof \Carbon\CarbonInterface ? $finish : Carbon::parse($finish);
        } catch (\Throwable $e) {
            return '';
        }

        $totalMinutes = (int) $startDate->diffInMinutes($finishDate, true);
        $hours = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;

        return sprintf('%d h %d m', $hours, $minutes);
    }

    private function excluirPruebas($query): void
    {
        $cols = ['place', 'product', 'symptom', 'cause', 'incidence', 'speech', 'net_element', 'username', 'created_by'];
        foreach ($cols as $col) {
            $query->where(function ($q) use ($col) {
                $q->whereNull($col)
                  ->orWhere($col, 'not like', '%prueba%');
            });
        }
    }
}
