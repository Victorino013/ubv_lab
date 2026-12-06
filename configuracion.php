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

// Consultar datos completos del usuario desde la base de datos
$userDb = Database::fetchOne(
    'SELECT u.*, r.nombre_rol, p.pregunta
     FROM usuarios u
     INNER JOIN roles r ON r.id_rol = u.id_rol
     LEFT JOIN preguntas_seguridad p ON p.id_usuario = u.id_usuario
     WHERE u.id_usuario = ?',
    [$userId]
);

$storedConfig = Database::fetchOne(
    'SELECT color_tema, densidad_ui, formato_hora, inactividad_segundos FROM configuracion_usuario WHERE id_usuario = ?',
    [$userId]
);

$savedColor = strtolower((string) ($storedConfig['color_tema'] ?? theme_color()));
$densidadUi = (string) ($storedConfig['densidad_ui'] ?? 'comoda');
$formatoHora = (string) ($storedConfig['formato_hora'] ?? '12h');
$currentInactivity = (int) ($storedConfig['inactividad_segundos'] ?? $_SESSION['usuario']['inactividad_segundos'] ?? 120);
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
                $savedSms = SmsService::saveConfig($_POST);
                flash('success', 'Pasarela SMS actualizada (' . SmsService::providerLabel() . ').');
                redirect('configuracion.php?tab=sistema');

            case 'probar_sms':
                if (!RolePolicy::can('sistema.infraestructura')) {
                    throw new InvalidArgumentException('Solo un administrador puede enviar SMS de prueba.');
                }
                $destPhone = trim((string) ($_POST['telefono_prueba'] ?? ($userDb['telefono'] ?? '')));
                $delivery = SmsService::sendTestSms($destPhone, nombre_completo($user));
                if (($delivery['mode'] ?? 'demo') === 'demo') {
                    flash('info', 'Prueba SMS completada en Modo Demostración para ' . $delivery['masked_phone'] . ' (código generado: ' . $delivery['demo_code'] . ').');
                } else {
                    flash('success', 'SMS de prueba enviado exitosamente a ' . $delivery['masked_phone'] . ' vía ' . $delivery['provider_label'] . '.');
                }
                redirect('configuracion.php?tab=sistema');

            case 'guardar_perfil':
                $userService->actualizarPerfil($userId, $_POST);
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
$smsMode = $canSeeInfra ? SmsService::activeMode() : 'demo';
$smsEnvManaged = $canSeeInfra ? SmsService::isEnvManaged() : false;
$smsProviderLabel = SmsService::providerLabel($smsMode);
$qrCustomUrl = AppSettings::customQrUrl();
$qrUrl = AppSettings::systemUrl();
$qrMainSvg = QrCodeService::renderSvg($qrUrl, 250);
$qrPosterSvg = QrCodeService::renderSvg($qrUrl, 320);
$currentFontSpec = AppSettings::fontSpec();
$savedFontKey = (string) $currentFontSpec['key'];
$parityReport = null;
$parityError = '';
if ($canSeeInfra) {
    try {
        $parityReport = Database::checkParity();
    } catch (Throwable $e) {
        $parityError = $e->getMessage();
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

                <form class="custom-color-row mb-4" id="colorForm" method="post" action="configuracion.php">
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
                        <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>
                        Aplicar
                    </button>
                </form>

                <div class="settings-divider"></div>

                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-1">
                    <h2 class="settings-title mb-0"><i class="bi bi-fonts" aria-hidden="true"></i> Tipografía del sistema</h2>
                    <span class="code-chip" id="activeFontBadge"><?= e($currentFontSpec['label']) ?></span>
                </div>
                <p class="settings-description">
                    Cambia la fuente de toda la plataforma en tiempo real, incluyendo las pantallas públicas de <strong>Iniciar sesión</strong>, <strong>Registro</strong> y <strong>Recuperar contraseña</strong>.
                </p>

                <div class="font-grid mb-4" role="group" aria-label="Selector de tipografía del sistema">
                    <?php foreach (FUENTES_SISTEMA as $fKey => $fMeta): ?>
                        <?php $isCurrentFont = ($fKey === $savedFontKey); ?>
                        <form class="font-option-form" method="post" action="configuracion.php"
                              data-font-key="<?= e($fKey) ?>"
                              data-font-label="<?= e($fMeta['label']) ?>"
                              data-font-stack="<?= e($fMeta['css_stack']) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="guardar_fuente">
                            <input type="hidden" name="fuente" value="<?= e($fKey) ?>">
                            <button type="submit"
                                    class="font-card<?= $isCurrentFont ? ' active' : '' ?>"
                                    aria-pressed="<?= $isCurrentFont ? 'true' : 'false' ?>">
                                <div class="font-card-head">
                                    <span class="font-card-name"><?= e($fMeta['label']) ?></span>
                                    <span class="mode-tag"><?= e($fMeta['category']) ?></span>
                                </div>
                                <span class="font-card-sample" style="font-family: <?= e($fMeta['css_stack']) ?>;">
                                    Aa Bb · UBV Lab 0123
                                </span>
                                <span class="font-card-desc"><?= e($fMeta['description']) ?></span>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>

                <div class="settings-divider"></div>

                <form method="post" action="configuracion.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="guardar_apariencia">

                    <div class="mb-4">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <label class="form-label mb-0">Densidad de interfaz</label>
                            <span class="code-chip"><?= $densidadUi === 'compacta' ? 'Modo Consola' : 'Modo Estudio' ?></span>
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
                            <span class="code-chip"><?= $formatoHora === '24h' ? '24h (14:30)' : '12h (02:30 PM)' ?></span>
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
                        <i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Guardar preferencias
                    </button>
                </form>
            </section>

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
                            <strong><?= (int) (Database::fetchValue("SELECT COUNT(*) FROM reservas_laboratorio WHERE estado_reserva = 'Activa'") ?? 0) ?></strong>
                            <span class="preview-button"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nueva reserva</span>
                        </div>
                        <div class="preview-lines">
                            <div class="preview-line"></div>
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
            </aside>
        </div>
    </div>

    <!-- 2. PESTAÑA: PERFIL PERSONAL -->
    <div class="tab-pane fade<?= $activeTab === 'perfil' ? ' show active' : '' ?>" id="panePerfil"
         role="tabpanel" aria-labelledby="tabPerfil" tabindex="0">
        <section class="settings-card">
            <h2 class="settings-title"><i class="bi bi-person-lines-fill" aria-hidden="true"></i> Datos personales y contacto</h2>
            <p class="settings-description">Información del titular de la cuenta en el sistema de laboratorios UBV.</p>

            <form method="post" action="configuracion.php">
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
                        <label class="form-label" for="pf_telefono">Teléfono de contacto <span class="required-mark">*</span></label>
                        <div class="input-with-icon">
                            <i class="bi bi-telephone" aria-hidden="true"></i>
                            <input class="form-control" type="tel" id="pf_telefono" name="telefono"
                                   value="<?= e($userDb['telefono'] ?? '') ?>" required pattern="^(0412|0414|0424|0416|0426)[0-9]{7}$" placeholder="04141234567">
                        </div>
                        <div class="form-text">Formatos válidos: 0412, 0414, 0424, 0416 o 0426.</div>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between pt-3 border-top">
                    <span class="engine-note">
                        <i class="bi bi-calendar3" aria-hidden="true"></i> Registrado el <?= fecha_corta((string) ($userDb['creado_en'] ?? 'now')) ?>
                    </span>
                    <button class="btn btn-primary" type="submit">
                        <i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Guardar datos de perfil
                    </button>
                </div>
            </form>
        </section>
    </div>

    <!-- 3. PESTAÑA: SEGURIDAD Y ACCESO -->
    <div class="tab-pane fade<?= $activeTab === 'seguridad' ? ' show active' : '' ?>" id="paneSeguridad"
         role="tabpanel" aria-labelledby="tabSeguridad" tabindex="0">
        <div class="row g-4">
            <!-- Tarjeta 1: Cambio de Contraseña -->
            <div class="col-lg-6">
                <section class="settings-card h-100">
                    <h2 class="settings-title"><i class="bi bi-key-fill" aria-hidden="true"></i> Cambio de contraseña</h2>
                    <p class="settings-description">Actualice su clave de acceso para mayor protección de la cuenta.</p>

                    <form method="post" action="configuracion.php">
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

                    <form method="post" action="configuracion.php">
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
                            <i class="bi bi-save me-1" aria-hidden="true"></i> Guardar pregunta secreta
                        </button>
                    </form>
                </section>
            </div>
        </div>
    </div>

    <!-- 4. PESTAÑA: CÓDIGO QR -->
    <div class="tab-pane fade<?= $activeTab === 'qr' ? ' show active' : '' ?>" id="paneQr"
         role="tabpanel" aria-labelledby="tabQr" tabindex="0">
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

    <!-- 5. PESTAÑA: SESIÓN Y SISTEMA -->
    <div class="tab-pane fade<?= $activeTab === 'sistema' ? ' show active' : '' ?>" id="paneSistema"
         role="tabpanel" aria-labelledby="tabSistema" tabindex="0">
        <div class="row g-4">
            <div class="<?= $canSeeInfra ? 'col-lg-5' : 'col-lg-7 mx-auto' ?>">
                <section class="settings-card h-100">
                    <h2 class="settings-title"><i class="bi bi-clock-history text-primary" aria-hidden="true"></i> Tiempo de inactividad</h2>
                    <p class="settings-description">Configure el lapso máximo de inactividad antes del cierre automático de sesión.</p>

                    <form method="post" action="configuracion.php" class="mb-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="guardar_inactividad">

                        <div class="p-3 bg-surface-soft border rounded">
                            <label class="form-label d-block mb-2" for="cfg_inactividad">Tiempo de inactividad permitido</label>
                            <div class="d-flex align-items-center gap-2">
                                <select class="form-select" id="cfg_inactividad" name="inactividad_segundos" required>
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
                    <?php else: ?>
                        <div class="app-alert alert-warning mb-3">
                            <div class="app-alert-content">
                                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                                <span><?= e($parityError !== '' ? $parityError : 'Ambos motores deben estar activos para auditar la paridad.') ?></span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="d-flex flex-wrap gap-2">
                        <form method="post" action="configuracion.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="verificar_sincronizacion">
                            <button class="btn btn-primary" type="submit">
                                <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i> Verificar paridad ahora
                            </button>
                        </form>

                        <form method="post" action="configuracion.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="accion" value="sincronizar_secuencias">
                            <button class="btn btn-light" type="submit">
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
                        <h2 class="settings-title mb-0"><i class="bi bi-phone-vibrate-fill text-primary" aria-hidden="true"></i> Pasarela SMS (Recuperación telefónica)</h2>
                        <span class="status-badge <?= $smsMode === 'demo' ? 'status-maintenance' : 'status-active' ?>">
                            <i class="bi <?= $smsMode === 'demo' ? 'bi-phone' : 'bi-broadcast' ?>" aria-hidden="true"></i>
                            <?= e($smsProviderLabel) ?>
                        </span>
                    </div>
                    <p class="settings-description">
                        Controla el envío de códigos OTP de 6 dígitos al número telefónico del usuario en <strong>Recuperar contraseña</strong>. Opera en modo híbrido: envío real con <strong>Twilio SMS</strong> o <strong>Webhook HTTP</strong>, o <strong>Modo Demostración</strong> integrado sin cuentas externas.
                    </p>

                    <?php if ($smsEnvManaged): ?>
                        <div class="app-alert alert-info mb-3" role="status">
                            <div class="app-alert-content">
                                <i class="bi bi-cloud-check-fill" aria-hidden="true"></i>
                                <span>La pasarela SMS está definida mediante <code>Environment Variables</code> (<code>SMS_PROVIDER</code>, <code>TWILIO_*</code> o <code>SMS_WEBHOOK_*</code>). Puedes comprobarla con el botón <strong>Enviar SMS de prueba</strong>.</span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="configuracion.php" class="mb-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="guardar_sms">

                        <div class="row g-3 mb-3">
                            <div class="col-md-7">
                                <label class="form-label" for="sms_provider">Proveedor de envío SMS <span class="required-mark">*</span></label>
                                <select class="form-select" id="sms_provider" name="sms_provider" required>
                                    <option value="demo"<?= ($smsConfig['provider'] ?? 'demo') === 'demo' ? ' selected' : '' ?>>Modo Demostración integrado (sin cuenta externa)</option>
                                    <option value="twilio"<?= ($smsConfig['provider'] ?? '') === 'twilio' ? ' selected' : '' ?>>Twilio SMS (API REST oficial)</option>
                                    <option value="webhook"<?= ($smsConfig['provider'] ?? '') === 'webhook' ? ' selected' : '' ?>>Pasarela HTTP Webhook JSON (personalizada)</option>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="sms_country_code">Código telefónico de país <span class="required-mark">*</span></label>
                                <input class="form-control" type="text" id="sms_country_code" name="sms_country_code" required
                                       pattern="^\+[0-9]{1,4}$" value="<?= e($smsConfig['country_code'] ?? '+58') ?>" placeholder="+58">
                                <div class="form-text">Venezuela: <code>+58</code> (convierte 0414… a +58414…).</div>
                            </div>
                        </div>

                        <div id="smsDemoInfo" class="app-alert alert-info mb-3<?= ($smsConfig['provider'] ?? 'demo') !== 'demo' ? ' d-none' : '' ?>" role="status">
                            <div class="app-alert-content">
                                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                                <span>En <strong>Modo Demostración</strong> el servidor genera códigos reales de 6 dígitos con cifrado bcrypt, expiración y límite de intentos, y los presenta en una vista previa SMS en pantalla para pruebas académicas inmediatas.</span>
                            </div>
                        </div>

                        <div id="smsTwilioFields" class="row g-3 mb-3<?= ($smsConfig['provider'] ?? 'demo') !== 'twilio' ? ' d-none' : '' ?>">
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
                                <label class="form-label" for="twilio_from">Número remitente Twilio (E.164)</label>
                                <input class="form-control" type="text" id="twilio_from" name="twilio_from"
                                       value="<?= e($smsConfig['twilio_from'] ?? '') ?>" placeholder="+15017122661">
                            </div>
                        </div>

                        <div id="smsWebhookFields" class="row g-3 mb-3<?= ($smsConfig['provider'] ?? 'demo') !== 'webhook' ? ' d-none' : '' ?>">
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
                            <label class="form-label" for="telefono_prueba">Enviar SMS de prueba al teléfono</label>
                            <input class="form-control" type="tel" id="telefono_prueba" name="telefono_prueba" required
                                   pattern="^(0412|0414|0424|0416|0426)[0-9]{7}$"
                                   value="<?= e($userDb['telefono'] ?? '') ?>" placeholder="04141234567">
                        </div>
                        <div class="col-md-4">
                            <button class="btn btn-light w-100" type="submit">
                                <i class="bi bi-chat-square-text me-1" aria-hidden="true"></i> Enviar SMS de prueba
                            </button>
                        </div>
                    </form>
                </section>
            </div>
            <?php endif; ?>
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
