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
define('APP_ASSET_VERSION', '5.0.0');
define('APP_ROOT', dirname(__DIR__));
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
