<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/Database.php';

final class PortalRepository
{
    private PDO $pdo;
    private string $engine;

    public function __construct(?string $engine = null)
    {
        $this->engine = $engine !== null && in_array($engine, ['mysql', 'postgres'], true)
            ? $engine
            : Database::readEngine();

        $this->pdo = Database::connection($this->engine);
    }

    public function engine(): string
    {
        return $this->engine;
    }

    public function engineLabel(): string
    {
        return motor_etiqueta($this->engine);
    }

    public function kpis(?array $actor = null): array
    {
        $actor ??= current_user();
        $scope = $actor ? RolePolicy::reservationScope($actor) : 'all';
        $actorId = (int) ($actor['id'] ?? 0);

        $eqSub = "SELECT
                COUNT(*) AS equipos_total,
                COALESCE(SUM(CASE WHEN estado = 'Disponible' THEN 1 ELSE 0 END), 0) AS equipos_disponibles,
                COALESCE(SUM(CASE WHEN estado = 'En uso' THEN 1 ELSE 0 END), 0) AS equipos_en_uso,
                COALESCE(SUM(CASE WHEN estado = 'Mantenimiento' THEN 1 ELSE 0 END), 0) AS equipos_mantenimiento,
                COALESCE(SUM(CASE WHEN estado = 'Fuera de servicio' THEN 1 ELSE 0 END), 0) AS equipos_fuera_servicio
            FROM equipos";

        $catSub = "SELECT COUNT(*) AS categorias_total FROM categorias_equipo";

        if ($scope === 'own' && $actorId > 0) {
            $sql = "SELECT
                    eq.equipos_total, eq.equipos_disponibles, eq.equipos_en_uso,
                    eq.equipos_mantenimiento, eq.equipos_fuera_servicio,
                    cat.categorias_total,
                    res.reservas_total, res.reservas_activas, res.finalizadas_total,
                    0 AS usuarios_total, 0 AS usuarios_activos
                FROM ({$eqSub}) eq
                CROSS JOIN ({$catSub}) cat
                CROSS JOIN (
                    SELECT
                        COUNT(*) AS reservas_total,
                        COALESCE(SUM(CASE WHEN estado_reserva = 'Activa' THEN 1 ELSE 0 END), 0) AS reservas_activas,
                        COALESCE(SUM(CASE WHEN estado_reserva = 'Finalizada' THEN 1 ELSE 0 END), 0) AS finalizadas_total
                    FROM reservas_laboratorio
                    WHERE id_usuario = ?
                ) res";
            $row = Database::fetchOne($sql, [$actorId], $this->engine) ?? [];
        } elseif ($scope === 'docente' && $actorId > 0) {
            $sql = "SELECT
                    eq.equipos_total, eq.equipos_disponibles, eq.equipos_en_uso,
                    eq.equipos_mantenimiento, eq.equipos_fuera_servicio,
                    cat.categorias_total,
                    res.reservas_total, res.reservas_activas, res.finalizadas_total,
                    usr.usuarios_total, usr.usuarios_activos
                FROM ({$eqSub}) eq
                CROSS JOIN ({$catSub}) cat
                CROSS JOIN (
                    SELECT
                        COUNT(*) AS reservas_total,
                        COALESCE(SUM(CASE WHEN r.estado_reserva = 'Activa' THEN 1 ELSE 0 END), 0) AS reservas_activas,
                        COALESCE(SUM(CASE WHEN r.estado_reserva = 'Finalizada' THEN 1 ELSE 0 END), 0) AS finalizadas_total
                    FROM reservas_laboratorio r
                    INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
                    INNER JOIN roles rol ON rol.id_rol = u.id_rol
                    WHERE r.id_usuario = ? OR LOWER(rol.nombre_rol) = 'estudiante'
                ) res
                CROSS JOIN (
                    SELECT
                        COUNT(*) AS usuarios_total,
                        COALESCE(SUM(CASE WHEN u.bloqueado = FALSE THEN 1 ELSE 0 END), 0) AS usuarios_activos
                    FROM usuarios u
                    INNER JOIN roles rol ON rol.id_rol = u.id_rol
                    WHERE LOWER(rol.nombre_rol) = 'estudiante'
                ) usr";
            $row = Database::fetchOne($sql, [$actorId], $this->engine) ?? [];
        } else {
            $sql = "SELECT
                    eq.equipos_total, eq.equipos_disponibles, eq.equipos_en_uso,
                    eq.equipos_mantenimiento, eq.equipos_fuera_servicio,
                    cat.categorias_total,
                    res.reservas_total, res.reservas_activas, res.finalizadas_total,
                    usr.usuarios_total, usr.usuarios_activos
                FROM ({$eqSub}) eq
                CROSS JOIN ({$catSub}) cat
                CROSS JOIN (
                    SELECT
                        COUNT(*) AS reservas_total,
                        COALESCE(SUM(CASE WHEN estado_reserva = 'Activa' THEN 1 ELSE 0 END), 0) AS reservas_activas,
                        COALESCE(SUM(CASE WHEN estado_reserva = 'Finalizada' THEN 1 ELSE 0 END), 0) AS finalizadas_total
                    FROM reservas_laboratorio
                ) res
                CROSS JOIN (
                    SELECT
                        COUNT(*) AS usuarios_total,
                        COALESCE(SUM(CASE WHEN bloqueado = FALSE THEN 1 ELSE 0 END), 0) AS usuarios_activos
                    FROM usuarios
                ) usr";
            $row = $this->pdo->query($sql)->fetch() ?: [];
        }

        return [
            'usuarios_total' => (int) ($row['usuarios_total'] ?? 0),
            'usuarios_activos' => (int) ($row['usuarios_activos'] ?? 0),
            'equipos_total' => (int) ($row['equipos_total'] ?? 0),
            'equipos_disponibles' => (int) ($row['equipos_disponibles'] ?? 0),
            'equipos_en_uso' => (int) ($row['equipos_en_uso'] ?? 0),
            'equipos_mantenimiento' => (int) ($row['equipos_mantenimiento'] ?? 0),
            'equipos_fuera_servicio' => (int) ($row['equipos_fuera_servicio'] ?? 0),
            'reservas_total' => (int) ($row['reservas_total'] ?? 0),
            'reservas_activas' => (int) ($row['reservas_activas'] ?? 0),
            'finalizadas_total' => (int) ($row['finalizadas_total'] ?? 0),
            'categorias_total' => (int) ($row['categorias_total'] ?? 0),
        ];
    }

