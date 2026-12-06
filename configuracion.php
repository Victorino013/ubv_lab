<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/UserService.php';
require_once __DIR__ . '/includes/MailerService.php';

$userId = (int) usuario_id();
$user = current_user();

if (!$user || $userId <= 0) {
    redirect('login.php');
}

$userService = new UserService();

// Consultar datos completos del usuario, preferencias y conteo para vista previa en una sola consulta
$userDb = Database::fetchOne(
    "SELECT u.*, r.nombre_rol, p.pregunta,
            cu.color_tema AS cfg_color_tema,
            cu.densidad_ui AS cfg_densidad_ui,
            cu.formato_hora AS cfg_formato_hora,
            cu.inactividad_segundos AS cfg_inactividad_segundos,
            (SELECT COUNT(*) FROM reservas_laboratorio WHERE estado_reserva = 'Activa') AS preview_activas
     FROM usuarios u
     INNER JOIN roles r ON r.id_rol = u.id_rol
     LEFT JOIN preguntas_seguridad p ON p.id_usuario = u.id_usuario
     LEFT JOIN configuracion_usuario cu ON cu.id_usuario = u.id_usuario
     WHERE u.id_usuario = ?",
    [$userId]
);

$savedColor = strtolower((string) ($userDb['cfg_color_tema'] ?? theme_color()));
$densidadUi = (string) ($userDb['cfg_densidad_ui'] ?? 'comoda');
$formatoHora = (string) ($userDb['cfg_formato_hora'] ?? '12h');
$currentInactivity = (int) ($userDb['cfg_inactividad_segundos'] ?? $_SESSION['usuario']['inactividad_segundos'] ?? 120);
$previewActivas = (int) ($userDb['preview_activas'] ?? 0);
if (!array_key_exists($currentInactivity, OPCIONES_INACTIVIDAD)) {
    $currentInactivity = 120;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_guard('configuracion.php');

    $action = (string) ($_POST['accion'] ?? '');

    try {
        switch ($action) {
            case 'guardar_apariencia':
                $densidad = (string) ($_POST['densidad_ui'] ?? 'comoda');
                $formato = (string) ($_POST['formato_hora'] ?? '12h');

                $savedPrefs = $userService->actualizarEstiloYHora($userId, $densidad, $formato);
                AuthService::refreshSession($userId);

                $estiloLabel = $savedPrefs['densidad_ui'] === 'compacta' ? 'Modo Consola (Alta Densidad)' : 'Modo Estudio (Espacioso)';
                $formatoLabel = $savedPrefs['formato_hora'] === '24h' ? '24 horas' : '12 horas (AM/PM)';
                flash('success', 'Preferencias actualizadas: ' . $estiloLabel . ' · Formato ' . $formatoLabel . '.');
                redirect('configuracion.php?tab=apariencia');

            case 'guardar_color':
                $color = strtolower(limpiar_texto($_POST['color'] ?? '', 7));
                $userService->actualizarColor($userId, $color);
                AuthService::refreshSession($userId);

                flash('success', 'Color del tema actualizado en MySQL y PostgreSQL.');
                redirect('configuracion.php?tab=apariencia');

            case 'guardar_fuente':
                $fontKey = trim((string) ($_POST['fuente'] ?? ''));
                $savedFont = AppSettings::setFont($fontKey);

                flash('success', 'Tipografía "' . $savedFont['label'] . '" aplicada a todo el sistema (incluyendo Login, Registro y Recuperar).');
                redirect('configuracion.php?tab=apariencia');

            case 'guardar_qr_url':
                if (!RolePolicy::can('sistema.infraestructura')) {
                    throw new InvalidArgumentException('Solo un administrador puede personalizar la URL del código QR.');
                }
                $customUrl = AppSettings::setCustomQrUrl((string) ($_POST['qr_custom_url'] ?? ''));
                flash(
                    'success',
                    $customUrl !== ''
                        ? 'URL personalizada del código QR guardada correctamente.'
                        : 'El código QR volvió a la detección automática del dominio activo.'
                );
                redirect('configuracion.php?tab=qr');

            case 'guardar_sms':
                if (!RolePolicy::can('sistema.infraestructura')) {
                    throw new InvalidArgumentException('Solo un administrador puede configurar la pasarela SMS.');
                }
                SmsService::saveConfig($_POST);
                flash('success', 'Pasarela SMS guardada correctamente (' . SmsService::providerLabel() . ').');
                redirect('configuracion.php?tab=sistema');

            case 'probar_sms':
                if (!RolePolicy::can('sistema.infraestructura')) {
                    throw new InvalidArgumentException('Solo un administrador puede probar el envío telefónico.');
                }
                $destPhone = trim((string) ($_POST['telefono_prueba'] ?? ($userDb['telefono'] ?? '')));
                $delivery = SmsService::sendTestSms($destPhone, nombre_completo($user), $userId);
                if (!empty($delivery['whatsapp_url'])) {
                    $_SESSION['last_whatsapp_test_url'] = $delivery['whatsapp_url'];
                    flash('success', 'Mensaje de prueba listo para tu WhatsApp (' . $delivery['masked_phone'] . '). Pulsa "Abrir prueba en WhatsApp" abajo.');
                } else {
                    unset($_SESSION['last_whatsapp_test_url']);
                    flash('success', 'Mensaje real de prueba enviado a ' . $delivery['masked_phone'] . ' (' . $delivery['e164'] . ') vía ' . $delivery['provider_label'] . '.');
                }
                redirect('configuracion.php?tab=sistema');

            case 'guardar_perfil':
                $userService->actualizarPerfil($userId, $_POST);
                if (array_key_exists('callmebot_user_key', $_POST)) {
                    SmsService::saveUserCallMeBotKey($userId, (string) $_POST['callmebot_user_key']);
                }
                AuthService::refreshSession($userId);

                flash('success', 'Datos personales actualizados en MySQL y PostgreSQL.');
                redirect('configuracion.php?tab=perfil');

            case 'cambiar_clave':
                $claveActual = (string) ($_POST['clave_actual'] ?? '');
                $claveNueva = (string) ($_POST['clave_nueva'] ?? '');
                $claveConfirm = (string) ($_POST['clave_confirmacion'] ?? '');

                $userService->cambiarClave($userId, $claveActual, $claveNueva, $claveConfirm);

                flash('success', 'Contraseña actualizada correctamente en ambos motores.');
                redirect('configuracion.php?tab=seguridad');

            case 'guardar_seguridad':
                $pregunta = (string) ($_POST['pregunta'] ?? '');
                $respuesta = (string) ($_POST['respuesta'] ?? '');

                $userService->actualizarSeguridad($userId, $pregunta, $respuesta);

                flash('success', 'Pregunta de seguridad actualizada en ambos motores.');
                redirect('configuracion.php?tab=seguridad');

            case 'verificar_sincronizacion':
                if (!RolePolicy::can('sistema.infraestructura')) {
                    throw new InvalidArgumentException('Solo un administrador puede auditar la paridad de los motores de base de datos.');
                }
                $parity = Database::checkParity();
                $_SESSION['_parity_cache'] = [
                    'ts' => time(),
                    'data' => $parity,
                ];

                if ($parity['ok']) {
                    flash(
                        'success',
                        'Paridad del 100% verificada en las 10 tablas entre MySQL y PostgreSQL ('
                        . $parity['total_rows_mysql'] . ' registros totales y llaves máximas idénticas).'
                    );
                } else {
                    $desynced = [];
                    foreach ($parity['tables'] as $tbl => $info) {
                        if (!$info['synced']) {
                            $desynced[] = $tbl;
                        }
                    }
                    flash(
                        'warning',
                        'Se detectó divergencia entre MySQL y PostgreSQL en: ' . implode(', ', $desynced) . '.'
                    );
                }
                redirect('configuracion.php?tab=sistema');

            case 'sincronizar_secuencias':
                if (!RolePolicy::can('sistema.infraestructura')) {
                    throw new InvalidArgumentException('Solo un administrador puede alinear las secuencias de PostgreSQL.');
                }
                Database::syncPostgresSequences();
                flash('success', 'Secuencias IDENTITY de PostgreSQL alineadas correctamente en las 10 tablas.');
                redirect('configuracion.php?tab=sistema');

            case 'guardar_smtp':
                if (!RolePolicy::can('sistema.infraestructura')) {
                    throw new InvalidArgumentException('Solo un administrador puede configurar el servidor de correo SMTP.');
                }
                MailerService::saveConfig($_POST);
                flash('success', 'Configuración del servidor SMTP guardada correctamente.');
                redirect('configuracion.php?tab=sistema');

            case 'probar_smtp':
                if (!RolePolicy::can('sistema.infraestructura')) {
                    throw new InvalidArgumentException('Solo un administrador puede enviar correos de prueba.');
                }
                $destCorreo = trim((string) ($_POST['correo_prueba'] ?? ($userDb['correo'] ?? '')));
                MailerService::sendTestEmail($destCorreo, nombre_completo($user));
                flash('success', 'Correo de prueba enviado exitosamente a ' . $destCorreo . '. Revise su bandeja de entrada.');
                redirect('configuracion.php?tab=sistema');

            case 'guardar_inactividad':
                $segundos = (int) ($_POST['inactividad_segundos'] ?? 120);
                $userService->actualizarInactividad($userId, $segundos);
                AuthService::refreshSession($userId);
                $_SESSION['last_activity'] = time();
                $labelSec = OPCIONES_INACTIVIDAD[$segundos] ?? ($segundos . 's');
                flash('success', 'Tiempo de inactividad de sesión actualizado a ' . $labelSec . '.');
                redirect('configuracion.php?tab=sistema');

            case 'regenerar_sesion':
                AuthService::regenerateSession();
                flash('success', 'Credenciales y tokens de la sesión renovados exitosamente.');
                redirect('configuracion.php?tab=sistema');

            default:
                flash('danger', 'Acción no reconocida.');
                redirect('configuracion.php');
        }
    } catch (InvalidArgumentException | RuntimeException $validationError) {
        flash('danger', $validationError->getMessage());
        $tabRedirect = match ($action) {
            'guardar_perfil' => 'perfil',
            'cambiar_clave', 'guardar_seguridad' => 'seguridad',
            'guardar_qr_url' => 'qr',
            'verificar_sincronizacion', 'sincronizar_secuencias', 'guardar_smtp', 'probar_smtp', 'guardar_sms', 'probar_sms', 'guardar_inactividad', 'regenerar_sesion' => 'sistema',
            default => 'apariencia',
        };
        redirect('configuracion.php?tab=' . $tabRedirect);
    } catch (Throwable $exception) {
        registrar_error($exception, 'configuración');
        flash('danger', 'No fue posible guardar los cambios en ambos servidores.');
        redirect('configuracion.php');
    }
}

