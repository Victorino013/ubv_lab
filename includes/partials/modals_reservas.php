<?php
declare(strict_types=1);
?>
<!-- Reserva: crear -->
<div class="modal fade" id="modalNuevaReserva" tabindex="-1" aria-labelledby="tituloNuevaReserva" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php" class="js-submit-once">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="crear_reserva">
                <div class="modal-header">
                    <h2 class="modal-title" id="tituloNuevaReserva">Nueva reserva</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="col-span-2">
                            <label class="form-label" for="nr_usuario">Usuario</label>
                            <?php if ($canAssignOthers): ?>
                                <select class="form-select" id="nr_usuario" name="id_usuario" required>
                                    <?php if (RolePolicy::isAdmin()): ?>
                                        <option value="">Seleccione un usuario</option>
                                    <?php endif; ?>
                                    <?php foreach ($userOptions as $option): ?>
                                        <?php
                                        $isUserBlocked = valor_bool($option['bloqueado']);
                                        $isSelfOption = (int) $option['id_usuario'] === (int) usuario_id();
                                        ?>
                                        <option value="<?= (int) $option['id_usuario'] ?>"<?= $isUserBlocked ? ' disabled' : '' ?><?= RolePolicy::isDocente() && $isSelfOption ? ' selected' : '' ?>>
                                            <?= e($option['cedula'] . ' · ' . $option['nombre'] . ' ' . $option['apellido'] . ' [' . $option['nombre_rol'] . ']' . ($isUserBlocked ? ' (Bloqueado)' : '')) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (RolePolicy::isDocente()): ?>
                                    <div class="form-text">Puede reservar para su propia cuenta o asignar el equipo a un Estudiante activo.</div>
                                <?php endif; ?>
                            <?php else: ?>
                                <input class="form-control" type="text" id="nr_usuario"
                                       value="<?= e(nombre_completo($currentUser) . ' · ' . ($currentUser['cedula'] ?? '')) ?>" readonly>
                                <input type="hidden" name="id_usuario" value="<?= (int) usuario_id() ?>">
                                <div class="form-text">La reserva se asociará a su cuenta (máximo <?= (int) $maxActivasReserva ?> activas simultáneas · hasta <?= (int) $maxDaysReserva ?> días).</div>
                            <?php endif; ?>
                        </div>
                        <div>
                            <label class="form-label" for="nr_equipo">Equipo</label>
                            <select class="form-select" id="nr_equipo" name="id_equipo" required>
                                <option value="">Seleccione un equipo</option>
                                <?php foreach ($equiposOperativos as $option): ?>
                                    <option value="<?= (int) $option['id_equipo'] ?>">
                                        <?= e($option['codigo_inventario'] . ' - ' . $option['nombre_equipo']) ?>
                                    </option>
                                <?php endforeach; ?>
                                <?php foreach ($equiposInoperativos as $option): ?>
                                    <option value="<?= (int) $option['id_equipo'] ?>" disabled>
                                        <?= e($option['codigo_inventario'] . ' - ' . $option['nombre_equipo'] . ' (No disponible - ' . $option['estado'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="nr_materia">Materia</label>
                            <select class="form-select" id="nr_materia" name="id_materia" required>
                                <option value="">Seleccione una materia</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <option value="<?= (int) $subject['id_materia'] ?>">
                                        <?= e($subject['nombre_materia'] . ' · ' . $subject['trayecto']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="nr_seccion">Sección</label>
                            <select class="form-select js-section-select" id="nr_seccion" name="id_seccion" required>
                                <option value="">Seleccione una sección</option>
                                <?php foreach ($sections as $section): ?>
                                    <?php
                                    $tNorm = turno_normalizado($section['turno']);
                                    $tInfo = turno_info($section['turno']);
                                    ?>
                                    <option value="<?= (int) $section['id_seccion'] ?>"
                                            data-turno="<?= e($tNorm) ?>"
                                            data-min="<?= e($tInfo['min'] ?? '07:00') ?>"
                                            data-max="<?= e($tInfo['max'] ?? '22:00') ?>"
                                            data-label="<?= e($tInfo['label'] ?? '') ?>">
                                        <?= e($section['codigo_seccion'] . ' · ' . $tNorm . ' (' . ($tInfo['label'] ?? '') . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="nr_fecha">Fecha de reserva</label>
                            <input class="form-control js-fecha-reserva" type="date" id="nr_fecha" name="fecha_reserva"
                                   min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+' . $maxDaysReserva . ' days')) ?>"
                                   data-max-days="<?= (int) $maxDaysReserva ?>" required>
                            <div class="mt-1 d-none js-fecha-badge-wrap">
                                <span class="date-day-pill js-fecha-badge"></span>
                            </div>
                        </div>
                        <div>
                            <label class="form-label" for="nr_inicio">Hora de inicio</label>
                            <input class="form-control" type="time" id="nr_inicio" name="hora_inicio" required>
                        </div>
                        <div>
                            <label class="form-label" for="nr_fin">Hora de fin</label>
                            <input class="form-control" type="time" id="nr_fin" name="hora_fin" required>
                        </div>
                        <div class="col-span-2 js-turno-hint-wrap d-none">
                            <div class="turno-hint-box">
                                <i class="bi bi-clock-history" aria-hidden="true"></i>
                                <span class="js-turno-label"></span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-primary" type="submit">
                        <i class="bi bi-check2 me-1" aria-hidden="true"></i> Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reserva: editar -->
<div class="modal fade" id="modalEditarReserva" tabindex="-1" aria-labelledby="tituloEditarReserva" aria-hidden="true" data-edit-modal>
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php" class="js-submit-once">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="actualizar_reserva">
                <input type="hidden" name="id_reserva" value="">
                <div class="modal-header">
                    <h2 class="modal-title" id="tituloEditarReserva" data-edit-title>Editar reserva</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="col-span-2">
                            <label class="form-label" for="er_usuario">Usuario</label>
                            <?php if (RolePolicy::isAdmin()): ?>
                                <select class="form-select" id="er_usuario" name="id_usuario" required>
                                    <option value="">Seleccione un usuario</option>
                                    <?php foreach ($userOptions as $option): ?>
                                        <?php
                                        $isUserBlocked = valor_bool($option['bloqueado']);
                                        $userOptionBase = $option['cedula'] . ' · ' . $option['nombre'] . ' ' . $option['apellido'];
                                        ?>
                                        <option value="<?= (int) $option['id_usuario'] ?>"<?= $isUserBlocked ? ' disabled data-blocked="1" data-base-text="' . e($userOptionBase) . '"' : '' ?>>
                                            <?= e($userOptionBase . ($isUserBlocked ? ' (Bloqueado)' : '')) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input class="form-control" type="text" id="er_usuario"
                                       value="<?= e(nombre_completo($currentUser) . ' · ' . ($currentUser['cedula'] ?? '')) ?>" readonly>
                                <input type="hidden" name="id_usuario" value="<?= (int) usuario_id() ?>">
                                <div class="form-text">La reserva permanece asociada a su cuenta.</div>
                            <?php endif; ?>
                        </div>
                        <div>
                            <label class="form-label" for="er_equipo">Equipo</label>
                            <select class="form-select" id="er_equipo" name="id_equipo" required>
                                <option value="">Seleccione un equipo</option>
                                <?php foreach ($equiposOperativos as $option): ?>
                                    <option value="<?= (int) $option['id_equipo'] ?>">
                                        <?= e($option['codigo_inventario'] . ' - ' . $option['nombre_equipo']) ?>
                                    </option>
                                <?php endforeach; ?>
                                <?php foreach ($equiposInoperativos as $option): ?>
                                    <option value="<?= (int) $option['id_equipo'] ?>" disabled data-unavailable="1"
                                            data-base-text="<?= e($option['codigo_inventario'] . ' - ' . $option['nombre_equipo']) ?>"
                                            data-estado="<?= e($option['estado']) ?>">
                                        <?= e($option['codigo_inventario'] . ' - ' . $option['nombre_equipo'] . ' (No disponible - ' . $option['estado'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="er_materia">Materia</label>
                            <select class="form-select" id="er_materia" name="id_materia" required>
                                <option value="">Seleccione una materia</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <option value="<?= (int) $subject['id_materia'] ?>">
                                        <?= e($subject['nombre_materia'] . ' · ' . $subject['trayecto']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="er_seccion">Sección</label>
                            <select class="form-select js-section-select" id="er_seccion" name="id_seccion" required>
                                <option value="">Seleccione una sección</option>
                                <?php foreach ($sections as $section): ?>
                                    <?php
                                    $tNorm = turno_normalizado($section['turno']);
                                    $tInfo = turno_info($section['turno']);
                                    ?>
                                    <option value="<?= (int) $section['id_seccion'] ?>"
                                            data-turno="<?= e($tNorm) ?>"
                                            data-min="<?= e($tInfo['min'] ?? '07:00') ?>"
                                            data-max="<?= e($tInfo['max'] ?? '22:00') ?>"
                                            data-label="<?= e($tInfo['label'] ?? '') ?>">
                                        <?= e($section['codigo_seccion'] . ' · ' . $tNorm . ' (' . ($tInfo['label'] ?? '') . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="er_fecha">Fecha de reserva</label>
                            <input class="form-control js-fecha-reserva" type="date" id="er_fecha" name="fecha_reserva"
                                   min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+' . $maxDaysReserva . ' days')) ?>"
                                   data-max-days="<?= (int) $maxDaysReserva ?>" required>
                            <div class="mt-1 d-none js-fecha-badge-wrap">
                                <span class="date-day-pill js-fecha-badge"></span>
                            </div>
                        </div>
                        <div>
                            <label class="form-label" for="er_inicio">Hora de inicio</label>
                            <input class="form-control" type="time" id="er_inicio" name="hora_inicio" required>
                        </div>
                        <div>
                            <label class="form-label" for="er_fin">Hora de fin</label>
                            <input class="form-control" type="time" id="er_fin" name="hora_fin" required>
                        </div>
                        <div class="col-span-2 js-turno-hint-wrap d-none">
                            <div class="turno-hint-box">
                                <i class="bi bi-clock-history" aria-hidden="true"></i>
                                <span class="js-turno-label"></span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-primary" type="submit">
                        <i class="bi bi-check2 me-1" aria-hidden="true"></i> Guardar cambios
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
