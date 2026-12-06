<?php
declare(strict_types=1);

$errorTitle = $errorTitle ?? 'Solicitud no completada';
$errorMessage = $errorMessage ?? 'No fue posible procesar la solicitud. Intente nuevamente.';
$themeColor = defined('DEFAULT_THEME_COLOR') ? DEFAULT_THEME_COLOR : '#0d6efd';
$themeRgb = '13, 110, 253';
$onPrimary = function_exists('color_contraste_texto') ? color_contraste_texto($themeColor) : '#ffffff';
$themeMode = function_exists('theme_mode') ? theme_mode() : 'dark';
$fontSpec = class_exists('AppSettings') ? AppSettings::fontSpec() : [
    'key' => 'ubuntu',
    'css_stack' => '"Ubuntu", "DejaVu Sans", sans-serif',
    'mono_stack' => '"Ubuntu Mono", "DejaVu Sans Mono", monospace',
    'base_size' => '15.2px',
    'line_height' => '1.48',
    'heading_scale' => '1',
];
$fontGoogleHref = class_exists('AppSettings') ? AppSettings::googleFontsHref($fontSpec['key'], false) : '';
?>
<!doctype html>
<html lang="es" data-theme="<?= e($themeMode) ?>" data-font="<?= e($fontSpec['key']) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($errorTitle) ?> · <?= e(defined('APP_NAME') ? APP_NAME : 'UBV Lab') ?></title>
    <?php if ($fontGoogleHref !== ''): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="<?= e($fontGoogleHref) ?>" rel="stylesheet">
    <?php endif; ?>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/app.css?v=<?= e(defined('APP_ASSET_VERSION') ? APP_ASSET_VERSION : '5.2.0') ?>">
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
<main class="error-shell">
    <div class="error-card">
        <span class="error-icon"><i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i></span>
        <h1><?= e($errorTitle) ?></h1>
        <p><?= e($errorMessage) ?></p>
        <a class="btn btn-primary" href="index.php">
            <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>
            Reintentar
        </a>
    </div>
</main>
</body>
</html>
