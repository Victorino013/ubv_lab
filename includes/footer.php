<?php
declare(strict_types=1);

$pageScripts = $pageScripts ?? [];
?>
    </main>
</div>

<!-- Modal de Aviso por Inactividad -->
<div class="modal fade" id="modalInactividad" tabindex="-1" aria-labelledby="tituloInactividad"
     aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 400px;">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 mb-0" id="tituloInactividad">
                    <i class="bi bi-hourglass-split text-warning me-2" aria-hidden="true"></i>Sesión por expirar
                </h2>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="small text-secondary mb-3">
                    Se alcanzó el tiempo de inactividad. La sesión se cerrará automáticamente al finalizar el cronómetro:
                </p>
                <div class="inactivity-modal-timer" id="inactivityModalClock" aria-live="polite">
                    <?= sprintf('%02d:%02d', intdiv((int) INACTIVITY_GRACE_SECONDS, 60), ((int) INACTIVITY_GRACE_SECONDS) % 60) ?>
                </div>
                <div class="inactivity-modal-progress mt-3" role="progressbar" aria-label="Tiempo restante para mantener sesión">
                    <div class="inactivity-modal-bar" id="inactivityModalBar" style="width: 100%;"></div>
                </div>
                <p class="small text-muted mt-3 mb-0">
                    Pulse <strong>Mantener sesión</strong> para continuar trabajando sin perder su avance.
                </p>
            </div>
            <div class="modal-footer justify-content-between p-3">
                <a class="btn btn-sm btn-light" href="logout.php">
                    <i class="bi bi-power me-1" aria-hidden="true"></i> Cerrar sesión
                </a>
                <button type="button" class="btn btn-sm btn-primary" id="btnMantenerSesion">
                    <i class="bi bi-shield-check me-1" aria-hidden="true"></i> Mantener sesión
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Acceso Rápido por Código QR -->
<div class="modal fade" id="modalQrAcceso" tabindex="-1" aria-labelledby="tituloQrAcceso" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 400px;">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 mb-0" id="tituloQrAcceso">
                    <i class="bi bi-qr-code-scan text-primary me-2" aria-hidden="true"></i>Código QR del sistema
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="small text-secondary mb-3">
                    Escanea este código QR desde cualquier teléfono o tablet para acceder directamente a <strong><?= e(APP_NAME) ?></strong>.
                </p>
                <div class="qr-frame mb-3" id="qrModalContainer">
                    <?= $qrModalSvg ?? QrCodeService::renderSvg(AppSettings::systemUrl(), 220) ?>
                </div>
                <div class="qr-url-box justify-content-center mb-3">
                    <i class="bi bi-link-45deg" aria-hidden="true"></i>
                    <span><?= e($qrTargetUrl ?? AppSettings::systemUrl()) ?></span>
                </div>
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <button type="button" class="btn btn-sm btn-light" data-copy-text="<?= e($qrTargetUrl ?? AppSettings::systemUrl()) ?>">
                        <i class="bi bi-clipboard me-1" aria-hidden="true"></i> Copiar enlace
                    </button>
                    <button type="button" class="btn btn-sm btn-primary" data-qr-download-png="#qrModalContainer">
                        <i class="bi bi-download me-1" aria-hidden="true"></i> PNG
                    </button>
                    <a class="btn btn-sm btn-light" href="api/qr.php?download=1">
                        <i class="bi bi-filetype-svg me-1" aria-hidden="true"></i> SVG
                    </a>
                </div>
            </div>
            <div class="modal-footer justify-content-between p-3">
                <a class="btn btn-sm btn-light" href="configuracion.php?tab=qr">
                    <i class="bi bi-sliders me-1" aria-hidden="true"></i> Cartel e impresión
                </a>
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de Confirmación de Cierre de Sesión -->
<div class="modal fade" id="modalCerrarSesion" tabindex="-1" aria-labelledby="tituloCerrarSesion" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 380px;">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 mb-0" id="tituloCerrarSesion">
                    <i class="bi bi-box-arrow-right text-danger me-2" aria-hidden="true"></i>Cerrar sesión
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <div class="mb-3">
                    <span class="modal-icon-danger">
                        <i class="bi bi-power" aria-hidden="true"></i>
                    </span>
                </div>
                <h3 class="h6 fw-bold mb-2">¿Desea cerrar su sesión?</h3>
                <p class="small text-secondary mb-0">Tendrá que volver a ingresar su cédula y contraseña para acceder al sistema.</p>
            </div>
            <div class="modal-footer justify-content-between p-3">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">
                    Cancelar
                </button>
                <a class="btn btn-sm btn-danger" href="logout.php">
                    <i class="bi bi-power me-1" aria-hidden="true"></i> Cerrar sesión
                </a>
            </div>
        </div>
    </div>
</div>

<div class="toast-container position-fixed top-0 end-0 p-3" id="appToasts" aria-live="polite" aria-atomic="true"></div>

<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js?v=<?= e(APP_ASSET_VERSION) ?>"></script>
<script src="assets/js/validaciones.js?v=<?= e(APP_ASSET_VERSION) ?>"></script>
<?php foreach ($pageScripts as $script): ?>
    <script src="<?= e($script) ?>?v=<?= e(APP_ASSET_VERSION) ?>"></script>
<?php endforeach; ?>
</body>
</html>