    public function reservas(array $filters = [], ?array $actor = null): array
    {
        $actor ??= current_user();
        $scope = $actor ? RolePolicy::reservationScope($actor) : 'all';
        $actorId = (int) ($actor['id'] ?? 0);

        $filters = limpiar_filtros_reserva($filters);
        $conditions = [];
        $params = [];

        if ($scope === 'own' && $actorId > 0) {
            $conditions[] = 'r.id_usuario = ?';
            $params[] = $actorId;
        } elseif ($scope === 'docente' && $actorId > 0) {
            $conditions[] = "(r.id_usuario = ? OR LOWER(rol.nombre_rol) = 'estudiante')";
            $params[] = $actorId;
        }

        if ($filters['cedula'] !== '' && $scope !== 'own') {
            $conditions[] = 'LOWER(u.cedula) LIKE LOWER(?)';
            $params[] = '%' . $filters['cedula'] . '%';
        }

        if ($filters['nombre'] !== '' && $scope !== 'own') {
            $conditions[] = "LOWER(CONCAT(u.nombre, ' ', u.apellido)) LIKE LOWER(?)";
            $params[] = '%' . $filters['nombre'] . '%';
        }

        if ($filters['categoria'] !== '') {
            $conditions[] = "LOWER(COALESCE(c.nombre_categoria, '')) LIKE LOWER(?)";
            $params[] = '%' . $filters['categoria'] . '%';
        }

        if ($filters['materia'] !== '') {
            $conditions[] = 'LOWER(m.nombre_materia) LIKE LOWER(?)';
            $params[] = '%' . $filters['materia'] . '%';
        }

        if ($filters['dia'] !== '') {
            $conditions[] = 'LOWER(d.nombre_dia) LIKE LOWER(?)';
            $params[] = '%' . $filters['dia'] . '%';
        }

        if ($filters['seccion'] !== '') {
            $conditions[] = 'LOWER(s.codigo_seccion) LIKE LOWER(?)';
            $params[] = '%' . $filters['seccion'] . '%';
        }

        if ($filters['estado'] !== '') {
            $conditions[] = 'LOWER(r.estado_reserva) = LOWER(?)';
            $params[] = $filters['estado'];
        }

        $where = $conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '';

        $sql = "
            SELECT
                r.id_reserva,
                r.id_usuario,
                u.cedula,
                u.nombre AS usuario_nombre,
                u.apellido AS usuario_apellido,
                rol.nombre_rol AS usuario_rol,
                r.id_equipo,
                e.codigo_inventario,
                e.nombre_equipo,
                c.id_categoria,
                c.nombre_categoria,
                r.id_materia,
                m.codigo_materia,
                m.nombre_materia,
                r.id_seccion,
                s.codigo_seccion,
                s.turno,
                r.id_dia,
                d.nombre_dia,
                r.fecha_reserva,
                r.hora_inicio,
                r.hora_fin,
                r.estado_reserva
            FROM reservas_laboratorio r
            INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
            INNER JOIN roles rol ON rol.id_rol = u.id_rol
            INNER JOIN equipos e ON e.id_equipo = r.id_equipo
            LEFT JOIN categorias_equipo c ON c.id_categoria = e.id_categoria
            INNER JOIN materias m ON m.id_materia = r.id_materia
            INNER JOIN secciones s ON s.id_seccion = r.id_seccion
            INNER JOIN dias_semana d ON d.id_dia = r.id_dia
            {$where}
            ORDER BY r.id_reserva DESC
        ";

        return Database::fetchAll($sql, $params, $this->engine);
    }

