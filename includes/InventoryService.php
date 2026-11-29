<?php
declare(strict_types=1);

/**
 * InventoryService - Módulo profundo para inventario de equipos, materias y secciones
 */
class InventoryService
{
    /* ============================================================
       EQUIPOS
       ============================================================ */

    public function crearEquipo(array $input, ?array $actor = null): int
    {
        if (!RolePolicy::canManageEquipment($actor)) {
            throw new InvalidArgumentException('Solo un administrador puede gestionar el inventario de equipos.');
        }

        $code = mb_strtoupper(limpiar_texto($input['codigo_inventario'] ?? '', 15), 'UTF-8');
        $name = limpiar_texto($input['nombre_equipo'] ?? '', 80);
        $categoryValue = trim((string) ($input['id_categoria'] ?? ''));
        $categoryId = $categoryValue === '' ? null : (int) $categoryValue;

        if (!codigo_inventario_valido($code)) {
            throw new InvalidArgumentException('El código de inventario debe contener entre 4 y 15 caracteres (mayúsculas, números y guion medio).');
        }

        if (!nombre_equipo_valido($name)) {
            throw new InvalidArgumentException('El nombre del equipo debe contener entre 3 y 80 caracteres permitidos.');
        }

        if ($categoryId !== null && (int) Database::fetchValue(
            'SELECT COUNT(*) FROM categorias_equipo WHERE id_categoria = ?',
            [$categoryId]
        ) === 0) {
            throw new InvalidArgumentException('La categoría seleccionada no existe.');
        }

        if ((int) Database::fetchValue('SELECT COUNT(*) FROM equipos WHERE LOWER(codigo_inventario) = LOWER(?)', [$code]) > 0) {
            throw new InvalidArgumentException('El código de inventario ' . $code . ' ya está registrado en otro equipo.');
        }

        return Database::insertDual('equipos', 'id_equipo', [
            'codigo_inventario' => $code,
            'nombre_equipo' => $name,
            'estado' => 'Disponible',
            'id_categoria' => $categoryId,
        ]);
    }

    public function actualizarEquipo(int $equipmentId, array $input, ?array $actor = null): void
    {
        if (!RolePolicy::canManageEquipment($actor)) {
            throw new InvalidArgumentException('Solo un administrador puede gestionar el inventario de equipos.');
        }

        if ($equipmentId <= 0) {
            throw new InvalidArgumentException('El equipo indicado no es válido.');
        }

        $code = mb_strtoupper(limpiar_texto($input['codigo_inventario'] ?? '', 15), 'UTF-8');
        $name = limpiar_texto($input['nombre_equipo'] ?? '', 80);
        $categoryValue = trim((string) ($input['id_categoria'] ?? ''));
        $categoryId = $categoryValue === '' ? null : (int) $categoryValue;
        $status = limpiar_texto($input['estado'] ?? '', 30);

        if (!codigo_inventario_valido($code)) {
            throw new InvalidArgumentException('El código de inventario debe contener entre 4 y 15 caracteres (mayúsculas, números y guion medio).');
        }

        if (!nombre_equipo_valido($name)) {
            throw new InvalidArgumentException('El nombre del equipo debe contener entre 3 y 80 caracteres permitidos.');
        }

        if ($categoryId !== null && (int) Database::fetchValue(
            'SELECT COUNT(*) FROM categorias_equipo WHERE id_categoria = ?',
            [$categoryId]
        ) === 0) {
            throw new InvalidArgumentException('La categoría seleccionada no existe.');
        }

        $existing = Database::fetchOne(
            'SELECT id_equipo, codigo_inventario, estado FROM equipos WHERE id_equipo = ?',
            [$equipmentId]
        );

        if (!$existing) {
            throw new InvalidArgumentException('El equipo ya no existe.');
        }

        if ((int) Database::fetchValue(
            'SELECT COUNT(*) FROM equipos WHERE LOWER(codigo_inventario) = LOWER(?) AND id_equipo <> ?',
            [$code, $equipmentId]
        ) > 0) {
            throw new InvalidArgumentException('El código de inventario ' . $code . ' ya está registrado en otro equipo.');
        }

        if ($existing['estado'] === 'En uso') {
            throw new InvalidArgumentException(
                "No se puede editar el equipo {$existing['codigo_inventario']} mientras se encuentre 'En uso' en una sesión activa. Finalice o cancele la reserva en curso primero."
            );
        }

        if (!in_array($status, ESTADOS_EQUIPO, true)) {
            throw new InvalidArgumentException('Seleccione un estado de equipo válido.');
        }

        if ($status === 'En uso') {
            throw new InvalidArgumentException("El estado 'En uso' no puede asignarse manualmente; se administra automáticamente mediante las reservas en curso.");
        }

        if (in_array($status, ['Mantenimiento', 'Fuera de servicio'], true)) {
            $pendingActive = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM reservas_laboratorio WHERE id_equipo = ? AND estado_reserva = 'Activa'",
                [$equipmentId]
            );
            if ($pendingActive > 0) {
                throw new InvalidArgumentException(
                    "No se puede cambiar el equipo {$existing['codigo_inventario']} a '{$status}' porque tiene {$pendingActive} reserva(s) activa(s) programada(s). Cancele o reasigne las reservas primero."
                );
            }
        }

