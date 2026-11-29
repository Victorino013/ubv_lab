<?php
declare(strict_types=1);

if (!RolePolicy::isAdmin()) {
    return;
}
?>
<!-- Materia: Crear -->
<div class="modal fade" id="modalNuevaMateria" tabindex="-1" aria-labelledby="tituloNuevaMateria" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php" class="js-submit-once">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="crear_materia">
                <div class="modal-header">
                    <h2 class="modal-title" id="tituloNuevaMateria">Nueva materia</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div>
                            <label class="form-label" for="nm_codigo">Código</label>
                            <input class="form-control" type="text" id="nm_codigo" name="codigo_materia" required
                                   minlength="4" maxlength="12" pattern="[A-Z0-9-]{4,12}" placeholder="PRG-201">
                        </div>
                        <div>
                            <label class="form-label" for="nm_trayecto">Trayecto académico</label>
                            <select class="form-select" id="nm_trayecto" name="trayecto" required>
                                <option value="">Seleccione un trayecto</option>
                                <?php foreach (TRAYECTOS_ACADEMICOS as $trayectoOpt): ?>
                                    <option value="<?= e($trayectoOpt) ?>"><?= e($trayectoOpt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="form-label" for="nm_nombre">Nombre de la materia</label>
                            <input class="form-control" type="text" id="nm_nombre" name="nombre_materia" required
                                   minlength="4" maxlength="80" placeholder="Programación II">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1" aria-hidden="true"></i> Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Materia: Editar -->
<div class="modal fade" id="modalEditarMateria" tabindex="-1" aria-labelledby="tituloEditarMateria" aria-hidden="true" data-edit-modal>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php" class="js-submit-once">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="actualizar_materia">
                <input type="hidden" name="id_materia" value="">
                <div class="modal-header">
                    <h2 class="modal-title" id="tituloEditarMateria" data-edit-title>Editar materia</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div>
                            <label class="form-label" for="em_codigo">Código</label>
                            <input class="form-control" type="text" id="em_codigo" name="codigo_materia" required
                                   minlength="4" maxlength="12" pattern="[A-Z0-9-]{4,12}">
                        </div>
                        <div>
                            <label class="form-label" for="em_trayecto">Trayecto académico</label>
                            <select class="form-select" id="em_trayecto" name="trayecto" required>
                                <option value="">Seleccione un trayecto</option>
                                <?php foreach (TRAYECTOS_ACADEMICOS as $trayectoOpt): ?>
                                    <option value="<?= e($trayectoOpt) ?>"><?= e($trayectoOpt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="form-label" for="em_nombre">Nombre de la materia</label>
                            <input class="form-control" type="text" id="em_nombre" name="nombre_materia" required
                                   minlength="4" maxlength="80">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1" aria-hidden="true"></i> Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Sección: Crear -->
<div class="modal fade" id="modalNuevaSeccion" tabindex="-1" aria-labelledby="tituloNuevaSeccion" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php" class="js-submit-once">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="crear_seccion">
                <div class="modal-header">
                    <h2 class="modal-title" id="tituloNuevaSeccion">Nueva sección</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div>
                            <label class="form-label" for="ns_codigo">Código de sección</label>
                            <input class="form-control" type="text" id="ns_codigo" name="codigo_seccion" required
                                   minlength="4" maxlength="12" pattern="[A-Z0-9-]{4,12}" placeholder="SEC-04">
                        </div>
                        <div>
                            <label class="form-label" for="ns_turno">Turno</label>
                            <select class="form-select" id="ns_turno" name="turno" required>
                                <?php foreach (TURNOS_SECCION as $tKey => $tConf): ?>
                                    <?php $tDisplay = turno_info($tKey)['label'] ?? $tConf['label']; ?>
                                    <option value="<?= e($tKey) ?>"><?= e($tKey . ' (' . $tDisplay . ')') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1" aria-hidden="true"></i> Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Sección: Editar -->
<div class="modal fade" id="modalEditarSeccion" tabindex="-1" aria-labelledby="tituloEditarSeccion" aria-hidden="true" data-edit-modal>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php" class="js-submit-once">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="actualizar_seccion">
                <input type="hidden" name="id_seccion" value="">
                <div class="modal-header">
                    <h2 class="modal-title" id="tituloEditarSeccion" data-edit-title>Editar sección</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div>
                            <label class="form-label" for="es_codigo">Código de sección</label>
                            <input class="form-control" type="text" id="es_codigo" name="codigo_seccion" required
                                   minlength="4" maxlength="12" pattern="[A-Z0-9-]{4,12}">
                        </div>
                        <div>
                            <label class="form-label" for="es_turno">Turno</label>
                            <select class="form-select" id="es_turno" name="turno" required>
                                <?php foreach (TURNOS_SECCION as $tKey => $tConf): ?>
                                    <?php $tDisplay = turno_info($tKey)['label'] ?? $tConf['label']; ?>
                                    <option value="<?= e($tKey) ?>"><?= e($tKey . ' (' . $tDisplay . ')') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1" aria-hidden="true"></i> Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>
