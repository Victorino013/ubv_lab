<?php
declare(strict_types=1);

$authTitle = $authTitle ?? 'Acceso';
$authIcon = $authIcon ?? 'bi-shield-lock-fill';
$authWide = $authWide ?? false;
$authCardClass = $authCardClass ?? '';
$authColor = DEFAULT_THEME_COLOR;
$authRgb = color_a_rgb($authColor);
$authOnPrimary = color_contraste_texto($authColor);
$themeMode = theme_mode();
$fontSpec = AppSettings::fontSpec();
$fontKey = (string) $fontSpec['key'];
$fontGoogleHref = AppSettings::googleFontsHref($fontKey, false);
?>
<!doctype html>
<html lang="es" data-theme="<?= e($themeMode) ?>" data-font="<?= e($fontKey) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($authTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link id="ubvGoogleFontsLink" href="<?= e($fontGoogleHref) ?>" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/app.css?v=<?= e(APP_ASSET_VERSION) ?>">
    <style>
        :root {
            --primary-color: <?= e($authColor) ?>;
            --primary-rgb: <?= e($authRgb) ?>;
            --on-primary: <?= e($authOnPrimary) ?>;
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
<button class="auth-theme-toggle" type="button" id="btnThemeToggle"
        aria-label="<?= $themeMode === 'light' ? 'Cambiar a modo oscuro' : 'Cambiar a modo claro' ?>"
        title="<?= $themeMode === 'light' ? 'Cambiar a modo oscuro' : 'Cambiar a modo claro' ?>">
    <i class="bi <?= $themeMode === 'light' ? 'bi-moon-stars-fill' : 'bi-sun-fill' ?>" aria-hidden="true"></i>
</button>

<main class="auth-shell">
    <a class="auth-brand" href="login.php" aria-label="UBV Lab">
        <span class="brand-mark"><i class="bi bi-cpu-fill" aria-hidden="true"></i></span>
        <span class="auth-brand-copy">
            <strong>UBV Lab</strong>
            <small><?= e(APP_SUBTITLE) ?></small>
        </span>
    </a>

    <?php render_flashes(); ?>

    <section class="auth-card<?= $authWide ? ' auth-card-wide' : '' ?><?= $authCardClass !== '' ? ' ' . e($authCardClass) : '' ?>">
        <div class="auth-heading">
            <span class="auth-heading-icon"><i class="bi <?= e($authIcon) ?>" aria-hidden="true"></i></span>
            <h1><?= e($authTitle) ?></h1>
        </div>