    public function equipos(): array
    {
        $sql = "
            SELECT
                e.id_equipo,
                e.codigo_inventario,
                e.nombre_equipo,
                e.estado,
                e.id_categoria,
                c.nombre_categoria,
                (SELECT COUNT(*) FROM reservas_laboratorio r WHERE r.id_equipo = e.id_equipo) AS total_reservas
            FROM equipos e
            LEFT JOIN categorias_equipo c ON c.id_categoria = e.id_categoria
            ORDER BY e.codigo_inventario
        ";

        return $this->pdo->query($sql)->fetchAll();
    }

    public function usuarios(?array $actor = null): array
    {
        $actor ??= current_user();
        $scope = $actor ? RolePolicy::directoryScope($actor) : 'all';

        if ($scope === 'none') {
            return [];
        }

        $where = $scope === 'estudiantes' ? "WHERE LOWER(r.nombre_rol) = 'estudiante'" : '';

        $sql = "
            SELECT
                u.id_usuario,
                u.cedula,
                u.nombre,
                u.apellido,
                u.correo,
                u.telefono,
                u.id_rol,
                u.intentos_fallidos,
                u.bloqueado,
                u.creado_en,
                r.nombre_rol,
                cu.color_tema,
                (SELECT COUNT(*) FROM reservas_laboratorio rv WHERE rv.id_usuario = u.id_usuario) AS total_reservas
            FROM usuarios u
            INNER JOIN roles r ON r.id_rol = u.id_rol
            LEFT JOIN configuracion_usuario cu ON cu.id_usuario = u.id_usuario
            {$where}
            ORDER BY u.apellido, u.nombre
        ";

        return $this->pdo->query($sql)->fetchAll();
    }

    /**
     * Carga roles, categorías y días de la semana en una sola consulta UNION ALL
     * (1 viaje de red en lugar de 3).
     *
     * @return array{roles: array, categorias: array, dias: array}
     */
    public function catalogosBase(): array
    {
        $sql = "
            SELECT 'rol' AS tipo, id_rol AS id, nombre_rol AS nombre FROM roles
            UNION ALL
            SELECT 'categoria' AS tipo, id_categoria AS id, nombre_categoria AS nombre FROM categorias_equipo
            UNION ALL
            SELECT 'dia' AS tipo, id_dia AS id, nombre_dia AS nombre FROM dias_semana
        ";

        $rows = $this->pdo->query($sql)->fetchAll();
        $roles = [];
        $categorias = [];
        $dias = [];

        foreach ($rows as $row) {
            $tipo = (string) ($row['tipo'] ?? '');
            $id = (int) ($row['id'] ?? 0);
            $nombre = (string) ($row['nombre'] ?? '');

            if ($tipo === 'rol') {
                $roles[] = ['id_rol' => $id, 'nombre_rol' => $nombre];
            } elseif ($tipo === 'categoria') {
                $categorias[] = ['id_categoria' => $id, 'nombre_categoria' => $nombre];
            } elseif ($tipo === 'dia') {
                $dias[] = ['id_dia' => $id, 'nombre_dia' => $nombre];
            }
        }

        usort($roles, static fn (array $a, array $b): int => strcasecmp($a['nombre_rol'], $b['nombre_rol']));
        usort($categorias, static fn (array $a, array $b): int => strcasecmp($a['nombre_categoria'], $b['nombre_categoria']));
        usort($dias, static fn (array $a, array $b): int => $a['id_dia'] <=> $b['id_dia']);

        return [
            'roles' => $roles,
            'categorias' => $categorias,
            'dias' => $dias,
        ];
    }

