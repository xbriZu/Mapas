<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\RemedyIncidenciaMerge as RemedyIncidencia;
use App\Models\IncidenciaNotificacion;
use App\Models\IncCache;
use App\Models\WoNotaLocal;
use App\Services\WhatsmeowService;
use App\Services\WahaSenderInterface;
use App\Services\IncAssignedGroupResolver;
use App\Services\RemedyTraceGroupPresenter;
use App\Support\WorkOrderNoteFormatter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Services\AlertService;
use Illuminate\Support\Str;

class RevisarIncidenciasWaha extends Command
{
    protected $signature = 'incidencias:revisar-waha';
    protected $description = 'Revisar incidencias nuevas, reabiertas o cerradas y enviar mensajes a WhatsApp vía WAHA';
    private const DEBUG_WAHA = false;
    private const ENVIAR_TEST = false;
    private array $gruposAsignadosInc = [];

    private function traducirEstadoInc(?string $estado): string
    {
        return match ($estado) {
            'Assigned' => 'ASIGNADA',
            'In Progress' => 'EN CURSO',
            'Pending' => 'PENDIENTE',
            default => mb_strtoupper((string) ($estado ?: '-'), 'UTF-8'),
        };
    }

    private function grupoAsignadoLineInc(?string $nroIncidencia, ?string $estado = null): string
    {
        $grupo = $this->resolverGrupoAsignadoInc($nroIncidencia, $estado);
        if ($grupo === null) {
            return '';
        }

        return "👥 *GRUPO ASIGNADO:* {$grupo}\n";
    }

    private function resolverGrupoAsignadoInc(?string $nroIncidencia, ?string $estado = null): ?string
    {
        $resolver = app(IncAssignedGroupResolver::class);

        if (! $resolver->hasIncidentNumber($nroIncidencia)) {
            return null;
        }

        $cacheKey = mb_strtoupper(trim((string) $nroIncidencia), 'UTF-8').':'.$this->tracesTtlForState($estado);

        return $this->gruposAsignadosInc[$cacheKey]
            ??= $resolver->resolve($nroIncidencia, $this->tracesTtlForState($estado));
    }

    private function ticketRelacionadoLine(?string $rawTicket, string $ticketFormateado): string
    {
        $rawTicket = mb_strtoupper(trim((string) $rawTicket), 'UTF-8');

        if (str_starts_with($rawTicket, 'UDO')) {
            $udo = preg_replace('/^UDO0*/', '', $rawTicket);

            return "📺 *UDO:* {$udo}\n";
        }

        return "🔗 *INCIDENCIA:* {$ticketFormateado}\n";
    }

    private function tracesTtlForState(?string $estado): int
    {
        return $estado === 'Pending' ? 10 : 5;
    }

    private function inicioRegistradoWaha(string $nroWO): bool
    {
        return IncidenciaNotificacion::where('incidencia_id', $nroWO)
            ->where('canal', 'waha')
            ->where(function ($q) {
                $q->whereIn('tipo', ['Assigned', 'In Progress', 'Pending'])
                    ->orWhere('event_uid', 'like', 'START%');
            })
            ->exists();
    }

    private function enviarInicioConLock($waha, $grupoId, $incidencia, $nroWO, $resumen, $incRel, $familia, $criticidad, $provincia, $impacto, $estadoActual): bool
    {
        $lock = Cache::lock("incidencias:waha:inicio:{$nroWO}", 1200);

        if (! $lock->get()) {
            Log::warning("RevisarIncidenciasWaha: inicio en proceso para WO={$nroWO}, se omite envio duplicado");
            return false;
        }

        try {
            if ($this->inicioRegistradoWaha($nroWO)) {
                return false;
            }

            $this->enviarInicio($waha, $grupoId, $incidencia, $nroWO, $resumen, $incRel, $familia, $criticidad, $provincia, $impacto, $estadoActual);
            return true;
        } finally {
            $lock->release();
        }
    }

    private function formatearCriticidad(?string $prioridad, ?string $nivelPrioridad = null): string
    {
        $prioridad = $this->normalizarPrioridad($prioridad);

        if ($prioridad === 'Informativa') {
            return '🔵 INFORMATIVA';
        }

        $prioMap = [
            'Low' => ['BAJA', '🟢'],
            'Medium' => ['MEDIA', '🟡'],
            'High' => ['ALTA', '🟠'],
            'Critical' => ['CRÍTICA', '🔴'],
        ];

        [$texto, $icono] = $prioMap[$prioridad] ?? ['-', '❓'];
        $criticidad = "{$icono} {$texto}";

        return $criticidad;
    }

    private function normalizarPrioridad(?string $prioridad): ?string
    {
        $valor = ucfirst(strtolower(trim((string) $prioridad)));

        return match ($valor) {
            'Low', 'Medium', 'High', 'Critical', 'Informativa' => $valor,
            'Informativo', 'Informative' => 'Informativa',
            default => null,
        };
    }

    private function ultimaPrioridadNotificada(string $nroWO): ?string
    {
        $notif = IncidenciaNotificacion::where('incidencia_id', $nroWO)
            ->where('canal', 'waha')
            ->whereIn('tipo', ['Assigned', 'In Progress', 'Pending', 'Reopen', 'Prioridad'])
            ->whereNotNull('prioridad')
            ->orderByDesc('enviado_en')
            ->first();

        return $this->normalizarPrioridad($notif->prioridad ?? null);
    }

    private function guardarPrioridadBaseSiFalta(string $nroWO, ?string $prioridad): void
    {
        if (!$prioridad) {
            return;
        }

        $notif = IncidenciaNotificacion::where('incidencia_id', $nroWO)
            ->where('canal', 'waha')
            ->whereIn('tipo', ['Assigned', 'In Progress', 'Pending', 'Reopen'])
            ->whereNull('prioridad')
            ->orderByDesc('enviado_en')
            ->first();

        if ($notif) {
            $notif->update(['prioridad' => $prioridad]);
        }
    }

    private function mensajeActualizacionWaha(string $titulo, string $resumen, string $workOrder, string $detalle): string
    {
        return "{$titulo}\n\n"
            . "➡️ *{$resumen}*\n"
            . "🆔 *WO:* {$workOrder}\n\n"
            . $detalle;
    }

    private function gruposNotificacionExtra(string $grupoPrincipal): array
    {
        $raw = config('services.waha.notificaciones_extra_groups', '');
        $items = is_array($raw) ? $raw : preg_split('/[,;]+/', (string) $raw);
        $principal = trim($grupoPrincipal);
        $extra = [];

        foreach ($items as $item) {
            $jid = trim((string) $item);
            if ($jid !== '' && $jid !== $principal && ! in_array($jid, $extra, true)) {
                $extra[] = $jid;
            }
        }

        return $extra;
    }

