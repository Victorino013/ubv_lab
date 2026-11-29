<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/Database.php';
require_once dirname(__DIR__) . '/includes/functions.php';

final class Installer
{
    private const EXPECTED_TABLES = 10;

    public static function install(): array
    {
        $extensions = array_filter(self::prerequisites(), static fn (array $item): bool => !$item['ok']);
        if ($extensions !== []) {
            throw new RuntimeException('Faltan extensiones requeridas: ' . implode(', ', array_column($extensions, 'label')) . '.');
        }

        self::ensureDatabase('mysql');
        self::ensureDatabase('postgres');

        $started = microtime(true);
        $mysql = self::loadSchema('mysql');
        $postgres = self::loadSchema('postgres');

        $report = [
            'ok' => true,
            'installed_at' => date('Y-m-d H:i:s'),
            'elapsed' => round(microtime(true) - $started, 2),
            'engines' => [
                'mysql' => $mysql,
                'postgres' => $postgres,
            ],
        ];

        self::writeLock($report);

        return $report;
    }

    public static function prerequisites(): array
    {
        return [
            [
                'label' => 'PHP 8.1+',
                'ok' => version_compare(PHP_VERSION, '8.1.0', '>='),
                'detail' => PHP_VERSION,
            ],
            [
                'label' => 'PDO MySQL',
                'ok' => extension_loaded('pdo_mysql'),
                'detail' => 'pdo_mysql',
            ],
            [
                'label' => 'PDO PostgreSQL',
                'ok' => extension_loaded('pdo_pgsql'),
                'detail' => 'pdo_pgsql',
            ],
            [
                'label' => 'mbstring',
                'ok' => extension_loaded('mbstring'),
                'detail' => 'mbstring',
            ],
            [
                'label' => 'openssl',
                'ok' => extension_loaded('openssl'),
                'detail' => 'openssl',
            ],
            [
                'label' => 'zlib (PDF y Excel)',
                'ok' => extension_loaded('zlib'),
                'detail' => 'zlib',
            ],
        ];
    }

