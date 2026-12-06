<?php
declare(strict_types=1);

/**
 * ReservationService - Módulo profundo para el ciclo de vida de reservas y control de choques
 */
class ReservationService
{
    private const DIAS_POR_ISO = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
    ];

    /**
     * Predicado SQL canónico de reserva activa EN CURSO para la fecha y hora actuales.
     * Única fuente de verdad para las transiciones automáticas 'Disponible' <-> 'En uso'.
     */
    private const SQL_RESERVA_EN_CURSO = "estado_reserva = 'Activa' AND fecha_reserva = ? AND hora_inicio <= ? AND hora_fin > ?";

    /** @var callable():DateTimeImmutable|null */
    private $clock;

    /**
     * @param (callable():DateTimeImmutable)|null $clock Reloj inyectable (por defecto hora actual en APP_TIMEZONE)
     */
    public function __construct(?callable $clock = null)
    {
        $this->clock = $clock;
    }

    private function now(): DateTimeImmutable
    {
        if ($this->clock !== null) {
            return ($this->clock)();
        }

        return new DateTimeImmutable('now', new DateTimeZone(APP_TIMEZONE));
    }

    /**
     * Versión con ventana de enfriamiento en sesión para vistas de solo lectura (Panel, Reportes, filtros AJAX).
     * Evita repetir consultas de verificación cada segundo o cada pulsación de tecla en entornos cloud.
     */
    public static function sincronizarSiCorresponde(?string $engine = null, int $ttlSeconds = 30): int
    {
        $canThrottle = PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE;
        if ($canThrottle) {
            $lastSync = (int) ($_SESSION['_last_exp_sync'] ?? 0);
            if ($lastSync > 0 && (time() - $lastSync) < $ttlSeconds) {
                return 0;
            }
        }

        $affected = self::sincronizarVencimientos($engine);
        if ($canThrottle) {
            $_SESSION['_last_exp_sync'] = time();
        }

        return $affected;
    }

    /**
     * Invalida la ventana de enfriamiento tras cualquier mutación de reservas o inventario.
     */
    public static function invalidarCacheVencimientos(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION['_last_exp_sync']);
        }
    }

    /**
     * Finaliza reservas vencidas y sincroniza el estado 'Disponible' <-> 'En uso' de todos los equipos.
     * Verifica primero en modo solo lectura para evitar escrituras duales innecesarias.
     */
    public static function sincronizarVencimientos(?string $engine = null, ?DateTimeImmutable $now = null): int
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone(APP_TIMEZONE));
        $currentDate = $now->format('Y-m-d');
        $currentTime = $now->format('H:i:s');
        $enCurso = self::SQL_RESERVA_EN_CURSO;

        $pending = Database::fetchOne(
            "SELECT
                (SELECT COUNT(*) FROM reservas_laboratorio
                 WHERE estado_reserva = 'Activa'
                   AND (fecha_reserva < ? OR (fecha_reserva = ? AND hora_fin <= ?))) AS por_finalizar,
                (SELECT COUNT(*) FROM equipos
                 WHERE estado = 'Disponible'
                   AND id_equipo IN (
                       SELECT id_equipo FROM reservas_laboratorio WHERE {$enCurso}
                   )) AS por_ocupar,
                (SELECT COUNT(*) FROM equipos
                 WHERE estado = 'En uso'
                   AND id_equipo NOT IN (
                       SELECT id_equipo FROM reservas_laboratorio WHERE {$enCurso}
                   )) AS por_liberar",
            [
                $currentDate, $currentDate, $currentTime,
                $currentDate, $currentTime, $currentTime,
                $currentDate, $currentTime, $currentTime,
            ],
            $engine
        );

        $porFinalizar = (int) ($pending['por_finalizar'] ?? 0);
        $porOcupar = (int) ($pending['por_ocupar'] ?? 0);
        $porLiberar = (int) ($pending['por_liberar'] ?? 0);

        if ($porFinalizar === 0 && $porOcupar === 0 && $porLiberar === 0) {
            return 0;
        }

        $affected = 0;
        Database::transactionDual(static function () use ($currentDate, $currentTime, $enCurso, $porFinalizar, $porOcupar, $porLiberar, &$affected): void {
            if ($porFinalizar > 0) {
                $affected = Database::executeDual(
                    "UPDATE reservas_laboratorio
                     SET estado_reserva = 'Finalizada'
                     WHERE estado_reserva = 'Activa'
                       AND (fecha_reserva < ? OR (fecha_reserva = ? AND hora_fin <= ?))",
                    [$currentDate, $currentDate, $currentTime]
                );
            }

            if ($porOcupar > 0 || $porFinalizar > 0) {
                Database::executeDual(
                    "UPDATE equipos
                     SET estado = 'En uso'
                     WHERE estado = 'Disponible'
                       AND id_equipo IN (
                           SELECT id_equipo FROM reservas_laboratorio WHERE {$enCurso}
                       )",
                    [$currentDate, $currentTime, $currentTime]
                );
            }

            if ($porLiberar > 0 || $porFinalizar > 0) {
                Database::executeDual(
                    "UPDATE equipos
                     SET estado = 'Disponible'
                     WHERE estado = 'En uso'
                       AND id_equipo NOT IN (
                           SELECT id_equipo FROM reservas_laboratorio WHERE {$enCurso}
                       )",
                    [$currentDate, $currentTime, $currentTime]
                );
            }
        });

        return $affected;
    }

    /**
     * Parsea y normaliza una hora a formato HH:MM:00
     */
    private function parseHora(mixed $value): ?string
    {
        $value = trim((string) $value);

        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) === 1) {
            return $value . ':00';
        }

        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $value) === 1) {
            return $value;
        }

        return null;
    }

    /**
     * Recalcula el estado operativo ('En uso' / 'Disponible') de un equipo según
     * si tiene alguna reserva activa EN CURSO en la fecha y hora actuales.
     * Nunca sobrescribe estados 'Mantenimiento' ni 'Fuera de servicio'.
     */
    private function sincronizarEstadoEquipo(int $equipmentId, ?DateTimeImmutable $now = null): void
    {
        $now ??= $this->now();
        $currentDate = $now->format('Y-m-d');
        $currentTime = $now->format('H:i:s');
        $enCurso = self::SQL_RESERVA_EN_CURSO;

        $enCursoAhora = (int) Database::fetchValue(
            "SELECT COUNT(*)
             FROM reservas_laboratorio
             WHERE id_equipo = ?
               AND {$enCurso}",
            [$equipmentId, $currentDate, $currentTime, $currentTime]
        );

        if ($enCursoAhora > 0) {
            Database::executeDual(
                "UPDATE equipos
                 SET estado = 'En uso'
                 WHERE id_equipo = ?
                   AND estado = 'Disponible'",
                [$equipmentId]
            );
        } else {
            Database::executeDual(
                "UPDATE equipos
                 SET estado = 'Disponible'
                 WHERE id_equipo = ?
                   AND estado = 'En uso'",
                [$equipmentId]
            );
        }
    }

    /**
     * Valida permisos de asignación, límites por rol, fechas, catálogos y anti-choques
     */
    private function validarContextoReserva(
        string $fechaReserva,
        ?string $start,
        ?string $end,
        int $sectionId,
        int $equipmentId,
        int $subjectId,
        int $userId,
        ?array $actor = null,
        ?int $excludeReservationId = null
    ): array {
        $actor ??= current_user();

        if (!RolePolicy::can('reservas.crear', $actor)) {
            throw new InvalidArgumentException('No tiene permisos para gestionar reservas.');
        }

        if ($userId <= 0 || $equipmentId <= 0 || $subjectId <= 0 || $sectionId <= 0) {
            throw new InvalidArgumentException('Complete todos los datos de la reserva.');
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaReserva) !== 1) {
            throw new InvalidArgumentException('Indique una fecha de reserva válida (AAAA-MM-DD).');
        }

        $tz = new DateTimeZone(APP_TIMEZONE);
        $dateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaReserva, $tz);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $fechaReserva) {
            throw new InvalidArgumentException('La fecha de reserva no corresponde a una fecha de calendario válida.');
        }

        $isoDay = (int) $dateObj->format('N');
        if (!isset(self::DIAS_POR_ISO[$isoDay])) {
            throw new InvalidArgumentException('El laboratorio solo opera en días hábiles (Lunes a Viernes). La fecha seleccionada no es laborable.');
        }

        $limits = RolePolicy::reservationLimits($actor);
        $maxDays = (int) ($limits['max_dias_futuro'] ?? RESERVA_MAX_DIAS_FUTURO);

        $now = $this->now();
        $today = $now->format('Y-m-d');
        $maxDate = $now->modify('+' . $maxDays . ' days')->format('Y-m-d');

        if ($fechaReserva < $today) {
            throw new InvalidArgumentException('No se pueden programar reservas en fechas pasadas.');
        }

        if ($fechaReserva > $maxDate) {
            throw new InvalidArgumentException("Para su rol, la fecha de reserva no puede superar los {$maxDays} días en el futuro.");
        }

        if ($start === null || $end === null) {
            throw new InvalidArgumentException('Indique un horario válido.');
        }

        if ($start >= $end) {
            throw new InvalidArgumentException('La hora de fin debe ser posterior a la hora de inicio.');
        }

        if ($fechaReserva === $today && $end <= $now->format('H:i:s')) {
            throw new InvalidArgumentException('El horario de fin ya ha transcurrido para la fecha de hoy.');
        }

        $dayName = self::DIAS_POR_ISO[$isoDay];
        $dayId = (int) (Database::fetchValue('SELECT id_dia FROM dias_semana WHERE nombre_dia = ?', [$dayName]) ?? 0);
        if ($dayId <= 0) {
            throw new RuntimeException('No se encontró el catálogo del día hábil ' . $dayName . ' en la base de datos.');
        }

        $targetUser = Database::fetchOne(
            'SELECT u.id_usuario, u.bloqueado, r.nombre_rol
             FROM usuarios u
             INNER JOIN roles r ON r.id_rol = u.id_rol
             WHERE u.id_usuario = ?',
            [$userId]
        );
        if (!$targetUser) {
            throw new InvalidArgumentException('El usuario seleccionado no existe.');
        }
        if (valor_bool($targetUser['bloqueado'])) {
            throw new InvalidArgumentException('No se pueden asignar reservas a una cuenta bloqueada.');
        }
        if (!RolePolicy::canAssignReservationTo($targetUser, $actor)) {
            throw new InvalidArgumentException(
                RolePolicy::isDocente($actor)
                    ? 'Como Docente, solo puede reservar para su propia cuenta o asignar reservas a Estudiantes.'
                    : 'Solo puede registrar reservas para su propia cuenta.'
            );
        }

        // Tope de reservas activas simultáneas según rol (cuando el actor tiene límite)
        $maxActivas = $limits['max_activas'] ?? null;
        if ($maxActivas !== null) {
            $sqlCount = "SELECT COUNT(*) FROM reservas_laboratorio WHERE id_usuario = ? AND estado_reserva = 'Activa'";
            $paramsCount = [$userId];
            if ($excludeReservationId !== null) {
                $sqlCount .= ' AND id_reserva <> ?';
                $paramsCount[] = $excludeReservationId;
            }
            $activasCount = (int) Database::fetchValue($sqlCount, $paramsCount);

            // Si un docente asigna a un estudiante, aplicar el tope del propio estudiante (2)
            $effectiveLimit = ($userId !== (int) ($actor['id'] ?? 0))
                ? (int) (RolePolicy::reservationLimits(['nombre_rol' => (string) $targetUser['nombre_rol']])['max_activas'] ?? $maxActivas)
                : (int) $maxActivas;

            if ($activasCount >= $effectiveLimit) {
                $labelRol = (string) $targetUser['nombre_rol'];
                throw new InvalidArgumentException(
                    "Límite alcanzado: el rol {$labelRol} admite un máximo de {$effectiveLimit} reserva(s) activa(s) simultánea(s)."
                );
            }
        }

        if ((int) Database::fetchValue('SELECT COUNT(*) FROM materias WHERE id_materia = ?', [$subjectId]) === 0) {
            throw new InvalidArgumentException('La materia seleccionada no existe.');
        }

        $equipment = Database::fetchOne(
            'SELECT id_equipo, codigo_inventario, nombre_equipo, estado FROM equipos WHERE id_equipo = ?',
            [$equipmentId]
        );

        if (!$equipment) {
            throw new InvalidArgumentException('El equipo seleccionado no existe.');
        }

        if (in_array($equipment['estado'], ['Fuera de servicio', 'Mantenimiento'], true)) {
            throw new InvalidArgumentException(
                'El equipo ' . $equipment['codigo_inventario'] . ' (' . $equipment['nombre_equipo'] . ') no está disponible para reservar (se encuentra ' . mb_strtolower((string) $equipment['estado']) . ').'
            );
        }

        $section = Database::fetchOne(
            'SELECT id_seccion, codigo_seccion, turno FROM secciones WHERE id_seccion = ?',
            [$sectionId]
        );

        if (!$section) {
            throw new InvalidArgumentException('La sección seleccionada no existe.');
        }

        $turnoInfo = turno_info((string) $section['turno']);
        if ($turnoInfo !== null) {
            if ($start < $turnoInfo['inicio'] || $end > $turnoInfo['fin']) {
                $turnoNorm = turno_normalizado((string) $section['turno']);
                throw new InvalidArgumentException("Conflicto de horario: La sección {$section['codigo_seccion']} pertenece al turno {$turnoNorm} ({$turnoInfo['label']}). El bloque " . rango_horario($start, $end) . " excede este turno.");
            }
        }

        // Anti-choque de Equipo
        $sqlEq = "SELECT r.id_reserva, e.codigo_inventario, r.hora_inicio, r.hora_fin
                  FROM reservas_laboratorio r
                  INNER JOIN equipos e ON e.id_equipo = r.id_equipo
                  WHERE r.id_equipo = ?
                    AND r.fecha_reserva = ?
                    AND r.estado_reserva = 'Activa'
                    AND ? < r.hora_fin AND ? > r.hora_inicio";
        $paramsEq = [$equipmentId, $fechaReserva, $start, $end];
        if ($excludeReservationId !== null) {
            $sqlEq .= ' AND r.id_reserva <> ?';
            $paramsEq[] = $excludeReservationId;
        }
        $clashEq = Database::fetchOne($sqlEq, $paramsEq);
        if ($clashEq) {
            throw new InvalidArgumentException("Choque de horario: El equipo {$clashEq['codigo_inventario']} ya tiene una reserva activa para el " . fecha_corta($fechaReserva) . " en el bloque horario " . rango_horario($clashEq['hora_inicio'], $clashEq['hora_fin']) . '.');
        }

        // Anti-choque de Usuario
        $sqlUsr = "SELECT r.id_reserva, u.nombre, u.apellido, r.hora_inicio, r.hora_fin
                   FROM reservas_laboratorio r
                   INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
                   WHERE r.id_usuario = ?
                     AND r.fecha_reserva = ?
                     AND r.estado_reserva = 'Activa'
                     AND ? < r.hora_fin AND ? > r.hora_inicio";
        $paramsUsr = [$userId, $fechaReserva, $start, $end];
        if ($excludeReservationId !== null) {
            $sqlUsr .= ' AND r.id_reserva <> ?';
            $paramsUsr[] = $excludeReservationId;
        }
        $clashUsr = Database::fetchOne($sqlUsr, $paramsUsr);
        if ($clashUsr) {
            throw new InvalidArgumentException("Choque de horario: El usuario {$clashUsr['nombre']} {$clashUsr['apellido']} ya tiene otra reserva activa para el " . fecha_corta($fechaReserva) . " en el bloque horario " . rango_horario($clashUsr['hora_inicio'], $clashUsr['hora_fin']) . '.');
        }

        // Anti-choque de Sección y Materia
        $sqlSec = "SELECT r.id_reserva, s.codigo_seccion, m.nombre_materia, r.hora_inicio, r.hora_fin
                   FROM reservas_laboratorio r
                   INNER JOIN secciones s ON s.id_seccion = r.id_seccion
                   INNER JOIN materias m ON m.id_materia = r.id_materia
                   WHERE r.id_seccion = ?
                     AND r.id_materia <> ?
                     AND r.fecha_reserva = ?
                     AND r.estado_reserva = 'Activa'
                     AND ? < r.hora_fin AND ? > r.hora_inicio";
        $paramsSec = [$sectionId, $subjectId, $fechaReserva, $start, $end];
        if ($excludeReservationId !== null) {
            $sqlSec .= ' AND r.id_reserva <> ?';
            $paramsSec[] = $excludeReservationId;
        }
        $clashSec = Database::fetchOne($sqlSec, $paramsSec);
        if ($clashSec) {
            throw new InvalidArgumentException("Conflicto de sección: La sección {$clashSec['codigo_seccion']} ya está cursando {$clashSec['nombre_materia']} en esa misma fecha (" . fecha_corta($fechaReserva) . ' ' . rango_horario($clashSec['hora_inicio'], $clashSec['hora_fin']) . '). No puede cursar dos materias distintas simultáneamente.');
        }

        return [
            'dayId' => $dayId,
            'start' => $start,
            'end' => $end,
        ];
    }

    /**
     * Crear una nueva reserva activa sincronizada en MySQL y PostgreSQL
     */
    public function crear(array $input, ?array $actor = null): int
    {
        $actor ??= current_user();

        if (RolePolicy::can('reservas.asignar_todos', $actor) || RolePolicy::can('reservas.asignar_estudiantes', $actor)) {
            $requestedUser = (int) ($input['id_usuario'] ?? 0);
            $userId = $requestedUser > 0 ? $requestedUser : (int) ($actor['id'] ?? 0);
        } else {
            $userId = (int) ($actor['id'] ?? 0);
        }

        $equipmentId = (int) ($input['id_equipo'] ?? 0);
        $subjectId = (int) ($input['id_materia'] ?? 0);
        $sectionId = (int) ($input['id_seccion'] ?? 0);
        $fechaReserva = trim((string) ($input['fecha_reserva'] ?? ''));
        $start = $this->parseHora($input['hora_inicio'] ?? '');
        $end = $this->parseHora($input['hora_fin'] ?? '');

        $contexto = $this->validarContextoReserva(
            $fechaReserva,
            $start,
            $end,
            $sectionId,
            $equipmentId,
            $subjectId,
            $userId,
            $actor
        );

        $dayId = $contexto['dayId'];

        return (int) Database::transactionDual(function () use (
            $userId,
            $equipmentId,
            $subjectId,
            $sectionId,
            $dayId,
            $fechaReserva,
            $start,
            $end
        ): int {
            $reservationId = Database::insertDual('reservas_laboratorio', 'id_reserva', [
                'id_usuario' => $userId,
                'id_equipo' => $equipmentId,
                'id_materia' => $subjectId,
                'id_seccion' => $sectionId,
                'id_dia' => $dayId,
                'fecha_reserva' => $fechaReserva,
                'hora_inicio' => $start,
                'hora_fin' => $end,
                'estado_reserva' => 'Activa',
            ]);

            $this->sincronizarEstadoEquipo($equipmentId);

            return $reservationId;
        });
    }

    /**
     * Actualizar una reserva activa existente
     */
    public function actualizar(int $reservationId, array $input, ?array $actor = null): void
    {
        if ($reservationId <= 0) {
            throw new InvalidArgumentException('La reserva indicada no es válida.');
        }

        $actor ??= current_user();

        $existing = Database::fetchOne(
            'SELECT r.id_reserva, r.id_usuario, r.id_equipo, r.estado_reserva, rol.nombre_rol AS usuario_rol
             FROM reservas_laboratorio r
             INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
             INNER JOIN roles rol ON rol.id_rol = u.id_rol
             WHERE r.id_reserva = ?',
            [$reservationId]
        );

        if (!$existing) {
            throw new InvalidArgumentException('La reserva ya no existe.');
        }

        if (!RolePolicy::canEditReservation($existing, $actor)) {
            throw new InvalidArgumentException('Solo puede modificar sus propias reservas.');
        }

        if ($existing['estado_reserva'] !== 'Activa') {
            throw new InvalidArgumentException('Solo se pueden editar reservas activas.');
        }

        $oldEquipmentId = (int) $existing['id_equipo'];
        $userId = RolePolicy::can('reservas.asignar_todos', $actor)
            ? (int) ($input['id_usuario'] ?? 0)
            : (int) $existing['id_usuario'];
        $equipmentId = (int) ($input['id_equipo'] ?? 0);
        $subjectId = (int) ($input['id_materia'] ?? 0);
        $sectionId = (int) ($input['id_seccion'] ?? 0);
        $fechaReserva = trim((string) ($input['fecha_reserva'] ?? ''));
        $start = $this->parseHora($input['hora_inicio'] ?? '');
        $end = $this->parseHora($input['hora_fin'] ?? '');

        $contexto = $this->validarContextoReserva(
            $fechaReserva,
            $start,
            $end,
            $sectionId,
            $equipmentId,
            $subjectId,
            $userId,
            $actor,
            $reservationId
        );

        $dayId = $contexto['dayId'];

        Database::transactionDual(function () use (
            $userId,
            $equipmentId,
            $subjectId,
            $sectionId,
            $dayId,
            $fechaReserva,
            $start,
            $end,
            $reservationId,
            $oldEquipmentId
        ): void {
            Database::executeDual(
                'UPDATE reservas_laboratorio
                 SET id_usuario = ?, id_equipo = ?, id_materia = ?, id_seccion = ?, id_dia = ?, fecha_reserva = ?,
                     hora_inicio = ?, hora_fin = ?
                 WHERE id_reserva = ?',
                [$userId, $equipmentId, $subjectId, $sectionId, $dayId, $fechaReserva, $start, $end, $reservationId]
            );

            $this->sincronizarEstadoEquipo($equipmentId);

            if ($oldEquipmentId !== $equipmentId) {
                $this->sincronizarEstadoEquipo($oldEquipmentId);
            }
        });
    }

    /**
     * Finalizar una reserva activa y reajustar el estado del equipo
     */
    public function finalizar(int $reservationId, ?array $actor = null): void
    {
        if ($reservationId <= 0) {
            throw new InvalidArgumentException('La reserva indicada no es válida.');
        }

        $actor ??= current_user();

        $reservation = Database::fetchOne(
            'SELECT r.id_reserva, r.id_usuario, r.id_equipo, r.estado_reserva, rol.nombre_rol AS usuario_rol
             FROM reservas_laboratorio r
             INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
             INNER JOIN roles rol ON rol.id_rol = u.id_rol
             WHERE r.id_reserva = ?',
            [$reservationId]
        );

        if (!$reservation) {
            throw new InvalidArgumentException('La reserva ya no existe.');
        }

        if (!RolePolicy::canFinishOrCancelReservation($reservation, $actor)) {
            throw new InvalidArgumentException('No tiene permisos para finalizar esta reserva.');
        }

        if ($reservation['estado_reserva'] !== 'Activa') {
            throw new InvalidArgumentException('Solo se pueden finalizar reservas activas.');
        }

        $equipmentId = (int) $reservation['id_equipo'];

        Database::transactionDual(function () use ($reservationId, $equipmentId): void {
            Database::executeDual(
                "UPDATE reservas_laboratorio SET estado_reserva = 'Finalizada' WHERE id_reserva = ?",
                [$reservationId]
            );

            $this->sincronizarEstadoEquipo($equipmentId);
        });
    }

    /**
     * Cancelar una reserva activa y reajustar el estado del equipo
     */
    public function cancelar(int $reservationId, ?array $actor = null): void
    {
        if ($reservationId <= 0) {
            throw new InvalidArgumentException('La reserva indicada no es válida.');
        }

        $actor ??= current_user();

        $cancelled = Database::fetchOne(
            'SELECT r.id_reserva, r.id_usuario, r.id_equipo, r.estado_reserva, rol.nombre_rol AS usuario_rol
             FROM reservas_laboratorio r
             INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
             INNER JOIN roles rol ON rol.id_rol = u.id_rol
             WHERE r.id_reserva = ?',
            [$reservationId]
        );

        if (!$cancelled) {
            throw new InvalidArgumentException('La reserva ya no existe.');
        }

        if (!RolePolicy::canFinishOrCancelReservation($cancelled, $actor)) {
            throw new InvalidArgumentException('No tiene permisos para cancelar esta reserva.');
        }

        if ($cancelled['estado_reserva'] !== 'Activa') {
            throw new InvalidArgumentException('Solo se pueden cancelar reservas activas.');
        }

        $equipmentId = (int) $cancelled['id_equipo'];

        Database::transactionDual(function () use ($reservationId, $equipmentId): void {
            Database::executeDual(
                "UPDATE reservas_laboratorio SET estado_reserva = 'Cancelada' WHERE id_reserva = ?",
                [$reservationId]
            );

            $this->sincronizarEstadoEquipo($equipmentId);
        });
    }

    /**
     * Eliminar físicamente una reserva del historial (exclusivo de Administrador)
     */
    public function eliminar(int $reservationId, ?array $actor = null): void
    {
        if ($reservationId <= 0) {
            throw new InvalidArgumentException('La reserva indicada no es válida.');
        }

        $actor ??= current_user();

        $target = Database::fetchOne(
            'SELECT id_reserva, id_usuario, id_equipo, estado_reserva FROM reservas_laboratorio WHERE id_reserva = ?',
            [$reservationId]
        );

        if (!$target) {
            throw new InvalidArgumentException('La reserva ya no existe.');
        }

        if (!RolePolicy::canDeleteReservation($target, $actor)) {
            throw new InvalidArgumentException('Solo un administrador puede eliminar reservas del historial. Puede cancelar la reserva para liberar el equipo.');
        }

        $equipmentId = (int) $target['id_equipo'];
        $wasActive = $target['estado_reserva'] === 'Activa';

        Database::transactionDual(function () use ($reservationId, $equipmentId, $wasActive): void {
            Database::executeDual('DELETE FROM reservas_laboratorio WHERE id_reserva = ?', [$reservationId]);

            if ($wasActive) {
                $this->sincronizarEstadoEquipo($equipmentId);
            }
        });
    }
}
