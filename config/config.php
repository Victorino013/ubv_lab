<?php
declare(strict_types=1);

date_default_timezone_set('America/Caracas');
mb_internal_encoding('UTF-8');

if (!function_exists('app_env')) {
    function app_env(array $keys, string $default = ''): string
    {
        foreach ($keys as $key) {
            $val = getenv($key);
            if ($val !== false && $val !== '') {
                return (string) $val;
            }
            if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
                return (string) $_ENV[$key];
            }
            if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
                return (string) $_SERVER[$key];
            }
        }

        return $default;
    }
}

define('APP_NAME', 'UBV Lab');
define('APP_SUBTITLE', 'Laboratorio de Programación');
define('APP_INSTITUTION', 'UBV Sede Zulia · PFG Informática');
define('APP_ASSET_VERSION', '5.3.1');
define('APP_ROOT', dirname(__DIR__));
define('APP_PUBLIC_URL', rtrim(app_env(['APP_PUBLIC_URL', 'APP_URL'], ''), '/'));
define(
    'APP_IS_SERVERLESS',
    app_env(['VERCEL', 'VERCEL_ENV']) !== '' || strtolower(app_env(['SESSION_DRIVER'])) === 'database'
);

$mysqlHost = app_env(['MYSQL_HOST'], 'localhost');
$mysqlIsLocal = in_array(strtolower($mysqlHost), ['localhost', '127.0.0.1', '::1'], true);
$mysqlSslRaw = strtolower(app_env(['MYSQL_SSL'], $mysqlIsLocal ? '0' : '1'));

define('MYSQL_CONFIG', [
    'host' => $mysqlHost,
    'port' => (int) app_env(['MYSQL_PORT'], '3306'),
    'dbname' => app_env(['MYSQL_DB', 'MYSQL_DATABASE'], 'ubv_lab'),
    'user' => app_env(['MYSQL_USER', 'MYSQL_USERNAME'], 'root'),
    'pass' => app_env(['MYSQL_PASS', 'MYSQL_PASSWORD'], ''),
    'ssl' => in_array($mysqlSslRaw, ['1', 'true', 'yes', 'require'], true),
    'ssl_ca' => app_env(['MYSQL_SSL_CA'], ''),
]);

$pgsqlHost = app_env(['PGHOST', 'PGSQL_HOST'], 'localhost');
$pgsqlIsLocal = in_array(strtolower($pgsqlHost), ['localhost', '127.0.0.1', '::1'], true);

define('PGSQL_CONFIG', [
    'host' => $pgsqlHost,
    'port' => (int) app_env(['PGPORT', 'PGSQL_PORT'], '5432'),
    'dbname' => app_env(['PGDATABASE', 'PGSQL_DB', 'PGSQL_DATABASE'], 'ubv_lab'),
    'user' => app_env(['PGUSER', 'PGSQL_USER', 'PGSQL_USERNAME'], 'postgres'),
    'pass' => app_env(['PGPASSWORD', 'PGSQL_PASS', 'PGSQL_PASSWORD'], '12345678'),
    'sslmode' => app_env(['PGSSLMODE', 'PGSQL_SSLMODE'], $pgsqlIsLocal ? '' : 'require'),
]);

define('INACTIVITY_SECONDS', 120);
define('INACTIVITY_GRACE_SECONDS', 30);
define('OPCIONES_INACTIVIDAD', [
    120  => '2 minutos (Seguridad estricta)',
    300  => '5 minutos (Recomendado)',
    600  => '10 minutos',
    900  => '15 minutos',
    1800 => '30 minutos (Máximo)',
]);
define('RECOVERY_CODE_TTL', 600);
define('RECOVERY_RESEND_COOLDOWN', 60);
define('RECOVERY_MAX_ATTEMPTS', 5);
define('RESERVA_MAX_DIAS_FUTURO', 90);
define('DEFAULT_THEME_COLOR', '#0d6efd');
define('DEFAULT_FONT_KEY', 'ubuntu');

/**
 * Catálogo exclusivo de tipografías de Linux (open-source) con calibración óptica
 * para garantizar un cambio visual notorio sin deformar tarjetas ni tablas.
 */
