<?php
declare(strict_types=1);

/**
 * RolePolicy - Módulo profundo y centralizado de autorización (RBAC)
 * Roles oficiales del sistema: Administrador, Docente y Estudiante.
 */
final class RolePolicy
{
    public const ROLE_ADMIN = 'administrador';
    public const ROLE_DOCENTE = 'docente';
    public const ROLE_ESTUDIANTE = 'estudiante';

    private const HIERARCHY = [
        self::ROLE_ESTUDIANTE => 1,
        self::ROLE_DOCENTE => 2,
        self::ROLE_ADMIN => 3,
    ];

    private const PERMISSIONS = [
        self::ROLE_ESTUDIANTE => [
            'reservas.ver_propias',
            'reservas.crear',
            'reservas.gestionar_propias',
            'equipos.ver',
        ],
        self::ROLE_DOCENTE => [
            'reservas.ver_propias',
            'reservas.ver_estudiantes',
            'reservas.crear',
            'reservas.asignar_estudiantes',
            'reservas.gestionar_propias',
            'reservas.supervisar_estudiantes',
            'equipos.ver',
            'usuarios.ver_estudiantes',
            'usuarios.crear_estudiantes',
            'usuarios.editar_estudiantes',
            'academico.ver',
            'reportes.ver',
        ],
        self::ROLE_ADMIN => [
            'reservas.ver_propias',
            'reservas.ver_estudiantes',
            'reservas.ver_todas',
            'reservas.crear',
            'reservas.asignar_estudiantes',
            'reservas.asignar_todos',
            'reservas.gestionar_propias',
            'reservas.supervisar_estudiantes',
            'reservas.gestionar_todas',
            'reservas.eliminar',
            'equipos.ver',
            'equipos.gestionar',
            'usuarios.ver_estudiantes',
            'usuarios.ver_todos',
            'usuarios.crear_estudiantes',
            'usuarios.crear_todos',
            'usuarios.editar_estudiantes',
            'usuarios.editar_todos',
            'usuarios.eliminar',
            'academico.ver',
            'academico.gestionar',
            'reportes.ver',
            'reportes.ver_sql',
            'sistema.infraestructura',
        ],
    ];

    private const RESERVATION_LIMITS = [
        self::ROLE_ESTUDIANTE => [
            'max_activas' => 2,
            'max_dias_futuro' => 30,
        ],
        self::ROLE_DOCENTE => [
            'max_activas' => 10,
            'max_dias_futuro' => RESERVA_MAX_DIAS_FUTURO,
        ],
        self::ROLE_ADMIN => [
            'max_activas' => null,
            'max_dias_futuro' => RESERVA_MAX_DIAS_FUTURO,
        ],
    ];

    public static function normalizeRole(string $roleName): string
    {
        return mb_strtolower(trim($roleName), 'UTF-8');
    }

    public static function role(?array $actor = null): string
    {
        $actor ??= current_user();
        if (!$actor) {
            return '';
        }

        return self::normalizeRole((string) ($actor['nombre_rol'] ?? $actor['rol'] ?? ''));
    }

    public static function level(string $roleName): int
    {
        return self::HIERARCHY[self::normalizeRole($roleName)] ?? 0;
    }

    public static function isAdmin(?array $actor = null): bool
    {
        return self::role($actor) === self::ROLE_ADMIN;
    }

    public static function isDocente(?array $actor = null): bool
    {
        return self::role($actor) === self::ROLE_DOCENTE;
    }

    public static function isEstudiante(?array $actor = null): bool
    {
        return self::role($actor) === self::ROLE_ESTUDIANTE;
    }

    public static function can(string $permission, ?array $actor = null): bool
    {
        $role = self::role($actor);
        if ($role === '' || !isset(self::PERMISSIONS[$role])) {
            return false;
        }

        return in_array($permission, self::PERMISSIONS[$role], true);
    }

    /**
     * Exige un permiso en rutas o endpoints; redirige en HTML o responde 403 en AJAX.
     */
    public static function requirePermission(
        string $permission,
        string $fallback = 'index.php',
        string $message = 'No tiene permisos para acceder a este módulo.'
    ): void {
        if (self::can($permission)) {
            return;
        }

        if (defined('UBV_AJAX') || es_solicitud_json()) {
            json_response([
                'ok' => false,
                'mensaje' => $message,
            ], 403);
        }

        flash('warning', $message);
        redirect($fallback);
    }

    /**
     * Pestañas del panel principal habilitadas para el rol.
     */
    public static function allowedTabs(?array $actor = null): array
    {
        $tabs = ['reservas', 'equipos'];

        if (self::canViewDirectory($actor)) {
            $tabs[] = 'usuarios';
        }

        if (self::can('academico.ver', $actor)) {
            $tabs[] = 'academico';
        }

        return $tabs;
    }

    /**
     * Alcance de lectura de reservas: 'all', 'docente' (propias + estudiantes) o 'own'.
     */
    public static function reservationScope(?array $actor = null): string
    {
        if (self::can('reservas.ver_todas', $actor)) {
            return 'all';
        }

        if (self::can('reservas.ver_estudiantes', $actor)) {
            return 'docente';
        }

        return 'own';
    }

    /**
     * Alcance de lectura del directorio de usuarios: 'all', 'estudiantes' o 'none'.
     */
    public static function directoryScope(?array $actor = null): string
    {
        if (self::can('usuarios.ver_todos', $actor)) {
            return 'all';
        }

        if (self::can('usuarios.ver_estudiantes', $actor)) {
            return 'estudiantes';
        }

        return 'none';
    }

