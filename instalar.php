<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/config/Installer.php';

$isLocal = Installer::isLocal();
$report = null;
$installError = '';
$action = (string) ($_POST['accion'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'instalar') {
    if (!$isLocal) {
        $installError = 'La instalación solo está disponible desde localhost.';
    } elseif (!csrf_valid($_POST['_csrf'] ?? null)) {
        $installError = 'Token de seguridad inválido. Recargue la página.';
    } else {
        try {
            $report = Installer::install();
        } catch (Throwable $exception) {
            registrar_error($exception, 'instalador');
            $installError = $exception->getMessage();
        }
    }
}

$diagnosis = Installer::diagnose();
$prerequisites = Installer::prerequisites();
$lock = $diagnosis['lock'] ?? null;
$themeColor = DEFAULT_THEME_COLOR;
$themeRgb = color_a_rgb($themeColor);
$themeMode = theme_mode();
$onPrimary = color_contraste_texto($themeColor);
$fontSpec = AppSettings::fontSpec();
$fontKey = (string) $fontSpec['key'];
$fontGoogleHref = AppSettings::googleFontsHref($fontKey, false);

$statusBadge = static function (bool $ok, string $okText = 'Listo', string $failText = 'Pendiente'): string {
    return $ok
        ? '<span class="status-badge status-active">' . e($okText) . '</span>'
        : '<span class="status-badge status-cancelled">' . e($failText) . '</span>';
};
?>
<!doctype html>
<html lang="es" data-theme="<?= e($themeMode) ?>" data-font="<?= e($fontKey) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instalador — <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="<?= e($fontGoogleHref) ?>" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/app.css?v=<?= e(APP_ASSET_VERSION) ?>">
    <style>
        :root {
            --primary-color: <?= e($themeColor) ?>;
            --primary-rgb: <?= e($themeRgb) ?>;
            --on-primary: <?= e($onPrimary) ?>;
            --font-ui: <?= $fontSpec['css_stack'] ?>;
            --font-mono: <?= $fontSpec['mono_stack'] ?>;
            --font-size-base: <?= e($fontSpec['base_size']) ?>;
            --font-lh: <?= e($fontSpec['line_height']) ?>;
            --font-heading-scale: <?= e($fontSpec['heading_scale']) ?>;
            --bs-body-font-family: var(--font-ui);
            --bs-font-sans-serif: var(--font-ui);
        }
    </style>
</head>
<body class="auth-body">
<div class="installer-shell">
    <div class="installer-brand">
        <a class="auth-brand" href="login.php" aria-label="UBV Lab">
            <span class="brand-mark"><i class="bi bi-cpu" aria-hidden="true"></i></span>
            <span class="auth-brand-copy">
                <strong>UBV Lab</strong>
                <small><?= e(APP_SUBTITLE) ?></small>
            </span>
        </a>
        <span class="engine-note"><i class="bi bi-hdd-network" aria-hidden="true"></i> <?= e(APP_INSTITUTION) ?></span>
    </div>

    <?php render_flashes(); ?>

    <?php if (!$isLocal): ?>
        <div class="installer-card">
            <div class="error-icon"><i class="bi bi-shield-lock-fill" aria-hidden="true"></i></div>
            <h1 class="installer-title h4">Instalación restringida</h1>
            <p class="small-muted mb-3">El instalador solo acepta conexiones desde <strong>localhost</strong>.</p>
            <a class="btn btn-primary" href="login.php"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Volver</a>
        </div>
    <?php else: ?>

        <div class="installer-title">
            <h1>Instalador</h1>
        </div>

        <?php if ($installError !== ''): ?>
            <div class="alert alert-danger app-alert fade show" role="alert">
                <div class="app-alert-content">
                    <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                    <span><?= e($installError) ?></span>
                </div>
                <button type="button" class="btn-close" aria-label="Cerrar"></button>
            </div>
        <?php endif; ?>

        <?php if ($report !== null): ?>
            <div class="installer-card installer-result">
                <div class="d-flex align-items-center justify-content-between gap-3 mb-2">
                    <span class="join-badge"><i class="bi bi-check2-circle" aria-hidden="true"></i> Instalación completada</span>
                    <span class="engine-note"><?= e((string) $report['elapsed']) ?> s</span>
                </div>

                <div class="report-grid">
                    <?php foreach ($report['engines'] as $engine => $result): ?>
                        <div class="report-engine">
                            <strong><?= e(motor_etiqueta((string) $engine)) ?></strong>
                            <span><?= (int) $result['tables'] ?> tablas · <?= (int) $result['users'] ?> usuarios · <?= (int) $result['reservations'] ?> reservas</span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="credentials-box">
                    <i class="bi bi-key-fill" aria-hidden="true"></i>
                    <div>
                        <code>Administrador · Cédula: 12345678 · Clave: Admin123*</code><br>
                        <code>Docente · Cédula: 20345678 · Clave: Docente123*</code><br>
                        <code>Estudiante (Víctor González) · Cédula: 30123456 · Clave: Estudiante123*</code><br>
                        <small class="text-muted d-block mt-1">Pregunta secreta para todos: ¿Cuál es su color favorito? · Respuesta: Azul</small>
                    </div>
                </div>

                <div class="installer-footnote mt-3">
                    <span>Base de datos reinstalada en ambos motores.</span>
                    <a class="btn btn-primary btn-sm" href="login.php"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Iniciar sesión</a>
                </div>
            </div>
        <?php endif; ?>

        <div class="installer-card">
            <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
                <h2 class="settings-title mb-0"><i class="bi bi-cpu" aria-hidden="true"></i> Entorno</h2>
                <span class="engine-note">
                    <i class="bi bi-clock-history" aria-hidden="true"></i>
                    <?= $lock ? 'Instalado: ' . e((string) ($lock['installed_at'] ?? '')) : 'Sin instalación registrada' ?>
                </span>
            </div>

            <div class="check-list">
                <?php foreach ($prerequisites as $requirement): ?>
                    <div class="check-item<?= $requirement['ok'] ? '' : ' fail' ?>">
                        <i class="bi <?= $requirement['ok'] ? 'bi-check-circle-fill' : 'bi-x-circle-fill' ?>" aria-hidden="true"></i>
                        <span><?= e($requirement['label']) ?> · <?= e($requirement['detail']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="installer-grid">
                <?php foreach ($diagnosis['engines'] as $engine => $engineInfo): ?>
                    <div class="engine-card">
                        <div class="engine-head">
                            <span class="engine-name">
                                <i class="bi <?= $engine === 'mysql' ? 'bi-database-fill' : 'bi-database-fill-gear' ?>" aria-hidden="true"></i>
                                <?= e($engineInfo['label']) ?>
                            </span>
                            <?= $statusBadge($engineInfo['server'] && $engineInfo['database'], 'Operativo', $engineInfo['server'] ? 'Sin base' : 'Offline') ?>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <span class="engine-note">Servidor: <?= $statusBadge($engineInfo['server']) ?></span>
                            <span class="engine-note">Base: <?= $statusBadge($engineInfo['database']) ?></span>
                        </div>

                        <div class="engine-facts">
                            <div class="engine-fact">
                                <small>Tablas</small>
                                <strong><?= (int) $engineInfo['tables'] ?>/10</strong>
                            </div>
                            <div class="engine-fact">
                                <small>Usuarios</small>
                                <strong><?= (int) $engineInfo['users'] ?></strong>
                            </div>
                            <div class="engine-fact">
                                <small>Reservas</small>
                                <strong><?= (int) $engineInfo['reservations'] ?></strong>
                            </div>
                        </div>

                        <?php if (!empty($engineInfo['message'])): ?>
                            <p class="small-muted mt-2 mb-0"><?= e($engineInfo['message']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <form class="install-actions" method="post" action="instalar.php"
                  onsubmit="return confirm('Se eliminarán las tablas actuales y se recrearán con los datos iniciales. ¿Continuar?');">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="instalar">

                <span class="engine-note">
                    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                    Recrea las 10 tablas y los datos de prueba.
                </span>

                <button class="btn btn-primary" type="submit">
                    <i class="bi bi-lightning-charge-fill me-1" aria-hidden="true"></i>
                    Instalar en ambos motores
                </button>
            </form>
        </div>

        <div class="installer-footnote">
            <span>MySQL <code>ubv_lab</code> · PostgreSQL <code>ubv_lab</code></span>
            <a href="login.php"><i class="bi bi-box-arrow-in-left" aria-hidden="true"></i> Ir al acceso</a>
        </div>
    <?php endif; ?>
</div>

<script src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js?v=<?= e(APP_ASSET_VERSION) ?>"></script>
</body>
</html>
