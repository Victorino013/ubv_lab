<?php
declare(strict_types=1);

if (empty($canManageEquipment)) {
    return;
}
?>
<!-- Equipo: crear -->
<div class="modal fade" id="modalNuevoEquipo" tabindex="-1" aria-labelledby="tituloNuevoEquipo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php" class="js-submit-once">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="crear_equipo">
                <div class="modal-header">
                    <h2 class="modal-title" id="tituloNuevoEquipo">Nuevo equipo</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div>
                            <label class="form-label" for="ne_codigo">Código de inventario</label>
                            <input class="form-control" type="text" id="ne_codigo" name="codigo_inventario" required
                                   minlength="4" maxlength="15" pattern="[A-Z0-9-]{4,15}" placeholder="COMP-002">
                        </div>
                        <div>
                            <label class="form-label" for="ne_categoria">Categoría</label>
                            <select class="form-select" id="ne_categoria" name="id_categoria">
                                <option value="">Sin categoría</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= (int) $category['id_categoria'] ?>"><?= e($category['nombre_categoria']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="form-label" for="ne_nombre">Nombre del equipo</label>
                            <input class="form-control" type="text" id="ne_nombre" name="nombre_equipo" required
                                   minlength="3" maxlength="80" placeholder="Ej. Computadora All-in-One HP">
                        </div>
                    </div>
                    <div class="form-text mt-2 text-muted">
                        <i class="bi bi-info-circle me-1"></i> El equipo se registrará como <strong>Disponible</strong>. Su estado cambiará automáticamente a <strong>En uso</strong> al vincularse a una reserva activa.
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

<!-- Equipo: editar -->
<div class="modal fade" id="modalEditarEquipo" tabindex="-1" aria-labelledby="tituloEditarEquipo" aria-hidden="true" data-edit-modal>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="index.php" class="js-submit-once">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="actualizar_equipo">
                <input type="hidden" name="id_equipo" value="">
                <div class="modal-header">
                    <h2 class="modal-title" id="tituloEditarEquipo" data-edit-title>Editar equipo</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div>
                            <label class="form-label" for="ee_codigo">Código de inventario</label>
                            <input class="form-control" type="text" id="ee_codigo" name="codigo_inventario" required
                                   minlength="4" maxlength="15" pattern="[A-Z0-9-]{4,15}">
                        </div>
                        <div>
                            <label class="form-label" for="ee_categoria">Categoría</label>
                            <select class="form-select" id="ee_categoria" name="id_categoria">
                                <option value="">Sin categoría</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= (int) $category['id_categoria'] ?>"><?= e($category['nombre_categoria']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="form-label" for="ee_nombre">Nombre del equipo</label>
                            <input class="form-control" type="text" id="ee_nombre" name="nombre_equipo" required
                                   minlength="3" maxlength="80">
                        </div>
                        <div class="col-span-2">
                            <label class="form-label" for="ee_estado">Estado</label>
                            <select class="form-select" id="ee_estado" name="estado" required>
                                <option value="Disponible">Disponible (Operativo)</option>
                                <option value="Mantenimiento">Mantenimiento</option>
                                <option value="Fuera de servicio">Fuera de servicio</option>
                                <option value="En uso" disabled>En uso (Asignado por reserva activa)</option>
                            </select>
                            <div class="form-text">El estado <em>En uso</em> se administra automáticamente por las reservas activas.</div>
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
