<?php
declare(strict_types=1);

if (empty($canCreateUsers)) {
    return;
}
?>
<!-- Usuario: crear -->
<div class="modal fade" id="modalNuevoUsuario" tabindex="-1" aria-labelledby="tituloNuevoUsuario" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php" class="js-submit-once">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="crear_usuario">
                <div class="modal-header">
                    <h2 class="modal-title" id="tituloNuevoUsuario">Nuevo usuario</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div>
                            <label class="form-label" for="nu_cedula">Cédula</label>
                            <input class="form-control" type="text" id="nu_cedula" name="cedula" required
                                   pattern="[0-9]{6,9}" minlength="6" maxlength="9" inputmode="numeric" placeholder="12345678">
                        </div>
                        <div>
                            <label class="form-label" for="nu_telefono">Teléfono</label>
                            <input class="form-control" type="tel" id="nu_telefono" name="telefono" required
                                   pattern="^(0412|0414|0424|0416|0426)[0-9]{7}$" minlength="11" maxlength="11" inputmode="numeric" placeholder="04141234567">
                        </div>
                        <div>
                            <label class="form-label" for="nu_nombre">Nombre</label>
                            <input class="form-control" type="text" id="nu_nombre" name="nombre" required
                                   minlength="2" maxlength="50" pattern="[A-Za-záéíóúÁÉÍÓÚñÑüÜ\s]{2,50}">
                        </div>
                        <div>
                            <label class="form-label" for="nu_apellido">Apellido</label>
                            <input class="form-control" type="text" id="nu_apellido" name="apellido" required
                                   minlength="2" maxlength="50" pattern="[A-Za-záéíóúÁÉÍÓÚñÑüÜ\s]{2,50}">
                        </div>
                        <div>
                            <label class="form-label" for="nu_correo">Correo</label>
                            <input class="form-control" type="email" id="nu_correo" name="correo" required
                                   minlength="6" maxlength="100" placeholder="nombre@ubv.edu.ve">
                        </div>
                        <div>
                            <label class="form-label" for="nu_rol">Rol</label>
                            <select class="form-select" id="nu_rol" name="id_rol" required>
                                <?php foreach ($rolesGestionables as $role): ?>
                                    <option value="<?= (int) $role['id_rol'] ?>"<?= selected_attr($defaultRoleId, $role['id_rol']) ?>>
                                        <?= e($role['nombre_rol']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (RolePolicy::isDocente()): ?>
                                <div class="form-text">Solo puede crear cuentas de estudiante.</div>
                            <?php endif; ?>
                        </div>
                        <div class="col-span-2">
                            <label class="form-label" for="nu_clave">Contraseña</label>
                            <div class="password-wrap">
                                <input class="form-control" type="password" id="nu_clave" name="clave" required minlength="6" maxlength="64"
                                       autocomplete="new-password" placeholder="Mínimo 6 caracteres (letras y números)">
                                <button class="password-toggle" type="button" data-toggle-password="nu_clave" aria-label="Mostrar contraseña">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                        <div class="form-section-label">Seguridad</div>
                        <div>
                            <label class="form-label" for="nu_pregunta">Pregunta</label>
                            <select class="form-select" id="nu_pregunta" name="pregunta" required>
                                <?php foreach (PREGUNTAS_SEGURIDAD as $question): ?>
                                    <option value="<?= e($question) ?>"><?= e($question) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="nu_respuesta">Respuesta</label>
                            <input class="form-control" type="text" id="nu_respuesta" name="respuesta" required
                                   minlength="3" maxlength="60" pattern="[A-Za-z0-9áéíóúÁÉÍÓÚñÑüÜ\s]{3,60}" autocomplete="off" placeholder="Respuesta">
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

<!-- Usuario: editar -->
<div class="modal fade" id="modalEditarUsuario" tabindex="-1" aria-labelledby="tituloEditarUsuario" aria-hidden="true" data-edit-modal>
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php" class="js-submit-once">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="actualizar_usuario">
                <input type="hidden" name="id_usuario" value="">
                <div class="modal-header">
                    <h2 class="modal-title" id="tituloEditarUsuario" data-edit-title>Editar usuario</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div>
                            <label class="form-label" for="eu_cedula">Cédula</label>
                            <input class="form-control" type="text" id="eu_cedula" name="cedula" required
                                   pattern="[0-9]{6,9}" minlength="6" maxlength="9" inputmode="numeric" placeholder="12345678">
                        </div>
                        <div>
                            <label class="form-label" for="eu_telefono">Teléfono</label>
                            <input class="form-control" type="tel" id="eu_telefono" name="telefono" required
                                   pattern="^(0412|0414|0424|0416|0426)[0-9]{7}$" minlength="11" maxlength="11" inputmode="numeric" placeholder="04141234567">
                        </div>
                        <div>
                            <label class="form-label" for="eu_nombre">Nombre</label>
                            <input class="form-control" type="text" id="eu_nombre" name="nombre" required
                                   minlength="2" maxlength="50" pattern="[A-Za-záéíóúÁÉÍÓÚñÑüÜ\s]{2,50}">
                        </div>
                        <div>
                            <label class="form-label" for="eu_apellido">Apellido</label>
                            <input class="form-control" type="text" id="eu_apellido" name="apellido" required
                                   minlength="2" maxlength="50" pattern="[A-Za-záéíóúÁÉÍÓÚñÑüÜ\s]{2,50}">
                        </div>
                        <div>
                            <label class="form-label" for="eu_correo">Correo</label>
                            <input class="form-control" type="email" id="eu_correo" name="correo" required
                                   minlength="6" maxlength="100" placeholder="nombre@ubv.edu.ve">
                        </div>
                        <div>
                            <label class="form-label" for="eu_rol">Rol</label>
                            <select class="form-select" id="eu_rol" name="id_rol" required>
                                <?php foreach ($rolesGestionables as $role): ?>
                                    <option value="<?= (int) $role['id_rol'] ?>"><?= e($role['nombre_rol']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (RolePolicy::isDocente()): ?>
                                <div class="form-text">Solo puede editar cuentas de estudiante.</div>
                            <?php endif; ?>
                        </div>
                        <div>
                            <label class="form-label" for="eu_estado">Estado</label>
                            <select class="form-select" id="eu_estado" name="bloqueado" required>
                                <option value="0">Activo</option>
                                <option value="1">Bloqueado</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="eu_clave">Contraseña</label>
                            <div class="password-wrap">
                                <input class="form-control" type="password" id="eu_clave" name="clave" minlength="6" maxlength="64"
                                       autocomplete="new-password" placeholder="Sin cambios (dejar vacío)">
                                <button class="password-toggle" type="button" data-toggle-password="eu_clave" aria-label="Mostrar contraseña">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                        <div class="form-section-label">Seguridad</div>
                        <div>
                            <label class="form-label" for="eu_pregunta">Pregunta</label>
                            <select class="form-select" id="eu_pregunta" name="pregunta">
                                <option value="">Sin cambios</option>
                                <?php foreach (PREGUNTAS_SEGURIDAD as $question): ?>
                                    <option value="<?= e($question) ?>"><?= e($question) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="eu_respuesta">Respuesta</label>
                            <input class="form-control" type="text" id="eu_respuesta" name="respuesta"
                                   minlength="3" maxlength="60" pattern="[A-Za-z0-9áéíóúÁÉÍÓÚñÑüÜ\s]{3,60}"
                                   autocomplete="off" placeholder="Solo si cambia la pregunta">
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
