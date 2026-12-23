<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Exception;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class ServiceMIR
{
    private const NOC_FAILURE_THRESHOLD_MINUTES = 3;

    private const NOC_FAILURE_STATE_TTL_MINUTES = 120;

    private ?array $databaseReadStatus = null;

    private bool $mirNocReadDegraded = false;

    private const DEFAULT_IMPACTO = [
        'impacto_2g' => 0,
        'impacto_3g' => 0,
        'impacto_4g' => 0,
        'impacto_5g' => 0,
        'impacto_tp' => 0,
        'impacto_fusion' => 0,
    ];

    public function databaseReadStatus(): ?array
    {
        return $this->databaseReadStatus;
    }

    private function trackDatabaseReadStatus(array $status): void
    {
        $normalized = [
            'degraded' => (bool) ($status['degraded'] ?? false),
            'cached' => (bool) ($status['cached'] ?? false),
            'updated_at' => $status['updated_at'] ?? null,
            'message' => $status['message'] ?? null,
            'reason' => $status['reason'] ?? null,
        ];

        if ($this->databaseReadStatus === null || $normalized['degraded']) {
            $this->databaseReadStatus = $normalized;
        }
    }

    private function withDatabaseReadStatus(array $result): array
    {
        if ($this->databaseReadStatus === null) {
            return $result;
        }

        $result['meta']['database_status'] = $this->databaseReadStatus;
        if ((bool) ($this->databaseReadStatus['degraded'] ?? false)) {
            $result['meta']['degraded'] = true;
            $result['meta']['database_message'] = $this->databaseReadStatus['message'] ?? null;
        }

        return $result;
    }

    /**
     * Consulta las alarmas asociadas a una incidencia desde la BBDD MIR SQL Server.
     */
    public function getAlarmas(int $idIncidencia): array
    {
        $this->validateIdIncidencia($idIncidencia);

        try {
            $records = retry(3, function () use ($idIncidencia) {
                $host = config('database.connections.mir.host');
                $port = config('database.connections.mir.port', '1433');
                $db = config('database.connections.mir.database');
                $user = config('database.connections.mir.username');
                $pass = config('database.connections.mir.password');

                putenv('TDSVER=7.3');
                $dsn = "dblib:host={$host}:{$port};dbname={$db};charset=UTF-8";
                $pdo = new \PDO($dsn, $user, $pass);
                $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
                $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ UNCOMMITTED;');

                $sql = 'SELECT
                            id_incidencia, num_tk, lugar_evento, area_operativa, tablero, location_code,
                            NODO, DISPOSITIVO, NENAME, cabecera, SUMMARY, grupo_etiqueta, FIRSTOCCURRENCE,
                            LASTOCCURRENCE, FECHA_FINAL, SERIAL, AREA1, AREA3, NETWORKNAME, servicio_red,
                            net, id_red_rbs
                        FROM gdi.incidencias_alarmas_mir
                        WHERE id_incidencia = ?
                        ORDER BY FIRSTOCCURRENCE DESC';

                $stmt = $pdo->prepare($sql);
                $stmt->execute([$idIncidencia]);

                return $stmt->fetchAll(\PDO::FETCH_OBJ);
            }, 200);

            return $this->formatAlarmDetails($idIncidencia, $records);
        } catch (Throwable $e) {
            $error = ExternalDatabaseWebReadGuard::summarizeException($e);
            Log::error("Error en ServiceMIR consultando incidencia {$idIncidencia}.", [
                'id_incidencia' => $idIncidencia,
                'exception' => $e::class,
                'error' => $error,
            ]);

            throw new Exception('Error al conectar a la BBDD MIR: ' . $error, previous: $e);
        }
    }
    public function getAlarmasForWeb(int $idIncidencia): array
    {
        $this->validateIdIncidencia($idIncidencia);
        $guard = app(ExternalDatabaseWebReadGuard::class);
        $result = $guard->remember(
            'mir',
            'mir-alarm-detail:' . $idIncidencia,
            function () use ($idIncidencia): array {
                $statement = $this->connectMirPdo()->prepare(
                    'SELECT
                        id_incidencia, num_tk, lugar_evento, area_operativa, tablero, location_code,
                        NODO, DISPOSITIVO, NENAME, cabecera, SUMMARY, grupo_etiqueta, FIRSTOCCURRENCE,
                        LASTOCCURRENCE, FECHA_FINAL, SERIAL, AREA1, AREA3, NETWORKNAME, servicio_red,
                        net, id_red_rbs
                    FROM gdi.incidencias_alarmas_mir
                    WHERE id_incidencia = ?
                    ORDER BY FIRSTOCCURRENCE DESC'
                );
                $statement->execute([$idIncidencia]);

                return $statement->fetchAll(\PDO::FETCH_OBJ);
            },
            [],
            30,
            300
        );
        $this->trackDatabaseReadStatus($result);
        $records = is_array($result['data'] ?? null) ? $result['data'] : [];

        return $this->withDatabaseReadStatus($this->formatAlarmDetails($idIncidencia, $records));
    }

    private function formatAlarmDetails(int $idIncidencia, array $records): array
    {
        $alarmas = [];
        $firstRecord = $records[0] ?? null;

        foreach ($records as $record) {
            $alarmas[] = [
                'equipo' => $this->cleanText($record->NODO ?? null),
                'emplazamiento' => $this->cleanText($record->location_code ?? null),
                'lugar' => $this->cleanText($record->AREA1 ?? null),
                'tecnologia' => $this->mapNet($record->net ?? null),
                'fecha_alarma' => $this->cleanText($record->FIRSTOCCURRENCE ?? null),
                'ticket' => $this->cleanText($record->num_tk ?? null),
                'id_red' => $this->cleanText($record->id_red_rbs ?? null) ?: '-',
                'serial' => $this->cleanText($record->SERIAL ?? null),
                'raw_net' => $this->cleanText($record->net ?? null),
            ];
        }

        return [
            'id_incidencia' => $idIncidencia,
            'total_alarmas' => count($alarmas),
            'alarmas' => $alarmas,
            'impacto' => $this->buildImpactoFromRecords($records),
            'fecha_evento' => is_object($firstRecord)
                ? ($firstRecord->fecha_evento ?? $firstRecord->FIRSTOCCURRENCE ?? null)
                : null,
            'fuente' => 'DB_MIR_SQLSERVER',
        ];
    }

    public function getListaMensajesRbsIncidents(array $requestedTickets): array
    {
        $ticket = "UPPER(REPLACE(LTRIM(RTRIM(COALESCE(CAST(num_tk AS VARCHAR(80)), ''))), ' ', ''))";
        $requestedOrder = $requestedTickets === []
            ? '1'
            : "CASE WHEN {$ticket} IN (".implode(', ', array_fill(0, count($requestedTickets), '?')).') THEN 0 ELSE 1 END';
        $sql = "
            WITH alarmas_rbs AS (
                SELECT TRY_CONVERT(INT, id_incidencia) AS id_incidencia,
                    CAST(num_tk AS VARCHAR(80)) AS num_tk,
                    lugar_evento, FIRSTOCCURRENCE, LASTOCCURRENCE, SERIAL,
                    {$requestedOrder} AS prioridad
                FROM gdi.incidencias_alarmas_mir
                WHERE TRY_CONVERT(INT, id_incidencia) > 0
                  AND (
                    UPPER(net) LIKE '%2G%' OR UPPER(net) LIKE '%3G%'
                    OR UPPER(net) LIKE '%4G%' OR UPPER(net) LIKE '%5G%'
                    OR UPPER(net) LIKE '%[_]TP%' OR UPPER(net) LIKE '% TP%' OR UPPER(net) LIKE '%MAE-TP%'
                  )
            ), incidencias AS (
                SELECT id_incidencia, num_tk, lugar_evento, prioridad,
                    MIN(FIRSTOCCURRENCE) OVER (PARTITION BY id_incidencia) AS fecha_evento,
                    ROW_NUMBER() OVER (
                        PARTITION BY id_incidencia
                        ORDER BY prioridad, COALESCE(LASTOCCURRENCE, FIRSTOCCURRENCE) DESC, SERIAL DESC
                    ) AS orden
                FROM alarmas_rbs
            )
            SELECT TOP 100 id_incidencia, num_tk, lugar_evento, fecha_evento, 1 AS has_mir_affectation
            FROM incidencias
            WHERE orden = 1
            ORDER BY prioridad, id_incidencia DESC
        ";

        return app(ExternalDatabaseWebReadGuard::class)->remember(
            'mir',
            'lista-mensajes:mir-rbs-options:'.sha1(implode('|', $requestedTickets)),
            function () use ($sql, $requestedTickets): array {
                $statement = $this->connectMirPdo()->prepare($sql);
                $statement->execute($requestedTickets);

                return $statement->fetchAll(\PDO::FETCH_ASSOC);
            },
            [],
            45,
            300
        );
    }

    /**
     * Incidencias creadas automáticamente por alarmas de Infraestructura.
     *
     * La vista devuelve una fila por alarma, por eso se consolida por la pareja
     * id_incidencia + num_tk antes de exponer las opciones al wizard de WO.
     */
    public function getAutomatedNocIncidentOptions(): array
    {
        try {
            $sql = <<<'SQL'
                WITH incidencias_automatizadas AS (
                    SELECT
                        CAST(id_incidencia AS VARCHAR(50)) AS id_incidencia,
                        CAST(num_tk AS VARCHAR(80)) AS num_tk,
                        CAST(estado AS VARCHAR(20)) AS estado,
                        area_operativa,
                        tablero,
                        lugar_evento,
                        SUMMARY,
                        etiqueta,
                        FIRSTOCCURRENCE,
                        LASTOCCURRENCE,
                        SERIAL,
                        ROW_NUMBER() OVER (
                            PARTITION BY
                                UPPER(LTRIM(RTRIM(CAST(id_incidencia AS VARCHAR(50))))),
                                UPPER(LTRIM(RTRIM(COALESCE(CAST(num_tk AS VARCHAR(80)), ''))))
                            ORDER BY
                                COALESCE(LASTOCCURRENCE, FIRSTOCCURRENCE) DESC,
                                FIRSTOCCURRENCE DESC,
                                SERIAL DESC
                        ) AS orden_incidencia
                    FROM gdi.incidencias_alarmas_mir
                    WHERE TRY_CONVERT(INT, estado) IN (1, 3, 5)
                      AND UPPER(LTRIM(RTRIM(COALESCE(area_operativa, '')))) = 'NO APLICA'
                      AND UPPER(LTRIM(RTRIM(COALESCE(tablero, '')))) = 'INFRAESTRUCTURA'
                      AND SERIAL IS NOT NULL
                      AND LTRIM(RTRIM(CAST(SERIAL AS VARCHAR(100)))) <> ''
                )
                SELECT
                    id_incidencia,
                    num_tk,
                    estado,
                    area_operativa,
                    tablero,
                    lugar_evento,
                    COALESCE(
                        NULLIF(LTRIM(RTRIM(CAST(SUMMARY AS NVARCHAR(MAX)))), ''),
                        NULLIF(LTRIM(RTRIM(CAST(etiqueta AS NVARCHAR(MAX)))), '')
                    ) AS problema,
                    COALESCE(FIRSTOCCURRENCE, LASTOCCURRENCE) AS fecha_evento,
                    SERIAL AS serial
                FROM incidencias_automatizadas
                WHERE orden_incidencia = 1
                ORDER BY TRY_CONVERT(BIGINT, id_incidencia) DESC, id_incidencia DESC
                SQL;

            $guard = app(ExternalDatabaseWebReadGuard::class);
            $result = $guard->remember(
                'mir',
                'work-order:automated-noc-options:v2',
                function () use ($sql): array {
                    $statement = $this->connectMirPdo()->prepare($sql);
                    $statement->execute();

                    return $statement->fetchAll(\PDO::FETCH_ASSOC);
                },
                [],
                45,
                300
            );
            $this->trackDatabaseReadStatus($result);

            if ((bool) ($result['degraded'] ?? false) && !(bool) ($result['cached'] ?? false)) {
                return [];
            }

            $records = is_array($result['data'] ?? null) ? $result['data'] : [];

            return $this->formatAutomatedNocIncidentOptions($records);
        } catch (Throwable $e) {
            Log::warning('No se pudieron consultar las incidencias NOC automatizadas para el wizard de WO.', [
                'error' => ExternalDatabaseWebReadGuard::summarizeException($e),
            ]);

            return [];
        }
    }

    public function getAutomatedNocIncidentKeys(array $incidents): array
    {
        $pairs = [];

        foreach ($incidents as $incident) {
            $id = trim((string) ($incident['id_incidencia'] ?? $incident['id'] ?? ''));
            $ticket = trim((string) ($incident['num_tk'] ?? $incident['ticket'] ?? ''));
            if ($id === '') {
                continue;
            }

            $pairs[$this->nocIncidentPairKey($id, $ticket)] = [$id, mb_strtoupper($ticket, 'UTF-8')];
        }

        if ($pairs === []) {
            return [];
        }

        $where = [];
        $params = [];
        foreach ($pairs as [$id, $ticket]) {
            $where[] = "(UPPER(LTRIM(RTRIM(CAST(id_incidencia AS VARCHAR(50))))) = ?
                AND UPPER(LTRIM(RTRIM(COALESCE(CAST(num_tk AS VARCHAR(80)), '')))) = ?)";
            array_push($params, mb_strtoupper($id, 'UTF-8'), $ticket);
        }

        $sql = '
            SELECT DISTINCT
                CAST(id_incidencia AS VARCHAR(50)) AS id_incidencia,
                CAST(num_tk AS VARCHAR(80)) AS num_tk
            FROM gdi.incidencias_alarmas_mir
            WHERE TRY_CONVERT(INT, estado) IN (1, 3, 5)
              AND UPPER(LTRIM(RTRIM(COALESCE(area_operativa, \'\')))) = \'NO APLICA\'
              AND UPPER(LTRIM(RTRIM(COALESCE(tablero, \'\')))) = \'INFRAESTRUCTURA\'
              AND SERIAL IS NOT NULL
              AND (' . implode(' OR ', $where) . ')
        ';

        try {
            $statement = $this->connectMirPdo()->prepare($sql);
            $statement->execute($params);

            return array_values(array_unique(array_map(
                fn(array $row): string => $this->nocIncidentPairKey(
                    $row['id_incidencia'] ?? '',
                    $row['num_tk'] ?? ''
                ),
                $statement->fetchAll(\PDO::FETCH_ASSOC)
            )));
        } catch (Throwable $e) {
            throw new RuntimeException(
                'No se pudo clasificar incidencias NOC automatizadas: '
                . ExternalDatabaseWebReadGuard::summarizeException($e),
                previous: $e
            );
        }
    }

    private function formatAutomatedNocIncidentOptions(array $records): array
    {
        $options = [];

        foreach ($records as $record) {
            if (!$this->isAutomatedNocIncidentOption($record)) {
                continue;
            }

            $id = $this->cleanText($record['id_incidencia'] ?? null);
            $ticket = $this->cleanText($record['num_tk'] ?? null);
            if ($id === '') {
                continue;
            }

            $key = $this->nocIncidentPairKey($id, $ticket);
            if (isset($options[$key])) {
                continue;
            }

            $options[$key] = [
                'id_incidencia' => $id,
                'num_tk' => $ticket,
                'lugar_evento' => $this->cleanText($record['lugar_evento'] ?? null),
                'problema' => $this->cleanText($record['problema'] ?? null),
                'comentario_monitoreo' => '',
                'fecha_evento' => $record['fecha_evento'] ?? null,
                'nombre_disponible' => '',
                'telefono_disponible' => '',
                'nombre_tecnico' => '',
                'telefono_tecnico' => '',
                'serial' => $this->cleanText($record['serial'] ?? $record['SERIAL'] ?? null),
            ];
        }

        return array_values($options);
    }

    private function nocIncidentPairKey(mixed $id, mixed $ticket): string
    {
        return mb_strtoupper(trim((string) $id), 'UTF-8')
            . "\x1F"
            . mb_strtoupper(trim((string) $ticket), 'UTF-8');
    }

    private function isAutomatedNocIncidentOption(array $record): bool
    {
        if (array_key_exists('serial', $record) || array_key_exists('SERIAL', $record)) {
            $serial = trim((string) ($record['serial'] ?? $record['SERIAL'] ?? ''));
            if ($serial === '' || strtoupper($serial) === 'NULL') {
                return false;
            }
        }

        return in_array(trim((string) ($record['estado'] ?? '')), ['1', '3', '5'], true)
            && mb_strtoupper(trim((string) ($record['area_operativa'] ?? '')), 'UTF-8') === 'NO APLICA'
            && mb_strtoupper(trim((string) ($record['tablero'] ?? '')), 'UTF-8') === 'INFRAESTRUCTURA';
    }

    /**
     * Calcula el impacto de radiobases por tecnología para una incidencia.
     *
     * Reutiliza la consolidación por SERIAL del resumen NOC. El total de sitios
     * físicos únicos se conserva como dato informativo independiente.
     */
    public function getImpactoPorTecnologia(int|string $idOrTicket): array
    {
        try {
            $reference = trim((string) $idOrTicket);
            if ($reference === '') {
                return self::DEFAULT_IMPACTO;
            }

            $idIncidencias = is_numeric($reference) && (int) $reference > 0
                ? [(string) (int) $reference]
                : [];
            $tickets = $idIncidencias === [] ? [mb_strtoupper($reference, 'UTF-8')] : [];
            $records = $this->deduplicateNocAlarmRows(
                $this->fetchNocAlarmRows($idIncidencias, $tickets)
            );
            $result = $this->buildNocAlarmsResult($records, $idIncidencias, $tickets);

            return $this->buildImpactoFromNocResult($result, $records);
        } catch (Throwable $e) {
            Log::error("Error en ServiceMIR calculando impacto para {$idOrTicket}.", [
                'id_or_ticket' => $idOrTicket,
                'exception' => $e::class,
                'error' => ExternalDatabaseWebReadGuard::summarizeException($e),
            ]);

            return self::DEFAULT_IMPACTO;
        }
    }

    private function buildImpactoFromNocResult(array $result, array $records): array
    {
        $impacto = self::DEFAULT_IMPACTO;
        $technologyKeys = [
            '2G' => 'impacto_2g',
            '3G' => 'impacto_3g',
            '4G' => 'impacto_4g',
            '5G' => 'impacto_5g',
            'TP' => 'impacto_tp',
        ];

        foreach ($result['groups'] ?? [] as $group) {
            if (($group['key'] ?? null) === 'MIR') {
                foreach ($technologyKeys as $technology => $impactKey) {
                    $impacto[$impactKey] = (int) ($group['technology_counts'][$technology] ?? 0);
                }
            }

            if (($group['key'] ?? null) === 'MONT') {
                $impacto['impacto_fusion'] = (int) ($group['fusion_interfaces_count'] ?? 0);
            }
        }

        $uniqueSites = [];
        foreach ($records as $record) {
            if ($this->mapNocAlarmGroup($record['servicio_red'] ?? null) !== 'MIR') {
                continue;
            }

            $technology = $this->mapNet($record['net'] ?? null);
            if (!isset($technologyKeys[$technology])) {
                continue;
            }

            $site = $this->resolveRadiobaseId(
                $record['location_code'] ?? null,
                $record['id_red_rbs'] ?? null
            );
            if ($site !== null) {
                $uniqueSites[$site] = true;
            }
        }

        $impacto['total_sitios_unicos'] = count($uniqueSites);

        return $impacto;
    }

    /**
     * Consulta alarmas MIR/NOC vinculadas a una WO por id_incidencia o num_tk.
     */
    public function getNocAlarmsForReferences(array $idIncidencias = [], array $tickets = []): array
    {
        $idIncidencias = $this->normalizeLookupValues($idIncidencias);
        $tickets = $this->normalizeLookupValues($tickets);

        if ($idIncidencias === [] && $tickets === []) {
            return $this->emptyNocAlarmsResult($idIncidencias, $tickets);
        }

        try {
            $records = $this->deduplicateNocAlarmRows(
                $this->fetchNocAlarmRows($idIncidencias, $tickets)
            );
            $supernovaComments = $this->fetchSupernovaIncidentComments($idIncidencias, $tickets);
            $result = $this->buildNocAlarmsResult(
                $records,
                $idIncidencias,
                $tickets,
                $supernovaComments
            );
            $incidentState = $this->fetchNocIncidentState($idIncidencias, $tickets);

            $result['meta']['estado_noc_codigo'] = $incidentState['code'] ?? null;
            $result['meta']['estado_noc_label'] = $incidentState['label'] ?? null;

            if ($this->mirNocReadDegraded) {
                $this->recordNocAlarmFailure(
                    new Exception('La base de datos de alarmas respondió con el último resultado disponible.'),
                    $idIncidencias,
                    $tickets
                );
            } else {
                $this->clearNocAlarmFailureState();
            }

            return $this->withDatabaseReadStatus($result);
        } catch (Throwable $e) {
            $this->recordNocAlarmFailure($e, $idIncidencias, $tickets);

            return $this->withDatabaseReadStatus($this->emptyNocAlarmsResult(
                $idIncidencias,
                $tickets,
                'No se pudieron consultar las alarmas NOC en MIR.'
            ));
        }
    }

    protected function fetchNocAlarmRows(array $idIncidencias, array $tickets): array
    {
        $where = [];
        $params = [];

        if ($idIncidencias !== []) {
            $where[] = 'UPPER(LTRIM(RTRIM(CAST(id_incidencia AS VARCHAR(50))))) IN ('
                . implode(', ', array_fill(0, count($idIncidencias), '?')) . ')';
            array_push($params, ...$idIncidencias);
        }

        if ($tickets !== []) {
            $where[] = "UPPER(LTRIM(RTRIM(COALESCE(CAST(num_tk AS VARCHAR(80)), '')))) IN ("
                . implode(', ', array_fill(0, count($tickets), '?')) . ')';
            array_push($params, ...$tickets);
        }

        $referenceWhere = implode(' OR ', array_map(fn(string $condition): string => "({$condition})", $where));

        $sql = '
            SELECT
                CAST(id_incidencia AS VARCHAR(50)) AS id_incidencia,
                CAST(num_tk AS VARCHAR(80)) AS num_tk,
                servicio_red,
                actualizacion,
                location_code,
                NENAME AS nename,
                lugar_evento,
                AREA1 AS area1,
                AREA3 AS area3,
                SUMMARY AS summary,
                FIRSTOCCURRENCE AS first_occurrence,
                TROUBLETICKETKEY AS trouble_ticket_key,
                INFO1 AS info1,
                id_red_rbs,
                SERIAL AS serial,
                codigo_estado_alarma,
                NETWORKNAME AS network_name,
                etiqueta,
                net,
                CAST(comentarios AS NVARCHAR(MAX)) AS comentarios,
                fecha_insert AS fecha_insert,
                usuario_insert AS usuario_insert,
                grupo AS grupo_actualizacion,
                idActualizacion AS id_actualizacion
            FROM gdi.incidencias_alarmas_mir
            WHERE (' . $referenceWhere . ')
            ORDER BY
                CASE WHEN COALESCE(FIRSTOCCURRENCE, LASTOCCURRENCE) IS NULL THEN 1 ELSE 0 END,
                COALESCE(FIRSTOCCURRENCE, LASTOCCURRENCE) ASC,
                CASE WHEN codigo_estado_alarma = 1 THEN 0 ELSE 1 END,
                location_code,
                NENAME
        ';

        $operationValues = [...$idIncidencias, ...$tickets];
        sort($operationValues);
        $guard = app(ExternalDatabaseWebReadGuard::class);
        $result = $guard->remember(
            'mir',
            'noc-alarm-rows:' . sha1(implode('|', $operationValues)),
            function () use ($sql, $params): array {
                $statement = $this->connectMirPdo()->prepare($sql);
                $statement->execute($params);

                return $statement->fetchAll(\PDO::FETCH_ASSOC);
            },
            [],
            30,
            300
        );
        $this->trackDatabaseReadStatus($result);
        $this->mirNocReadDegraded = (bool) ($result['degraded'] ?? false);

        if ((bool) ($result['degraded'] ?? false) && !(bool) ($result['cached'] ?? false)) {
            throw new Exception('La base de datos de alarmas no respondió dentro del tiempo esperado.');
        }

        return is_array($result['data'] ?? null) ? $result['data'] : [];
    }

    /**
     * La vista MIR puede devolver la misma alarma una vez por cada incidencia
     * relacionada. SERIAL identifica la alarma original en NOC.
     */
    private function deduplicateNocAlarmRows(array $records): array
    {
        $uniqueRecords = [];
        $seen = [];

        foreach ($records as $record) {
            if ($this->isDummyNocAlarmRecord($record)) {
                continue;
            }

            $serial = mb_strtoupper($this->cleanText($record['serial'] ?? null), 'UTF-8');
            $hasSerial = $serial !== '' && !in_array($serial, ['NULL', '\N', '-'], true);
            $key = $hasSerial
                ? 'serial:' . $serial
                : 'fallback:' . $this->nocAlarmFallbackIdentity($record);
            $update = $this->formatNocAlarmUpdate($record);

            if (isset($seen[$key])) {
                $recordIndex = $seen[$key];
                $currentFlag = $this->cleanText($uniqueRecords[$recordIndex]['actualizacion'] ?? null);
                $incomingFlag = $this->cleanText($record['actualizacion'] ?? null);
                if (
                    $incomingFlag === '1'
                    || (!in_array($currentFlag, ['0', '1'], true) && $incomingFlag === '0')
                ) {
                    $uniqueRecords[$recordIndex]['actualizacion'] = $record['actualizacion'];
                }

                if ($update !== null) {
                    $uniqueRecords[$recordIndex]['_noc_updates'][] = $update;
                }

                continue;
            }

            $record['_noc_updates'] = $update !== null ? [$update] : [];
            $seen[$key] = count($uniqueRecords);
            $uniqueRecords[] = $record;
        }

        foreach ($uniqueRecords as &$record) {
            $updates = $record['_noc_updates'] ?? [];
            $updates = array_values(array_reduce($updates, function (array $unique, array $update): array {
                $key = mb_strtolower(($update['fecha'] ?? '') . '|' . ($update['comentario'] ?? ''), 'UTF-8');
                $unique[$key] ??= $update;

                return $unique;
            }, []));
            usort($updates, fn(array $left, array $right): int => ($left['_sort'] ?? 0) <=> ($right['_sort'] ?? 0));
            $record['_noc_updates'] = $updates;
        }
        unset($record);

        return $uniqueRecords;
    }

    private function isDummyNocAlarmRecord(array $record): bool
    {
        $fieldsToCheck = [
            $record['serial'] ?? null,
            $record['nename'] ?? null,
            $record['summary'] ?? null,
            $record['location_code'] ?? null,
            $record['first_occurrence'] ?? null,
            $record['id_red_rbs'] ?? null,
            $record['info1'] ?? null,
            $record['codigo_estado_alarma'] ?? null,
            $record['etiqueta'] ?? null,
        ];

        foreach ($fieldsToCheck as $val) {
            $cleaned = $this->cleanText($val);
            if ($cleaned !== '' && !in_array(mb_strtoupper($cleaned, 'UTF-8'), ['NULL', '\N', '-'], true)) {
                return false;
            }
        }

        return true;
    }

    private function formatNocAlarmUpdate(array $record): ?array
    {
        $comment = $this->sanitizeNocComment($record['comentarios'] ?? null);
        $rawDate = $this->cleanText($record['fecha_insert'] ?? null);
        $updateType = $this->formatAlarmUpdateFlag($record['actualizacion'] ?? null);
        $updateId = $this->cleanText($record['id_actualizacion'] ?? null);

        if ($comment === '' && ($updateType['label'] !== 'A' || $updateId === '')) {
            return null;
        }

        $update = [
            'fecha' => $this->formatNocAlarmDate($rawDate),
            'comentario' => $comment,
            'usuario' => $this->cleanText($record['usuario_insert'] ?? null),
            'tipo' => $updateType['label'],
            'tipo_title' => $updateType['title'],
            'group_key' => $this->isMontNocUpdateComment($comment)
                ? 'MONT'
                : $this->mapNocUpdateGroup(
                    $record['grupo_actualizacion'] ?? null,
                    $record['servicio_red'] ?? null
                ),
            'id' => $updateId,
            'incident_id' => $this->cleanText($record['id_incidencia'] ?? null),
            'ticket' => $this->cleanText($record['num_tk'] ?? null),
            '_sort' => strtotime($rawDate) ?: 0,
        ];

        $update['ack_key'] = $this->nocUpdateAcknowledgementKey($update);

        return $update;
    }

    private function nocUpdateAcknowledgementKey(array $update): string
    {
        $identity = implode('|', [
            'noc-alarm-update-v1',
            mb_strtolower($this->cleanText($update['incident_id'] ?? null), 'UTF-8'),
            mb_strtolower($this->cleanText($update['ticket'] ?? null), 'UTF-8'),
            mb_strtolower($this->cleanText($update['id'] ?? null), 'UTF-8'),
            mb_strtolower($this->cleanText($update['fecha'] ?? null), 'UTF-8'),
            mb_strtolower($this->cleanText($update['comentario'] ?? null), 'UTF-8'),
        ]);

        return hash('sha256', $identity);
    }

    private function mapNocUpdateGroup(mixed $group, mixed $fallbackService): string
    {
        $rawGroup = $this->cleanText($group);
        if (is_numeric($rawGroup)) {
            return match ((int) $rawGroup) {
                1 => 'MIR',
                2 => 'TXYBA',
                3 => 'NUCLEO',
                4 => 'MONT',
                5 => 'SO',
                default => $this->mapNocAlarmGroup($fallbackService),
            };
        }

        return $rawGroup !== ''
            ? $this->mapNocAlarmGroup($rawGroup)
            : $this->mapNocAlarmGroup($fallbackService);
    }

    private function isMontNocUpdateComment(string $comment): bool
    {
        $normalizedComment = $this->normalizeGroupText($comment);

        return str_contains($normalizedComment, 'GPON')
            || str_contains($normalizedComment, 'FUSION');
    }

    private function nocAlarmFallbackIdentity(array $record): string
    {
        $identityFields = [
            'num_tk',
            'servicio_red',
            'actualizacion',
            'location_code',
            'nename',
            'lugar_evento',
            'area3',
            'summary',
            'first_occurrence',
            'trouble_ticket_key',
            'info1',
            'id_red_rbs',
            'codigo_estado_alarma',
            'network_name',
            'etiqueta',
            'net',
        ];

        $parts = array_map(
            fn(string $field): string => mb_strtoupper($this->cleanText($record[$field] ?? null), 'UTF-8'),
            $identityFields
        );

        return hash('sha256', implode("\x1F", $parts));
    }

    private function fetchNocIncidentState(array $idIncidencias, array $tickets): ?array
    {
        $where = [];
        $params = [];

        if ($idIncidencias !== []) {
            $where[] = 'UPPER(LTRIM(RTRIM(CAST(i.id_incidencia AS VARCHAR(50))))) IN ('
                . implode(', ', array_fill(0, count($idIncidencias), '?')) . ')';
            array_push($params, ...$idIncidencias);
        }

        if ($tickets !== []) {
            $where[] = "UPPER(LTRIM(RTRIM(COALESCE(CAST(i.num_tk AS VARCHAR(80)), '')))) IN ("
                . implode(', ', array_fill(0, count($tickets), '?')) . ')';
            array_push($params, ...$tickets);
        }

        if ($where === []) {
            return null;
        }

        $referenceWhere = implode(' OR ', array_map(fn(string $condition): string => "({$condition})", $where));
        $sql = '
                SELECT TOP 1
                    CAST(i.estado AS VARCHAR(20)) AS estado
                FROM dbo.incidencias AS i
                WHERE i.eliminado IS NULL
                  AND (' . $referenceWhere . ')
                ORDER BY i.id_incidencia DESC
            ';
        $operationValues = [...$idIncidencias, ...$tickets];
        sort($operationValues);
        $supernova = app(SupernovaWebReadService::class);
        $result = $supernova->remember(
            'noc-incident-state:' . sha1(implode('|', $operationValues)),
            function (mixed $connection, SupernovaWebReadService $database) use ($sql, $params): mixed {
                $statement = $database->query($connection, $sql, $params);

                try {
                    $row = sqlsrv_fetch_array($statement, SQLSRV_FETCH_ASSOC);

                    return is_array($row) ? ($row['estado'] ?? null) : null;
                } finally {
                    sqlsrv_free_stmt($statement);
                }
            },
            null,
            30,
            300
        );
        $this->trackDatabaseReadStatus($result);

        return $this->formatNocIncidentState($result['data'] ?? null);
    }

    protected function fetchSupernovaIncidentComments(array $idIncidencias, array $tickets): array
    {
        $where = [];
        $params = [];

        if ($idIncidencias !== []) {
            $where[] = 'UPPER(LTRIM(RTRIM(CAST(i.id_incidencia AS VARCHAR(50))))) IN ('
                . implode(', ', array_fill(0, count($idIncidencias), '?')) . ')';
            array_push($params, ...$idIncidencias);
        }

        if ($tickets !== []) {
            $where[] = "UPPER(LTRIM(RTRIM(COALESCE(CAST(i.num_tk AS VARCHAR(80)), '')))) IN ("
                . implode(', ', array_fill(0, count($tickets), '?')) . ')';
            array_push($params, ...$tickets);
        }

        if ($where === []) {
            return [];
        }

        $referenceWhere = implode(' OR ', array_map(fn(string $condition): string => "({$condition})", $where));
        $sql = '
                SELECT
                    CAST(i.id_incidencia AS VARCHAR(50)) AS id_incidencia,
                    CAST(i.num_tk AS VARCHAR(80)) AS num_tk,
                    i.servicio_red,
                    i.area_operativa,
                    i.causa_incidencia,
                    i.lugar_evento,
                    CAST(i.comentario_nucleo AS NVARCHAR(MAX)) AS comentario_nucleo,
                    CAST(i.detalles_soporte AS NVARCHAR(MAX)) AS detalles_soporte,
                    CAST(i.comentario_rdam AS NVARCHAR(MAX)) AS comentario_rdam,
                    CAST(i.comentario_tx AS NVARCHAR(MAX)) AS comentario_tx,
                    CAST(i.comentario_monitoreo AS NVARCHAR(MAX)) AS comentario_monitoreo,
                    CAST(i.comentarios_otros AS NVARCHAR(MAX)) AS comentarios_otros,
                    CAST(i.otros AS NVARCHAR(MAX)) AS otros,
                    i.fecha_insert,
                    i.fecha_soporte,
                    i.fecha_edicion_soporte,
                    i.fecha_edicion_nucleo,
                    i.fecha_edicion_rdam,
                    i.fecha_edicion_txyba,
                    i.fecha_edicion_monitoreo,
                    i.usuario_red,
                    i.usuario_soporte,
                    i.usuario_edit_nucleo,
                    i.usuario_edit_rdam,
                    i.usuario_edit_tx,
                    i.usuario_edit_monitoreo
                FROM dbo.incidencias AS i
                WHERE i.eliminado IS NULL
                  AND (' . $referenceWhere . ')
                ORDER BY i.id_incidencia DESC
            ';
        $operationValues = [...$idIncidencias, ...$tickets];
        sort($operationValues);
        $supernova = app(SupernovaWebReadService::class);
        $result = $supernova->remember(
            'noc-incident-comments:' . sha1(implode('|', $operationValues)),
            function (mixed $connection, SupernovaWebReadService $database) use ($sql, $params): array {
                $statement = $database->query($connection, $sql, $params);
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
            30,
            300
        );
        $this->trackDatabaseReadStatus($result);

        return is_array($result['data'] ?? null) ? $result['data'] : [];
    }

    private function extractSupernovaCommentUpdates(array $row): array
    {
        $updates = [];
        $id = $row['id_incidencia'] ?? '';
        $userRed = $row['usuario_red'] ?? null;
        $insertDate = $row['fecha_insert'] ?? null;

        $commentFields = [
            [
                'comment' => $row['detalles_soporte'] ?? null,
                'user' => $row['usuario_soporte'] ?? $userRed,
                'date' => $row['fecha_edicion_soporte'] ?? ($row['fecha_soporte'] ?? $insertDate),
                'group' => 'SO',
                'key' => 'detalles_soporte',
            ],
            [
                'comment' => $row['comentario_nucleo'] ?? null,
                'user' => $row['usuario_edit_nucleo'] ?? $userRed,
                'date' => $row['fecha_edicion_nucleo'] ?? $insertDate,
                'group' => 'NUCLEO',
                'key' => 'comentario_nucleo',
            ],
            [
                'comment' => $row['comentario_rdam'] ?? null,
                'user' => $row['usuario_edit_rdam'] ?? $userRed,
                'date' => $row['fecha_edicion_rdam'] ?? $insertDate,
                'group' => 'MIR',
                'key' => 'comentario_rdam',
            ],
            [
                'comment' => $row['comentario_tx'] ?? null,
                'user' => $row['usuario_edit_tx'] ?? $userRed,
                'date' => $row['fecha_edicion_txyba'] ?? $insertDate,
                'group' => 'TXYBA',
                'key' => 'comentario_tx',
            ],
            [
                'comment' => $row['comentario_monitoreo'] ?? null,
                'user' => $row['usuario_edit_monitoreo'] ?? $userRed,
                'date' => $row['fecha_edicion_monitoreo'] ?? $insertDate,
                'group' => 'MONT',
                'key' => 'comentario_monitoreo',
            ],
            [
                'comment' => $row['comentarios_otros'] ?? ($row['otros'] ?? null),
                'user' => $userRed,
                'date' => $insertDate,
                'group' => $this->mapNocAlarmGroup(
                    $row['servicio_red'] ?? ($row['area_operativa'] ?? ($row['causa_incidencia'] ?? null))
                ),
                'key' => 'otros',
            ],
        ];

        foreach ($commentFields as $field) {
            $formatted = $this->formatSupernovaCommentUpdate(
                $field['comment'],
                $field['date'],
                $field['user'],
                $field['group'],
                $field['key'],
                $id
            );
            if ($formatted !== null) {
                $updates[] = $formatted;
            }
        }

        return $updates;
    }

    private function formatSupernovaCommentUpdate(
        mixed $comment,
        mixed $rawDate,
        mixed $usuario,
        string $targetGroup,
        string $fieldKey,
        mixed $idIncidencia
    ): ?array {
        $commentStr = (string) ($comment ?? '');
        if (in_array(strtoupper(trim($commentStr)), ['', '\N', 'NULL'], true)) {
            return null;
        }

        $cleanComment = $this->sanitizeNocComment($commentStr);

        if ($cleanComment === '') {
            return null;
        }

        $dateStr = $this->cleanText($rawDate);

        return [
            'fecha' => $this->formatNocAlarmDate($dateStr),
            'comentario' => $cleanComment,
            'usuario' => $this->cleanText($usuario),
            'tipo' => 'O',
            'tipo_title' => 'Nota operativa desde Supernova DB',
            'group_key' => $targetGroup,
            'id' => "sn_{$fieldKey}_{$idIncidencia}",
            '_sort' => strtotime($dateStr) ?: 0,
        ];
    }

    private function sanitizeNocComment(mixed $rawComment): string
    {
        $text = (string) ($rawComment ?? '');
        if ($text === '') {
            return '';
        }

        if (preg_match('/<\s*table\b/i', $text)) {
            $allowedTags = '<table><tbody><thead><tfoot><tr><th><td><colgroup><col><p><br><b><strong><i><em><u><span><div><ul><ol><li>';
            $sanitized = strip_tags($text, $allowedTags);

            $sanitized = preg_replace('/\s*on\w+\s*=\s*(["\']).*?\1/is', '', $sanitized) ?? $sanitized;
            $sanitized = preg_replace('/href\s*=\s*(["\'])\s*javascript:.*?\1/is', '', $sanitized) ?? $sanitized;

            return trim($sanitized);
        }

        $textWithBreaks = preg_replace('/<br\s*\/?>|<\/p>|<\/div>/iu', "\n", $text) ?? $text;
        $clean = html_entity_decode(
            strip_tags($textWithBreaks),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        $lines = array_map(
            fn(string $line): string => trim(preg_replace('/[ \t]+/u', ' ', $line) ?? $line),
            explode("\n", $clean)
        );

        $filteredLines = [];
        $previousWasEmpty = false;

        foreach ($lines as $line) {
            if ($line === '') {
                if (!$previousWasEmpty) {
                    $filteredLines[] = '';
                    $previousWasEmpty = true;
                }
            } else {
                $filteredLines[] = $line;
                $previousWasEmpty = false;
            }
        }

        return trim(implode("\n", $filteredLines));
    }

    private function buildNocAlarmsResult(
        array $records,
        array $idIncidencias,
        array $tickets,
        array $supernovaComments = []
    ): array {
        $groups = [];
        $technologyAlarmCounts = [];
        $fusionPhysicalInterfaces = [];
        $fusionEquipmentWithPhysicalInterface = [];
        $fusionInterfaceAlarmsWithoutPort = [];
        $groupUpdates = [];
        $seenUpdatesGlobally = [];
        $totalActive = 0;
        $totalCeased = 0;

        foreach ($records as $record) {
            $groupKey = $this->mapNocAlarmGroup($record['servicio_red'] ?? null);
            $groups[$groupKey] ??= $this->emptyNocAlarmGroup($groupKey);

            $row = $this->formatNocAlarmRecord($record);
            $groups[$groupKey]['rows'][] = $row;

            foreach ($record['_noc_updates'] ?? [] as $update) {
                $updateGroupKey = $update['group_key'] ?? $groupKey;
                $updateIdentity = mb_strtolower(
                    ($update['id'] ?? '') . '|' . ($update['fecha'] ?? '') . '|' . ($update['comentario'] ?? ''),
                    'UTF-8'
                );

                if (isset($seenUpdatesGlobally[$updateIdentity])) {
                    continue;
                }
                $seenUpdatesGlobally[$updateIdentity] = true;

                if ($updateGroupKey === 'MONT') {
                    $groups['MONT'] ??= $this->emptyNocAlarmGroup('MONT');
                }
                $groupUpdates[$updateGroupKey][$updateIdentity] = $update;
            }

            if (($row['codigo_estado_alarma'] ?? null) === 1) {
                $totalActive++;
            } elseif (($row['codigo_estado_alarma'] ?? null) === 0) {
                $totalCeased++;
            }

            if ($groupKey === 'MIR' && in_array($row['tecnologia'], ['2G', '3G', '4G', '5G', 'TP'], true)) {
                $technologyAlarmCounts[$row['tecnologia']] = ($technologyAlarmCounts[$row['tecnologia']] ?? 0) + 1;
            }

            if (
                $groupKey === 'MONT'
                && in_array($row['codigo_estado_alarma'] ?? null, [0, 1], true)
                && str_contains($this->normalizeGroupText($row['gestor'] ?? null), 'FUSION')
            ) {
                $interfaceState = (int) $row['codigo_estado_alarma'];
                $interface = $this->extractFusionPhysicalInterface([
                    $record['summary'] ?? null,
                    $record['info1'] ?? null,
                ]);
                $portId = $interface;
                if ($portId === null && $this->isFusionInterfaceAlarm($row)) {
                    $portId = $this->extractFusionPortId($record['info1'] ?? null, $record['id_red_rbs'] ?? null);
                }

                if ($portId !== null) {
                    $equipment = mb_strtolower($this->cleanText($row['equipo'] ?? null), 'UTF-8');
                    $interfaceKey = $equipment . '|' . mb_strtolower($portId, 'UTF-8');
                    if (!isset($fusionPhysicalInterfaces[$interfaceKey]) || $interfaceState === 1) {
                        $fusionPhysicalInterfaces[$interfaceKey] = [
                            'interface' => $portId,
                            'state' => $interfaceState,
                        ];
                    }
                    if ($equipment !== '') {
                        $fusionEquipmentWithPhysicalInterface[$equipment] = true;
                    }
                } elseif ($this->isFusionInterfaceAlarm($row)) {
                    $equipment = mb_strtolower($this->cleanText($row['equipo'] ?? null), 'UTF-8');
                    $fallbackKey = $equipment !== ''
                        ? 'equipment:' . $equipment
                        : 'fallback:' . $this->nocAlarmFallbackIdentity($record);
                    if (!isset($fusionInterfaceAlarmsWithoutPort[$fallbackKey]) || $interfaceState === 1) {
                        $fusionInterfaceAlarmsWithoutPort[$fallbackKey] = $interfaceState;
                    }
                }
            }
        }

        foreach ($supernovaComments as $snCommentRow) {
            $snUpdates = $this->extractSupernovaCommentUpdates($snCommentRow);
            foreach ($snUpdates as $update) {
                $updateGroupKey = $update['group_key'];
                $updateIdentity = mb_strtolower(
                    ($update['id'] ?? '') . '|' . ($update['fecha'] ?? '') . '|' . ($update['comentario'] ?? ''),
                    'UTF-8'
                );

                if (isset($seenUpdatesGlobally[$updateIdentity])) {
                    continue;
                }
                $seenUpdatesGlobally[$updateIdentity] = true;

                $groups[$updateGroupKey] ??= $this->emptyNocAlarmGroup($updateGroupKey);
                $groupUpdates[$updateGroupKey][$updateIdentity] = $update;
            }
        }

        foreach ($groups as $groupKey => &$group) {
            if ($groupKey !== 'MIR') {
                continue;
            }

            $counts = [];
            foreach ($this->sortNocTechnologies(array_keys($technologyAlarmCounts)) as $technology) {
                $count = $technologyAlarmCounts[$technology] ?? 0;
                if ($count > 0) {
                    $counts[$technology] = $count;
                }
            }

            $group['technology_counts'] = $counts;
            $group['total_rbs'] = array_sum($counts);
        }
        unset($group);

        foreach ($groupUpdates as $groupKey => $updates) {
            $groups[$groupKey] ??= $this->emptyNocAlarmGroup($groupKey);

            $updates = array_values($updates);
            usort($updates, fn(array $left, array $right): int => ($left['_sort'] ?? 0) <=> ($right['_sort'] ?? 0));
            $groups[$groupKey]['updates'] = array_map(function (array $update): array {
                unset($update['_sort'], $update['group_key']);

                return $update;
            }, $updates);
        }

        if (isset($groups['MONT'])) {
            foreach (array_keys($fusionEquipmentWithPhysicalInterface) as $equipment) {
                unset($fusionInterfaceAlarmsWithoutPort['equipment:' . $equipment]);
            }

            $fusionInterfaceStates = [
                ...array_column($fusionPhysicalInterfaces, 'state'),
                ...array_values($fusionInterfaceAlarmsWithoutPort),
            ];
            $groups['MONT']['fusion_interfaces_count'] = count($fusionInterfaceStates);
            $groups['MONT']['fusion_interfaces_active'] = count(array_filter($fusionInterfaceStates, fn(int $state): bool => $state === 1));
            $groups['MONT']['fusion_interfaces_ceased'] = count(array_filter($fusionInterfaceStates, fn(int $state): bool => $state === 0));
            $groups['MONT']['fusion_interface_alarms_without_port'] = count($fusionInterfaceAlarmsWithoutPort);
        }

        if (isset($groups['OTROS'])) {
            $otrosGroup = &$groups['OTROS'];
            $rows = $otrosGroup['rows'] ?? [];
            $otrosGroup['columns'] = array_values(array_filter(
                $otrosGroup['columns'] ?? [],
                function (array $column) use ($rows): bool {
                    $key = $column['key'] ?? '';
                    foreach ($rows as $row) {
                        if (trim((string) ($row[$key] ?? '')) !== '') {
                            return true;
                        }
                    }

                    return false;
                }
            ));
            unset($otrosGroup);
        }

        $groupOrder = array_flip(['MIR', 'TXYBA', 'NUCLEO', 'MONT', 'SO', 'OTROS']);
        uksort(
            $groups,
            fn(string $left, string $right): int => ($groupOrder[$left] ?? 99) <=> ($groupOrder[$right] ?? 99)
                ?: strcmp($left, $right)
        );

        return [
            'groups' => array_values($groups),
            'meta' => [
                'total_alarmas' => count($records),
                'alarmas_activas' => $totalActive,
                'alarmas_cesadas' => $totalCeased,
                'id_incidencias' => $idIncidencias,
                'tickets' => $tickets,
                'estado_noc_codigo' => null,
                'estado_noc_label' => null,
                'error' => null,
            ],
        ];
    }

    private function emptyNocAlarmsResult(array $idIncidencias, array $tickets, ?string $error = null): array
    {
        return [
            'groups' => [],
            'meta' => [
                'total_alarmas' => 0,
                'alarmas_activas' => 0,
                'alarmas_cesadas' => 0,
                'id_incidencias' => $idIncidencias,
                'tickets' => $tickets,
                'estado_noc_codigo' => null,
                'estado_noc_label' => null,
                'error' => $error,
            ],
        ];
    }

    private function emptyNocAlarmGroup(string $groupKey): array
    {
        $definitions = [
            'MIR' => [
                'label' => 'MIR',
                'subtitle' => 'AccesoMovil',
                'icon' => 'fa-satellite-dish',
                'columns' => ['actualizacion', 'emp', 'equipo', 'tecnologia', 'lugar', 'fecha_alarma', 'ticket', 'id_red', 'serial', 'estado'],
            ],
            'NUCLEO' => [
                'label' => 'NÚCLEO',
                'subtitle' => 'NGN / Nucleo / CoreMovil / Infraestructura',
                'icon' => 'fa-microchip',
                'columns' => ['actualizacion', 'emp', 'equipo', 'lugar', 'alarma', 'fecha_alarma', 'ticket', 'serial', 'estado'],
            ],
            'TXYBA' => [
                'label' => 'TXYBA',
                'subtitle' => 'TX',
                'icon' => 'fa-wave-square',
                'columns' => ['actualizacion', 'emp', 'equipo', 'gestor', 'alarma', 'id_red', 'ticket', 'serial', 'estado'],
            ],
            'MONT' => [
                'label' => 'MONT',
                'subtitle' => 'RedesIP',
                'icon' => 'fa-desktop',
                'columns' => ['actualizacion', 'emp', 'equipo', 'gestor', 'etiqueta', 'alarma', 'id_red', 'fecha_alarma', 'ticket', 'serial', 'estado'],
            ],
            'SO' => [
                'label' => 'SO',
                'subtitle' => 'SO',
                'icon' => 'fa-server',
                'columns' => ['actualizacion', 'emp', 'equipo', 'gestor', 'lugar', 'etiqueta', 'alarma', 'id_red', 'fecha_alarma', 'ticket', 'serial', 'estado'],
            ],
            'OTROS' => [
                'label' => 'Otros',
                'subtitle' => 'Servicio no clasificado',
                'icon' => 'fa-layer-group',
                'columns' => ['actualizacion', 'emp', 'equipo', 'gestor', 'lugar', 'etiqueta', 'alarma', 'id_red', 'fecha_alarma', 'ticket', 'serial', 'estado'],
            ],
        ];

        $definition = $definitions[$groupKey] ?? $definitions['OTROS'];

        return [
            'key' => $groupKey,
            'label' => $definition['label'],
            'subtitle' => $definition['subtitle'],
            'icon' => $definition['icon'],
            'columns' => array_map(
                fn(string $key): array => ['key' => $key, 'label' => $this->nocAlarmColumnLabel($key)],
                $definition['columns']
            ),
            'rows' => [],
            'updates' => [],
            'technology_counts' => [],
            'total_rbs' => 0,
            'fusion_interfaces_count' => 0,
            'fusion_interfaces_active' => 0,
            'fusion_interfaces_ceased' => 0,
            'fusion_interface_alarms_without_port' => 0,
        ];
    }

    private function formatNocAlarmRecord(array $record): array
    {
        $state = $this->formatAlarmState($record['codigo_estado_alarma'] ?? null);
        $actualizacion = $this->formatAlarmUpdateFlag($record['actualizacion'] ?? null);
        $technology = $this->mapNet($this->cleanText($record['net'] ?? null));
        $group = $this->mapNocAlarmGroup($record['servicio_red'] ?? null);
        $eventPlace = $this->cleanText($record['lugar_evento'] ?? null);
        $area3 = $this->cleanText($record['area3'] ?? null);
        $area1 = $this->cleanText($record['area1'] ?? null);
        $area3 = in_array(mb_strtoupper($area3, 'UTF-8'), ['\N', 'NULL'], true) ? '' : $area3;
        $area1 = in_array(mb_strtoupper($area1, 'UTF-8'), ['\N', 'NULL'], true) ? '' : $area1;
        $place = match ($group) {
            'NUCLEO' => $area3 ?: $area1 ?: $eventPlace,
            'MIR' => $area1 ?: $eventPlace,
            default => $eventPlace,
        };


        return [
            'actualizacion' => $actualizacion['label'],
            'actualizacion_title' => $actualizacion['title'],
            'emp' => $this->cleanText($record['location_code'] ?? null),
            'equipo' => $this->cleanText($record['nename'] ?? null),
            'tecnologia' => $technology,
            'lugar' => $place,
            'alarma' => $this->cleanText($record['summary'] ?? null),
            'fecha_alarma' => $this->formatNocAlarmDate($record['first_occurrence'] ?? null),
            'ticket' => $this->cleanText($record['trouble_ticket_key'] ?? null) ?: $this->cleanText($record['num_tk'] ?? null),
            'id_red' => $this->formatNocAlarmIdRed(
                $group,
                $record['info1'] ?? null,
                $record['id_red_rbs'] ?? null
            ),
            'serial' => $this->cleanText($record['serial'] ?? null),
            'gestor' => $this->cleanText($record['network_name'] ?? null),
            'etiqueta' => preg_replace('/^NCEIP_/iu', '', $this->cleanText($record['etiqueta'] ?? null)) ?? '',
            'estado' => $state['label'],
            'estado_class' => $state['class'],
            'codigo_estado_alarma' => $state['code'],
        ];
    }

    private function formatNocAlarmIdRed(string $group, mixed $info1, mixed $idRedRbs): string
    {
        $value = $this->cleanText($info1) ?: $this->cleanText($idRedRbs);

        if ($group !== 'MONT') {
            return $value;
        }

        if (preg_match('/\bNO\s+ENCONTRADO\b/iu', $value) === 1) {
            return 'NO ENCONTRADO';
        }

        if (preg_match('/_?IdDePathsEnEstePuerto\s*:\s*(.+)$/iu', $value, $matches) === 1) {
            return preg_replace('/\s*,\s*/', ', ', $this->cleanText($matches[1])) ?? $this->cleanText($matches[1]);
        }

        if (preg_match('/^\d+(?:\s*,\s*\d+)+$/', $value) === 1) {
            return preg_replace('/\s*,\s*/', ', ', $value) ?? $value;
        }

        if (!str_contains($value, ',')) {
            return $value;
        }

        $lastCommaPosition = strrpos($value, ',');
        $idAfterComma = $lastCommaPosition !== false
            ? $this->cleanText(substr($value, $lastCommaPosition + 1))
            : '';

        return $idAfterComma !== '' ? $idAfterComma : $value;
    }

    private function formatAlarmUpdateFlag(mixed $value): array
    {
        $value = $this->cleanText($value);

        return match ($value) {
            '0' => ['label' => 'O', 'title' => 'Original del inicio de la incidencia'],
            '1' => ['label' => 'A', 'title' => 'Actualización de la incidencia'],
            default => ['label' => $value !== '' ? $value : '-', 'title' => 'Sin dato de actualización'],
        };
    }

    private function formatAlarmState(mixed $value): array
    {
        $raw = $this->cleanText($value);
        $code = is_numeric($raw) ? (int) $raw : null;

        return match ($code) {
            -1, 0 => ['code' => 0, 'label' => 'CESADA', 'class' => 'is-ceased'],
            1 => ['code' => 1, 'label' => 'ACTIVA', 'class' => 'is-active'],
            default => ['code' => null, 'label' => $raw !== '' ? $raw : '-', 'class' => 'is-unknown'],
        };
    }

    private function formatNocIncidentState(mixed $value): ?array
    {
        $raw = $this->cleanText($value);
        if ($raw === '') {
            return null;
        }

        $code = is_numeric($raw) ? (int) $raw : null;
        $label = match ($code) {
            3 => 'Enviado',
            5 => 'Observación',
            7 => 'Verificación por parte del NOC',
            default => $raw,
        };

        return [
            'code' => $code,
            'label' => $label,
        ];
    }

    private function formatNocAlarmDate(mixed $value): string
    {
        $value = $this->cleanText($value);
        if ($value === '') {
            return '';
        }

        $timestamp = strtotime($value);

        return $timestamp !== false ? date('d/m/Y H:i:s', $timestamp) : $value;
    }

    private function mapNocAlarmGroup(mixed $servicioRed): string
    {
        $value = $this->normalizeGroupText($servicioRed);

        return match (true) {
            str_contains($value, 'ACCESOMOVIL') => 'MIR',
            str_contains($value, 'INFRAESTRUCTURA'),
            str_contains($value, 'COREMOVIL'),
            str_contains($value, 'NUCLEO'),
            str_contains($value, 'NGN') => 'NUCLEO',
            $value === 'TX' || str_contains($value, 'TXYBA') => 'TXYBA',
            str_contains($value, 'REDESIP')
            || str_contains($value, 'MONT')
            || str_contains($value, 'IPTV') => 'MONT',
            $value === 'SO'
            || str_contains($value, 'SOPORTE')
            || str_contains($value, 'NETCOOL')
            || str_contains($value, 'SOC')
            || str_contains($value, 'AMSE') => 'SO',
            default => 'OTROS',
        };
    }

    private function normalizeGroupText(mixed $value): string
    {
        $value = mb_strtoupper($this->cleanText($value), 'UTF-8');
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return preg_replace('/[^A-Z0-9]+/', '', $ascii !== false ? $ascii : $value) ?? '';
    }

    private function isFusionInterfaceAlarm(array $row): bool
    {
        $text = $this->normalizeGroupText(
            ($row['etiqueta'] ?? '') . ' ' . ($row['alarma'] ?? '')
        );

        foreach (['INTERFAZ', 'INTERFACE', 'ALMINT', 'IFINDEX', 'PUERTO', 'PORTCHANNEL', 'PORT_CHANNEL'] as $interfaceMarker) {
            if (str_contains($text, $interfaceMarker)) {
                return true;
            }
        }

        return false;
    }

    private function extractFusionPortId(mixed $info1, mixed $idRedRbs): ?string
    {
        $idRed = $this->formatNocAlarmIdRed('MONT', $info1, $idRedRbs);
        $clean = trim($idRed);

        if ($clean === '' || $clean === 'NO ENCONTRADO' || in_array(mb_strtoupper($clean, 'UTF-8'), ['\N', 'NULL'], true)) {
            return null;
        }

        return $clean;
    }

    private function extractFusionPhysicalInterface(array $values): ?string
    {
        $text = implode("\n", array_map(fn(mixed $value): string => $this->cleanText($value), $values));
        $patterns = [
            '/\bPortName\s*=\s*([^\s,;:()]+)/iu',
            '/\bPhysicalName\s*=\s*([^\s,;:()]+)/iu',
            '/\bIf\s+Name\s*=\s*([^\s,;:()]+)/iu',
            '/\bifName(?:\s*=)?\s+([^\s,;:()]+)/iu',
            '/\bon\s+interface\s+([^\s,;:()]+)/iu',
            '/\bCurrent\s+Clock\s+Source\s*=\s*([^\s,;:()]+)/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches) !== 1) {
                continue;
            }

            $interface = rtrim($matches[1], '.,:;)');
            if ($this->isValidFusionPhysicalInterface($interface)) {
                return $interface;
            }
        }

        return null;
    }

    private function isValidFusionPhysicalInterface(string $interface): bool
    {
        if (preg_match('/^Eth-Trunk/iu', $interface) === 1) {
            return false;
        }

        return preg_match(
            '/^(?:(?:X?GigabitEthernet|TenGigE|HundredGigE)\d+(?:\/\d+)+|(?:\d+(?:\|\d+)?GE|GE)\d+(?:\/\d+)+|(?:et|xe|ge)-\d+(?:\/\d+)+|Bundle-Ether\d+)$/iu',
            $interface
        ) === 1;
    }

    private function normalizeLookupValues(array $values): array
    {
        $normalized = [];

        foreach ($values as $value) {
            if (!is_scalar($value)) {
                continue;
            }

            $value = mb_strtoupper($this->cleanText($value), 'UTF-8');
            if ($value === '' || in_array($value, ['NULL', '\N'], true)) {
                continue;
            }

            $normalized[$value] = $value;
        }

        return array_values($normalized);
    }

    private function nocAlarmColumnLabel(string $key): string
    {
        return [
            'actualizacion' => 'A',
            'emp' => 'EMP',
            'equipo' => 'EQUIPO',
            'tecnologia' => 'TECNOLOGIA',
            'lugar' => 'LUGAR',
            'alarma' => 'ALARMA',
            'fecha_alarma' => 'F. ALARMA',
            'ticket' => 'TICKET',
            'id_red' => 'ID RED',
            'serial' => 'SERIAL',
            'estado' => 'ESTADO',
            'gestor' => 'GESTOR',
            'etiqueta' => 'ETIQUETA',
        ][$key] ?? mb_strtoupper($key, 'UTF-8');
    }

    private function sortNocTechnologies(array $technologies): array
    {
        $order = array_flip(['2G', '3G', '4G', '5G', 'TP', 'OTROS']);
        $technologies = array_values(array_unique($technologies));

        usort(
            $technologies,
            fn(string $left, string $right): int => ($order[$left] ?? 99) <=> ($order[$right] ?? 99)
                ?: strcasecmp($left, $right)
        );

        return $technologies;
    }

    private function connectMirPdo(): \PDO
    {
        $host = config('database.connections.mir.host');
        $port = config('database.connections.mir.port', '1433');
        $db = config('database.connections.mir.database');
        $user = config('database.connections.mir.username');
        $pass = config('database.connections.mir.password');
        $timeout = max(1, (int) config('external_databases.mir.timeout_seconds', 3));

        putenv('TDSVER=7.3');
        $pdo = new \PDO(
            "dblib:host={$host}:{$port};dbname={$db};charset=UTF-8",
            $user,
            $pass,
            [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => $timeout,
            ]
        );
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ UNCOMMITTED;');

        return $pdo;
    }

    private function recordNocAlarmFailure(Throwable $exception, array $idIncidencias, array $tickets): void
    {
        try {
            $cache = $this->operationalCache();
            $stateKey = $this->nocAlarmFailureStateKey();
            $now = CarbonImmutable::now('America/Argentina/Buenos_Aires');
            $failureMinute = $now->startOfMinute();

            $this->executeWithCacheLock($cache, $stateKey . ':lock', function () use ($cache, $stateKey, $now, $failureMinute, $exception, $idIncidencias, $tickets): void {
                $state = $cache->get($stateKey, []);
                $state = is_array($state) ? $state : [];
                $lastFailureMinute = $this->parseFailureMinute($state['last_failure_minute'] ?? null);

                if ($lastFailureMinute?->equalTo($failureMinute)) {
                    return;
                }

                $isConsecutive = $lastFailureMinute?->equalTo($failureMinute->subMinute()) ?? false;
                $consecutiveMinutes = $isConsecutive
                    ? ((int) ($state['consecutive_minutes'] ?? 0)) + 1
                    : 1;
                $warningLogged = $isConsecutive && (bool) ($state['warning_logged'] ?? false);
                $firstFailureAt = $isConsecutive
                    ? (string) ($state['first_failure_at'] ?? $now->toIso8601String())
                    : $now->toIso8601String();

                if ($consecutiveMinutes >= self::NOC_FAILURE_THRESHOLD_MINUTES && !$warningLogged) {
                    Log::warning(
                        'MIR no respondió durante 3 minutos consecutivos al consultar alarmas NOC para WO: '
                        . ExternalDatabaseWebReadGuard::summarizeException($exception),
                        [
                            'id_incidencias' => $idIncidencias,
                            'tickets' => $tickets,
                            'consecutive_failed_minutes' => $consecutiveMinutes,
                            'first_failure_at' => $firstFailureAt,
                        ]
                    );
                    $warningLogged = true;
                }

                $cache->put($stateKey, [
                    'last_failure_minute' => $failureMinute->toIso8601String(),
                    'first_failure_at' => $firstFailureAt,
                    'consecutive_minutes' => $consecutiveMinutes,
                    'warning_logged' => $warningLogged,
                ], self::NOC_FAILURE_STATE_TTL_MINUTES * 60);
            });
        } catch (Throwable) {
            // El control del log nunca debe interrumpir la consulta solicitada por el usuario.
        }
    }

    private function clearNocAlarmFailureState(): void
    {
        try {
            $cache = $this->operationalCache();
            $stateKey = $this->nocAlarmFailureStateKey();
            $state = $cache->get($stateKey);

            if (!is_array($state)) {
                return;
            }

            $this->executeWithCacheLock($cache, $stateKey . ':lock', function () use ($cache, $stateKey): void {
                $state = $cache->get($stateKey);

                if (is_array($state) && (bool) ($state['warning_logged'] ?? false)) {
                    Log::info('La consulta de alarmas NOC para WO desde MIR volvió a responder.', [
                        'failed_since' => $state['first_failure_at'] ?? null,
                        'recovered_at' => CarbonImmutable::now('America/Argentina/Buenos_Aires')->toIso8601String(),
                    ]);
                }

                $cache->forget($stateKey);
            });
        } catch (Throwable) {
            // El control del log nunca debe interrumpir una consulta exitosa.
        }
    }

    private function executeWithCacheLock(Repository $cache, string $lockKey, callable $callback): void
    {
        try {
            if (method_exists($cache->getStore(), 'lock')) {
                $cache->lock($lockKey, 5)->block(2, $callback);
                return;
            }
        } catch (Throwable) {
        }

        $callback();
    }

    private function operationalCache(): Repository
    {
        $store = config('operational_health.cache_store');

        return is_string($store) && $store !== ''
            ? Cache::store($store)
            : Cache::store();
    }

    private function nocAlarmFailureStateKey(): string
    {
        $prefix = rtrim((string) config('operational_health.cache_prefix', 'gdi:operational-health'), ':');

        return $prefix . ':mir-noc-query-failures';
    }

    private function parseFailureMinute(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfMinute();
        } catch (Throwable) {
            return null;
        }
    }

    private function validateIdIncidencia(int $idIncidencia): void
    {
        if ($idIncidencia <= 0) {
            throw new Exception('El ID de incidencia debe ser un entero positivo.');
        }
    }

    private function buildImpactoFromRecords(iterable $records): array
    {
        $counts = [
            '2G' => 0,
            '3G' => 0,
            '4G' => 0,
            '5G' => 0,
            'TP' => 0,
        ];

        $seenGlobal = [];
        $fusionPhysicalInterfaces = [];
        $fusionEquipmentWithPhysicalInterface = [];
        $fusionInterfaceAlarmsWithoutPort = [];

        foreach ($records as $record) {
            $tech = $this->mapNet($record->net ?? null);

            if (array_key_exists($tech, $counts)) {
                $counts[$tech]++;

                $radiobaseId = $this->resolveRadiobaseId(
                    $record->location_code ?? null,
                    $record->id_red_rbs ?? null
                );

                if ($radiobaseId !== null) {
                    $seenGlobal[$radiobaseId] = true;
                }
            }

            $groupKey = $this->mapNocAlarmGroup($record->servicio_red ?? null);
            $fechaFinal = $this->cleanText($record->FECHA_FINAL ?? null);
            $estadoAlarma = ($fechaFinal === '' || $fechaFinal === 'NULL' || $fechaFinal === '\N') ? 1 : 0;

            if (
                $groupKey === 'MONT'
                && str_contains($this->normalizeGroupText($record->gestor ?? null), 'FUSION')
            ) {
                $summary = $record->SUMMARY ?? $record->summary ?? null;
                $info1 = $record->INFO1 ?? $record->info1 ?? null;
                $equipo = $record->NODO ?? $record->nodo ?? $record->equipo ?? null;
                $etiqueta = $record->etiqueta ?? null;
                $alarma = $record->alarma ?? $record->SUMMARY ?? null;

                $interface = $this->extractFusionPhysicalInterface([$summary, $info1]);
                $isInterfaceAlarm = $this->isFusionInterfaceAlarm(['etiqueta' => $etiqueta, 'alarma' => $alarma]);
                $portId = $interface;
                if ($portId === null && $isInterfaceAlarm) {
                    $portId = $this->extractFusionPortId($info1, $record->id_red_rbs ?? null);
                }
                $equipment = mb_strtolower($this->cleanText($equipo), 'UTF-8');

                if ($portId !== null) {
                    $interfaceKey = $equipment . '|' . mb_strtolower($portId, 'UTF-8');
                    if (!isset($fusionPhysicalInterfaces[$interfaceKey]) || $estadoAlarma === 1) {
                        $fusionPhysicalInterfaces[$interfaceKey] = [
                            'interface' => $portId,
                            'state' => $estadoAlarma,
                        ];
                    }
                    if ($equipment !== '') {
                        $fusionEquipmentWithPhysicalInterface[$equipment] = true;
                    }
                } elseif ($isInterfaceAlarm) {
                    $fallbackKey = $equipment !== ''
                        ? 'equipment:' . $equipment
                        : 'fallback:' . $this->nocAlarmFallbackIdentity((array) $record);
                    if (!isset($fusionInterfaceAlarmsWithoutPort[$fallbackKey]) || $estadoAlarma === 1) {
                        $fusionInterfaceAlarmsWithoutPort[$fallbackKey] = $estadoAlarma;
                    }
                }
            }
        }

        foreach (array_keys($fusionEquipmentWithPhysicalInterface) as $equipment) {
            unset($fusionInterfaceAlarmsWithoutPort['equipment:' . $equipment]);
        }

        $fusionInterfaceStates = [
            ...array_column($fusionPhysicalInterfaces, 'state'),
            ...array_values($fusionInterfaceAlarmsWithoutPort),
        ];

        return [
            'impacto_2g' => $counts['2G'],
            'impacto_3g' => $counts['3G'],
            'impacto_4g' => $counts['4G'],
            'impacto_5g' => $counts['5G'],
            'impacto_tp' => $counts['TP'],
            'impacto_fusion' => count($fusionInterfaceStates),
            'total_sitios_unicos' => count($seenGlobal),
        ];
    }

    private function resolveRadiobaseId($locationCode, $idRedRbs): ?string
    {
        $locationCode = $this->cleanText($locationCode);

        if ($locationCode !== '') {
            return $locationCode;
        }

        $idRedRbs = $this->cleanText($idRedRbs);

        if ($idRedRbs !== '') {
            return $idRedRbs;
        }

        return null;
    }

    private function mapNet(?string $net): string
    {
        $value = strtoupper(trim((string) $net));

        if ($value === '') {
            return 'OTROS';
        }

        if (
            str_contains($value, 'MAE_TP')
            || str_contains($value, 'MAE TP')
            || str_contains($value, 'MAE-TP')
            || str_contains($value, '_TP')
            || str_contains($value, ' TP')
        ) {
            return 'TP';
        }

        if (str_contains($value, '5G')) {
            return '5G';
        }

        if (str_contains($value, '4G')) {
            return '4G';
        }

        if (str_contains($value, '3G')) {
            return '3G';
        }

        if (str_contains($value, '2G')) {
            return '2G';
        }

        return 'OTROS';
    }

    private function cleanText($text): string
    {
        $text = (string) ($text ?? '');

        if ($text === '') {
            return '';
        }

        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }
}