$activeTab = (string) ($_GET['tab'] ?? 'apariencia');
if (!in_array($activeTab, ['apariencia', 'perfil', 'seguridad', 'qr', 'sistema'], true)) {
    $activeTab = 'apariencia';
}

$canSeeInfra = RolePolicy::can('sistema.infraestructura');
$smtpConfig = $canSeeInfra ? MailerService::getConfig() : null;
$smtpReady = $canSeeInfra ? MailerService::isConfigured() : false;
$smtpEnvManaged = $canSeeInfra ? MailerService::isEnvManaged() : false;
$smsConfig = $canSeeInfra ? SmsService::getConfig() : null;
$smsReady = $canSeeInfra ? SmsService::isConfigured() : false;
$smsEnvManaged = $canSeeInfra ? SmsService::isEnvManaged() : false;
$smsProviderLabel = SmsService::providerLabel();
$userCallMeBotKey = SmsService::userCallMeBotKey($userId);
$lastWhatsappTestUrl = isset($_SESSION['last_whatsapp_test_url']) ? (string) $_SESSION['last_whatsapp_test_url'] : '';
unset($_SESSION['last_whatsapp_test_url']);
$qrCustomUrl = AppSettings::customQrUrl();
$qrUrl = AppSettings::systemUrl();
$qrMainSvg = QrCodeService::renderSvg($qrUrl, 250);
$qrPosterSvg = QrCodeService::renderSvg($qrUrl, 320);
$currentFontSpec = AppSettings::fontSpec();
$savedFontKey = (string) $currentFontSpec['key'];
$parityReport = null;
$parityError = '';
$parityDeferred = false;
if ($canSeeInfra) {
    $cachedParity = $_SESSION['_parity_cache'] ?? null;
    if (is_array($cachedParity)
        && isset($cachedParity['ts'], $cachedParity['data'])
        && is_array($cachedParity['data'])
        && (time() - (int) $cachedParity['ts']) < 180
    ) {
        $parityReport = $cachedParity['data'];
    } elseif ($activeTab === 'sistema') {
        try {
            $parityReport = Database::checkParity();
            $_SESSION['_parity_cache'] = [
                'ts' => time(),
                'data' => $parityReport,
            ];
        } catch (Throwable $e) {
            $parityError = $e->getMessage();
        }
    } else {
        $parityDeferred = true;
    }
}

$themeRgb = color_a_rgb($savedColor);

$pageTitle = 'Configuración';
$activeNav = 'settings';
$loadAllFonts = true;
$pageScripts = ['assets/js/configuracion.js'];

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <h1>Configuración</h1>
</div>

<!-- Selector de Módulos de Configuración -->
<div class="settings-tabs-bar mb-4">
    <ul class="nav entity-tabs" id="settingsTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link entity-tab-btn<?= $activeTab === 'apariencia' ? ' active' : '' ?>"
                    id="tabApariencia" data-bs-toggle="tab" data-bs-target="#paneApariencia" data-url-tab="apariencia"
                    type="button" role="tab" aria-controls="paneApariencia"
                    aria-selected="<?= $activeTab === 'apariencia' ? 'true' : 'false' ?>">
                <i class="bi bi-palette tab-icon" aria-hidden="true"></i>
                <span class="tab-title">Apariencia y tema</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link entity-tab-btn<?= $activeTab === 'perfil' ? ' active' : '' ?>"
                    id="tabPerfil" data-bs-toggle="tab" data-bs-target="#panePerfil" data-url-tab="perfil"
                    type="button" role="tab" aria-controls="panePerfil"
                    aria-selected="<?= $activeTab === 'perfil' ? 'true' : 'false' ?>">
                <i class="bi bi-person-badge tab-icon" aria-hidden="true"></i>
                <span class="tab-title">Perfil personal</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link entity-tab-btn<?= $activeTab === 'seguridad' ? ' active' : '' ?>"
                    id="tabSeguridad" data-bs-toggle="tab" data-bs-target="#paneSeguridad" data-url-tab="seguridad"
                    type="button" role="tab" aria-controls="paneSeguridad"
                    aria-selected="<?= $activeTab === 'seguridad' ? 'true' : 'false' ?>">
                <i class="bi bi-shield-lock tab-icon" aria-hidden="true"></i>
                <span class="tab-title">Seguridad y acceso</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link entity-tab-btn<?= $activeTab === 'qr' ? ' active' : '' ?>"
                    id="tabQr" data-bs-toggle="tab" data-bs-target="#paneQr" data-url-tab="qr"
                    type="button" role="tab" aria-controls="paneQr"
                    aria-selected="<?= $activeTab === 'qr' ? 'true' : 'false' ?>">
                <i class="bi bi-qr-code tab-icon" aria-hidden="true"></i>
                <span class="tab-title">Código QR</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link entity-tab-btn<?= $activeTab === 'sistema' ? ' active' : '' ?>"
                    id="tabSistema" data-bs-toggle="tab" data-bs-target="#paneSistema" data-url-tab="sistema"
                    type="button" role="tab" aria-controls="paneSistema"
                    aria-selected="<?= $activeTab === 'sistema' ? 'true' : 'false' ?>">
                <i class="bi <?= $canSeeInfra ? 'bi-hdd-stack' : 'bi-clock-history' ?> tab-icon" aria-hidden="true"></i>
                <span class="tab-title"><?= $canSeeInfra ? 'Sesión y sistema' : 'Tiempo de sesión' ?></span>
            </button>
        </li>
    </ul>
</div>