    private function enviarAGruposNotificacionExtra(WahaSenderInterface $waha, string $grupoPrincipal, string $mensaje): void
    {
        foreach ($this->gruposNotificacionExtra($grupoPrincipal) as $extraGroupId) {
            try {
                $waha->sendMessage($extraGroupId, $mensaje);
                $waha->randomDelay();
            } catch (\Throwable $e) {
                Log::warning('RevisarIncidenciasWaha: error replicando alerta a grupo extra', [
                    'grupo' => $extraGroupId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function enviarWhatsapp(WahaSenderInterface $waha, string $grupoId, string $mensaje, ?string $replyId = null): array
    {
        $respuesta = $replyId
            ? $waha->replyMessage($grupoId, $mensaje, $replyId)
            : $waha->sendMessage($grupoId, $mensaje);

        $grupoPrincipal = trim((string) config('services.waha.notificaciones_group', ''));
        if ($grupoPrincipal !== '' && trim($grupoId) === $grupoPrincipal) {
            $this->enviarAGruposNotificacionExtra($waha, $grupoPrincipal, $mensaje);
        }

        return $respuesta;
    }

    private function esFamiliaInfra(?string $familia): bool
    {
        $familiaNorm = mb_strtoupper(trim((string) $familia), 'UTF-8');
        $target = mb_strtoupper(trim((string) config('services.waha.infra_familia', 'INFRAESTRUCTURA')), 'UTF-8');

        if ($familiaNorm === '') {
            return false;
        }

        return $familiaNorm === $target || in_array($familiaNorm, ['INFRAESTRUCTURA', 'INFRA'], true);
    }

    private function esGrupoCabecera(?string $grupo): bool
    {
        $grupoNormalizado = Str::upper(Str::ascii(trim((string) RemedyTraceGroupPresenter::historyGroup($grupo))));
        if ($grupoNormalizado === '') {
            return false;
        }

        $grupos = array_map(
            fn ($item) => Str::upper(Str::ascii(trim((string) $item))),
            (array) config('services.waha.cabeceras_assigned_groups', [])
        );

        return in_array($grupoNormalizado, $grupos, true);
    }

    private function enviarACabeceras(
        WahaSenderInterface $waha,
        ?string $nroIncidencia,
        ?string $estado,
        string $nroWO,
        string $tipo,
        string $eventUid,
        string $mensaje,
        ?string $replyId = null,
        array $datos = [],
        bool $permitirPasoAnterior = false
    ): void {
        $grupoId = trim((string) config('services.waha.cabeceras_group', ''));
        if ($grupoId === '') {
            return;
        }

        $grupoAsignado = $this->resolverGrupoAsignadoInc($nroIncidencia, $estado);
        if (! $this->esGrupoCabecera($grupoAsignado)
            && ! ($permitirPasoAnterior && $this->tuvoPasoPorCabecera($nroWO, $nroIncidencia, $estado))) {
            return;
        }

        $respuesta = $this->enviarWhatsapp($waha, $grupoId, $mensaje, $replyId);
        $waha->randomDelay();

        IncidenciaNotificacion::create(array_merge([
            'incidencia_id' => $nroWO,
            'tipo' => $tipo,
            'canal' => 'waha_cabeceras',
            'event_uid' => $eventUid,
            'enviado_en' => now(),
            'exito' => ($respuesta['ok'] ?? true),
            'error' => ($respuesta['ok'] ?? true) ? null : json_encode($respuesta),
            'message_id' => is_array($respuesta['id'] ?? null)
                ? ($respuesta['id']['_serialized'] ?? json_encode($respuesta['id']))
                : ($respuesta['id'] ?? null),
        ], $datos));
    }

    private function obtenerInicioNotif(string $nroWO, string $canal = 'waha'): ?IncidenciaNotificacion
    {
        return IncidenciaNotificacion::where('incidencia_id', $nroWO)
            ->where('canal', $canal)
            ->where(function ($query) {
                $query->whereIn('tipo', ['Assigned', 'In Progress', 'Pending'])
                    ->orWhere('tipo', 'like', 'CabeceraAssign-%');
            })
            ->orderByDesc('enviado_en')
            ->first();
    }

    private function tuvoPasoPorCabecera(string $nroWO, ?string $nroIncidencia, ?string $estado): bool
    {
        $pasoNotificado = IncidenciaNotificacion::where('incidencia_id', $nroWO)
            ->where('canal', 'waha_cabeceras')
            ->where(function ($query) {
                $query->whereIn('tipo', ['Assigned', 'In Progress', 'Pending', 'Reopen', 'Impacto', 'Prioridad'])
                    ->orWhere('tipo', 'like', 'CabeceraAssign-%');
            })
            ->exists();

        if ($pasoNotificado) {
            return true;
        }

        $normalizada = $this->normalizeIncidentNumber($nroIncidencia);
        if (! $normalizada || str_starts_with($normalizada, 'UDO')) {
            return false;
        }

        $cache = IncCache::where('nro_incidencia', $normalizada)->first();
        if (! $cache || ! $cache->areTracesFresh($this->tracesTtlForState($estado))) {
            return false;
        }

        return $this->trazasTuvieronCabecera($cache->trazas ?? []);
    }

    private function trazasTuvieronCabecera(array $trazas): bool
    {
        foreach (RemedyTraceGroupPresenter::applyToTraces($trazas, true) as $traza) {
            if ($this->esGrupoCabecera(((array) $traza)['grupo_asignado'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private function detectarTransicionCabecera(array $trazas, ?Carbon $inicioWo): ?array
    {
        if (! $inicioWo) {
            return null;
        }

        $ordenadas = [];
        foreach (RemedyTraceGroupPresenter::applyToTraces($trazas, true) as $index => $traza) {
            $traza = (array) $traza;
            $grupo = RemedyTraceGroupPresenter::historyGroup($traza['grupo_asignado'] ?? null);
            $fecha = $traza['fecha_inicio'] ?? $traza['fecha_fin'] ?? null;

            if (! filled($grupo) || ! filled($fecha)) {
                continue;
            }

            try {
                $momento = Carbon::parse($fecha);
            } catch (\Throwable) {
                continue;
            }

            $ordenadas[] = [
                'index' => $index,
                'trace_id' => (string) ($traza['id_registro'] ?? $traza['id'] ?? $index),
                'grupo' => $grupo,
                'grupo_normalizado' => Str::upper(Str::ascii(trim($grupo))),
                'momento' => $momento,
            ];
        }

        usort($ordenadas, fn (array $a, array $b): int =>
            ($a['momento']->getTimestamp() <=> $b['momento']->getTimestamp())
            ?: ($a['index'] <=> $b['index'])
        );

        if (count($ordenadas) < 2) {
            return null;
        }

        $actual = $ordenadas[array_key_last($ordenadas)];
        if (! $this->esGrupoCabecera($actual['grupo'])) {
            return null;
        }

        $inicioSegmento = array_key_last($ordenadas);
        while ($inicioSegmento > 0
            && $ordenadas[$inicioSegmento - 1]['grupo_normalizado'] === $actual['grupo_normalizado']) {
            $inicioSegmento--;
        }

        if ($inicioSegmento === 0) {
            return null;
        }

        $asignacion = $ordenadas[$inicioSegmento];
        if ($asignacion['momento']->lte($inicioWo)) {
            return null;
        }

        return [
            'grupo_anterior' => $ordenadas[$inicioSegmento - 1]['grupo'],
            'grupo_actual' => $asignacion['grupo'],
            'trace_id' => $asignacion['trace_id'],
            'asignado_en' => $asignacion['momento'],
        ];
    }

    private function obtenerTransicionCabeceraActual(?string $nroIncidencia, ?string $estado, mixed $inicioWo): ?array
    {
        $normalizada = $this->normalizeIncidentNumber($nroIncidencia);
        if (! $normalizada || str_starts_with($normalizada, 'UDO')) {
            return null;
        }

        $cache = IncCache::where('nro_incidencia', $normalizada)->first();
        if (! $cache || ! $cache->areTracesFresh($this->tracesTtlForState($estado))) {
            return null;
        }

        try {
            $inicio = $inicioWo ? Carbon::parse($inicioWo) : null;
        } catch (\Throwable) {
            return null;
        }

        return $this->detectarTransicionCabecera($cache->trazas ?? [], $inicio);
    }

    private function enviarAsignacionCabeceraSiCorresponde(
        WahaSenderInterface $waha,
        ?string $nroIncidencia,
        ?string $estado,
        string $nroWO,
        string $workOrder,
        string $resumen,
        string $incRel,
        string $familia,
        string $criticidad,
        string $provincia,
        mixed $inicioWo,
        ?string $prioridad,
        ?string $impacto
    ): void {
        $transicion = $this->obtenerTransicionCabeceraActual($nroIncidencia, $estado, $inicioWo);
        if (! $transicion) {
            return;
        }

        $firma = sha1(implode('|', [
            $this->normalizeIncidentNumber($nroIncidencia),
            $transicion['trace_id'],
            $transicion['asignado_en']->toIso8601String(),
            mb_strtoupper($transicion['grupo_actual'], 'UTF-8'),
        ]));
        $eventUid = 'CABECERAS-ASSIGN-'.substr($firma, 0, 24);
        $tipo = 'CabeceraAssign-'.substr($firma, 0, 16);
        $lock = Cache::lock("incidencias:waha:cabecera-asignacion:{$firma}", 1200);

        if (! $lock->get()) {
            return;
        }

        try {
            $yaRegistrada = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                ->where('canal', 'waha_cabeceras')
                ->where('event_uid', $eventUid)
                ->exists();

            if ($yaRegistrada) {
                return;
            }

            $cubiertaPorInicio = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                ->where('canal', 'waha_cabeceras')
                ->whereIn('tipo', ['Assigned', 'In Progress', 'Pending'])
                ->where('enviado_en', '>=', $transicion['asignado_en'])
                ->exists();

            if ($cubiertaPorInicio) {
                return;
            }

            $estadoTexto = $this->traducirEstadoInc($estado);
            try {
                $inicioFmt = $inicioWo ? Carbon::parse($inicioWo)->format('d/m/Y H:i') : '-';
            } catch (\Throwable) {
                $inicioFmt = '-';
            }
            $asignacionFmt = $transicion['asignado_en']->format('d/m/Y H:i');
            $mensaje = "📥 _*SE ASIGNÓ UNA INCIDENCIA*_ 📥\n\n"
                . "➡️ *{$resumen}*\n\n"
                . "🆔 *WO:* {$workOrder}\n"
                . $this->ticketRelacionadoLine($nroIncidencia, $incRel)
                . "📌 *ESTADO:* {$estadoTexto}\n"
                . "🔙 *GRUPO ANTERIOR:* {$transicion['grupo_anterior']}\n"
                . "👥 *GRUPO ASIGNADO:* {$transicion['grupo_actual']}\n"
                . "🏷️ *FAMILIA:* {$familia}\n"
                . "🚦 *CRITICIDAD:* {$criticidad}\n"
                . "📍 *UBICACIÓN:* {$provincia}\n"
                . "🕓 *INICIO:* {$inicioFmt}\n"
                . "✍🏻 *ASIGNADA:* {$asignacionFmt}\n"
                . "💥 *IMPACTO:* {$impacto}";

            $inicioCabeceras = $this->obtenerInicioNotif($nroWO, 'waha_cabeceras');
            $this->enviarACabeceras(
                $waha,
                $nroIncidencia,
                $estado,
                $nroWO,
                $tipo,
                $eventUid,
                $mensaje,
                $inicioCabeceras->message_id ?? null,
                [
                    'prioridad' => $prioridad,
                    'ultimo_impacto' => $this->normalizarImpactoNotificacion($impacto),
                ]
            );
        } finally {
            $lock->release();
        }
    }

    private function obtenerUltimoCompleted(string $nroWO, string $canal = 'waha'): ?IncidenciaNotificacion
    {
        return IncidenciaNotificacion::where('incidencia_id', $nroWO)
            ->where('canal', $canal)
            ->where('tipo', 'Completed')
            ->orderByDesc('enviado_en')
            ->first();
    }

    public function handle()
    {
        $waha = app(WahaSenderInterface::class);
        $wmService = app(WhatsmeowService::class);
        $alertService = new AlertService();

        // Helper: pick the correct sender based on subscriber channel
        $senderFor = function (string $channel) use ($waha, $wmService): WahaSenderInterface {
            if (strtolower((string) config('services.whatsapp.sender', 'waha')) === 'whatsmeow') {
                return $waha;
            }

            return $channel === 'whatsmeow' ? $wmService : $waha;
        };

        $grupoId = config('services.waha.notificaciones_group', '');
        $grupoTestId = config('services.waha.test_group');
        $grupoInfraId = config('services.waha.infra_group', '');

        $hace24hs = Carbon::now()->subHours(24);

        $incidencias = RemedyIncidencia::baseGDI()
            ->whereIn('Estado', ['Assigned', 'In Progress', 'Pending', 'Completed'])
            ->where(function ($q) use ($hace24hs) {
                $q->where('Fecha_Envio', '>=', $hace24hs)
                    ->orWhere('Fecha_Programada_Inicio', '>=', $hace24hs)
                    ->orWhere('Fecha_Real_Inicio', '>=', $hace24hs)
                    ->orWhereIn('Nro_WorkOrder', function ($sub) {
                        $sub->select('incidencia_id')
                            ->from('laravel_db.incidencia_notificaciones')
                            ->where('canal', 'waha')
                            ->where(function ($qq) {
                                $qq->whereIn('tipo', ['Assigned', 'In Progress', 'Pending'])
                                    ->orWhere('event_uid', 'like', 'START%');
                            });
                    })
                    ->orWhere(function ($q3) use ($hace24hs) {
                        $q3->whereNotNull('Fecha_Programada_Fin')
                            ->where('Fecha_Programada_Fin', '>=', $hace24hs);
                    });
            })
            ->get();

        if (self::DEBUG_WAHA)
            Log::info("WAHA-TEST: 🔍 Total incidencias encontradas = " . $incidencias->count());

        foreach ($incidencias as $incidencia) {
            if (self::DEBUG_WAHA)
                Log::info("WAHA-TEST: ⚙️ Procesando WO={$incidencia->Nro_WorkOrder} | Estado={$incidencia->Estado} | Grupo={$incidencia->Grupo_de_Soporte} | Remitente={$incidencia->Remitente}");

            if (self::DEBUG_WAHA) {
                Log::info("WAHA-TEST: ✅ WO={$incidencia->Nro_WorkOrder} pasa los filtros iniciales");
                Log::info("WAHA-TEST: 🧱 Debug flujo antes de estado para WO={$incidencia->Nro_WorkOrder}");
            }

            $nroWO = $incidencia->Nro_WorkOrder;
            $workOrder = $incidencia->nro_work_order_solo_numero;
            $estadoActual = $incidencia->Estado;
            $esAbierta = in_array($estadoActual, ['Assigned', 'In Progress', 'Pending']);
            $rawIncRel = $incidencia->Nro_Incidencia_Relacionada;

            // Fallback: si Remedy no devuelve la INC, buscar en la tabla local
            if (blank($rawIncRel)) {
                $rawIncRel = \App\Models\WoLocal::where('nro_work_order', $nroWO)->value('nro_incidencia');
            }

            $normalizedInc = $this->normalizeIncidentNumber($rawIncRel);
            $incRel = $normalizedInc ? preg_replace('/^INC0*/', '', $normalizedInc) : '-';
            $resumenRaw = $incidencia->Resumen ?? '-';
            $impactoRaw = $incidencia->Impacto ?? '-';
            $causaRaw = $incidencia->Causa ?? '-';
            $resumenLimpio = $this->limpiarTexto($resumenRaw);
            $impactoLimpio = $this->textoPlano($impactoRaw);
            $causaLimpio = $this->textoPlano($causaRaw);
            $resumen = mb_strtoupper($resumenLimpio, 'UTF-8');
            $impacto = $impactoLimpio;
            $causa = mb_strtoupper($causaLimpio, 'UTF-8');
            $prioridad = $incidencia->Prioridad ?? '-';
            $masividad = $incidencia->Nivel_Prioridad ?? null;
            $prioridadActual = $this->normalizarPrioridad($prioridad);
            $provincia = strtoupper($incidencia->Provincia ?? '-');
            $familia = strtoupper($incidencia->Familia ?? '-');

            $criticidad = $this->formatearCriticidad($prioridad, $masividad);

            $ultimoCierreNotif = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                ->where('canal', 'waha')
                ->where('tipo', 'Completed')
                ->orderByDesc('enviado_en')
                ->first();

            $yaTieneInicio = $this->inicioRegistradoWaha($nroWO);

            if ($ultimoCierreNotif && $esAbierta) {
                $ultimoCierre = Carbon::parse($ultimoCierreNotif->enviado_en);
                if ($ultimoCierre->gte($hace24hs)) {
                    $yaReabierto = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                        ->where('canal', 'waha')
                        ->where('tipo', 'Reopen')
                        ->where('enviado_en', '>', $ultimoCierre)
                        ->exists();

                    $ultimaNota = $this->ultimaNotaVisible($nroWO);

                    $notaReopen = $ultimaNota ? $this->textoNotaRemedy($ultimaNota) : null;

                    if (!$yaReabierto) {
                        $inicioFmt = $incidencia->Fecha_Programada_Inicio
                            ? Carbon::parse($incidencia->Fecha_Programada_Inicio)->format('d/m/Y H:i')
                            : '-';

                        $notaReap = WoNotaLocal::where('work_order_id', $nroWO)
                            ->where('notas', 'like', 'Status Marked: Planning by %')
                            ->where('submit_date', '>=', $ultimoCierre)
                            ->orderByDesc('submit_date')
                            ->first();

                        $reaperturaFmt = $notaReap
                            ? Carbon::parse($notaReap->submit_date)->format('d/m/Y H:i')
                            : '-';

                        $grupoAsignadoLine = $this->grupoAsignadoLineInc($rawIncRel, $estadoActual);
                        $estadoMirror = $this->traducirEstadoInc($estadoActual);
                        $mensaje = "♻️ _*REAPERTURA DE EVENTO*_ ♻️\n\n"
                            . "➡️ *{$resumen}*\n\n"
                            . "🆔 *WO:* {$workOrder}\n"
                            . "📌 *ESTADO:* {$estadoMirror}\n"
                            . $this->ticketRelacionadoLine($rawIncRel, $incRel)
                            . $grupoAsignadoLine
                            . "🏷️ *FAMILIA:* {$familia}\n"
                            . "🚦 *CRITICIDAD:* {$criticidad}\n"
                            . "📍 *UBICACIÓN:* {$provincia}\n"
                            . "🕓 *INICIO:* {$inicioFmt}\n"
                            . "🔁 *REABIERTO:* {$reaperturaFmt}\n"
                            . "💥 *IMPACTO:* {$impacto}";

                        $inicioNotifProd = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                            ->where('canal', 'waha')
                            ->whereIn('tipo', ['Assigned', 'In Progress', 'Pending'])
                            ->orderByDesc('enviado_en')
                            ->first();

                        $r = $this->enviarWhatsapp($waha, $grupoId, $mensaje, $inicioNotifProd->message_id ?? null);

                        $waha->randomDelay();
                        IncidenciaNotificacion::create([
                            'incidencia_id' => $nroWO,
                            'tipo' => 'Reopen',
                            'canal' => 'waha',
                            'event_uid' => 'REOPEN-' . now()->format('YmdHis'),
                            'enviado_en' => now(),
                            'exito' => ($r['ok'] ?? true),
                            'error' => ($r['ok'] ?? true) ? null : json_encode($r),
                            'message_id' => is_array($r['id'] ?? null)
                                ? ($r['id']['_serialized'] ?? json_encode($r['id']))
                                : ($r['id'] ?? null),
                            'prioridad' => $prioridadActual,
                            'ultimo_impacto' => $this->normalizarImpactoNotificacion($impacto),
                            'ultima_nota' => $notaReopen,
                        ]);

                        if ($grupoInfraId && $this->esFamiliaInfra($familia)) {
                            $inicioNotifInfra = $this->obtenerInicioNotif($nroWO, 'waha_infra');
                            $rInfra = $this->enviarWhatsapp($waha, $grupoInfraId, $mensaje, $inicioNotifInfra->message_id ?? null);
                            $waha->randomDelay();

                            IncidenciaNotificacion::create([
                                'incidencia_id' => $nroWO,
                                'tipo' => 'Reopen',
                                'canal' => 'waha_infra',
                                'event_uid' => 'INFRA-REOPEN-' . now()->format('YmdHis'),
                                'enviado_en' => now(),
                                'exito' => ($rInfra['ok'] ?? true),
                                'error' => ($rInfra['ok'] ?? true) ? null : json_encode($rInfra),
                                'message_id' => is_array($rInfra['id'] ?? null)
                                    ? ($rInfra['id']['_serialized'] ?? json_encode($rInfra['id']))
                                    : ($rInfra['id'] ?? null),
                                'prioridad' => $prioridadActual,
                                'ultimo_impacto' => $this->normalizarImpactoNotificacion($impacto),
                                'ultima_nota' => $notaReopen,
                            ]);
                        }

                        $inicioNotifCabeceras = $this->obtenerInicioNotif($nroWO, 'waha_cabeceras');
                        $this->enviarACabeceras(
                            $waha,
                            $rawIncRel,
                            $estadoActual,
                            $nroWO,
                            'Reopen',
                            'CABECERAS-REOPEN-' . now()->format('YmdHis'),
                            $mensaje,
                            $inicioNotifCabeceras->message_id ?? null,
                            [
                                'prioridad' => $prioridadActual,
                                'ultimo_impacto' => $this->normalizarImpactoNotificacion($impacto),
                                'ultima_nota' => $notaReopen,
                            ]
                        );
                        if (self::DEBUG_WAHA)
                            Log::info("WAHA-TEST: 🚫 Salta flujo WO={$incidencia->Nro_WorkOrder} en condición X");
                        continue;

                    }
                }
            }

            if (!$yaTieneInicio && $esAbierta) {
                if (empty($familia) || $familia === '-') {
                    if (self::DEBUG_WAHA)
                        Log::info("WAHA-TEST: ⏳ Familia vacía, se posterga inicio WO={$nroWO}");
                    continue;
                }
                $inicioEnviado = $this->enviarInicioConLock($waha, $grupoId, $incidencia, $nroWO, $resumen, $incRel, $familia, $criticidad, $provincia, $impacto, $estadoActual);
                if (self::DEBUG_WAHA && $inicioEnviado)
                    Log::info("WAHA-TEST: 🚀 Enviado inicio WO={$incidencia->Nro_WorkOrder}, primera notificación.");
                continue;
            }

            if ($yaTieneInicio && $esAbierta) {
                $this->enviarAsignacionCabeceraSiCorresponde(
                    $waha,
                    $rawIncRel,
                    $estadoActual,
                    $nroWO,
                    $workOrder,
                    $resumen,
                    $incRel,
                    $familia,
                    $criticidad,
                    $provincia,
                    $incidencia->Fecha_Programada_Inicio ?? null,
                    $prioridadActual,
                    $impacto
                );
            }

            if ($esAbierta && $impacto && $impacto !== '-') {
                $impactoActual = $this->normalizarImpactoNotificacion($impacto);
                if (!$impactoActual) {
                    continue;
                }

                $inicioNotif = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                    ->where('canal', 'waha')
                    ->whereIn('tipo', ['Assigned', 'In Progress', 'Pending'])
                    ->orderBy('enviado_en', 'desc')
                    ->first();

                $ultimoImpactoNotif = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                    ->where('canal', 'waha')
                    ->where('tipo', 'Impacto')
                    ->orderByDesc('enviado_en')
                    ->first();

                $ultimoImpactoConocidoNotif = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                    ->where('canal', 'waha')
                    ->whereIn('tipo', ['Assigned', 'In Progress', 'Pending', 'Reopen', 'Impacto', 'Completed', 'Update'])
                    ->whereNotNull('ultimo_impacto')
                    ->orderByDesc('enviado_en')
                    ->first();

                $impactoInicio = $inicioNotif ? $this->normalizarImpactoNotificacion($inicioNotif->ultimo_impacto ?? '') : null;
                $ultimoImpactoGuardado = $ultimoImpactoNotif ? $this->normalizarImpactoNotificacion($ultimoImpactoNotif->ultimo_impacto ?? '') : null;
                $ultimoImpactoConocido = $ultimoImpactoConocidoNotif ? $this->normalizarImpactoNotificacion($ultimoImpactoConocidoNotif->ultimo_impacto ?? '') : null;

                $debeEnviarImpacto = true;
                if ($impactoActual === $impactoInicio) {
                    if (self::DEBUG_WAHA)
                        Log::info("WAHA-TEST: 🚫 Salta flujo WO={$incidencia->Nro_WorkOrder} en condición X");
                    $debeEnviarImpacto = false;
                }

                if ($impactoActual === $ultimoImpactoGuardado) {
                    if (self::DEBUG_WAHA)
                        Log::info("WAHA-TEST: 🚫 Salta flujo WO={$incidencia->Nro_WorkOrder} en condición X");
                    $debeEnviarImpacto = false;
                }

                if ($impactoActual === $ultimoImpactoConocido) {
                    if (self::DEBUG_WAHA)
                        Log::info("WAHA-TEST: Salta impacto WO={$incidencia->Nro_WorkOrder} por impacto conocido");
                    $debeEnviarImpacto = false;
                }

                if ($debeEnviarImpacto) {
                    $uidImpacto = 'IMPACTO-' . substr(md5($impactoActual), 0, 8);
                    $yaExiste = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                        ->where('canal', 'waha')
                        ->where('event_uid', $uidImpacto)
                        ->exists();

                    if (!$yaExiste) {
                        $textoImpacto = $this->mensajeActualizacionWaha(
                            "💥 _*ACTUALIZACIÓN DE IMPACTO*_ 💥",
                            $resumen,
                            $workOrder,
                            "💥 *NUEVO IMPACTO:* {$impacto}"
                        );

                        $inicioNotifProd = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                            ->where('canal', 'waha')
                            ->whereIn('tipo', ['Assigned', 'In Progress', 'Pending'])
                            ->orderByDesc('enviado_en')
                            ->first();

                        $rProd = $this->enviarWhatsapp(
                            $waha,
                            $grupoId,
                            $textoImpacto,
                            $inicioNotifProd->message_id ?? null
                        );

                        $waha->randomDelay();

                        IncidenciaNotificacion::create([
                            'incidencia_id' => $nroWO,
                            'tipo' => 'Impacto',
                            'canal' => 'waha',
                            'event_uid' => $uidImpacto,
                            'enviado_en' => now(),
                            'exito' => ($rProd['ok'] ?? true),
                            'ultimo_impacto' => $impactoActual,
                            'message_id' => is_array($rProd['id'] ?? null)
                                ? ($rProd['id']['_serialized'] ?? json_encode($rProd['id']))
                                : ($rProd['id'] ?? null),
                        ]);

                        if ($grupoInfraId && $this->esFamiliaInfra($familia)) {
                            $inicioNotifInfra = $this->obtenerInicioNotif($nroWO, 'waha_infra');
                            $rInfra = $this->enviarWhatsapp(
                                $waha,
                                $grupoInfraId,
                                $textoImpacto,
                                $inicioNotifInfra->message_id ?? null
                            );
                            $waha->randomDelay();

                            IncidenciaNotificacion::create([
                                'incidencia_id' => $nroWO,
                                'tipo' => 'Impacto',
                                'canal' => 'waha_infra',
                                'event_uid' => 'INFRA-' . $uidImpacto,
                                'enviado_en' => now(),
                                'exito' => ($rInfra['ok'] ?? true),
                                'ultimo_impacto' => $impactoActual,
                                'message_id' => is_array($rInfra['id'] ?? null)
                                    ? ($rInfra['id']['_serialized'] ?? json_encode($rInfra['id']))
                                    : ($rInfra['id'] ?? null),
                            ]);
                        }

                        $inicioNotifCabeceras = $this->obtenerInicioNotif($nroWO, 'waha_cabeceras');
                        $this->enviarACabeceras(
                            $waha,
                            $rawIncRel,
                            $estadoActual,
                            $nroWO,
                            'Impacto',
                            'CABECERAS-' . $uidImpacto,
                            $textoImpacto,
                            $inicioNotifCabeceras->message_id ?? null,
                            ['ultimo_impacto' => $impactoActual]
                        );

                        $alertService->broadcast(
                            $workOrder,
                            $textoImpacto,
                            function (string $cid, string $msg, string $channel) use ($senderFor) {
                                $sender = $senderFor($channel);
                                $sender->sendMessage($cid, $msg);
                                $sender->randomDelay();
                            }
                        );
                    }
                }
            }

            $prioridadAnterior = $this->ultimaPrioridadNotificada($nroWO);

            if ($esAbierta && $prioridadActual && !$prioridadAnterior) {
                $this->guardarPrioridadBaseSiFalta($nroWO, $prioridadActual);
                $prioridadAnterior = $prioridadActual;
            }

            if ($esAbierta && $prioridadActual && $prioridadAnterior && $prioridadActual !== $prioridadAnterior) {
                $nuevaCriticidad = $this->formatearCriticidad($prioridadActual);
                $textoCambio = $this->mensajeActualizacionWaha(
                    "🚦 _*ACTUALIZACIÓN DE CRITICIDAD*_ 🚦",
                    $resumen,
                    $workOrder,
                    "🚦 *NUEVA CRITICIDAD:* {$nuevaCriticidad}"
                );

                $uidPrio = 'PRIO-' . strtoupper($prioridadActual) . '-' . now()->format('YmdHis');

                $inicioNotifProd = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                    ->where('canal', 'waha')
                    ->whereIn('tipo', ['Assigned', 'In Progress', 'Pending'])
                    ->orderByDesc('enviado_en')
                    ->first();

                $r = $this->enviarWhatsapp(
                    $waha,
                    $grupoId,
                    $textoCambio,
                    $inicioNotifProd->message_id ?? null
                );

                $waha->randomDelay();

                IncidenciaNotificacion::create([
                    'incidencia_id' => $nroWO,
                    'tipo' => 'Prioridad',
                    'canal' => 'waha',
                    'event_uid' => $uidPrio,
                    'enviado_en' => now(),
                    'exito' => ($r['ok'] ?? true),
                    'error' => ($r['ok'] ?? true) ? null : json_encode($r),
                    'message_id' => is_array($r['id'] ?? null)
                        ? ($r['id']['_serialized'] ?? json_encode($r['id']))
                        : ($r['id'] ?? null),
                    'prioridad' => $prioridadActual,
                    'ultima_nota' => "Prioridad actual: {$prioridadActual}",
                ]);

                if ($grupoInfraId && $this->esFamiliaInfra($familia)) {
                    $inicioNotifInfra = $this->obtenerInicioNotif($nroWO, 'waha_infra');
                    $rInfra = $this->enviarWhatsapp(
                        $waha,
                        $grupoInfraId,
                        $textoCambio,
                        $inicioNotifInfra->message_id ?? null
                    );
                    $waha->randomDelay();

                    IncidenciaNotificacion::create([
                        'incidencia_id' => $nroWO,
                        'tipo' => 'Prioridad',
                        'canal' => 'waha_infra',
                        'event_uid' => 'INFRA-' . $uidPrio,
                        'enviado_en' => now(),
                        'exito' => ($rInfra['ok'] ?? true),
                        'error' => ($rInfra['ok'] ?? true) ? null : json_encode($rInfra),
                        'message_id' => is_array($rInfra['id'] ?? null)
                            ? ($rInfra['id']['_serialized'] ?? json_encode($rInfra['id']))
                            : ($rInfra['id'] ?? null),
                        'prioridad' => $prioridadActual,
                        'ultima_nota' => "Prioridad actual: {$prioridadActual}",
                    ]);
                }

                $inicioNotifCabeceras = $this->obtenerInicioNotif($nroWO, 'waha_cabeceras');
                $this->enviarACabeceras(
                    $waha,
                    $rawIncRel,
                    $estadoActual,
                    $nroWO,
                    'Prioridad',
                    'CABECERAS-' . $uidPrio,
                    $textoCambio,
                    $inicioNotifCabeceras->message_id ?? null,
                    [
                        'prioridad' => $prioridadActual,
                        'ultima_nota' => "Prioridad actual: {$prioridadActual}",
                    ]
                );

                $alertService->broadcast(
                    $workOrder,
                    $textoCambio,
                    function (string $cid, string $msg, string $channel) use ($senderFor) {
                        $sender = $senderFor($channel);
                        $sender->sendMessage($cid, $msg);
                        $sender->randomDelay();
                    }
                );

                // 🧪 Enviar también al grupo de test
                if (self::ENVIAR_TEST && $grupoTestId) {
                    $inicioNotifTest = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                        ->where('canal', 'waha')
                        ->whereIn('tipo', ['Assigned-Test', 'In Progress-Test', 'Pending-Test'])
                        ->orderByDesc('enviado_en')
                        ->first();

                    $replyIdTest = $inicioNotifTest->message_id ?? null;
                    $rTest = $this->sendToTestWithDelay($waha, $grupoTestId, $textoCambio, $replyIdTest);
                    $waha->randomDelay();

                    IncidenciaNotificacion::create([
                        'incidencia_id' => $nroWO,
                        'tipo' => 'Prioridad-Test',
                        'canal' => 'waha',
                        'event_uid' => $uidPrio . '-TEST',
                        'enviado_en' => now(),
                        'exito' => ($rTest['ok'] ?? true),
                        'error' => ($rTest['ok'] ?? true) ? null : json_encode($rTest),
                        'message_id' => is_array($rTest['id'] ?? null)
                            ? ($rTest['id']['_serialized'] ?? json_encode($rTest['id']))
                            : ($rTest['id'] ?? null),
                        'prioridad' => $prioridadActual,
                        'ultima_nota' => "Prioridad actual: {$prioridadActual}",
                    ]);
                }
            }

            if ($esAbierta) {
                if (self::DEBUG_WAHA)
                    Log::info("WAHA-TEST: 🧩 Analizando notas para WO={$nroWO}");

                $ultimaNotaRemedy = $this->ultimaNotaVisible($nroWO);

                if (!$ultimaNotaRemedy) {
                    if (self::DEBUG_WAHA) {
                        Log::info("WAHA-TEST: 🚫 No hay notas en Remedy para WO={$nroWO}");
                    }
                    continue;
                }

                $notaActual = $this->textoNotaRemedy($ultimaNotaRemedy, false);
                $notaNormalizada = $this->textoPlano($notaActual);
                $fechaNota = Carbon::parse($ultimaNotaRemedy->Work_Log_Submit_Date)->format('d/m/Y H:i');

                if (stripos($notaActual, 'status marked:') === 0 || stripos($notaActual, 'status changed') === 0) {
                    if (self::DEBUG_WAHA)
                        Log::info("WAHA-TEST: ⚙️ Nota descartada por ser de estado WO={$nroWO}");
                    continue;
                }

                $ultimaNotaNotif = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                    ->where('canal', 'waha')
                    ->where('tipo', 'Nota-Test')
                    ->orderByDesc('enviado_en')
                    ->first();

                $inicioTest = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                    ->where('canal', 'waha')
                    ->where(function ($q) {
                        $q->whereIn('tipo', ['Assigned-Test', 'In Progress-Test', 'Pending-Test'])
                            ->orWhere('event_uid', 'like', 'STARTTEST-%');
                    })
                    ->orderByDesc('enviado_en')
                    ->first();

                $notaInicial = $inicioTest ? $this->limpiarTexto($inicioTest->ultima_nota ?? '') : null;
                $ultimaNotaGuardada = $ultimaNotaNotif ? $this->limpiarTexto($ultimaNotaNotif->ultima_nota ?? '') : null;

                $uidNota = 'NOTA-' . Carbon::parse($ultimaNotaRemedy->Work_Log_Submit_Date)->format('YmdHis')
                    . '-' . substr(md5($notaNormalizada), 0, 6);

                $yaExiste = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                    ->where('canal', 'waha')
                    ->where('event_uid', $uidNota)
                    ->exists();

                if (
                    $yaExiste || $notaNormalizada === '' ||
                    $notaNormalizada === $this->textoPlano($ultimaNotaGuardada) ||
                    $notaNormalizada === $this->textoPlano($notaInicial)
                ) {
                    continue;
                }

                if (self::DEBUG_WAHA)
                    Log::info("WAHA-TEST: ✅ Nueva nota detectada para WO={$nroWO}");

                $textoNota = $this->mensajeActualizacionWaha(
                    "💭 _*NUEVO SEGUIMIENTO*_ 💭",
                    $resumen,
                    $workOrder,
                    "💭 *{$fechaNota}:* " . $notaActual
                );

                // 🧪 Solo se envía al grupo de test si ENVIAR_TEST=true.
                $rTest = ['ok' => true];
                if (self::ENVIAR_TEST && $grupoTestId) {
                    if ($inicioTest && $inicioTest->message_id) {
                        $replyId = $inicioTest->message_id ?? null;
                        $rTest = $this->sendToTestWithDelay($waha, $grupoTestId, $textoNota, $replyId);
                    } else {
                        $rTest = $this->sendToTestWithDelay($waha, $grupoTestId, $textoNota);
                    }
                    $waha->randomDelay();
                }

                IncidenciaNotificacion::updateOrCreate(
                    [
                        'incidencia_id' => $nroWO,
                        'tipo' => 'Nota-Test',
                        'canal' => 'waha',
                    ],
                    [
                        'event_uid' => $uidNota,
                        'enviado_en' => now(),
                        'exito' => ($rTest['ok'] ?? true),
                        'error' => ($rTest['ok'] ?? true) ? null : json_encode($rTest),
                        'ultima_nota' => $notaNormalizada,
                        'message_id' => is_array($rTest['id'] ?? null)
                            ? ($rTest['id']['_serialized'] ?? json_encode($rTest['id']))
                            : ($rTest['id'] ?? null),
                    ]
                );

                if (self::ENVIAR_TEST && $inicioTest) {
                    $inicioTest->update(['ultima_nota' => $notaActual]);
                }

                $alertService->broadcast(
                    $workOrder,
                    $textoNota,
                    function (string $cid, string $msg, string $channel) use ($senderFor) {
                        $sender = $senderFor($channel);
                        $sender->sendMessage($cid, $msg);
                        $sender->randomDelay();
                    }
                );

                if (self::DEBUG_WAHA)
                    Log::info("WAHA-TEST: 🗃️ Nota registrada y enviada a broadcast WO={$nroWO}");
            }

            if ($estadoActual === 'Completed') {

                // ==== AVISO: WO cerrada pero roaming sigue EN CURSO ====
                try {
                    $roamingActivo = \App\Models\Roaming::where(function ($q) use ($incidencia) {
                        $q->where('workorder', $incidencia->Nro_WorkOrder)
                            ->orWhere('workorder', $incidencia->nro_work_order_solo_numero);
                    })
                        ->where('estado', 'EN CURSO')
                        ->first();

                    if ($roamingActivo) {

                        // Último aviso previo
                        $ultimoAviso = IncidenciaNotificacion::where('incidencia_id', $incidencia->Nro_WorkOrder)
                            ->where('canal', 'waha')
                            ->where('tipo', 'RoamingPendiente')
                            ->orderByDesc('enviado_en')
                            ->first();

                        // Último reopen enviado
                        $ultimoReopen = IncidenciaNotificacion::where('incidencia_id', $incidencia->Nro_WorkOrder)
                            ->where('canal', 'waha')
                            ->where('tipo', 'Reopen')
                            ->orderByDesc('enviado_en')
                            ->first();

                        $puedeAvisar = false;

                        if (!$ultimoAviso) {
                            // Nunca avisado → enviar
                            $puedeAvisar = true;

                        } else {

                            // Caso: hay reopen posterior al último aviso
                            $huboReopenDespues = $ultimoReopen && $ultimoReopen->enviado_en->gt($ultimoAviso->enviado_en);

                            if ($huboReopenDespues) {
                                // Aplicar ventana de 60 min solo cuando hubo reopen
                                $mins = $ultimoAviso->enviado_en->diffInMinutes(now());
                                if ($mins >= 60) {
                                    $puedeAvisar = true;
                                }
                            }
                        }

                        if ($puedeAvisar) {

                            $msgRoaming = "📡 Se finalizó la *WO {$incidencia->nro_work_order_solo_numero}*. Favor de gestionar la baja del roaming asociado al ticket *{$roamingActivo->ticket}*.";

                            // Enviar
                            $chatId = config('services.waha.supervisores_group');
                            $r = $waha->sendMessage($chatId, $msgRoaming);
                            $waha->randomDelay();

                            // Registrar aviso
                            IncidenciaNotificacion::create([
                                'incidencia_id' => $incidencia->Nro_WorkOrder,
                                'tipo' => 'RoamingPendiente',
                                'canal' => 'waha',
                                'event_uid' => 'ROAMING-' . now()->format('YmdHis'),
                                'enviado_en' => now(),
                                'exito' => ($r['ok'] ?? true),
                                'error' => ($r['ok'] ?? true) ? null : json_encode($r),
                            ]);
                        }
                    }

                } catch (\Throwable $e) {
                    Log::error("Error verificando roaming activo para WO {$incidencia->Nro_WorkOrder}: " . $e->getMessage());
                }

                if (!$yaTieneInicio) {
                    if (empty($familia) || $familia === '-') {
                        if (self::DEBUG_WAHA)
                            Log::info("WAHA-TEST: ⏳ Familia vacía en cierre sin inicio, se posterga WO={$nroWO}");
                        continue;
                    }
                    $inicioEnviado = $this->enviarInicioConLock($waha, $grupoId, $incidencia, $nroWO, $resumen, $incRel, $familia, $criticidad, $provincia, $impacto, 'In Progress');

                    if ($inicioEnviado) {
                        $waha->randomDelay();
                    }

                    if ($inicioEnviado || $this->inicioRegistradoWaha($nroWO)) {
                        $this->enviarCierre($waha, $grupoId, $incidencia, $nroWO, $resumen, $incRel, $familia, $criticidad, $provincia, $causa, $impacto, $senderFor);
                    }
                    if (self::DEBUG_WAHA)
                        Log::info("WAHA-TEST: ⚡ Evento cerrado sin inicio previo, enviados inicio y cierre juntos WO={$nroWO}");
                    continue;
                }

                $ultimoCierre = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                    ->where('canal', 'waha')
                    ->where('tipo', 'Completed')
                    ->orderByDesc('enviado_en')
                    ->first();

                $ultimoReopen = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                    ->where('canal', 'waha')
                    ->where('tipo', 'Reopen')
                    ->orderByDesc('enviado_en')
                    ->first();

                $debeEnviarCierre = false;

                if (!$ultimoCierre) {
                    $debeEnviarCierre = true;
                } elseif ($ultimoReopen && $ultimoReopen->enviado_en->gt($ultimoCierre->enviado_en)) {
                    $debeEnviarCierre = true;
                }

                if ($debeEnviarCierre) {
                    $this->enviarCierre($waha, $grupoId, $incidencia, $nroWO, $resumen, $incRel, $familia, $criticidad, $provincia, $causa, $impacto, $senderFor);
                    continue;
                }
            }

            $fin = $incidencia->Fecha_Programada_Fin ? Carbon::parse($incidencia->Fecha_Programada_Fin) : null;
            if (!$fin)
                continue;

            $finKey = 'CLOSE-' . $fin->format('YmdHis');
            $existe = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                ->where('canal', 'waha')
                ->where('event_uid', $finKey)
                ->exists();
            if ($existe)
                continue;

            $ultimoCompleted = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                ->where('canal', 'waha')
                ->where('tipo', 'Completed')
                ->orderByDesc('enviado_en')
                ->first();

            $ultimoCompletedTest = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                ->where('canal', 'waha')
                ->where('tipo', 'Completed-Test')
                ->orderByDesc('enviado_en')
                ->first();

            if (!$ultimoCompleted && !$ultimoCompletedTest)
                continue;

            $ultimoFinGuardado = null;
            if ($ultimoCompleted && preg_match('/CLOSE-(\d{14})/', $ultimoCompleted->event_uid, $m)) {
                $ultimoFinGuardado = Carbon::createFromFormat('YmdHis', $m[1]);
            } elseif ($ultimoCompletedTest && preg_match('/CLOSETEST-(\d{14})/', $ultimoCompletedTest->event_uid, $m)) {
                $ultimoFinGuardado = Carbon::createFromFormat('YmdHis', $m[1]);
            }

            if (
                $ultimoCompleted &&
                $ultimoCompleted->enviado_en->diffInHours(now()) > 24
            ) {
                continue;
            }

            $finCambio = !$ultimoFinGuardado || $fin->ne($ultimoFinGuardado);
            if (!$finCambio)
                continue;

            $updateKey = 'UPDATE-' . $fin->format('YmdHis');

            $yaAvisado = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                ->where('canal', 'waha')
                ->where(function ($q) use ($updateKey) {
                    $q->where('event_uid', $updateKey)
                        ->orWhere('event_uid', $updateKey . '-TEST');
                })
                ->exists();

            if ($yaAvisado)
                continue;

            $inicio = $incidencia->Fecha_Programada_Inicio ? Carbon::parse($incidencia->Fecha_Programada_Inicio) : null;
            $inicioFmt = $inicio ? $inicio->format('d/m/Y H:i') : '-';
            $finFmt = $fin->format('d/m/Y H:i');
            $duracion = '-';
            if ($inicio && $fin) {
                $totalMin = $inicio->diffInMinutes($fin, true);
                $duracion = floor($totalMin / 60) . ' h ' . ($totalMin % 60) . ' m';
            }

            $textoUpd = $this->mensajeActualizacionWaha(
                "🔄 _*ACTUALIZACIÓN DE CIERRE*_ 🔄",
                $resumen,
                $workOrder,
                "📅 *NUEVO FIN:* {$finFmt}\n"
                . "⏳ *DURACIÓN:* {$duracion}"
            );

            if ($ultimoCompleted) {
                $rProd = $this->enviarWhatsapp(
                    $waha,
                    $grupoId,
                    $textoUpd,
                    $ultimoCompleted->message_id ?? null
                );

                $ultimaNota = $this->ultimaNotaVisible($nroWO);
                $notaInicial = $ultimaNota ? $this->textoNotaRemedy($ultimaNota, false) : null;

                IncidenciaNotificacion::create([
                    'incidencia_id' => $nroWO,
                    'tipo' => 'Update',
                    'canal' => 'waha',
                    'event_uid' => $updateKey,
                    'enviado_en' => now(),
                    'exito' => ($rProd['ok'] ?? true),
                    'error' => ($rProd['ok'] ?? true) ? null : json_encode($rProd),
                    'message_id' => is_array($rProd['id'] ?? null)
                        ? ($rProd['id']['_serialized'] ?? json_encode($rProd['id']))
                        : ($rProd['id'] ?? null),
                    'ultimo_impacto' => $this->normalizarImpactoNotificacion($impacto),
                    'ultima_nota' => $notaInicial,

                ]);
            }

            if ($grupoInfraId && $this->esFamiliaInfra($familia)) {
                $ultimoCompletedInfra = $this->obtenerUltimoCompleted($nroWO, 'waha_infra');
                if ($ultimoCompletedInfra) {
                    $rInfra = $this->enviarWhatsapp(
                        $waha,
                        $grupoInfraId,
                        $textoUpd,
                        $ultimoCompletedInfra->message_id ?? null
                    );
                    $waha->randomDelay();

                    $ultimaNotaInfra = $this->ultimaNotaVisible($nroWO);
                    $notaInicialInfra = $ultimaNotaInfra ? $this->textoNotaRemedy($ultimaNotaInfra, false) : null;

                    IncidenciaNotificacion::create([
                        'incidencia_id' => $nroWO,
                        'tipo' => 'Update',
                        'canal' => 'waha_infra',
                        'event_uid' => 'INFRA-' . $updateKey,
                        'enviado_en' => now(),
                        'exito' => ($rInfra['ok'] ?? true),
                        'error' => ($rInfra['ok'] ?? true) ? null : json_encode($rInfra),
                        'message_id' => is_array($rInfra['id'] ?? null)
                            ? ($rInfra['id']['_serialized'] ?? json_encode($rInfra['id']))
                            : ($rInfra['id'] ?? null),
                        'ultimo_impacto' => $this->normalizarImpactoNotificacion($impacto),
                        'ultima_nota' => $notaInicialInfra,
                    ]);
                }
            }

            $ultimoCompletedCabeceras = $this->obtenerUltimoCompleted($nroWO, 'waha_cabeceras');
            if ($ultimoCompletedCabeceras) {
                $ultimaNotaCabeceras = $this->ultimaNotaVisible($nroWO);
                $this->enviarACabeceras(
                    $waha,
                    $rawIncRel,
                    $estadoActual,
                    $nroWO,
                    'Update',
                    'CABECERAS-' . $updateKey,
                    $textoUpd,
                    $ultimoCompletedCabeceras->message_id ?? null,
                    [
                        'ultimo_impacto' => $this->normalizarImpactoNotificacion($impacto),
                        'ultima_nota' => $ultimaNotaCabeceras ? $this->textoNotaRemedy($ultimaNotaCabeceras, false) : null,
                    ],
                    true
                );
            }

            if (self::ENVIAR_TEST && $grupoTestId && $ultimoCompletedTest) {
                $replyId = $ultimoCompletedTest->message_id ?? null;
                $rTest = $this->sendToTestWithDelay($waha, $grupoTestId, $textoUpd, $replyId);
                $waha->randomDelay();

                IncidenciaNotificacion::create([
                    'incidencia_id' => $nroWO,
                    'tipo' => 'Update-Test',
                    'canal' => 'waha',
                    'event_uid' => $updateKey . '-TEST',
                    'enviado_en' => now(),
                    'exito' => ($rTest['ok'] ?? true),
                    'error' => ($rTest['ok'] ?? true) ? null : json_encode($rTest),
                    'message_id' => is_array($rTest['id'] ?? null)
                        ? ($rTest['id']['_serialized'] ?? json_encode($rTest['id']))
                        : ($rTest['id'] ?? null),
                    'ultimo_impacto' => $this->normalizarImpactoNotificacion($impacto),
                    'ultima_nota' => $notaInicial,
                ]);
            }
        }

        $this->info('Revisión y notificaciones (WAHA) completada.');
    }

    private function enviarInicio($waha, $grupoId, $incidencia, $nroWO, $resumen, $incRel, $familia, $criticidad, $provincia, $impacto, $estadoActual)
    {
        $grupoTestId = config('services.waha.test_group');

        $workOrder = $incidencia->nro_work_order_solo_numero;
        $inicio = $incidencia->Fecha_Programada_Inicio ? Carbon::parse($incidencia->Fecha_Programada_Inicio)->format('d/m/Y H:i') : '-';
        $rawInc = $incidencia->Nro_Incidencia_Relacionada;
        if (blank($rawInc)) {
            $rawInc = \App\Models\WoLocal::where('nro_work_order', $nroWO)->value('nro_incidencia');
        }
        $rawInc = $this->normalizeIncidentNumber($rawInc);
        $incRel = $rawInc ? preg_replace('/^INC0*/', '', $rawInc) : '-';
        $grupoAsignadoLine = $this->grupoAsignadoLineInc($rawInc, $estadoActual);
        $estadoMirror = $this->traducirEstadoInc($estadoActual);
        $prioridadActual = $this->normalizarPrioridad($incidencia->Prioridad ?? null);

        $msg = "🚨 _*NUEVO EVENTO*_ 🚨\n\n"
            . "➡️ *{$resumen}*\n\n"
            . "🆔 *WO:* {$workOrder}\n"
            . "📌 *ESTADO:* {$estadoMirror}\n"
            . $this->ticketRelacionadoLine($rawInc, $incRel)
            . $grupoAsignadoLine
            . "🏷️ *FAMILIA:* {$familia}\n"
            . "🚦 *CRITICIDAD:* {$criticidad}\n"
            . "📍 *UBICACIÓN:* {$provincia}\n"
            . "🕓 *INICIO:* {$inicio}\n"
            . "💥 *IMPACTO:* {$impacto}";

        $ultimaNota = $this->ultimaNotaVisible($nroWO);
        $notaInicial = $ultimaNota ? $this->textoNotaRemedy($ultimaNota) : null;
        $impactoInicial = $this->normalizarImpactoNotificacion($impacto);

        $r = $this->enviarWhatsapp($waha, $grupoId, $msg);
        $waha->randomDelay();

        IncidenciaNotificacion::create([
            'incidencia_id' => $nroWO,
            'tipo' => $estadoActual,
            'canal' => 'waha',
            'event_uid' => 'START-' . now()->format('YmdHis'),
            'enviado_en' => now(),
            'exito' => ($r['ok'] ?? true),
            'error' => ($r['ok'] ?? true) ? null : json_encode($r),
            'message_id' => is_array($r['id'] ?? null)
                ? ($r['id']['_serialized'] ?? json_encode($r['id']))
                : ($r['id'] ?? null),
            'prioridad' => $prioridadActual,
            'ultimo_impacto' => $impactoInicial,
            'ultima_nota' => $notaInicial,
        ]);

        $grupoInfraId = config('services.waha.infra_group', '');
        if ($grupoInfraId && $this->esFamiliaInfra($familia)) {
            $rInfra = $waha->sendMessage($grupoInfraId, $msg);
            $waha->randomDelay();

            IncidenciaNotificacion::create([
                'incidencia_id' => $nroWO,
                'tipo' => $estadoActual,
                'canal' => 'waha_infra',
                'event_uid' => 'INFRA-START-' . now()->format('YmdHis'),
                'enviado_en' => now(),
                'exito' => ($rInfra['ok'] ?? true),
                'error' => ($rInfra['ok'] ?? true) ? null : json_encode($rInfra),
                'message_id' => is_array($rInfra['id'] ?? null)
                    ? ($rInfra['id']['_serialized'] ?? json_encode($rInfra['id']))
                    : ($rInfra['id'] ?? null),
                'prioridad' => $prioridadActual,
                'ultimo_impacto' => $impactoInicial,
                'ultima_nota' => $notaInicial,
            ]);
        }

        $this->enviarACabeceras(
            $waha,
            $rawInc,
            $estadoActual,
            $nroWO,
            $estadoActual,
            'CABECERAS-START-' . now()->format('YmdHis'),
            $msg,
            null,
            [
                'prioridad' => $prioridadActual,
                'ultimo_impacto' => $impactoInicial,
                'ultima_nota' => $notaInicial,
            ]
        );

        // 🧪 Enviar también al grupo de prueba
        if (self::ENVIAR_TEST && $grupoTestId) {
            $rTest = $this->sendToTestWithDelay($waha, $grupoTestId, $msg, null);
            $waha->randomDelay();

            IncidenciaNotificacion::create([
                'incidencia_id' => $nroWO,
                'tipo' => $estadoActual . '-Test',
                'canal' => 'waha',
                'event_uid' => 'STARTTEST-' . now()->format('YmdHis'),
                'enviado_en' => now(),
                'exito' => ($rTest['ok'] ?? true),
                'error' => ($rTest['ok'] ?? true) ? null : json_encode($rTest),
                'message_id' => is_array($rTest['id'] ?? null)
                    ? ($rTest['id']['_serialized'] ?? json_encode($rTest['id']))
                    : ($rTest['id'] ?? null),
                'prioridad' => $prioridadActual,
                'ultimo_impacto' => $impactoInicial,
                'ultima_nota' => $notaInicial,
            ]);
        }
    }

    private function enviarCierre($waha, $grupoId, $incidencia, $nroWO, $resumen, $incRel, $familia, $criticidad, $provincia, $causa, $impacto, ?callable $senderFor = null)
    {
        $grupoTestId = config('services.waha.test_group');
        $alertService = new AlertService();

        $workOrder = $incidencia->nro_work_order_solo_numero;
        $prioridadActual = $this->normalizarPrioridad($incidencia->Prioridad ?? null);
        if ($prioridadActual) {
            $criticidad = $this->formatearCriticidad($prioridadActual);
        }

        $inicio = $incidencia->Fecha_Programada_Inicio ? Carbon::parse($incidencia->Fecha_Programada_Inicio) : null;
        $fin = $incidencia->Fecha_Programada_Fin ? Carbon::parse($incidencia->Fecha_Programada_Fin) : null;

        $inicioFmt = $inicio ? $inicio->format('d/m/Y H:i') : '-';
        $finFmt = $fin ? $fin->format('d/m/Y H:i') : '-';
        $duracion = '-';
        if ($inicio && $fin) {
            $totalMin = $inicio->diffInMinutes($fin, true);
            $duracion = floor($totalMin / 60) . ' h ' . ($totalMin % 60) . ' m';
        }

        $rawInc = $incidencia->Nro_Incidencia_Relacionada;
        if (blank($rawInc)) {
            $rawInc = \App\Models\WoLocal::where('nro_work_order', $nroWO)->value('nro_incidencia');
        }
        $rawInc = $this->normalizeIncidentNumber($rawInc);
        $incRel = $rawInc ? preg_replace('/^INC0*/', '', $rawInc) : '-';
        $ticketRelacionadoLine = $this->ticketRelacionadoLine($rawInc, $incRel);

        $mensaje = "✅ _*EVENTO FINALIZADO*_ ✅\n\n"
            . "➡️ *{$resumen}*\n\n"
            . "🆔 *WO:* {$workOrder}\n"
            . $ticketRelacionadoLine
            . "🏷️ *FAMILIA:* {$familia}\n"
            . "🚦 *CRITICIDAD:* {$criticidad}\n"
            . "📍 *UBICACIÓN:* {$provincia}\n"
            . "🕓 *INICIO:* {$inicioFmt}\n"
            . "🏁 *FIN:* {$finFmt}\n"
            . "⏳ *DURACIÓN:* {$duracion}\n"
            . "🔍 *CAUSA:* {$causa}\n"
            . "💥 *IMPACTO:* {$impacto}";

        $ultimaNota = $this->ultimaNotaVisible($nroWO);
        $notaFinal = $ultimaNota ? $this->textoNotaRemedy($ultimaNota, false) : null;
        $impactoFinal = $this->normalizarImpactoNotificacion($impacto);

        $inicioNotifProd = IncidenciaNotificacion::where('incidencia_id', $nroWO)
            ->where('canal', 'waha')
            ->whereIn('tipo', ['Assigned', 'In Progress', 'Pending'])
            ->orderByDesc('enviado_en')
            ->first();

        $r = $this->enviarWhatsapp(
            $waha,
            $grupoId,
            $mensaje,
            $inicioNotifProd->message_id ?? null
        );

        $waha->randomDelay();

        IncidenciaNotificacion::create([
            'incidencia_id' => $nroWO,
            'tipo' => 'Completed',
            'canal' => 'waha',
            'event_uid' => 'CLOSE-' . ($fin ? $fin->format('YmdHis') : now()->format('YmdHis')) . '-' . substr(md5(now()), 0, 4),
            'enviado_en' => now(),
            'exito' => ($r['ok'] ?? true),
            'error' => ($r['ok'] ?? true) ? null : json_encode($r),
            'message_id' => is_array($r['id'] ?? null)
                ? ($r['id']['_serialized'] ?? json_encode($r['id']))
                : ($r['id'] ?? null),
            'prioridad' => $prioridadActual,
            'ultimo_impacto' => $impactoFinal,
            'ultima_nota' => $notaFinal,
        ]);

        $grupoInfraId = config('services.waha.infra_group', '');
        if ($grupoInfraId && $this->esFamiliaInfra($familia)) {
            $inicioNotifInfra = $this->obtenerInicioNotif($nroWO, 'waha_infra');
            $rInfra = $this->enviarWhatsapp(
                $waha,
                $grupoInfraId,
                $mensaje,
                $inicioNotifInfra->message_id ?? null
            );
            $waha->randomDelay();

            IncidenciaNotificacion::create([
                'incidencia_id' => $nroWO,
                'tipo' => 'Completed',
                'canal' => 'waha_infra',
                'event_uid' => 'INFRA-CLOSE-' . ($fin ? $fin->format('YmdHis') : now()->format('YmdHis')) . '-' . substr(md5(now()), 0, 4),
                'enviado_en' => now(),
                'exito' => ($rInfra['ok'] ?? true),
                'error' => ($rInfra['ok'] ?? true) ? null : json_encode($rInfra),
                'message_id' => is_array($rInfra['id'] ?? null)
                    ? ($rInfra['id']['_serialized'] ?? json_encode($rInfra['id']))
                    : ($rInfra['id'] ?? null),
                'prioridad' => $prioridadActual,
                'ultimo_impacto' => $impactoFinal,
                'ultima_nota' => $notaFinal,
            ]);
        }

        $inicioNotifCabeceras = $this->obtenerInicioNotif($nroWO, 'waha_cabeceras');
        $this->enviarACabeceras(
            $waha,
            $rawInc,
            $incidencia->Estado ?? null,
            $nroWO,
            'Completed',
            'CABECERAS-CLOSE-' . ($fin ? $fin->format('YmdHis') : now()->format('YmdHis')) . '-' . substr(md5(now()), 0, 4),
            $mensaje,
            $inicioNotifCabeceras->message_id ?? null,
            [
                'prioridad' => $prioridadActual,
                'ultimo_impacto' => $impactoFinal,
                'ultima_nota' => $notaFinal,
            ],
            true
        );

        // 🧪 Enviar también al grupo de prueba
        if (self::ENVIAR_TEST && $grupoTestId) {
            $inicioNotifTest = IncidenciaNotificacion::where('incidencia_id', $nroWO)
                ->where('canal', 'waha')
                ->whereIn('tipo', ['Assigned-Test', 'In Progress-Test', 'Pending-Test'])
                ->orderByDesc('enviado_en')
                ->first();

            $replyId = $inicioNotifTest->message_id ?? null;
            $rTest = $this->sendToTestWithDelay($waha, $grupoTestId, $mensaje, $replyId);

            $waha->randomDelay();

            IncidenciaNotificacion::create([
                'incidencia_id' => $nroWO,
                'tipo' => 'Completed-Test',
                'canal' => 'waha',
                'event_uid' => 'CLOSETEST-' . ($fin ? $fin->format('YmdHis') : now()->format('YmdHis')),
                'enviado_en' => now(),
                'exito' => ($rTest['ok'] ?? true),
                'error' => ($rTest['ok'] ?? true) ? null : json_encode($rTest),
                'message_id' => is_array($rTest['id'] ?? null)
                    ? ($rTest['id']['_serialized'] ?? json_encode($rTest['id']))
                    : ($rTest['id'] ?? null),
                'prioridad' => $prioridadActual,
                'ultimo_impacto' => $impactoFinal,
                'ultima_nota' => $notaFinal,
            ]);
        }

        $alertService->broadcast(
            $workOrder,
            "✅ _*EVENTO FINALIZADO*_ ✅\n\n"
            . "➡️ *{$resumen}*\n\n"
            . "🆔 *WO:* {$workOrder}\n"
            . $ticketRelacionadoLine
            . "🏷️ *FAMILIA:* {$familia}\n"
            . "🚦 *CRITICIDAD:* {$criticidad}\n"
            . "📍 *UBICACIÓN:* {$provincia}\n"
            . "🕓 *INICIO:* {$inicioFmt}\n"
            . "🏁 *FIN:* {$finFmt}\n"
            . "⏳ *DURACIÓN:* {$duracion}\n"
            . "🔍 *CAUSA:* {$causa}\n"
            . "💥 *IMPACTO:* {$impacto}",

            function (string $cid, string $msg, string $channel) use ($senderFor, $waha) {
                $sender = $senderFor ? $senderFor($channel) : $waha;
                $sender->sendMessage($cid, $msg);
                $sender->randomDelay();

                $mensajeGracias = "🛰️ *Monitoreo completado*\n"
                    . "_Gracias por confiar en mis alertas_⚡";
                $sender->sendMessage($cid, $mensajeGracias);
                $sender->randomDelay();
            }
        );
        $alertService->unsubscribeIfClosed($workOrder, true);
    }

    private function limpiarTexto(?string $texto): string
    {
        if (!$texto)
            return '-';
        $texto = strip_tags($texto);
        $texto = html_entity_decode($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $texto);
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        $texto = preg_replace("/[ \t]+/", ' ', trim($texto));
        return $texto;
    }

    private function textoNotaRemedy(object $nota, bool $compactarEspacios = true): string
    {
        return WorkOrderNoteFormatter::formatForBot($nota, $compactarEspacios);
    }

    private function ultimaNotaVisible(string $nroWO): ?WoNotaLocal
    {
        return WoNotaLocal::where('work_order_id', $nroWO)
            ->orderByDesc('submit_date')
            ->get()
            ->first(fn ($nota) => WorkOrderNoteFormatter::isVisible($nota));
    }

    private function sendToTestWithDelay(WahaSenderInterface $waha, string $grupoTestId, string $msg, ?string $replyId = null): array
    {
        $min = (int) config('services.waha.test_delay_min', 45);
        $max = (int) config('services.waha.test_delay_max', 90);
        usleep(random_int($min * 1_000_000, $max * 1_000_000));
        return $replyId
            ? $waha->replyMessage($grupoTestId, $msg, $replyId)
            : $waha->sendMessage($grupoTestId, $msg);
    }
    private function textoPlano(?string $texto): string
    {
        if (!$texto)
            return '-';
        $texto = strip_tags($texto);
        $texto = html_entity_decode($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $texto);
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        return trim($texto);
    }

    private function normalizarImpactoNotificacion(?string $texto): ?string
    {
        if (!$texto) {
            return null;
        }

        $texto = strip_tags($texto);
        $texto = html_entity_decode($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $texto);
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);

        $normalizado = trim(preg_replace('/\s+/u', ' ', $texto));

        return $normalizado !== '' && $normalizado !== '-' ? $normalizado : null;
    }

    protected function normalizeIncidentNumber(?string $value): ?string
    {
        $value = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\s]+/u', '', (string) $value) ?? '';
        $value = strtoupper($value);

        if ($value === '' || $value === '-' || preg_match('/^(INC|UDO)?0+$/', $value)) {
            return null;
        }

        if (str_starts_with($value, 'UDO')) {
            return $value;
        }

        if (preg_match('/^\d{6}$/', $value)) {
            return 'UDO'.(ltrim($value, '0') ?: '0');
        }

        $digits = str_starts_with($value, 'INC') ? substr($value, 3) : $value;

        if (!preg_match('/^\d+$/', $digits)) {
            return null;
        }

        $len = strlen($digits);
        if ($len !== 9 && $len !== 12) {
            return null;
        }

        return 'INC' . str_pad($digits, 12, '0', STR_PAD_LEFT);
    }
}
