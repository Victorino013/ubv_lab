<?php
declare(strict_types=1);

if (!isset($reservas) || !is_array($reservas)) {
    $reservas = [];
}

if ($reservas === []):
    ?>
    <tr data-reserva-empty>
        <td colspan="7">
            <div class="empty-state">
                <i class="bi bi-calendar2-x" aria-hidden="true"></i>
                <strong>Sin reservas para mostrar</strong>
                <p class="small text-muted mt-1 mb-0">No se encontraron reservas con los filtros aplicados.</p>
            </div>
        </td>
    </tr>
    <?php
else:
    foreach ($reservas as $reservation):
        $record = [
            'id_reserva' => (int) $reservation['id_reserva'],
            'id_usuario' => (int) $reservation['id_usuario'],
            'id_equipo' => (int) $reservation['id_equipo'],
            'id_materia' => (int) $reservation['id_materia'],
            'id_seccion' => (int) $reservation['id_seccion'],
            'id_dia' => (int) $reservation['id_dia'],
            'fecha_reserva' => (string) ($reservation['fecha_reserva'] ?? ''),
            'hora_inicio' => hora_input($reservation['hora_inicio']),
            'hora_fin' => hora_input($reservation['hora_fin']),
            'estado_reserva' => (string) $reservation['estado_reserva'],
        ];
        $isActive = (string) $reservation['estado_reserva'] === 'Activa';
        $canFinishOrCancel = $isActive && RolePolicy::canFinishOrCancelReservation($reservation);
        $canEdit = $isActive && RolePolicy::canEditReservation($reservation);
        $canDelete = RolePolicy::canDeleteReservation($reservation);
        $hasAnyAction = $canFinishOrCancel || $canEdit || $canDelete;
        ?>
        <tr>
            <td><span class="code-chip">#<?= (int) $reservation['id_reserva'] ?></span></td>
            <td>
                <div class="cell-stack">
                    <strong><?= e($reservation['usuario_nombre'] . ' ' . $reservation['usuario_apellido']) ?></strong>
                    <small class="cell-meta">
                        <span class="mono-meta"><?= e($reservation['cedula']) ?></span>
                        <?php if (!empty($reservation['usuario_rol']) && !RolePolicy::isEstudiante()): ?>
                            <span class="meta-sep" aria-hidden="true">·</span>
                            <span class="role-inline <?= e(RolePolicy::roleBadgeClass((string) $reservation['usuario_rol'])) ?>"><?= e($reservation['usuario_rol']) ?></span>
                        <?php endif; ?>
                    </small>
                </div>
            </td>
            <td>
                <div class="cell-stack">
                    <strong><?= e($reservation['nombre_equipo']) ?></strong>
                    <small class="cell-meta">
                        <span class="code-chip"><?= e($reservation['codigo_inventario']) ?></span>
                        <?php if (!empty($reservation['nombre_categoria'])): ?>
                            <span class="meta-sep" aria-hidden="true">·</span>
                            <span><?= e($reservation['nombre_categoria']) ?></span>
                        <?php endif; ?>
                    </small>
                </div>
            </td>
            <td>
                <div class="cell-stack">
                    <strong><?= e($reservation['nombre_materia']) ?></strong>
                    <small class="cell-meta">
                        <span class="mono-meta"><?= e($reservation['codigo_seccion']) ?></span>
                        <span class="meta-sep" aria-hidden="true">·</span>
                        <span class="mono-meta"><?= e($reservation['codigo_materia']) ?></span>
                    </small>
                </div>
            </td>
            <td>
                <div class="cell-stack">
                    <strong><?= e($reservation['nombre_dia'] . ' ' . fecha_corta((string) $reservation['fecha_reserva'])) ?></strong>
                    <small class="cell-time">
                        <i class="bi bi-clock" aria-hidden="true"></i>
                        <span><?= e(rango_horario($reservation['hora_inicio'], $reservation['hora_fin'])) ?></span>
                    </small>
                </div>
            </td>
            <td><?= badge_estado_reserva($reservation['estado_reserva']) ?></td>
            <td>
                <div class="table-actions">
                    <?php if ($hasAnyAction): ?>
                        <?php if ($canFinishOrCancel): ?>
                            <form method="post" action="index.php" data-confirm="¿Finalizar esta reserva y liberar el equipo?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="accion" value="finalizar_reserva">
                                <input type="hidden" name="id_reserva" value="<?= (int) $reservation['id_reserva'] ?>">
                                <button class="btn-table success" type="submit" title="Finalizar reserva" aria-label="Finalizar reserva #<?= (int) $reservation['id_reserva'] ?>">
                                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                </button>
                            </form>
                            <form method="post" action="index.php" data-confirm="¿Cancelar esta reserva y liberar el equipo?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="accion" value="cancelar_reserva">
                                <input type="hidden" name="id_reserva" value="<?= (int) $reservation['id_reserva'] ?>">
                                <button class="btn-table warning" type="submit" title="Cancelar reserva" aria-label="Cancelar reserva #<?= (int) $reservation['id_reserva'] ?>">
                                    <i class="bi bi-x-circle" aria-hidden="true"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canEdit): ?>
                            <button class="btn-table" type="button"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditarReserva"
                                    data-record="<?= json_attr($record) ?>"
                                    data-modal-title="Editar reserva #<?= (int) $reservation['id_reserva'] ?>"
                                    title="Editar reserva" aria-label="Editar reserva #<?= (int) $reservation['id_reserva'] ?>">
                                <i class="bi bi-pencil" aria-hidden="true"></i>
                            </button>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                            <form method="post" action="index.php" data-confirm="¿Eliminar permanentemente esta reserva del historial?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="accion" value="eliminar_reserva">
                                <input type="hidden" name="id_reserva" value="<?= (int) $reservation['id_reserva'] ?>">
                                <button class="btn-table danger" type="submit" title="Eliminar reserva" aria-label="Eliminar reserva #<?= (int) $reservation['id_reserva'] ?>">
                                    <i class="bi bi-trash3" aria-hidden="true"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <button class="btn-table" type="button" disabled
                                title="<?= $isActive ? 'Reserva de otro usuario' : 'Historial protegido (solo lectura)' ?>"
                                aria-label="<?= $isActive ? 'Reserva de otro usuario' : 'Historial protegido' ?>">
                            <i class="bi bi-lock" aria-hidden="true"></i>
                        </button>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php
    endforeach;
endif;