    public function roles(): array
    {
        return $this->pdo->query('SELECT id_rol, nombre_rol FROM roles ORDER BY nombre_rol')->fetchAll();
    }

    public function categorias(): array
    {
        return $this->pdo->query('SELECT id_categoria, nombre_categoria FROM categorias_equipo ORDER BY nombre_categoria')->fetchAll();
    }

    public function materias(): array
    {
        $sql = "
            SELECT m.id_materia, m.codigo_materia, m.nombre_materia, m.trayecto,
                   (SELECT COUNT(*) FROM reservas_laboratorio r WHERE r.id_materia = m.id_materia) AS total_reservas
            FROM materias m
            ORDER BY m.codigo_materia
        ";

        return $this->pdo->query($sql)->fetchAll();
    }

    public function secciones(): array
    {
        $sql = "
            SELECT s.id_seccion, s.codigo_seccion, s.turno,
                   (SELECT COUNT(*) FROM reservas_laboratorio r WHERE r.id_seccion = s.id_seccion) AS total_reservas
            FROM secciones s
            ORDER BY s.codigo_seccion
        ";

        return $this->pdo->query($sql)->fetchAll();
    }

    public function dias(): array
    {
        return $this->pdo->query('SELECT id_dia, nombre_dia FROM dias_semana ORDER BY id_dia')->fetchAll();
    }

    public function usuariosOpciones(?array $actor = null): array
    {
        $actor ??= current_user();
        $scope = $actor ? RolePolicy::reservationScope($actor) : 'all';
        $actorId = (int) ($actor['id'] ?? 0);

        if ($scope === 'own') {
            return [];
        }

        if ($scope === 'docente' && $actorId > 0) {
            return Database::fetchAll(
                "SELECT u.id_usuario, u.cedula, u.nombre, u.apellido, u.bloqueado, r.nombre_rol
                 FROM usuarios u
                 INNER JOIN roles r ON r.id_rol = u.id_rol
                 WHERE u.id_usuario = ? OR LOWER(r.nombre_rol) = 'estudiante'
                 ORDER BY CASE WHEN u.id_usuario = ? THEN 0 ELSE 1 END, u.apellido, u.nombre",
                [$actorId, $actorId],
                $this->engine
            );
        }

        $sql = "
            SELECT u.id_usuario, u.cedula, u.nombre, u.apellido, u.bloqueado, r.nombre_rol
            FROM usuarios u
            INNER JOIN roles r ON r.id_rol = u.id_rol
            ORDER BY u.apellido, u.nombre
        ";

        return $this->pdo->query($sql)->fetchAll();
    }

    public function equiposOpciones(): array
    {
        $sql = "
            SELECT e.id_equipo, e.codigo_inventario, e.nombre_equipo, e.estado
            FROM equipos e
            ORDER BY e.codigo_inventario
        ";

        return $this->pdo->query($sql)->fetchAll();
    }

    public function joinSql(string $type, ?array $actor = null): string
    {
        return $this->joinQuerySpec($type, $actor)['sql'];
    }

    public function joinRows(string $type, ?array $actor = null): array
    {
        $spec = $this->joinQuerySpec($type, $actor);

        return Database::fetchAll($spec['sql'], $spec['params'], $this->engine);
    }

