<?php
declare(strict_types=1);

if (!usuario_autenticado()) {
    redirect('login.php');
}

$pageTitle = $pageTitle ?? 'UBV Lab';
$activeNav = $activeNav ?? 'dashboard';
$user = current_user();
$themeColor = theme_color();
$themeRgb = color_a_rgb($themeColor);
$onPrimary = color_contraste_texto($themeColor);
$themeMode = theme_mode();
$fontSpec = AppSettings::fontSpec();
$fontKey = (string) $fontSpec['key'];
$fontGoogleHref = AppSettings::googleFontsHref($fontKey, !empty($loadAllFonts));
$qrTargetUrl = AppSettings::systemUrl();
$qrModalSvg = QrCodeService::renderSvg($qrTargetUrl, 220);
$canSeeInfra = RolePolicy::can('sistema.infraestructura');
$canSeeReports = RolePolicy::can('reportes.ver');
$dbStatus = $canSeeInfra ? Database::cachedStatus() : [];
$engineSelected = Database::engineSeleccionado();
$activeReadEngine = $canSeeInfra ? Database::readEngine() : LECTURA_PREDETERMINADA;
$preservedQuery = $_GET;
unset($preservedQuery['engine']);
$inactivityLimit = inactivity_timeout();
$remaining = max(0, $inactivityLimit - (time() - (int) ($_SESSION['last_activity'] ?? time())));
$initial = iniciales(nombre_completo($user));
$roleDisplayName = trim((string) ($user['nombre_rol'] ?? $user['rol'] ?? $_SESSION['nombre_rol'] ?? 'Usuario'));
$roleBadgeClass = RolePolicy::roleBadgeClass($roleDisplayName);
$densidadUi = (string) ($_SESSION['usuario']['densidad_ui'] ?? 'comoda');
$navItems = [
    'dashboard' => ['label' => 'Panel', 'icon' => 'bi-grid-1x2-fill', 'href' => 'index.php'],
];
if ($canSeeReports) {
    $navItems['joins'] = ['label' => 'Reportes', 'icon' => 'bi-file-earmark-bar-graph', 'href' => 'joins.php'];
}
$navItems['settings'] = ['label' => 'Configuración', 'icon' => 'bi-sliders2', 'href' => 'configuracion.php'];
?>
<!doctype html>
<html lang="es" data-theme="<?= e($themeMode) ?>" data-font="<?= e($fontKey) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link id="ubvGoogleFontsLink" href="<?= e($fontGoogleHref) ?>" rel="stylesheet">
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
<body class="app-body<?= $densidadUi === 'compacta' ? ' ui-compact' : '' ?>"
      data-inactivity-remaining="<?= $remaining ?>"
      data-inactivity-total="<?= $inactivityLimit ?>"
      data-inactivity-grace="<?= (int) INACTIVITY_GRACE_SECONDS ?>"
      data-heartbeat-url="api/heartbeat.php"
      data-logout-url="logout.php?motivo=inactividad">
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<aside class="app-sidebar" id="appSidebar" aria-label="Navegación principal">
    <div class="sidebar-brand">
        <span class="brand-mark"><i class="bi bi-cpu-fill" aria-hidden="true"></i></span>
        <div class="brand-copy">
            <strong>UBV Lab</strong>
            <small>Laboratorio de Programación</small>
        </div>
    </div>

    <div class="sidebar-heading">Navegación</div>

    <nav class="sidebar-nav">
        <?php foreach ($navItems as $key => $item): ?>
            <a class="sidebar-link<?= $activeNav === $key ? ' active' : '' ?>"
               href="<?= e($item['href']) ?>"
               <?= $activeNav === $key ? 'aria-current="page"' : '' ?>>
                <span class="sidebar-icon"><i class="bi <?= e($item['icon']) ?>" aria-hidden="true"></i></span>
                <span class="sidebar-label"><?= e($item['label']) ?></span>
                <span class="sidebar-accent" aria-hidden="true"></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <a class="sidebar-user" href="configuracion.php?tab=perfil" title="Ver perfil personal">
            <span class="user-avatar"><?= e($initial) ?></span>
            <div class="user-meta">
                <strong class="user-meta-name"><?= e(nombre_completo($user)) ?></strong>
                <span class="user-meta-role <?= e($roleBadgeClass) ?>"><?= e($roleDisplayName) ?></span>
            </div>
            <i class="bi bi-chevron-right sidebar-user-chevron" aria-hidden="true"></i>
        </a>
    </div>