<div class="tab-content" id="settingsTabContent">
    <!-- 1. PESTAÑA: APARIENCIA -->
    <div class="tab-pane fade<?= $activeTab === 'apariencia' ? ' show active' : '' ?>" id="paneApariencia"
         role="tabpanel" aria-labelledby="tabApariencia" tabindex="0">
        <div class="settings-grid" id="settingsApp"
             data-current-color="<?= e($savedColor) ?>"
             data-current-font="<?= e($savedFontKey) ?>"
             data-save-url="api/preferencias.php">
            <div class="settings-stack">
            <section class="settings-card">
                <h2 class="settings-title"><i class="bi bi-circle-half" aria-hidden="true"></i> Tema visual</h2>
                <p class="settings-description">Elige entre interfaz clara para aulas iluminadas o modo oscuro para jornadas nocturnas.</p>

                <div class="radio-cards-row mb-4" role="radiogroup" aria-label="Modo de tema">
                    <label class="radio-card<?= $themeMode === 'dark' ? ' active' : '' ?>">
                        <input class="form-check-input" type="radio" name="tema_visual" value="dark" data-theme-option="dark" <?= $themeMode === 'dark' ? 'checked' : '' ?>>
                        <div class="radio-card-content">
                            <span class="radio-card-title"><i class="bi bi-moon-stars-fill text-indigo me-1" aria-hidden="true"></i> Modo oscuro</span>
                            <span class="radio-card-desc">Superficies pizarra con alto contraste y menor fatiga visual.</span>
                        </div>
                    </label>
                    <label class="radio-card<?= $themeMode === 'light' ? ' active' : '' ?>">
                        <input class="form-check-input" type="radio" name="tema_visual" value="light" data-theme-option="light" <?= $themeMode === 'light' ? 'checked' : '' ?>>
                        <div class="radio-card-content">
                            <span class="radio-card-title"><i class="bi bi-sun-fill text-amber me-1" aria-hidden="true"></i> Modo claro</span>
                            <span class="radio-card-desc">Fondo luminoso ideal para laboratorios con luz diurna.</span>
                        </div>
                    </label>
                </div>

                <div class="settings-divider"></div>

                <h2 class="settings-title"><i class="bi bi-palette-fill" aria-hidden="true"></i> Color de acento</h2>
                <p class="settings-description">Se aplica a botones principales, pestañas activas e indicadores del sistema.</p>

                <div class="swatch-grid" role="group" aria-label="Colores corporativos">
                    <?php foreach (COLORES_CORPORATIVOS as $swatch): ?>
                        <form class="swatch-form color-swatch-form" method="post" action="configuracion.php" data-color="<?= e($swatch) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="guardar_color">
                            <input type="hidden" name="color" value="<?= e($swatch) ?>">
                            <button class="color-swatch<?= strtolower($swatch) === $savedColor ? ' active' : '' ?>"
                                    type="submit" style="--swatch: <?= e($swatch) ?>"
                                    aria-label="Aplicar color <?= e($swatch) ?>"
                                    title="<?= e($swatch) ?>"></button>
                        </form>
                    <?php endforeach; ?>
                </div>

                <form class="custom-color-row" id="colorForm" method="post" action="configuracion.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="guardar_color">

                    <div>
                        <label class="form-label" for="colorPicker">Color personalizado</label>
                        <input class="form-control form-control-color" type="color" id="colorPicker" name="color"
                               value="<?= e($savedColor) ?>" title="Elegir color personalizado">
                    </div>

                    <div class="flex-grow-1">
                        <span class="form-label d-block">Valor HEX</span>
                        <span class="color-value" id="colorValue"><?= e(strtoupper($savedColor)) ?></span>
                    </div>

                    <button class="btn btn-primary" type="submit" id="saveColorBtn">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>
                        Aplicar
                    </button>
                </form>
            </section>

            <section class="settings-card">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-1">
                    <h2 class="settings-title mb-0"><i class="bi bi-fonts" aria-hidden="true"></i> Tipografía Linux del sistema</h2>
                    <span class="code-chip" id="activeFontBadge"><?= e($currentFontSpec['label']) ?></span>
                </div>
                <p class="settings-description">
                    Fuentes exclusivas del ecosistema Linux (Ubuntu, GNOME, Fedora, LibreOffice y Terminal) con ajuste óptico automático. Se aplica a toda la plataforma, incluyendo <strong>Iniciar sesión</strong>, <strong>Registro</strong> y <strong>Recuperar contraseña</strong>.
                </p>

                <div class="font-grid" role="group" aria-label="Selector de tipografía Linux">
                    <?php foreach (FUENTES_SISTEMA as $fKey => $fMeta): ?>
                        <?php $isCurrentFont = ($fKey === $savedFontKey); ?>
                        <form class="font-option-form" method="post" action="configuracion.php"
                              data-font-key="<?= e($fKey) ?>"
                              data-font-label="<?= e($fMeta['label']) ?>"
                              data-font-stack="<?= e($fMeta['css_stack']) ?>"
                              data-font-mono="<?= e($fMeta['mono_stack']) ?>"
                              data-font-size="<?= e($fMeta['base_size']) ?>"
                              data-font-lh="<?= e($fMeta['line_height']) ?>"
                              data-font-heading="<?= e($fMeta['heading_scale']) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="guardar_fuente">
                            <input type="hidden" name="fuente" value="<?= e($fKey) ?>">
                            <button type="submit"
                                    class="font-card<?= $isCurrentFont ? ' active' : '' ?>"
                                    aria-pressed="<?= $isCurrentFont ? 'true' : 'false' ?>">
                                <div class="font-card-head">
                                    <span class="font-card-name"><?= e($fMeta['label']) ?></span>
                                    <span class="mode-tag"><?= e($fMeta['distro']) ?></span>
                                </div>
                                <span class="font-card-sample" style="font-family: <?= e($fMeta['css_stack']) ?>;">
                                    Aa Bb Gg · UBV Lab 0123
                                </span>
                                <span class="font-card-desc"><?= e($fMeta['description']) ?></span>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="settings-card">
                <h2 class="settings-title"><i class="bi bi-layout-text-window-reverse" aria-hidden="true"></i> Densidad y formato horario</h2>
                <p class="settings-description">Personaliza el espaciado de las tablas y cómo se muestran las horas de las reservas.</p>

                <form method="post" action="configuracion.php" class="js-submit-once">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="guardar_apariencia">

                    <div class="mb-4">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <label class="form-label mb-0">Densidad de interfaz</label>
                            <span class="code-chip" id="densityActiveBadge"><?= $densidadUi === 'compacta' ? 'Modo Consola' : 'Modo Estudio' ?></span>
                        </div>
                        <p class="form-text mt-0 mb-3">
                            Ajusta el espaciado de tablas, tarjetas y cabecera según tu preferencia de lectura.
                        </p>

                        <div class="radio-cards-row">
                            <label class="radio-card layout-style-card<?= $densidadUi === 'comoda' ? ' active' : '' ?>">
                                <input class="form-check-input" type="radio" name="densidad_ui" value="comoda" <?= $densidadUi === 'comoda' ? 'checked' : '' ?>>
                                <div class="radio-card-content">
                                    <div class="d-flex align-items-center justify-content-between gap-2">
                                        <span class="radio-card-title"><i class="bi bi-grid-1x2 text-primary me-1" aria-hidden="true"></i> Modo Estudio</span>
                                        <span class="mode-tag">Espacioso</span>
                                    </div>
                                    <span class="radio-card-desc mt-1">
                                        Tarjetas amplias y filas de lectura holgada para supervisión cómoda.
                                    </span>
                                </div>
                            </label>

                            <label class="radio-card layout-style-card<?= $densidadUi === 'compacta' ? ' active' : '' ?>">
                                <input class="form-check-input" type="radio" name="densidad_ui" value="compacta" <?= $densidadUi === 'compacta' ? 'checked' : '' ?>>
                                <div class="radio-card-content">
                                    <div class="d-flex align-items-center justify-content-between gap-2">
                                        <span class="radio-card-title"><i class="bi bi-terminal text-info me-1" aria-hidden="true"></i> Modo Consola</span>
                                        <span class="mode-tag mode-tag-info">Compacto</span>
                                    </div>
                                    <span class="radio-card-desc mt-1">
                                        Métricas en una sola fila y tablas compactas para ver más registros por pantalla.
                                    </span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div class="mb-4">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <label class="form-label mb-0">Formato de hora</label>
                            <span class="code-chip" id="timeFormatBadge"><?= $formatoHora === '24h' ? '24h (14:30)' : '12h (02:30 PM)' ?></span>
                        </div>
                        <div class="radio-cards-row">
                            <label class="radio-card<?= $formatoHora === '12h' ? ' active' : '' ?>">
                                <input class="form-check-input" type="radio" name="formato_hora" value="12h" <?= $formatoHora === '12h' ? 'checked' : '' ?>>
                                <div class="radio-card-content">
                                    <span class="radio-card-title"><i class="bi bi-clock text-primary me-1" aria-hidden="true"></i> 12 horas (AM / PM)</span>
                                    <span class="radio-card-desc">Ejemplo: 07:00 AM – 02:30 PM</span>
                                </div>
                            </label>
                            <label class="radio-card<?= $formatoHora === '24h' ? ' active' : '' ?>">
                                <input class="form-check-input" type="radio" name="formato_hora" value="24h" <?= $formatoHora === '24h' ? 'checked' : '' ?>>
                                <div class="radio-card-content">
                                    <span class="radio-card-title"><i class="bi bi-stopwatch text-info me-1" aria-hidden="true"></i> 24 horas (Estándar)</span>
                                    <span class="radio-card-desc">Ejemplo: 07:00 – 14:30</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <button class="btn btn-primary" type="submit">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i> Guardar preferencias
                    </button>
                </form>
            </section>
            </div>

            <!-- Simulador / Vista previa interactiva -->
            <aside class="preview-stage" aria-label="Vista previa del tema">
                <div class="preview-topbar">
                    <span class="preview-brand"><span><i class="bi bi-cpu" aria-hidden="true"></i></span> UBV Lab</span>
                    <span class="preview-dot"></span>
                </div>
                <div class="preview-body">
                    <div class="preview-side">
                        <div class="preview-nav active"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i> Panel</div>
                        <div class="preview-nav"><i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i> Reportes</div>
                        <div class="preview-nav"><i class="bi bi-sliders2" aria-hidden="true"></i> Configuración</div>
                    </div>
                    <div class="preview-main">
                        <div class="preview-kpi">
                            <small>Reservas activas</small>
                            <strong><?= $previewActivas ?></strong>
                            <span class="preview-button"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nueva reserva</span>
                        </div>
                        <div class="preview-time-pill">
                            <i class="bi bi-clock" aria-hidden="true"></i>
                            <span id="previewTimeSample"><?= $formatoHora === '24h' ? '08:00 – 10:00' : '08:00 AM – 10:00 AM' ?></span>
                        </div>
                        <div class="preview-lines">
                            <div class="preview-line"></div>
                            <div class="preview-line short"></div>
                        </div>
                        <div class="preview-note">
                            <i class="bi bi-palette" aria-hidden="true"></i>
                            <span id="previewHex"><?= e(strtoupper($savedColor)) ?></span>
                            <span class="text-muted">·</span>
                            <i class="bi bi-fonts" aria-hidden="true"></i>
                            <span id="previewFont"><?= e($currentFontSpec['label']) ?></span>
                        </div>
                    </div>
                </div>
                <div class="preview-login-strip">
                    <div class="preview-login-label">
                        <span><i class="bi bi-shield-lock me-1 text-primary" aria-hidden="true"></i> Acceso / Login</span>
                        <span class="mode-tag">Tipografía sincronizada</span>
                    </div>
                    <div class="preview-login-mini">
                        <div class="preview-login-copy">
                            <strong>Iniciar sesión</strong>
                            <small>UBV Lab · Cédula o correo</small>
                        </div>
                        <span class="preview-login-btn"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Entrar</span>
                    </div>
                </div>
            </aside>
        </div>
    </div>

    <!-- 2. PESTAÑA: PERFIL PERSONAL -->
    <div class="tab-pane fade<?= $activeTab === 'perfil' ? ' show active' : '' ?>" id="panePerfil"
         role="tabpanel" aria-labelledby="tabPerfil" tabindex="0">
        <div class="settings-narrow">
        <section class="settings-card">
            <h2 class="settings-title"><i class="bi bi-person-lines-fill" aria-hidden="true"></i> Datos personales y contacto</h2>
            <p class="settings-description">Información del titular de la cuenta en el sistema de laboratorios UBV.</p>

            <form method="post" action="configuracion.php" class="js-submit-once">
                <?= csrf_field() ?>
                <input type="hidden" name="accion" value="guardar_perfil">

                <div class="form-grid mb-4">
                    <div>
                        <label class="form-label" for="pf_cedula">Cédula de identidad</label>
                        <div class="input-with-icon">
                            <i class="bi bi-card-text" aria-hidden="true"></i>
                            <input class="form-control" type="text" id="pf_cedula" value="<?= e($userDb['cedula'] ?? '') ?>" readonly>
                        </div>
                        <div class="form-text">Identificador institucional no modificable.</div>
                    </div>

                    <div>
                        <label class="form-label" for="pf_rol">Tipo de cuenta</label>
                        <div class="input-with-icon">
                            <i class="bi bi-shield-check" aria-hidden="true"></i>
                            <input class="form-control" type="text" id="pf_rol" value="<?= e($userDb['nombre_rol'] ?? 'Usuario') ?>" readonly>
                        </div>
                        <div class="form-text">Permisos otorgados según normativa académica.</div>
                    </div>

                    <div>
                        <label class="form-label" for="pf_nombre">Nombres <span class="required-mark">*</span></label>
                        <input class="form-control" type="text" id="pf_nombre" name="nombre"
                               value="<?= e($userDb['nombre'] ?? '') ?>" required minlength="2" maxlength="50">
                    </div>

                    <div>
                        <label class="form-label" for="pf_apellido">Apellidos <span class="required-mark">*</span></label>
                        <input class="form-control" type="text" id="pf_apellido" name="apellido"
                               value="<?= e($userDb['apellido'] ?? '') ?>" required minlength="2" maxlength="50">
                    </div>

                    <div>
                        <label class="form-label" for="pf_correo">Correo electrónico <span class="required-mark">*</span></label>
                        <div class="input-with-icon">
                            <i class="bi bi-envelope" aria-hidden="true"></i>
                            <input class="form-control" type="email" id="pf_correo" name="correo"
                                   value="<?= e($userDb['correo'] ?? '') ?>" required minlength="6" maxlength="100">
                        </div>
                    </div>

                    <div>
                        <label class="form-label" for="pf_telefono">Teléfono de contacto / WhatsApp <span class="required-mark">*</span></label>
                        <div class="input-with-icon">
                            <i class="bi bi-whatsapp" aria-hidden="true"></i>
                            <input class="form-control" type="tel" id="pf_telefono" name="telefono"
                                   value="<?= e($userDb['telefono'] ?? '') ?>" required pattern="^(0412|0414|0424|0416|0426)[0-9]{7}$" placeholder="04141234567">
                        </div>
                        <div class="form-text">Formatos válidos: 0412, 0414, 0424, 0416 o 0426.</div>
                    </div>

                    <div class="col-span-2">
                        <label class="form-label" for="pf_callmebot">Clave CallMeBot WhatsApp (opcional · para envío 100% automático)</label>
                        <div class="input-with-icon">
                            <i class="bi bi-key" aria-hidden="true"></i>
                            <input class="form-control" type="text" id="pf_callmebot" name="callmebot_user_key"
                                   value="<?= e($userCallMeBotKey) ?>" maxlength="32"
                                   placeholder="Opcional: clave de 7 dígitos de callmebot.com (dejar vacío para WhatsApp directo)">
                        </div>
                        <div class="form-text">
                            No es obligatoria: sin clave el sistema usa <strong>WhatsApp directo</strong> sin configurar nada. Si quieres que el código llegue automáticamente a tu WhatsApp, obtén tu clave gratis en <a href="https://www.callmebot.com/blog/free-api-whatsapp-messages/" target="_blank" rel="noopener noreferrer">callmebot.com</a>.
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 pt-3 border-top">
                    <span class="engine-note">
                        <i class="bi bi-calendar3" aria-hidden="true"></i> Registrado el <?= fecha_corta((string) ($userDb['creado_en'] ?? 'now')) ?>
                    </span>
                    <button class="btn btn-primary" type="submit">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i> Guardar datos de perfil
                    </button>
                </div>
            </form>
        </section>
        </div>
    </div>

    <!-- 3. PESTAÑA: SEGURIDAD Y ACCESO -->
    <div class="tab-pane fade<?= $activeTab === 'seguridad' ? ' show active' : '' ?>" id="paneSeguridad"
         role="tabpanel" aria-labelledby="tabSeguridad" tabindex="0">
        <div class="settings-wide">
        <div class="row g-3">
            <!-- Tarjeta 1: Cambio de Contraseña -->
            <div class="col-lg-6">
                <section class="settings-card h-100">
                    <h2 class="settings-title"><i class="bi bi-key-fill" aria-hidden="true"></i> Cambio de contraseña</h2>
                    <p class="settings-description">Actualice su clave de acceso para mayor protección de la cuenta.</p>

                    <form method="post" action="configuracion.php" class="js-submit-once">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="cambiar_clave">

                        <div class="mb-3">
                            <label class="form-label" for="sc_clave_actual">Contraseña actual <span class="required-mark">*</span></label>
                            <div class="password-wrap">
                                <input class="form-control" type="password" id="sc_clave_actual" name="clave_actual" required placeholder="••••••••">
                                <button class="password-toggle" type="button" data-toggle-password="sc_clave_actual" aria-label="Mostrar contraseña">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="sc_clave_nueva">Nueva contraseña <span class="required-mark">*</span></label>
                            <div class="password-wrap">
                                <input class="form-control" type="password" id="sc_clave_nueva" name="clave_nueva" required minlength="6" maxlength="64" placeholder="Mínimo 6 caracteres (letras y números)">
                                <button class="password-toggle" type="button" data-toggle-password="sc_clave_nueva" aria-label="Mostrar contraseña">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label" for="sc_clave_confirm">Confirmar nueva contraseña <span class="required-mark">*</span></label>
                            <div class="password-wrap">
                                <input class="form-control" type="password" id="sc_clave_confirm" name="clave_confirmacion" required minlength="6" maxlength="64" placeholder="Repita la nueva clave">
                                <button class="password-toggle" type="button" data-toggle-password="sc_clave_confirm" aria-label="Mostrar contraseña">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <button class="btn btn-primary w-100" type="submit">
                            <i class="bi bi-shield-check me-1" aria-hidden="true"></i> Actualizar contraseña
                        </button>
                    </form>
                </section>
            </div>

            <!-- Tarjeta 2: Pregunta y Respuesta de Seguridad -->
            <div class="col-lg-6">
                <section class="settings-card h-100">
                    <h2 class="settings-title"><i class="bi bi-patch-question-fill" aria-hidden="true"></i> Pregunta de recuperación</h2>
                    <p class="settings-description">Utilizada para restablecer el acceso en caso de bloqueo u olvido de clave.</p>

                    <form method="post" action="configuracion.php" class="js-submit-once">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="guardar_seguridad">

                        <div class="mb-3">
                            <label class="form-label" for="sc_pregunta">Pregunta de seguridad <span class="required-mark">*</span></label>
                            <select class="form-select" id="sc_pregunta" name="pregunta" required>
                                <?php foreach (PREGUNTAS_SEGURIDAD as $pOpt): ?>
                                    <option value="<?= e($pOpt) ?>" <?= ($userDb['pregunta'] ?? '') === $pOpt ? 'selected' : '' ?>>
                                        <?= e($pOpt) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="form-label" for="sc_respuesta">Respuesta secreta <span class="required-mark">*</span></label>
                            <input class="form-control" type="text" id="sc_respuesta" name="respuesta" required minlength="3" maxlength="60" placeholder="Ingrese su respuesta">
                            <div class="form-text">La respuesta se almacena cifrada con algoritmo seguro bcrypt.</div>
                        </div>

                        <button class="btn btn-primary w-100" type="submit">
                            <i class="bi bi-save" aria-hidden="true"></i> Guardar pregunta secreta
                        </button>
                    </form>
                </section>
            </div>
        </div>
        </div>
    </div>

    <!-- 4. PESTAÑA: CÓDIGO QR -->
    <div class="tab-pane fade<?= $activeTab === 'qr' ? ' show active' : '' ?>" id="paneQr"
         role="tabpanel" aria-labelledby="tabQr" tabindex="0">
        <div class="settings-narrow">
        <section class="settings-card">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-1">
                <h2 class="settings-title mb-0"><i class="bi bi-qr-code-scan text-primary" aria-hidden="true"></i> Código QR de acceso al sistema</h2>
                <span class="status-badge status-active">
                    <i class="bi bi-check2-circle" aria-hidden="true"></i> Escaneo directo activo
                </span>
            </div>
            <p class="settings-description">
                Cualquier estudiante o docente puede escanear este código QR con la cámara de su teléfono para abrir directamente <strong><?= e(APP_NAME) ?></strong> sin escribir la dirección web.
            </p>

            <div class="qr-layout-grid">
                <div class="qr-stage-card p-3 bg-surface-soft border rounded">
                    <div class="qr-frame" id="qrSettingsContainer">
                        <?= $qrMainSvg ?>
                    </div>
                    <div class="small text-muted">
                        Nivel de corrección ISO M (15%) · Generación nativa vectorial
                    </div>
                </div>

                <div>
                    <label class="form-label d-block">Dirección de destino del Código QR</label>
                    <div class="qr-url-box mb-3">
                        <i class="bi bi-globe2" aria-hidden="true"></i>
                        <span><?= e($qrUrl) ?></span>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <button type="button" class="btn btn-primary" data-qr-download-png="#qrSettingsContainer">
                            <i class="bi bi-download me-1" aria-hidden="true"></i> Descargar PNG
                        </button>
                        <a class="btn btn-light" href="api/qr.php?download=1">
                            <i class="bi bi-filetype-svg me-1" aria-hidden="true"></i> Descargar SVG
                        </a>
                        <button type="button" class="btn btn-light" data-copy-text="<?= e($qrUrl) ?>">
                            <i class="bi bi-clipboard me-1" aria-hidden="true"></i> Copiar enlace
                        </button>
                        <button type="button" class="btn btn-light" data-qr-print>
                            <i class="bi bi-printer me-1" aria-hidden="true"></i> Imprimir cartel QR
                        </button>
                    </div>

                    <div class="p-3 bg-surface-soft border rounded mb-4">
                        <h3 class="settings-subtitle mb-2"><i class="bi bi-phone text-primary me-1" aria-hidden="true"></i> ¿Cómo usarlo en el laboratorio?</h3>
                        <ul class="small text-secondary mb-0 ps-3">
                            <li>Escanea el código desde la cámara del celular o cualquier lector QR.</li>
                            <li>Redirige automáticamente a la dirección activa del sistema (en producción Vercel o servidor institucional).</li>
                            <li>Usa <strong>Imprimir cartel QR</strong> para colocar el acceso visible en la puerta o cartelera del laboratorio.</li>
                        </ul>
                    </div>

                    <?php if ($canSeeInfra): ?>
                        <div class="settings-divider"></div>
                        <form method="post" action="configuracion.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="guardar_qr_url">

                            <label class="form-label" for="qr_custom_url">URL personalizada del QR (opcional · solo Administrador)</label>
                            <div class="d-flex flex-wrap gap-2">
                                <input class="form-control flex-grow-1" type="url" id="qr_custom_url" name="qr_custom_url"
                                       value="<?= e($qrCustomUrl) ?>" maxlength="200"
                                       placeholder="Dejar vacío para detectar automáticamente el dominio actual">
                                <button class="btn btn-primary text-nowrap" type="submit">
                                    <i class="bi bi-save me-1" aria-hidden="true"></i> Guardar URL
                                </button>
                            </div>
                            <div class="form-text">
                                Útil si deseas fijar un dominio personalizado o apuntar desde XAMPP local a tu enlace en Vercel. Déjalo vacío para detección automática.
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        </div>
    </div>

    <!-- 5. PESTAÑA: SESIÓN Y SISTEMA -->
    <div class="tab-pane fade<?= $activeTab === 'sistema' ? ' show active' : '' ?>" id="paneSistema"
         role="tabpanel" aria-labelledby="tabSistema" tabindex="0">
        <div class="settings-wide">
        <div class="row g-3 align-items-start">
            <div class="<?= $canSeeInfra ? 'col-lg-5' : 'col-lg-7' ?>">
                <section class="settings-card">
                    <h2 class="settings-title"><i class="bi bi-clock-history text-primary" aria-hidden="true"></i> Tiempo de inactividad</h2>
                    <p class="settings-description">Configure el lapso máximo de inactividad antes del cierre automático de sesión.</p>

                    <form method="post" action="configuracion.php" class="mb-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="guardar_inactividad">

                        <div class="p-3 bg-surface-soft border rounded">
                            <label class="form-label d-block mb-2" for="cfg_inactividad">Tiempo de inactividad permitido</label>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <select class="form-select flex-grow-1" style="min-width: 180px;" id="cfg_inactividad" name="inactividad_segundos" required>
                                    <?php foreach (OPCIONES_INACTIVIDAD as $sec => $label): ?>
                                        <option value="<?= (int) $sec ?>" <?= $currentInactivity === $sec ? 'selected' : '' ?>>
                                            <?= e($label) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-primary text-nowrap" type="submit">
                                    <i class="bi bi-save me-1" aria-hidden="true"></i> Guardar
                                </button>
                            </div>
                            <div class="form-text mt-2">
                                Si no hay actividad en la pestaña durante este lapso, la sesión se cerrará automáticamente.
                            </div>
                        </div>
                    </form>

                    <div class="settings-divider"></div>

                    <h3 class="settings-subtitle"><i class="bi bi-shield-check text-primary me-1" aria-hidden="true"></i> Renovación de sesión</h3>
                    <p class="small text-secondary mb-3">
                        Regenera el identificador de sesión PHP y rota el token CSRF manteniendo su sesión activa.
                    </p>
                    <form method="post" action="configuracion.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="regenerar_sesion">
                        <button class="btn btn-light w-100" type="submit">
                            <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i> Renovar ID de sesión y token CSRF
                        </button>
                    </form>
                </section>
            </div>

            <?php if ($canSeeInfra): ?>
            <div class="col-lg-7">
                <section class="settings-card h-100">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <h2 class="settings-title mb-0"><i class="bi bi-database-check text-primary" aria-hidden="true"></i> Paridad Dual (MySQL ↔ PostgreSQL)</h2>
                        <?php if ($parityReport !== null): ?>
                            <span class="status-badge <?= $parityReport['ok'] ? 'status-active' : 'status-maintenance' ?>">
                                <i class="bi <?= $parityReport['ok'] ? 'bi-check2-circle' : 'bi-exclamation-triangle' ?>" aria-hidden="true"></i>
                                <?= $parityReport['ok'] ? '100% Sincronizado' : 'Divergencia detectada' ?>
                            </span>
                        <?php elseif ($parityDeferred): ?>
                            <span class="status-badge status-finished">
                                <i class="bi bi-lightning-charge" aria-hidden="true"></i> Bajo demanda
                            </span>
                        <?php else: ?>
                            <span class="status-badge status-cancelled">
                                <i class="bi bi-exclamation-octagon" aria-hidden="true"></i> No verificable
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="settings-description">Auditoría en vivo de conteo de filas y llaves primarias máximas en las 10 tablas de ambos motores.</p>

                    <?php if ($parityReport !== null): ?>
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <span class="code-chip">MySQL: <?= e($parityReport['mysql_version']) ?></span>
                            <span class="code-chip">PG: <?= e($parityReport['postgres_version']) ?></span>
                        </div>

                        <div class="table-responsive border rounded mb-3">
                            <table class="table data-table align-middle mb-0">
                                <thead>
                                <tr>
                                    <th>Tabla</th>
                                    <th class="text-end">MySQL (Filas / Max ID)</th>
                                    <th class="text-end">PostgreSQL (Filas / Max ID)</th>
                                    <th class="text-end">Estado</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($parityReport['tables'] as $tblName => $tblInfo): ?>
                                    <tr>
                                        <td><span class="code-chip"><?= e($tblName) ?></span></td>
                                        <td class="text-end"><?= (int) $tblInfo['mysql_count'] ?> <small class="text-muted">(#<?= (int) $tblInfo['mysql_max_id'] ?>)</small></td>
                                        <td class="text-end"><?= (int) $tblInfo['postgres_count'] ?> <small class="text-muted">(#<?= (int) $tblInfo['postgres_max_id'] ?>)</small></td>
                                        <td class="text-end">
                                            <?php if ($tblInfo['synced']): ?>
                                                <span class="status-badge status-active"><i class="bi bi-check2" aria-hidden="true"></i>OK</span>
                                            <?php else: ?>
                                                <span class="status-badge status-cancelled"><i class="bi bi-x-lg" aria-hidden="true"></i>Diff</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php elseif ($parityDeferred): ?>
                        <div class="p-3 bg-surface-soft border rounded mb-3 small text-secondary">
                            <i class="bi bi-speedometer2 text-primary me-1" aria-hidden="true"></i>
                            Para mantener la aplicación ágil, la auditoría en vivo de las 10 tablas se ejecuta al pulsar <strong>Verificar paridad ahora</strong> (o al abrir directamente esta pestaña).
                        </div>
                    <?php else: ?>
                        <div class="app-alert alert-warning mb-3">
                            <div class="app-alert-content">
                                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                                <span><?= e($parityError !== '' ? $parityError : 'Ambos motores deben estar activos para auditar la paridad.') ?></span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="d-flex flex-wrap gap-2">
                        <form method="post" action="configuracion.php" class="js-submit-once">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="verificar_sincronizacion">
                            <button class="btn btn-primary" type="submit" data-loading-text="Auditando…">
                                <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i> Verificar paridad ahora
                            </button>
                        </form>

                        <form method="post" action="configuracion.php" class="js-submit-once">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="sincronizar_secuencias">
                            <button class="btn btn-light" type="submit" data-loading-text="Alineando…">
                                <i class="bi bi-list-ol me-1" aria-hidden="true"></i> Alinear secuencias PostgreSQL
                            </button>
                        </form>
                    </div>
                </section>
            </div>

            <div class="col-12">
                <section class="settings-card">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <h2 class="settings-title mb-0"><i class="bi bi-envelope-at-fill text-primary" aria-hidden="true"></i> Servidor de Correo Saliente (SMTP)</h2>
                        <span class="status-badge <?= $smtpReady ? 'status-active' : 'status-maintenance' ?>">
                            <i class="bi <?= $smtpReady ? 'bi-check2-circle' : 'bi-exclamation-triangle' ?>" aria-hidden="true"></i>
                            <?= $smtpReady ? 'SMTP Configurado' : 'Sin configurar' ?>
                        </span>
                    </div>
                    <p class="settings-description">
                        Configura una cuenta SMTP real (por ejemplo Gmail con <strong>Contraseña de aplicación</strong> de 16 caracteres, Outlook o servidor institucional) para entregar los códigos de recuperación directo al correo del usuario.
                    </p>

                    <?php if ($smtpEnvManaged): ?>
                        <div class="app-alert alert-info mb-3" role="status">
                            <div class="app-alert-content">
                                <i class="bi bi-cloud-check-fill" aria-hidden="true"></i>
                                <span>En entorno <strong>Vercel</strong> las credenciales SMTP se leen de <code>Settings → Environment Variables</code> (<code>SMTP_*</code>). Puedes verificar la entrega en vivo con el botón <strong>Enviar prueba ahora</strong>.</span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="configuracion.php" class="mb-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="guardar_smtp">

                        <div class="row g-3 mb-3">
                            <div class="col-md-5">
                                <label class="form-label" for="smtp_host">Servidor SMTP <span class="required-mark">*</span></label>
                                <input class="form-control" type="text" id="smtp_host" name="smtp_host" required
                                       value="<?= e($smtpConfig['host'] ?? 'smtp.gmail.com') ?>" placeholder="smtp.gmail.com">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="smtp_port">Puerto <span class="required-mark">*</span></label>
                                <input class="form-control" type="number" id="smtp_port" name="smtp_port" required min="1" max="65535"
                                       value="<?= (int) ($smtpConfig['port'] ?? 587) ?>" placeholder="587">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="smtp_encryption">Cifrado <span class="required-mark">*</span></label>
                                <select class="form-select" id="smtp_encryption" name="smtp_encryption" required>
                                    <option value="tls"<?= ($smtpConfig['encryption'] ?? 'tls') === 'tls' ? ' selected' : '' ?>>STARTTLS (Puerto 587 - Recomendado)</option>
                                    <option value="ssl"<?= ($smtpConfig['encryption'] ?? '') === 'ssl' ? ' selected' : '' ?>>SSL/TLS (Puerto 465)</option>
                                    <option value="none"<?= ($smtpConfig['encryption'] ?? '') === 'none' ? ' selected' : '' ?>>Sin cifrado (Solo local)</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="smtp_username">Correo / Usuario SMTP <span class="required-mark">*</span></label>
                                <input class="form-control" type="text" id="smtp_username" name="smtp_username"
                                       value="<?= e($smtpConfig['username'] ?? '') ?>" placeholder="tucorreo@gmail.com">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="smtp_password">Contraseña / Clave de aplicación <?= empty($smtpConfig['password']) ? '<span class="required-mark">*</span>' : '' ?></label>
                                <div class="password-wrap">
                                    <input class="form-control" type="password" id="smtp_password" name="smtp_password"
                                           placeholder="<?= !empty($smtpConfig['password']) ? 'Guardada (dejar vacío para mantener)' : 'xxxx xxxx xxxx xxxx' ?>"
                                           autocomplete="new-password">
                                    <button class="password-toggle" type="button" data-toggle-password="smtp_password" aria-label="Mostrar contraseña SMTP">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="form-text">En Gmail: Cuenta Google → Seguridad → Verificación en 2 pasos → Contraseñas de aplicaciones.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="smtp_from_email">Correo remitente</label>
                                <input class="form-control" type="email" id="smtp_from_email" name="smtp_from_email"
                                       value="<?= e($smtpConfig['from_email'] ?? '') ?>" placeholder="Mismo correo SMTP">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="smtp_from_name">Nombre remitente</label>
                                <input class="form-control" type="text" id="smtp_from_name" name="smtp_from_name" maxlength="120"
                                       value="<?= e($smtpConfig['from_name'] ?? (APP_NAME . ' · ' . APP_SUBTITLE)) ?>">
                            </div>
                        </div>

                        <button class="btn btn-primary" type="submit"<?= $smtpEnvManaged ? ' disabled' : '' ?>>
                            <i class="bi bi-save me-1" aria-hidden="true"></i> Guardar configuración SMTP
                        </button>
                    </form>

                    <div class="settings-divider"></div>

                    <form method="post" action="configuracion.php" class="row g-2 align-items-end">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="probar_smtp">
                        <div class="col-md-8">
                            <label class="form-label" for="correo_prueba">Enviar correo de prueba a</label>
                            <input class="form-control" type="email" id="correo_prueba" name="correo_prueba" required
                                   value="<?= e($userDb['correo'] ?? '') ?>" placeholder="destino@gmail.com">
                        </div>
                        <div class="col-md-4">
                            <button class="btn btn-light w-100" type="submit"<?= !$smtpReady ? ' disabled' : '' ?>>
                                <i class="bi bi-send-check me-1" aria-hidden="true"></i> Enviar prueba ahora
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            <div class="col-12">
                <section class="settings-card">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <h2 class="settings-title mb-0"><i class="bi bi-whatsapp text-success" aria-hidden="true"></i> Envío de códigos por WhatsApp / Teléfono</h2>
                        <span class="status-badge <?= $smsReady ? 'status-active' : 'status-maintenance' ?>">
                            <i class="bi <?= $smsReady ? 'bi-check2-circle' : 'bi-exclamation-triangle' ?>" aria-hidden="true"></i>
                            <?= $smsReady ? e($smsProviderLabel . ' activo') : 'Sin configurar' ?>
                        </span>
                    </div>
                    <p class="settings-description">
                        Por defecto funciona con <strong>WhatsApp directo</strong> sin configurar absolutamente nada. Si deseas que el servidor empuje el mensaje automáticamente a WhatsApp sin abrir enlace, puedes activar <strong>CallMeBot</strong> (gratis, solo 1 clave) o una pasarela SMS en la nube.
                    </p>

                    <?php if ($smsEnvManaged): ?>
                        <div class="app-alert alert-info mb-3" role="status">
                            <div class="app-alert-content">
                                <i class="bi bi-cloud-check-fill" aria-hidden="true"></i>
                                <span>Las credenciales provienen de <code>Environment Variables</code> en Vercel (<code>CALLMEBOT_APIKEY</code>, <code>VONAGE_*</code>, <code>INFOBIP_*</code>, <code>TWILIO_*</code> o <code>SMS_WEBHOOK_URL</code>).</span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="configuracion.php" class="mb-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="guardar_sms">

                        <div class="row g-3 mb-3">
                            <div class="col-md-7">
                                <label class="form-label" for="sms_provider">Canal telefónico <span class="required-mark">*</span></label>
                                <select class="form-select" id="sms_provider" name="sms_provider" required>
                                    <option value="greenapi"<?= ($smsConfig['provider'] ?? 'whatsapp_direct') === 'greenapi' ? ' selected' : '' ?>>WhatsApp automático a cada usuario (GREEN-API · Gratis, sin instalar apps · Recomendado)</option>
                                    <option value="whatsapp_direct"<?= ($smsConfig['provider'] ?? 'whatsapp_direct') === 'whatsapp_direct' ? ' selected' : '' ?>>WhatsApp directo — Cero configuración · Abre enlace wa.me</option>
                                    <option value="callmebot"<?= ($smsConfig['provider'] ?? '') === 'callmebot' ? ' selected' : '' ?>>WhatsApp personal (CallMeBot) — Solo 1 clave gratuita</option>
                                    <option value="vonage"<?= ($smsConfig['provider'] ?? '') === 'vonage' ? ' selected' : '' ?>>Vonage SMS (Nube)</option>
                                    <option value="infobip"<?= ($smsConfig['provider'] ?? '') === 'infobip' ? ' selected' : '' ?>>Infobip SMS (Nube)</option>
                                    <option value="twilio"<?= ($smsConfig['provider'] ?? '') === 'twilio' ? ' selected' : '' ?>>Twilio (WhatsApp Sandbox o SMS · Nube)</option>
                                    <option value="webhook"<?= ($smsConfig['provider'] ?? '') === 'webhook' ? ' selected' : '' ?>>Pasarela HTTP Webhook JSON</option>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="sms_country_code">Código telefónico de país <span class="required-mark">*</span></label>
                                <input class="form-control" type="text" id="sms_country_code" name="sms_country_code" required
                                       pattern="^\+[0-9]{1,4}$" value="<?= e($smsConfig['country_code'] ?? '+58') ?>" placeholder="+58">
                                <div class="form-text">Venezuela: <code>+58</code> (convierte 0414… en +58414…).</div>
                            </div>
                        </div>

                        <div id="smsGreenapiFields" class="row g-3 mb-3<?= ($smsConfig['provider'] ?? 'whatsapp_direct') !== 'greenapi' ? ' d-none' : '' ?>">
                            <div class="col-12">
                                <div class="p-3 bg-surface-soft border rounded small text-secondary">
                                    <strong>Envío automático real a cualquier usuario (sin instalar apps en el celular · solo escaneas QR como WhatsApp Web):</strong>
                                    1) Crea tu cuenta gratis en <a href="https://green-api.com/" target="_blank" rel="noopener noreferrer">green-api.com</a> (Plan <strong>Developer $0</strong>, sin tarjeta) ·
                                    2) Crea una instancia y vincúlala con tu WhatsApp normal (<em>Dispositivos vinculados → Escanear QR</em>) ·
                                    3) Copia <strong>apiUrl</strong>, <strong>idInstance</strong> y <strong>apiTokenInstance</strong> abajo. A partir de ahí, cualquier usuario solo registra su teléfono y recibe el código automáticamente en su WhatsApp.
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="greenapi_url">GREEN-API URL <span class="required-mark">*</span></label>
                                <input class="form-control" type="text" id="greenapi_url" name="greenapi_url"
                                       value="<?= e($smsConfig['greenapi_url'] ?? 'https://api.green-api.com') ?>" placeholder="https://7105.api.greenapi.com">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="greenapi_instance_id">idInstance <?= empty($smsConfig['greenapi_instance_id']) ? '<span class="required-mark">*</span>' : '' ?></label>
                                <input class="form-control" type="text" id="greenapi_instance_id" name="greenapi_instance_id"
                                       value="<?= e($smsConfig['greenapi_instance_id'] ?? '') ?>" placeholder="Ej. 7105123456">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="greenapi_token">apiTokenInstance <?= empty($smsConfig['greenapi_token']) ? '<span class="required-mark">*</span>' : '' ?></label>
                                <div class="password-wrap">
                                    <input class="form-control" type="password" id="greenapi_token" name="greenapi_token"
                                           placeholder="<?= !empty($smsConfig['greenapi_token']) ? 'Guardado (dejar vacío para mantener)' : 'Token de instancia' ?>"
                                           autocomplete="new-password">
                                    <button class="password-toggle" type="button" data-toggle-password="greenapi_token" aria-label="Mostrar apiTokenInstance">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div id="smsWhatsappDirectInfo" class="p-3 bg-surface-soft border rounded small text-secondary mb-3<?= ($smsConfig['provider'] ?? 'whatsapp_direct') !== 'whatsapp_direct' ? ' d-none' : '' ?>">
                            <strong>Listo sin configurar nada:</strong> en <strong>Recuperar clave → WhatsApp</strong> el sistema genera un código de 6 dígitos cifrado con vencimiento de 10 minutos y abre WhatsApp directamente hacia el teléfono registrado (<code>wa.me/+58…</code>). Si algún usuario agrega su clave personal de CallMeBot en <strong>Perfil personal</strong>, ese usuario recibirá el WhatsApp de forma 100% automática.
                        </div>

                        <div id="smsCallmebotFields" class="row g-3 mb-3<?= ($smsConfig['provider'] ?? 'whatsapp_direct') !== 'callmebot' ? ' d-none' : '' ?>">
                            <div class="col-12">
                                <div class="p-3 bg-surface-soft border rounded small text-secondary">
                                    <strong>Activación en 20 segundos (sin crear cuentas ni instalar apps):</strong>
                                    1) Abre <a href="https://www.callmebot.com/blog/free-api-whatsapp-messages/" target="_blank" rel="noopener noreferrer">callmebot.com</a> y envía por WhatsApp el mensaje <code>I allow callmebot to send me messages</code> al bot indicado ·
                                    2) CallMeBot te responderá en WhatsApp con tu <strong>API Key</strong> ·
                                    3) Pégala abajo y guarda.
                                </div>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label" for="callmebot_apikey">CallMeBot API Key <?= empty($smsConfig['callmebot_apikey']) ? '<span class="required-mark">*</span>' : '' ?></label>
                                <div class="password-wrap">
                                    <input class="form-control" type="password" id="callmebot_apikey" name="callmebot_apikey"
                                           placeholder="<?= !empty($smsConfig['callmebot_apikey']) ? 'Guardada (dejar vacío para mantener)' : 'Ej. 1234567' ?>"
                                           autocomplete="new-password">
                                    <button class="password-toggle" type="button" data-toggle-password="callmebot_apikey" aria-label="Mostrar API Key de CallMeBot">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div id="smsVonageFields" class="row g-3 mb-3<?= ($smsConfig['provider'] ?? 'whatsapp_direct') !== 'vonage' ? ' d-none' : '' ?>">
                            <div class="col-12">
                                <div class="p-3 bg-surface-soft border rounded small text-secondary">
                                    <strong>Cómo activar Vonage SMS en 2 minutos (sin instalar nada en tu teléfono):</strong>
                                    1) Crea tu cuenta gratis en <code>dashboard.nexmo.com</code> (sin tarjeta) y verifica tu número <code>+58…</code> ·
                                    2) En la pantalla principal copia tu <strong>API Key</strong> y tu <strong>API Secret</strong> ·
                                    3) Pégalos abajo y pulsa <strong>Guardar configuración SMS</strong>.
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="vonage_api_key">Vonage API Key <?= empty($smsConfig['vonage_api_key']) ? '<span class="required-mark">*</span>' : '' ?></label>
                                <input class="form-control" type="text" id="vonage_api_key" name="vonage_api_key"
                                       value="<?= e($smsConfig['vonage_api_key'] ?? '') ?>" placeholder="Ej. a1b2c3d4">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="vonage_api_secret">Vonage API Secret <?= empty($smsConfig['vonage_api_secret']) ? '<span class="required-mark">*</span>' : '' ?></label>
                                <div class="password-wrap">
                                    <input class="form-control" type="password" id="vonage_api_secret" name="vonage_api_secret"
                                           placeholder="<?= !empty($smsConfig['vonage_api_secret']) ? 'Guardado (dejar vacío para mantener)' : 'API Secret de Vonage' ?>"
                                           autocomplete="new-password">
                                    <button class="password-toggle" type="button" data-toggle-password="vonage_api_secret" aria-label="Mostrar API Secret de Vonage">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="vonage_from">Remitente (Sender ID)</label>
                                <input class="form-control" type="text" id="vonage_from" name="vonage_from" maxlength="15"
                                       value="<?= e($smsConfig['vonage_from'] ?? 'UBVLab') ?>" placeholder="UBVLab">
                            </div>
                        </div>

                        <div id="smsInfobipFields" class="row g-3 mb-3<?= ($smsConfig['provider'] ?? 'whatsapp_direct') !== 'infobip' ? ' d-none' : '' ?>">
                            <div class="col-12">
                                <div class="p-3 bg-surface-soft border rounded small text-secondary">
                                    <strong>Cómo activar Infobip SMS gratis (sin instalar nada en tu teléfono):</strong>
                                    1) Regístrate gratis en <code>portal.infobip.com</code> (incluye 15 SMS gratis sin tarjeta) y verifica tu número <code>+58…</code> ·
                                    2) En el inicio copia tu <strong>API Base URL</strong> (ej. <code>xxxxx.api.infobip.com</code>) y tu <strong>API Key</strong> ·
                                    3) Pégalos abajo y guarda.
                                </div>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="infobip_base_url">Infobip Base URL <?= empty($smsConfig['infobip_base_url']) ? '<span class="required-mark">*</span>' : '' ?></label>
                                <input class="form-control" type="text" id="infobip_base_url" name="infobip_base_url"
                                       value="<?= e($smsConfig['infobip_base_url'] ?? '') ?>" placeholder="https://xxxxx.api.infobip.com">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="infobip_api_key">Infobip API Key <?= empty($smsConfig['infobip_api_key']) ? '<span class="required-mark">*</span>' : '' ?></label>
                                <div class="password-wrap">
                                    <input class="form-control" type="password" id="infobip_api_key" name="infobip_api_key"
                                           placeholder="<?= !empty($smsConfig['infobip_api_key']) ? 'Guardada (dejar vacío para mantener)' : 'API Key de Infobip' ?>"
                                           autocomplete="new-password">
                                    <button class="password-toggle" type="button" data-toggle-password="infobip_api_key" aria-label="Mostrar API Key de Infobip">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="infobip_from">Remitente</label>
                                <input class="form-control" type="text" id="infobip_from" name="infobip_from" maxlength="15"
                                       value="<?= e($smsConfig['infobip_from'] ?? 'InfoSMS') ?>" placeholder="InfoSMS">
                            </div>
                        </div>

                        <div id="smsTwilioFields" class="row g-3 mb-3<?= ($smsConfig['provider'] ?? 'whatsapp_direct') !== 'twilio' ? ' d-none' : '' ?>">
                            <div class="col-12">
                                <div class="p-3 bg-surface-soft border rounded small text-secondary">
                                    <strong>Twilio WhatsApp o SMS:</strong>
                                    para enviar por <strong>WhatsApp Sandbox</strong> de Twilio coloca en remitente <code>whatsapp:+14155238886</code> (recomendado en Venezuela); para <strong>SMS</strong> coloca tu número Twilio <code>+1…</code>.
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="twilio_sid">Twilio Account SID</label>
                                <input class="form-control" type="text" id="twilio_sid" name="twilio_sid"
                                       value="<?= e($smsConfig['twilio_sid'] ?? '') ?>" placeholder="ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="twilio_token">Twilio Auth Token</label>
                                <div class="password-wrap">
                                    <input class="form-control" type="password" id="twilio_token" name="twilio_token"
                                           placeholder="<?= !empty($smsConfig['twilio_token']) ? 'Guardado (dejar vacío para mantener)' : 'Auth Token de Twilio' ?>"
                                           autocomplete="new-password">
                                    <button class="password-toggle" type="button" data-toggle-password="twilio_token" aria-label="Mostrar Auth Token">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="twilio_from">Remitente Twilio (WhatsApp o SMS)</label>
                                <input class="form-control" type="text" id="twilio_from" name="twilio_from"
                                       value="<?= e($smsConfig['twilio_from'] ?? '') ?>" placeholder="whatsapp:+14155238886">
                            </div>
                        </div>

                        <div id="smsWebhookFields" class="row g-3 mb-3<?= ($smsConfig['provider'] ?? 'whatsapp_direct') !== 'webhook' ? ' d-none' : '' ?>">
                            <div class="col-md-7">
                                <label class="form-label" for="sms_webhook_url">URL del endpoint Webhook (POST JSON)</label>
                                <input class="form-control" type="url" id="sms_webhook_url" name="sms_webhook_url"
                                       value="<?= e($smsConfig['webhook_url'] ?? '') ?>" placeholder="https://tu-pasarela-sms.com/api/send">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="sms_webhook_token">Token Bearer (opcional)</label>
                                <div class="password-wrap">
                                    <input class="form-control" type="password" id="sms_webhook_token" name="sms_webhook_token"
                                           placeholder="<?= !empty($smsConfig['webhook_token']) ? 'Guardado (dejar vacío para mantener)' : 'Bearer token opcional' ?>"
                                           autocomplete="new-password">
                                    <button class="password-toggle" type="button" data-toggle-password="sms_webhook_token" aria-label="Mostrar token Webhook">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <button class="btn btn-primary" type="submit"<?= $smsEnvManaged ? ' disabled' : '' ?>>
                            <i class="bi bi-save me-1" aria-hidden="true"></i> Guardar configuración SMS
                        </button>
                    </form>

                    <div class="settings-divider"></div>

                    <form method="post" action="configuracion.php" class="row g-2 align-items-end">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="probar_sms">
                        <div class="col-md-8">
                            <label class="form-label" for="telefono_prueba">Probar envío a tu WhatsApp / teléfono</label>
                            <input class="form-control" type="tel" id="telefono_prueba" name="telefono_prueba" required
                                   pattern="^(0412|0414|0424|0416|0426)[0-9]{7}$"
                                   value="<?= e($userDb['telefono'] ?? '') ?>" placeholder="04141234567">
                        </div>
                        <div class="col-md-4">
                            <button class="btn btn-whatsapp w-100" type="submit"<?= !$smsReady ? ' disabled' : '' ?>>
                                <i class="bi bi-whatsapp me-1" aria-hidden="true"></i> Probar WhatsApp
                            </button>
                        </div>
                    </form>

                    <?php if ($lastWhatsappTestUrl !== ''): ?>
                        <div class="whatsapp-dispatch-box mt-3">
                            <a class="btn btn-whatsapp w-100" href="<?= e($lastWhatsappTestUrl) ?>" target="_blank" rel="noopener noreferrer">
                                <i class="bi bi-whatsapp me-1" aria-hidden="true"></i> Abrir prueba en WhatsApp ahora
                            </a>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
            <?php endif; ?>
        </div>
        </div>
    </div>
</div>

<!-- Cartel exclusivo para impresión del Código QR (visible solo al pulsar "Imprimir cartel QR") -->
<section class="qr-poster-print" aria-hidden="true">
    <p style="text-transform:uppercase;letter-spacing:.08em;font-weight:700;margin-bottom:4pt;"><?= e(APP_INSTITUTION) ?></p>
    <h1><?= e(APP_NAME) ?> · <?= e(APP_SUBTITLE) ?></h1>
    <p>Escanea este código QR con la cámara de tu teléfono para acceder al sistema de reservas del laboratorio.</p>
    <div class="qr-frame">
        <?= $qrPosterSvg ?>
    </div>
    <div class="qr-poster-url"><?= e($qrUrl) ?></div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