    private function joinQuerySpec(string $type, ?array $actor = null): array
    {
        $actor ??= current_user();
        $scope = $actor ? RolePolicy::reservationScope($actor) : 'all';
        $actorId = (int) ($actor['id'] ?? 0);

        if ($type === 'inner') {
            if ($scope === 'docente' && $actorId > 0) {
                return [
                    'sql' => "SELECT
    r.id_reserva,
    u.cedula,
    CONCAT(u.nombre, ' ', u.apellido) AS nombre_usuario,
    e.codigo_inventario,
    e.nombre_equipo,
    c.nombre_categoria,
    m.nombre_materia,
    d.nombre_dia,
    s.codigo_seccion,
    r.hora_inicio,
    r.hora_fin,
    r.estado_reserva
FROM reservas_laboratorio r
INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
INNER JOIN roles rol ON rol.id_rol = u.id_rol
INNER JOIN equipos e ON e.id_equipo = r.id_equipo
INNER JOIN categorias_equipo c ON c.id_categoria = e.id_categoria
INNER JOIN materias m ON m.id_materia = r.id_materia
INNER JOIN secciones s ON s.id_seccion = r.id_seccion
INNER JOIN dias_semana d ON d.id_dia = r.id_dia
WHERE r.id_usuario = ? OR LOWER(rol.nombre_rol) = 'estudiante'
ORDER BY r.id_reserva DESC",
                    'params' => [$actorId],
                ];
            }

            if ($scope === 'own' && $actorId > 0) {
                return [
                    'sql' => "SELECT
    r.id_reserva,
    u.cedula,
    CONCAT(u.nombre, ' ', u.apellido) AS nombre_usuario,
    e.codigo_inventario,
    e.nombre_equipo,
    c.nombre_categoria,
    m.nombre_materia,
    d.nombre_dia,
    s.codigo_seccion,
    r.hora_inicio,
    r.hora_fin,
    r.estado_reserva
FROM reservas_laboratorio r
INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
INNER JOIN equipos e ON e.id_equipo = r.id_equipo
INNER JOIN categorias_equipo c ON c.id_categoria = e.id_categoria
INNER JOIN materias m ON m.id_materia = r.id_materia
INNER JOIN secciones s ON s.id_seccion = r.id_seccion
INNER JOIN dias_semana d ON d.id_dia = r.id_dia
WHERE r.id_usuario = ?
ORDER BY r.id_reserva DESC",
                    'params' => [$actorId],
                ];
            }

            return [
                'sql' => "SELECT
    r.id_reserva,
    u.cedula,
    CONCAT(u.nombre, ' ', u.apellido) AS nombre_usuario,
    e.codigo_inventario,
    e.nombre_equipo,
    c.nombre_categoria,
    m.nombre_materia,
    d.nombre_dia,
    s.codigo_seccion,
    r.hora_inicio,
    r.hora_fin,
    r.estado_reserva
FROM reservas_laboratorio r
INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
INNER JOIN equipos e ON e.id_equipo = r.id_equipo
INNER JOIN categorias_equipo c ON c.id_categoria = e.id_categoria
INNER JOIN materias m ON m.id_materia = r.id_materia
INNER JOIN secciones s ON s.id_seccion = r.id_seccion
INNER JOIN dias_semana d ON d.id_dia = r.id_dia
ORDER BY r.id_reserva DESC",
                'params' => [],
            ];
        }

        if ($type === 'left') {
            if ($scope === 'docente' && $actorId > 0) {
                return [
                    'sql' => "SELECT
    u.cedula,
    CONCAT(u.nombre, ' ', u.apellido) AS nombre_usuario,
    u.correo,
    r.id_reserva,
    e.codigo_inventario,
    e.nombre_equipo,
    m.nombre_materia,
    d.nombre_dia,
    r.hora_inicio,
    r.hora_fin,
    r.estado_reserva
FROM usuarios u
INNER JOIN roles rol ON rol.id_rol = u.id_rol
LEFT JOIN reservas_laboratorio r ON r.id_usuario = u.id_usuario
LEFT JOIN equipos e ON e.id_equipo = r.id_equipo
LEFT JOIN materias m ON m.id_materia = r.id_materia
LEFT JOIN dias_semana d ON d.id_dia = r.id_dia
WHERE u.id_usuario = ? OR LOWER(rol.nombre_rol) = 'estudiante'
ORDER BY u.apellido, u.nombre, r.id_reserva",
                    'params' => [$actorId],
                ];
            }

            if ($scope === 'own' && $actorId > 0) {
                return [
                    'sql' => "SELECT
    u.cedula,
    CONCAT(u.nombre, ' ', u.apellido) AS nombre_usuario,
    u.correo,
    r.id_reserva,
    e.codigo_inventario,
    e.nombre_equipo,
    m.nombre_materia,
    d.nombre_dia,
    r.hora_inicio,
    r.hora_fin,
    r.estado_reserva
FROM usuarios u
LEFT JOIN reservas_laboratorio r ON r.id_usuario = u.id_usuario
LEFT JOIN equipos e ON e.id_equipo = r.id_equipo
LEFT JOIN materias m ON m.id_materia = r.id_materia
LEFT JOIN dias_semana d ON d.id_dia = r.id_dia
WHERE u.id_usuario = ?
ORDER BY u.apellido, u.nombre, r.id_reserva",
                    'params' => [$actorId],
                ];
            }

            return [
                'sql' => "SELECT
    u.cedula,
    CONCAT(u.nombre, ' ', u.apellido) AS nombre_usuario,
    u.correo,
    r.id_reserva,
    e.codigo_inventario,
    e.nombre_equipo,
    m.nombre_materia,
    d.nombre_dia,
    r.hora_inicio,
    r.hora_fin,
    r.estado_reserva
FROM usuarios u
LEFT JOIN reservas_laboratorio r ON r.id_usuario = u.id_usuario
LEFT JOIN equipos e ON e.id_equipo = r.id_equipo
LEFT JOIN materias m ON m.id_materia = r.id_materia
LEFT JOIN dias_semana d ON d.id_dia = r.id_dia
ORDER BY u.apellido, u.nombre, r.id_reserva",
                'params' => [],
            ];
        }

        if ($type === 'right') {
            if ($scope === 'docente' && $actorId > 0) {
                return [
                    'sql' => "SELECT
    r.id_reserva,
    u.cedula,
    CASE WHEN u.id_usuario IS NULL THEN NULL ELSE CONCAT(u.nombre, ' ', u.apellido) END AS nombre_usuario,
    d.nombre_dia AS dia,
    r.estado_reserva,
    e.codigo_inventario,
    e.nombre_equipo,
    c.nombre_categoria AS categoria,
    e.estado AS estado_equipo
FROM (
    SELECT r0.id_reserva, r0.id_equipo, r0.id_usuario, r0.id_dia, r0.estado_reserva
    FROM reservas_laboratorio r0
    INNER JOIN usuarios u0 ON u0.id_usuario = r0.id_usuario
    INNER JOIN roles rol0 ON rol0.id_rol = u0.id_rol
    WHERE r0.id_usuario = ? OR LOWER(rol0.nombre_rol) = 'estudiante'
) r
INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
INNER JOIN dias_semana d ON d.id_dia = r.id_dia
RIGHT JOIN equipos e ON e.id_equipo = r.id_equipo
LEFT JOIN categorias_equipo c ON c.id_categoria = e.id_categoria
ORDER BY e.codigo_inventario, r.id_reserva",
                    'params' => [$actorId],
                ];
            }

            if ($scope === 'own' && $actorId > 0) {
                return [
                    'sql' => "SELECT
    r.id_reserva,
    u.cedula,
    CASE WHEN u.id_usuario IS NULL THEN NULL ELSE CONCAT(u.nombre, ' ', u.apellido) END AS nombre_usuario,
    d.nombre_dia AS dia,
    r.estado_reserva,
    e.codigo_inventario,
    e.nombre_equipo,
    c.nombre_categoria AS categoria,
    e.estado AS estado_equipo
FROM (
    SELECT r0.id_reserva, r0.id_equipo, r0.id_usuario, r0.id_dia, r0.estado_reserva
    FROM reservas_laboratorio r0
    WHERE r0.id_usuario = ?
) r
INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
INNER JOIN dias_semana d ON d.id_dia = r.id_dia
RIGHT JOIN equipos e ON e.id_equipo = r.id_equipo
LEFT JOIN categorias_equipo c ON c.id_categoria = e.id_categoria
ORDER BY e.codigo_inventario, r.id_reserva",
                    'params' => [$actorId],
                ];
            }

            return [
                'sql' => "SELECT
    r.id_reserva,
    u.cedula,
    CASE WHEN u.id_usuario IS NULL THEN NULL ELSE CONCAT(u.nombre, ' ', u.apellido) END AS nombre_usuario,
    d.nombre_dia AS dia,
    r.estado_reserva,
    e.codigo_inventario,
    e.nombre_equipo,
    c.nombre_categoria AS categoria,
    e.estado AS estado_equipo
FROM reservas_laboratorio r
INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
INNER JOIN dias_semana d ON d.id_dia = r.id_dia
RIGHT JOIN equipos e ON e.id_equipo = r.id_equipo
LEFT JOIN categorias_equipo c ON c.id_categoria = e.id_categoria
ORDER BY e.codigo_inventario, r.id_reserva",
                'params' => [],
            ];
        }

        if ($type === 'cross') {
            return [
                'sql' => "SELECT
    s.codigo_seccion,
    s.turno,
    d.nombre_dia AS dia
FROM secciones s
CROSS JOIN dias_semana d
ORDER BY s.codigo_seccion, d.id_dia",
                'params' => [],
            ];
        }

        throw new InvalidArgumentException('Tipo de JOIN no válido.');
    }
}