define('FUENTES_SISTEMA', [
    'ubuntu' => [
        'label' => 'Ubuntu',
        'distro' => 'Ubuntu Linux · Humanista',
        'description' => 'Tipografía oficial de Canonical con trazos curvos característicos.',
        'css_stack' => '"Ubuntu", "DejaVu Sans", "Liberation Sans", sans-serif',
        'mono_stack' => '"Ubuntu Mono", "DejaVu Sans Mono", monospace',
        'google_family' => 'Ubuntu:wght@400;500;700',
        'base_size' => '15.2px',
        'line_height' => '1.48',
        'heading_scale' => '1',
    ],
    'cantarell' => [
        'label' => 'Cantarell',
        'distro' => 'GNOME / Fedora · Escritorio',
        'description' => 'Tipografía nativa de GNOME con apertura clara y proporciones limpias.',
        'css_stack' => '"Cantarell", "DejaVu Sans", sans-serif',
        'mono_stack' => '"Ubuntu Mono", "DejaVu Sans Mono", monospace',
        'google_family' => 'Cantarell:wght@400;700',
        'base_size' => '15px',
        'line_height' => '1.48',
        'heading_scale' => '0.98',
    ],
    'fira_sans' => [
        'label' => 'Fira Sans',
        'distro' => 'Fedora / Mozilla · Técnica',
        'description' => 'Diseño compacto y afilado optimizado para pantallas técnicas.',
        'css_stack' => '"Fira Sans", "Liberation Sans", sans-serif',
        'mono_stack' => '"Fira Mono", "DejaVu Sans Mono", monospace',
        'google_family' => 'Fira+Sans:wght@400;500;600;700',
        'base_size' => '15.2px',
        'line_height' => '1.48',
        'heading_scale' => '1',
    ],
    'libertinus_serif' => [
        'label' => 'Libertinus Serif',
        'distro' => 'Linux Libertine · Editorial',
        'description' => 'Serif clásica del ecosistema Linux/LaTeX de contraste elegante.',
        'css_stack' => '"Libertinus Serif", "Liberation Serif", Georgia, serif',
        'mono_stack' => '"Ubuntu Mono", "DejaVu Sans Mono", monospace',
        'google_family' => 'Libertinus+Serif:wght@400;600;700',
        'base_size' => '15.6px',
        'line_height' => '1.52',
        'heading_scale' => '1.02',
    ],
    'noto_serif' => [
        'label' => 'Noto Serif',
        'distro' => 'KDE / Debian · Serif Académica',
        'description' => 'Serif robusta de LibreOffice y Linux con remates muy notorios.',
        'css_stack' => '"Noto Serif", "Liberation Serif", Georgia, serif',
        'mono_stack' => '"Fira Mono", "DejaVu Sans Mono", monospace',
        'google_family' => 'Noto+Serif:wght@400;600;700',
        'base_size' => '14.2px',
        'line_height' => '1.52',
        'heading_scale' => '0.96',
    ],
    'ubuntu_mono' => [
        'label' => 'Ubuntu Mono',
        'distro' => 'Terminal Ubuntu · Monoespaciada',
        'description' => 'Estética de terminal Linux con ancho fijo en toda la interfaz.',
        'css_stack' => '"Ubuntu Mono", "DejaVu Sans Mono", monospace',
        'mono_stack' => '"Ubuntu Mono", "DejaVu Sans Mono", monospace',
        'google_family' => 'Ubuntu+Mono:wght@400;700',
        'base_size' => '14.8px',
        'line_height' => '1.46',
        'heading_scale' => '0.98',
    ],
]);

/**
 * Configuración base de envío de códigos al número telefónico (WhatsApp / SMS).
 * Predeterminado: 'whatsapp_direct' (funciona de inmediato sin configurar nada).
 * También soporta envío automático por WhatsApp vía CallMeBot (1 clave gratuita),
 * además de Vonage, Infobip, Twilio y Webhook HTTP.
 */