    public static function canViewDirectory(?array $actor = null): bool
    {
        return self::directoryScope($actor) !== 'none';
    }

    /**
     * Límites operativos de reserva según el rol del actor.
     */
    public static function reservationLimits(?array $actor = null): array
    {
        $role = self::role($actor);

        return self::RESERVATION_LIMITS[$role] ?? [
            'max_activas' => 2,
            'max_dias_futuro' => 30,
        ];
    }

    /**
     * Indica si el actor puede asignar una reserva a un usuario destino.
     */
    public static function canAssignReservationTo(array $targetUser, ?array $actor = null): bool
    {
        $actor ??= current_user();
        $actorId = (int) ($actor['id'] ?? 0);
        $targetId = (int) ($targetUser['id_usuario'] ?? 0);
        $targetRole = self::normalizeRole((string) ($targetUser['nombre_rol'] ?? ''));

        if ($actorId <= 0 || $targetId <= 0) {
            return false;
        }

        if (self::can('reservas.asignar_todos', $actor)) {
            return true;
        }

        if ($targetId === $actorId) {
            return self::can('reservas.crear', $actor);
        }

        return self::can('reservas.asignar_estudiantes', $actor)
            && $targetRole === self::ROLE_ESTUDIANTE;
    }

    /**
     * Indica si el actor puede editar datos de una reserva activa.
     */
    public static function canEditReservation(array $reservation, ?array $actor = null): bool
    {
        $actor ??= current_user();
        $ownerId = (int) ($reservation['id_usuario'] ?? 0);

        if (!$actor || $ownerId <= 0) {
            return false;
        }

        if (self::can('reservas.gestionar_todas', $actor)) {
            return true;
        }

        return self::can('reservas.gestionar_propias', $actor)
            && $ownerId === (int) ($actor['id'] ?? 0);
    }

    /**
     * Indica si el actor puede finalizar o cancelar una reserva activa.
     * - Administrador: cualquiera.
     * - Docente: propias y de Estudiantes.
     * - Estudiante: solo propias.
     */
    public static function canFinishOrCancelReservation(array $reservation, ?array $actor = null): bool
    {
        $actor ??= current_user();
        $ownerId = (int) ($reservation['id_usuario'] ?? 0);

        if (!$actor || $ownerId <= 0) {
            return false;
        }

        if (self::can('reservas.gestionar_todas', $actor)) {
            return true;
        }

        if ($ownerId === (int) ($actor['id'] ?? 0)) {
            return self::can('reservas.gestionar_propias', $actor);
        }

        $ownerRole = self::normalizeRole((string) ($reservation['usuario_rol'] ?? $reservation['nombre_rol'] ?? ''));

        return self::can('reservas.supervisar_estudiantes', $actor)
            && $ownerRole === self::ROLE_ESTUDIANTE;
    }

    /**
     * Indica si el actor puede eliminar físicamente una reserva del historial.
     * Solo el Administrador conserva esta capacidad para garantizar trazabilidad.
     */
    public static function canDeleteReservation(array $reservation, ?array $actor = null): bool
    {
        $ownerId = (int) ($reservation['id_usuario'] ?? 0);

        return $ownerId > 0 && self::can('reservas.eliminar', $actor);
    }

    public static function canManageUsers(?array $actor = null): bool
    {
        return self::can('usuarios.crear_todos', $actor)
            || self::can('usuarios.crear_estudiantes', $actor);
    }

    public static function canManageEquipment(?array $actor = null): bool
    {
        return self::can('equipos.gestionar', $actor);
    }

    public static function canManageRole(string $targetRoleName, ?array $actor = null): bool
    {
        $normalized = self::normalizeRole($targetRoleName);

        if (self::can('usuarios.crear_todos', $actor)) {
            return true;
        }

        return self::can('usuarios.crear_estudiantes', $actor)
            && $normalized === self::ROLE_ESTUDIANTE;
    }

    public static function canEditUser(array $targetUser, ?array $actor = null): bool
    {
        $actor ??= current_user();
        $targetId = (int) ($targetUser['id_usuario'] ?? 0);
        $targetRole = self::normalizeRole((string) ($targetUser['nombre_rol'] ?? ''));

        if (!$actor || $targetId <= 0) {
            return false;
        }

        if (self::can('usuarios.editar_todos', $actor)) {
            return true;
        }

        return self::can('usuarios.editar_estudiantes', $actor)
            && $targetRole === self::ROLE_ESTUDIANTE;
    }

    public static function canDeleteUser(array $targetUser, ?array $actor = null): bool
    {
        $actor ??= current_user();
        $targetId = (int) ($targetUser['id_usuario'] ?? 0);

        if (!$actor || $targetId <= 0 || !self::can('usuarios.eliminar', $actor)) {
            return false;
        }

        return $targetId !== (int) ($actor['id'] ?? 0);
    }

    public static function roleBadgeClass(string $roleName): string
    {
        return match (self::normalizeRole($roleName)) {
            self::ROLE_ADMIN => 'role-badge-admin',
            self::ROLE_DOCENTE => 'role-badge-docente',
            self::ROLE_ESTUDIANTE => 'role-badge-estudiante',
            default => '',
        };
    }
}