        Database::executeDual(
            'UPDATE equipos SET codigo_inventario = ?, nombre_equipo = ?, estado = ?, id_categoria = ?
             WHERE id_equipo = ?',
            [$code, $name, $status, $categoryId, $equipmentId]
        );
    }

    public function eliminarEquipo(int $equipmentId, ?array $actor = null): void
    {
        if (!RolePolicy::canManageEquipment($actor)) {
            throw new InvalidArgumentException('Solo un administrador puede gestionar el inventario de equipos.');
        }

        if ($equipmentId <= 0) {
            throw new InvalidArgumentException('El equipo indicado no es válido.');
        }

        if ((int) Database::fetchValue('SELECT COUNT(*) FROM equipos WHERE id_equipo = ?', [$equipmentId]) === 0) {
            throw new InvalidArgumentException('El equipo ya no existe.');
        }

        if ((int) Database::fetchValue(
            "SELECT COUNT(*) FROM reservas_laboratorio WHERE id_equipo = ? AND estado_reserva = 'Activa'",
            [$equipmentId]
        ) > 0) {
            throw new InvalidArgumentException('No se puede eliminar el equipo porque tiene reservas activas programadas o en curso. Finalice o cancele las reservas primero.');
        }

        $totalReservas = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM reservas_laboratorio WHERE id_equipo = ?',
            [$equipmentId]
        );
        if ($totalReservas > 0) {
            throw new InvalidArgumentException(
                "No se puede eliminar el equipo porque posee {$totalReservas} reserva(s) en el historial. Para inhabilitarlo conservando la trazabilidad, cambie su estado a 'Fuera de servicio'."
            );
        }

        Database::executeDual('DELETE FROM equipos WHERE id_equipo = ?', [$equipmentId]);
    }

    /* ============================================================
       MATERIAS
       ============================================================ */

    public function crearMateria(array $input, ?array $actor = null): int
    {
        if (!RolePolicy::isAdmin($actor)) {
            throw new InvalidArgumentException('Solo un administrador puede gestionar materias.');
        }

        $code = mb_strtoupper(limpiar_texto($input['codigo_materia'] ?? '', 12), 'UTF-8');
        $name = limpiar_texto($input['nombre_materia'] ?? '', 80);
        $trayecto = trayecto_normalizado(limpiar_texto($input['trayecto'] ?? '', 30));

        if (!codigo_materia_valido($code)) {
            throw new InvalidArgumentException('El código de materia debe contener entre 4 y 12 caracteres (mayúsculas, números y guion medio).');
        }

        if (!nombre_materia_valido($name)) {
            throw new InvalidArgumentException('El nombre de la materia debe contener entre 4 y 80 caracteres permitidos.');
        }

        if (!trayecto_valido($trayecto)) {
            throw new InvalidArgumentException('Seleccione un trayecto académico válido.');
        }

        if ((int) Database::fetchValue('SELECT COUNT(*) FROM materias WHERE LOWER(codigo_materia) = LOWER(?)', [$code]) > 0) {
            throw new InvalidArgumentException('El código de materia ' . $code . ' ya se encuentra registrado.');
        }

        return Database::insertDual('materias', 'id_materia', [
            'codigo_materia' => $code,
            'nombre_materia' => $name,
            'trayecto' => $trayecto,
        ]);
    }

    public function actualizarMateria(int $materiaId, array $input, ?array $actor = null): void
    {
        if (!RolePolicy::isAdmin($actor)) {
            throw new InvalidArgumentException('Solo un administrador puede gestionar materias.');
        }

        if ($materiaId <= 0) {
            throw new InvalidArgumentException('La materia indicada no es válida.');
        }

        if ((int) Database::fetchValue('SELECT COUNT(*) FROM materias WHERE id_materia = ?', [$materiaId]) === 0) {
            throw new InvalidArgumentException('La materia ya no existe.');
        }

        $code = mb_strtoupper(limpiar_texto($input['codigo_materia'] ?? '', 12), 'UTF-8');
        $name = limpiar_texto($input['nombre_materia'] ?? '', 80);
        $trayecto = trayecto_normalizado(limpiar_texto($input['trayecto'] ?? '', 30));

        if (!codigo_materia_valido($code)) {
            throw new InvalidArgumentException('El código de materia debe contener entre 4 y 12 caracteres (mayúsculas, números y guion medio).');
        }

        if (!nombre_materia_valido($name)) {
            throw new InvalidArgumentException('El nombre de la materia debe contener entre 4 y 80 caracteres permitidos.');
        }

        if (!trayecto_valido($trayecto)) {
            throw new InvalidArgumentException('Seleccione un trayecto académico válido.');
        }

        if ((int) Database::fetchValue(
            'SELECT COUNT(*) FROM materias WHERE LOWER(codigo_materia) = LOWER(?) AND id_materia <> ?',
            [$code, $materiaId]
        ) > 0) {
            throw new InvalidArgumentException('El código de materia ' . $code . ' ya se encuentra registrado.');
        }

        Database::executeDual(
            'UPDATE materias SET codigo_materia = ?, nombre_materia = ?, trayecto = ? WHERE id_materia = ?',
            [$code, $name, $trayecto, $materiaId]
        );
    }

    public function eliminarMateria(int $materiaId, ?array $actor = null): void
    {
        if (!RolePolicy::isAdmin($actor)) {
            throw new InvalidArgumentException('Solo un administrador puede eliminar materias.');
        }

        if ($materiaId <= 0) {
            throw new InvalidArgumentException('La materia indicada no es válida.');
        }

        if ((int) Database::fetchValue('SELECT COUNT(*) FROM materias WHERE id_materia = ?', [$materiaId]) === 0) {
            throw new InvalidArgumentException('La materia ya no existe.');
        }

        if ((int) Database::fetchValue(
            "SELECT COUNT(*) FROM reservas_laboratorio WHERE id_materia = ? AND estado_reserva = 'Activa'",
            [$materiaId]
        ) > 0) {
            throw new InvalidArgumentException('No se puede eliminar la materia porque tiene reservas activas en curso. Finalice o cancele las reservas primero.');
        }

        $totalReservas = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM reservas_laboratorio WHERE id_materia = ?',
            [$materiaId]
        );
        if ($totalReservas > 0) {
            throw new InvalidArgumentException(
                "No se puede eliminar la materia porque está asociada a {$totalReservas} reserva(s) en el historial del laboratorio."
            );
        }

        Database::executeDual('DELETE FROM materias WHERE id_materia = ?', [$materiaId]);
    }

    /* ============================================================
       SECCIONES
       ============================================================ */

    public function crearSeccion(array $input, ?array $actor = null): int
    {
        if (!RolePolicy::isAdmin($actor)) {
            throw new InvalidArgumentException('Solo un administrador puede gestionar secciones.');
        }

        $code = mb_strtoupper(limpiar_texto($input['codigo_seccion'] ?? '', 12), 'UTF-8');
        $turno = turno_normalizado(limpiar_texto($input['turno'] ?? '', 30));

        if (!codigo_seccion_valido($code)) {
            throw new InvalidArgumentException('El código de sección debe contener entre 4 y 12 caracteres (mayúsculas, números y guion medio).');
        }

        if (!array_key_exists($turno, TURNOS_SECCION)) {
            throw new InvalidArgumentException('Seleccione un turno válido (Mañana, Tarde o Noche).');
        }

        if ((int) Database::fetchValue('SELECT COUNT(*) FROM secciones WHERE LOWER(codigo_seccion) = LOWER(?)', [$code]) > 0) {
            throw new InvalidArgumentException('El código de sección ' . $code . ' ya se encuentra registrado.');
        }

        return Database::insertDual('secciones', 'id_seccion', [
            'codigo_seccion' => $code,
            'turno' => $turno,
        ]);
    }

    public function actualizarSeccion(int $seccionId, array $input, ?array $actor = null): void
    {
        if (!RolePolicy::isAdmin($actor)) {
            throw new InvalidArgumentException('Solo un administrador puede gestionar secciones.');
        }

        if ($seccionId <= 0) {
            throw new InvalidArgumentException('La sección indicada no es válida.');
        }

        $existing = Database::fetchOne(
            'SELECT id_seccion, codigo_seccion, turno FROM secciones WHERE id_seccion = ?',
            [$seccionId]
        );
        if (!$existing) {
            throw new InvalidArgumentException('La sección ya no existe.');
        }

        $code = mb_strtoupper(limpiar_texto($input['codigo_seccion'] ?? '', 12), 'UTF-8');
        $turno = turno_normalizado(limpiar_texto($input['turno'] ?? '', 30));

        if (!codigo_seccion_valido($code)) {
            throw new InvalidArgumentException('El código de sección debe contener entre 4 y 12 caracteres (mayúsculas, números y guion medio).');
        }

        if (!array_key_exists($turno, TURNOS_SECCION)) {
            throw new InvalidArgumentException('Seleccione un turno válido (Mañana, Tarde o Noche).');
        }

        if ((int) Database::fetchValue(
            'SELECT COUNT(*) FROM secciones WHERE LOWER(codigo_seccion) = LOWER(?) AND id_seccion <> ?',
            [$code, $seccionId]
        ) > 0) {
            throw new InvalidArgumentException('El código de sección ' . $code . ' ya se encuentra registrado.');
        }

        $turnoActual = turno_normalizado((string) $existing['turno']);
        if ($turnoActual !== $turno) {
            $turnoInfo = turno_info($turno);
            if ($turnoInfo !== null) {
                $conflictivas = (int) Database::fetchValue(
                    "SELECT COUNT(*)
                     FROM reservas_laboratorio
                     WHERE id_seccion = ?
                       AND estado_reserva = 'Activa'
                       AND (hora_inicio < ? OR hora_fin > ?)",
                    [$seccionId, $turnoInfo['inicio'], $turnoInfo['fin']]
                );
                if ($conflictivas > 0) {
                    throw new InvalidArgumentException(
                        "No se puede cambiar la sección {$existing['codigo_seccion']} al turno {$turno} ({$turnoInfo['label']}) porque tiene {$conflictivas} reserva(s) activa(s) fuera de ese horario. Finalice, cancele o reprograme dichas reservas primero."
                    );
                }
            }
        }

        Database::executeDual(
            'UPDATE secciones SET codigo_seccion = ?, turno = ? WHERE id_seccion = ?',
            [$code, $turno, $seccionId]
        );
    }

    public function eliminarSeccion(int $seccionId, ?array $actor = null): void
    {
        if (!RolePolicy::isAdmin($actor)) {
            throw new InvalidArgumentException('Solo un administrador puede eliminar secciones.');
        }

        if ($seccionId <= 0) {
            throw new InvalidArgumentException('La sección indicada no es válida.');
        }

        if ((int) Database::fetchValue('SELECT COUNT(*) FROM secciones WHERE id_seccion = ?', [$seccionId]) === 0) {
            throw new InvalidArgumentException('La sección ya no existe.');
        }

        if ((int) Database::fetchValue(
            "SELECT COUNT(*) FROM reservas_laboratorio WHERE id_seccion = ? AND estado_reserva = 'Activa'",
            [$seccionId]
        ) > 0) {
            throw new InvalidArgumentException('No se puede eliminar la sección porque tiene reservas activas en curso. Finalice o cancele las reservas primero.');
        }

        $totalReservas = (int) Database::fetchValue(
            'SELECT COUNT(*) FROM reservas_laboratorio WHERE id_seccion = ?',
            [$seccionId]
        );
        if ($totalReservas > 0) {
            throw new InvalidArgumentException(
                "No se puede eliminar la sección porque está asociada a {$totalReservas} reserva(s) en el historial del laboratorio."
            );
        }

        Database::executeDual('DELETE FROM secciones WHERE id_seccion = ?', [$seccionId]);
    }
}