define('SMS_CONFIG', [
    'provider' => strtolower(app_env(['SMS_PROVIDER'], 'whatsapp_direct')),
    'greenapi_url' => app_env(['GREENAPI_URL'], 'https://api.green-api.com'),
    'greenapi_instance_id' => app_env(['GREENAPI_INSTANCE_ID'], ''),
    'greenapi_token' => app_env(['GREENAPI_TOKEN'], ''),
    'callmebot_apikey' => app_env(['CALLMEBOT_APIKEY'], ''),
    'vonage_api_key' => app_env(['VONAGE_API_KEY'], ''),
    'vonage_api_secret' => app_env(['VONAGE_API_SECRET'], ''),
    'vonage_from' => app_env(['VONAGE_FROM'], 'UBVLab'),
    'infobip_base_url' => app_env(['INFOBIP_BASE_URL'], ''),
    'infobip_api_key' => app_env(['INFOBIP_API_KEY'], ''),
    'infobip_from' => app_env(['INFOBIP_FROM'], 'InfoSMS'),
    'twilio_sid' => app_env(['TWILIO_ACCOUNT_SID'], ''),
    'twilio_token' => app_env(['TWILIO_AUTH_TOKEN'], ''),
    'twilio_from' => app_env(['TWILIO_FROM'], ''),
    'webhook_url' => app_env(['SMS_WEBHOOK_URL'], ''),
    'webhook_token' => app_env(['SMS_WEBHOOK_TOKEN'], ''),
    'country_code' => app_env(['SMS_COUNTRY_CODE'], '+58'),
    'timeout' => 15,
]);

/**
 * Configuración base de correo SMTP para envío real de códigos de recuperación.
 * En Vercel se toma de Environment Variables (SMTP_*). En local XAMPP puede configurarse
 * también desde el panel web (Administrador -> Configuración -> Sesión y sistema).
 */
define('MAIL_CONFIG', [
    'host' => app_env(['SMTP_HOST'], 'smtp.gmail.com'),
    'port' => (int) app_env(['SMTP_PORT'], '587'),
    'encryption' => strtolower(app_env(['SMTP_ENCRYPTION'], 'tls')),
    'username' => app_env(['SMTP_USERNAME'], ''),
    'password' => app_env(['SMTP_PASSWORD'], ''),
    'from_email' => app_env(['SMTP_FROM_EMAIL'], ''),
    'from_name' => app_env(['SMTP_FROM_NAME'], 'UBV Lab · Laboratorio de Programación'),
    'timeout' => 12,
]);
define('LECTURA_PREDETERMINADA', 'mysql');
define('APP_TIMEZONE', 'America/Caracas');

define('PREGUNTAS_SEGURIDAD', [
    '¿Cuál es el nombre de su primera mascota?',
    '¿Cuál es su ciudad de nacimiento?',
    '¿Cuál es el nombre de su escuela primaria?',
    '¿Cuál es su color favorito?',
]);

define('ESTADOS_EQUIPO', [
    'Disponible',
    'En uso',
    'Mantenimiento',
    'Fuera de servicio',
]);

define('ESTADOS_RESERVA', [
    'Activa',
    'Finalizada',
    'Cancelada',
]);

define('TURNOS_SECCION', [
    'Mañana' => ['inicio' => '07:00:00', 'fin' => '12:00:00', 'min' => '07:00', 'max' => '12:00', 'label' => '07:00 AM – 12:00 PM'],
    'Tarde'  => ['inicio' => '12:00:00', 'fin' => '18:00:00', 'min' => '12:00', 'max' => '18:00', 'label' => '12:00 PM – 06:00 PM'],
    'Noche'  => ['inicio' => '18:00:00', 'fin' => '22:00:00', 'min' => '18:00', 'max' => '22:00', 'label' => '06:00 PM – 10:00 PM'],
]);

define('TRAYECTOS_ACADEMICOS', [
    'Trayecto Inicial',
    'Trayecto I',
    'Trayecto II',
    'Trayecto III',
    'Trayecto IV',
]);

define('COLORES_CORPORATIVOS', [
    '#0d6efd',
    '#0f766e',
    '#2563eb',
    '#7c3aed',
    '#db2777',
    '#d97706',
    '#16a34a',
    '#dc2626',
    '#334155',
]);