    public static function diagnose(): array
    {
        $engines = [];

        foreach (['mysql', 'postgres'] as $engine) {
            $engineReport = [
                'label' => motor_etiqueta($engine),
                'server' => false,
                'database' => false,
                'tables' => 0,
                'users' => 0,
                'reservations' => 0,
                'message' => '',
            ];

            try {
                $server = Database::serverConnection($engine);
                $engineReport['server'] = true;

                $config = $engine === 'mysql' ? MYSQL_CONFIG : PGSQL_CONFIG;
                $database = $config['dbname'];

                if ($engine === 'mysql') {
                    $statement = $server->prepare(
                        'SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?'
                    );
                    $statement->execute([$database]);
                } else {
                    $statement = $server->prepare('SELECT COUNT(*) FROM pg_database WHERE datname = ?');
                    $statement->execute([$database]);
                }

                $engineReport['database'] = (int) $statement->fetchColumn() > 0;

                if ($engineReport['database']) {
                    $pdo = Database::serverConnection($engine, $database);
                    $engineReport['tables'] = self::countTables($pdo, $engine);

                    if ($engineReport['tables'] >= self::EXPECTED_TABLES) {
                        $engineReport['users'] = (int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
                        $engineReport['reservations'] = (int) $pdo->query('SELECT COUNT(*) FROM reservas_laboratorio')->fetchColumn();
                    }
                }
            } catch (Throwable $error) {
                $engineReport['message'] = $error->getMessage();
            }

            $engines[$engine] = $engineReport;
        }

        return [
            'engines' => $engines,
            'installed' => self::installedInfo() !== null,
            'lock' => self::installedInfo(),
        ];
    }

    public static function installedInfo(): ?array
    {
        $lockFile = APP_ROOT . '/storage/installed.lock';
        if (!is_file($lockFile)) {
            return null;
        }

        $json = file_get_contents($lockFile);
        if ($json === false) {
            return null;
        }

        $data = json_decode($json, true);

        return is_array($data) ? $data : null;
    }

    public static function isLocal(): bool
    {
        return es_peticion_local();
    }

    private static function ensureDatabase(string $engine): void
    {
        $config = $engine === 'mysql' ? MYSQL_CONFIG : PGSQL_CONFIG;
        $database = (string) $config['dbname'];

        if (preg_match('/^[A-Za-z0-9_]+$/', $database) !== 1) {
            throw new RuntimeException('El nombre de la base de datos no es válido.');
        }

        $server = Database::serverConnection($engine);

        if ($engine === 'mysql') {
            $server->exec(sprintf(
                'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                $database
            ));

            return;
        }

        $statement = $server->prepare('SELECT COUNT(*) FROM pg_database WHERE datname = ?');
        $statement->execute([$database]);

        if ((int) $statement->fetchColumn() === 0) {
            $server->exec(sprintf(
                'CREATE DATABASE "%s" WITH ENCODING \'UTF8\' TEMPLATE template0',
                $database
            ));
        }
    }

    private static function loadSchema(string $engine): array
    {
        $file = APP_ROOT . '/database/' . ($engine === 'mysql' ? 'mysql.sql' : 'postgresql.sql');
        if (!is_file($file)) {
            throw new RuntimeException('No se encontró el archivo de esquema ' . basename($file) . '.');
        }

        $sql = file_get_contents($file);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('El archivo de esquema está vacío.');
        }

        $config = $engine === 'mysql' ? MYSQL_CONFIG : PGSQL_CONFIG;
        $pdo = Database::serverConnection($engine, (string) $config['dbname']);
        $statements = self::splitStatements($sql);

        foreach ($statements as $index => $statement) {
            try {
                $pdo->exec($statement);
            } catch (Throwable $error) {
                $preview = preg_replace('/\s+/', ' ', mb_substr($statement, 0, 140));
                throw new RuntimeException(
                    motor_etiqueta($engine) . ': error en la sentencia ' . ($index + 1) . '. '
                    . $error->getMessage() . ' [' . $preview . ']',
                    0,
                    $error
                );
            }
        }

        $tables = self::countTables($pdo, $engine);
        if ($tables !== self::EXPECTED_TABLES) {
            throw new RuntimeException(
                motor_etiqueta($engine) . ': se esperaban 10 tablas y se encontraron ' . $tables . '.'
            );
        }

        return [
            'status' => 'ok',
            'tables' => $tables,
            'users' => (int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn(),
            'reservations' => (int) $pdo->query('SELECT COUNT(*) FROM reservas_laboratorio')->fetchColumn(),
            'statements' => count($statements),
        ];
    }

    private static function countTables(PDO $pdo, string $engine): int
    {
        if ($engine === 'mysql') {
            $sql = "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'";
        } else {
            $sql = "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'";
        }

        return (int) $pdo->query($sql)->fetchColumn();
    }

    private static function splitStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $length = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($char === "\n") {
                    $inLineComment = false;
                    $buffer .= "\n";
                }
                continue;
            }

            if ($inBlockComment) {
                if ($char === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }

            if (!$inSingle && !$inDouble && $char === '-' && $next === '-') {
                $inLineComment = true;
                $i++;
                continue;
            }

            if (!$inSingle && !$inDouble && $char === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }

            if (!$inSingle && !$inDouble && $char === ';') {
                $statement = trim($buffer);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';
                continue;
            }

            $buffer .= $char;

            if ($inSingle) {
                if ($char === "'" && $next === "'") {
                    $buffer .= $next;
                    $i++;
                } elseif ($char === "'") {
                    $inSingle = false;
                }
                continue;
            }

            if ($inDouble) {
                if ($char === '"' && $next === '"') {
                    $buffer .= $next;
                    $i++;
                } elseif ($char === '"') {
                    $inDouble = false;
                }
                continue;
            }

            if ($char === "'") {
                $inSingle = true;
            } elseif ($char === '"') {
                $inDouble = true;
            }
        }

        $statement = trim($buffer);
        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }

    private static function writeLock(array $report): void
    {
        $storage = APP_ROOT . '/storage';
        if (!is_dir($storage)) {
            @mkdir($storage, 0775, true);
        }

        $lock = [
            'installed_at' => $report['installed_at'],
            'version' => '1.0.0',
            'engines' => array_keys($report['engines']),
        ];

        @file_put_contents(
            $storage . '/installed.lock',
            json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }
}