</aside>

<div class="app-shell">
    <header class="app-topbar">
        <button class="btn icon-btn sidebar-toggle" type="button" id="sidebarToggle" aria-label="Abrir navegación" aria-controls="appSidebar" aria-expanded="false">
            <i class="bi bi-list" aria-hidden="true"></i>
        </button>

        <div class="topbar-breadcrumb">
            <span class="breadcrumb-root">UBV Lab</span>
            <span class="breadcrumb-sep">/</span>
            <span class="breadcrumb-leaf"><?= e($pageTitle) ?></span>
        </div>

        <div class="topbar-controls ms-auto">
            <?php if ($canSeeInfra): ?>
                <form class="db-cluster-control" method="get" action="<?= e(basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'))) ?>" aria-label="Motores de base de datos">
                    <?php foreach ($preservedQuery as $qKey => $qVal): ?>
                        <?php if (is_scalar($qVal) && (string) $qVal !== ''): ?>
                            <input type="hidden" name="<?= e((string) $qKey) ?>" value="<?= e((string) $qVal) ?>">
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <span class="db-cluster-dots" title="MySQL: <?= !empty($dbStatus['mysql']['online']) ? 'Activo' : 'Sin conexión' ?> | PostgreSQL: <?= !empty($dbStatus['postgres']['online']) ? 'Activo' : 'Sin conexión' ?>">
                        <span class="status-pip <?= !empty($dbStatus['mysql']['online']) ? 'online' : 'offline' ?>" aria-hidden="true"></span>
                        <span class="db-short">My</span>
                        <span class="status-pip <?= !empty($dbStatus['postgres']['online']) ? 'online' : 'offline' ?>" aria-hidden="true"></span>
                        <span class="db-short">Pg</span>
                    </span>
                    <span class="db-cluster-sep" aria-hidden="true"></span>
                    <select class="form-select engine-select" name="engine" aria-label="Motor de lectura activo" title="Motor de lectura (escritura siempre dual)" onchange="this.form.submit()">
                        <option value="mysql"<?= $activeReadEngine === 'mysql' ? ' selected' : '' ?><?= empty($dbStatus['mysql']['online']) ? ' disabled' : '' ?>>Leer: MySQL</option>
                        <option value="postgres"<?= $activeReadEngine === 'postgres' ? ' selected' : '' ?><?= empty($dbStatus['postgres']['online']) ? ' disabled' : '' ?>>Leer: PostgreSQL</option>
                    </select>
                </form>
            <?php endif; ?>

            <div class="inactivity" title="Tiempo restante de sesión">
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                <span id="inactivityClock"><?= sprintf('%02d:%02d', intdiv($remaining, 60), $remaining % 60) ?></span>
            </div>

            <button class="topbar-icon-btn" type="button" data-bs-toggle="modal" data-bs-target="#modalQrAcceso"
                    aria-label="Mostrar código QR de acceso" title="Código QR de acceso al sistema">
                <i class="bi bi-qr-code-scan" aria-hidden="true"></i>
            </button>

            <button class="topbar-icon-btn" type="button" id="btnThemeToggle"
                    aria-label="<?= $themeMode === 'light' ? 'Cambiar a modo oscuro' : 'Cambiar a modo claro' ?>"
                    title="<?= $themeMode === 'light' ? 'Cambiar a modo oscuro' : 'Cambiar a modo claro' ?>">
                <i class="bi <?= $themeMode === 'light' ? 'bi-moon-stars-fill' : 'bi-sun-fill' ?>" aria-hidden="true"></i>
            </button>

            <button class="logout-btn" type="button" data-bs-toggle="modal" data-bs-target="#modalCerrarSesion" aria-label="Cerrar sesión" title="Cerrar sesión">
                <i class="bi bi-power" aria-hidden="true"></i>
            </button>
        </div>
    </header>

    <main class="app-content">
        <?php render_flashes(); ?>
