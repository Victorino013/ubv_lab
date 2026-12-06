<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

final class Database
{
    public const TABLES_PK = [
        'roles' => 'id_rol',
        'usuarios' => 'id_usuario',
        'preguntas_seguridad' => 'id_pregunta',
        'configuracion_usuario' => 'id_config',
        'categorias_equipo' => 'id_categoria',
        'equipos' => 'id_equipo',
        'materias' => 'id_materia',
        'secciones' => 'id_seccion',
        'dias_semana' => 'id_dia',
        'reservas_laboratorio' => 'id_reserva',
    ];

    private static array $connections = [];
    private static array $connectionErrors = [];
    private static int $dualDepth = 0;

    public static function connection(string $engine): PDO
    {
        if (!in_array($engine, ['mysql', 'postgres'], true)) {
            throw new InvalidArgumentException('Motor de base de datos no válido.');
        }

        if (isset(self::$connections[$engine])) {
            return self::$connections[$engine];
        }

        if (isset(self::$connectionErrors[$engine])) {
            throw self::$connectionErrors[$engine];
        }

        try {
            $pdo = new PDO(
                self::dsn($engine),
                self::credentials($engine)['user'],
                self::credentials($engine)['pass'],
                self::pdoOptions($engine)
            );
            self::$connections[$engine] = $pdo;

            return $pdo;
        } catch (Throwable $error) {
            if (function_exists('registrar_error')) {
                registrar_error($error, 'conexión ' . self::engineLabel($engine));
            }
            $wrapped = new RuntimeException(
                'No fue posible conectar con ' . self::engineLabel($engine) . '. Verifique que el servidor esté activo.',
                0,
                $error
            );
            self::$connectionErrors[$engine] = $wrapped;
            throw $wrapped;
        }
    }

    /**
     * Conexión directa para el instalador. Sin nombre de base de datos conecta
     * al servidor MySQL; en PostgreSQL utiliza la base de mantenimiento.
     */
    public static function serverConnection(string $engine, ?string $dbname = null): PDO
    {
        $credentials = self::credentials($engine);

        if ($engine === 'mysql' && $dbname === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;charset=utf8mb4',
                $credentials['host'],
                $credentials['port']
            );
        } elseif ($engine === 'postgres' && $dbname === null) {
            $dsn = self::dsn('postgres', 'postgres');
        } else {
            $dsn = self::dsn($engine, $dbname);
        }

        return new PDO(
            $dsn,
            $credentials['user'],
            $credentials['pass'],
            self::pdoOptions($engine)
        );
    }

    public static function engineSeleccionado(): string
    {
        $engine = $_SESSION['motor_lectura'] ?? LECTURA_PREDETERMINADA;

        return in_array($engine, ['mysql', 'postgres'], true) ? $engine : LECTURA_PREDETERMINADA;
    }

    public static function seleccionarEngine(string $engine): void
    {
        if (in_array($engine, ['mysql', 'postgres'], true)) {
            $previous = $_SESSION['motor_lectura'] ?? null;
            $_SESSION['motor_lectura'] = $engine;
            if ($previous !== $engine && session_status() === PHP_SESSION_ACTIVE) {
                unset($_SESSION['_db_status_cache']);
            }
        }
    }

    public static function readEngine(): string
    {
        $preferred = self::engineSeleccionado();

        try {
            self::connection($preferred);
            return $preferred;
        } catch (Throwable) {
            $fallback = $preferred === 'mysql' ? 'postgres' : 'mysql';
            self::connection($fallback);

            return $fallback;
        }
    }

    public static function fetchAll(string $sql, array $params = [], ?string $engine = null): array
    {
        $engine ??= self::readEngine();
        $statement = self::connection($engine)->prepare($sql);
        self::bindAndExecute($statement, $params, $engine);

        return $statement->fetchAll();
    }

    public static function fetchOne(string $sql, array $params = [], ?string $engine = null): ?array
    {
        $rows = self::fetchAll($sql, $params, $engine);

        return $rows[0] ?? null;
    }

    public static function fetchValue(string $sql, array $params = [], ?string $engine = null): mixed
    {
        $engine ??= self::readEngine();
        $statement = self::connection($engine)->prepare($sql);
        self::bindAndExecute($statement, $params, $engine);

        $value = $statement->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * Inserta un registro en MySQL y PostgreSQL garantizando idéntica llave primaria
     * en ambos motores y alineando la secuencia IDENTITY de PostgreSQL.
     */
    public static function insertDual(string $table, string $pkColumn, array $data): int
    {
        if (!self::validIdentifier($table) || !self::validIdentifier($pkColumn) || $data === []) {
            throw new InvalidArgumentException('Parámetros de inserción dual no válidos.');
        }

        $columns = array_keys($data);
        foreach ($columns as $column) {
            if (!is_string($column) || !self::validIdentifier($column)) {
                throw new InvalidArgumentException('Nombre de columna no válido en inserción dual.');
            }
        }

        $values = array_values($data);

        $executeInsert = static function () use ($table, $pkColumn, $columns, $values): int {
            $mysql = self::connection('mysql');
            $postgres = self::connection('postgres');

            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            $columnList = implode(', ', $columns);

            $mysqlSql = "INSERT INTO {$table} ({$columnList}) VALUES ({$placeholders})";
            $mysqlStmt = $mysql->prepare($mysqlSql);
            self::bindAndExecute($mysqlStmt, $values, 'mysql');

            $insertedId = (int) $mysql->lastInsertId();
            if ($insertedId <= 0) {
                throw new RuntimeException("No fue posible obtener la llave primaria generada para {$table}.");
            }

            $pgColumns = implode(', ', array_merge([$pkColumn], $columns));
            $pgPlaceholders = implode(', ', array_fill(0, count($columns) + 1, '?'));
            $pgSql = "INSERT INTO {$table} ({$pgColumns}) VALUES ({$pgPlaceholders})";
            $pgStmt = $postgres->prepare($pgSql);
            self::bindAndExecute($pgStmt, array_merge([$insertedId], $values), 'postgres');

            $seqStmt = $postgres->prepare(
                "SELECT setval(pg_get_serial_sequence(?, ?), (SELECT COALESCE(MAX({$pkColumn}), 1) FROM {$table}), true)"
            );
            self::bindAndExecute($seqStmt, [$table, $pkColumn], 'postgres');

            return $insertedId;
        };

        if (self::$dualDepth > 0) {
            return $executeInsert();
        }

        return (int) self::transactionDual($executeInsert);
    }

    /**
     * Ejecuta una escritura en MySQL y PostgreSQL bajo una transacción coordinada.
     * Si una de las dos operaciones falla, se revierte la transacción en ambos motores.
     */
    public static function executeDual(string $sql, array $params = []): int
    {
        if (self::$dualDepth > 0) {
            return self::executePair($sql, $params)['mysql'];
        }

        return self::transactionDual(
            static fn (): int => self::executePair($sql, $params)['mysql']
        );
    }

    /**
     * Agrupa varias escrituras duales en una sola unidad de trabajo.
     */
    public static function transactionDual(callable $callback): mixed
    {
        if (self::$dualDepth > 0) {
            return $callback();
        }

        $mysql = self::connection('mysql');
        $postgres = self::connection('postgres');

        $mysql->beginTransaction();

        try {
            $postgres->beginTransaction();
        } catch (Throwable $error) {
            if ($mysql->inTransaction()) {
                $mysql->rollBack();
            }
            throw $error;
        }

        self::$dualDepth = 1;
        $postgresCommitted = false;

        try {
            $result = $callback();

            // Confirmar primero PostgreSQL (validación más estricta de tipos y restricciones)
            $postgres->commit();
            $postgresCommitted = true;

            $mysql->commit();

            self::$dualDepth = 0;

            return $result;
        } catch (Throwable $error) {
            if ($mysql->inTransaction()) {
                $mysql->rollBack();
            }
            if ($postgres->inTransaction()) {
                $postgres->rollBack();
            }

            if ($postgresCommitted && function_exists('registrar_error')) {
                registrar_error($error, 'CRITICO: divergencia en commit dual (PostgreSQL confirmado, MySQL revertido)');
            }

            self::$dualDepth = 0;

            throw $error;
        }
    }

    /**
     * Audita la paridad real de filas y llaves máximas en las 10 tablas de ambos motores
     * en una sola consulta UNION ALL por motor (2 consultas en lugar de 20).
     */
    public static function checkParity(): array
    {
        $mysql = self::connection('mysql');
        $postgres = self::connection('postgres');

        $mysqlVersion = (string) $mysql->query('SELECT VERSION()')->fetchColumn();
        $postgresVersionRaw = (string) $postgres->query('SELECT version()')->fetchColumn();
        $postgresVersion = preg_replace('/\s+on\s+.*/i', '', $postgresVersionRaw) ?: $postgresVersionRaw;

        $parts = [];
        foreach (self::TABLES_PK as $table => $pk) {
            $parts[] = "SELECT '{$table}' AS tabla, COUNT(*) AS total, COALESCE(MAX({$pk}), 0) AS max_id FROM {$table}";
        }
        $unionSql = implode("\nUNION ALL\n", $parts);

        $mysqlMap = [];
        foreach ($mysql->query($unionSql)->fetchAll() as $row) {
            $mysqlMap[(string) $row['tabla']] = $row;
        }

        $postgresMap = [];
        foreach ($postgres->query($unionSql)->fetchAll() as $row) {
            $postgresMap[(string) $row['tabla']] = $row;
        }

        $tables = [];
        $allSynced = true;
        $totalMysql = 0;
        $totalPostgres = 0;

        foreach (self::TABLES_PK as $table => $pk) {
            $mRow = $mysqlMap[$table] ?? [];
            $pRow = $postgresMap[$table] ?? [];

            $mCount = (int) ($mRow['total'] ?? 0);
            $pCount = (int) ($pRow['total'] ?? 0);
            $mMax = (int) ($mRow['max_id'] ?? 0);
            $pMax = (int) ($pRow['max_id'] ?? 0);

            $synced = ($mCount === $pCount) && ($mMax === $pMax);
            if (!$synced) {
                $allSynced = false;
            }

            $totalMysql += $mCount;
            $totalPostgres += $pCount;

            $tables[$table] = [
                'mysql_count' => $mCount,
                'postgres_count' => $pCount,
                'mysql_max_id' => $mMax,
                'postgres_max_id' => $pMax,
                'synced' => $synced,
            ];
        }

        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_db_status_cache'] = [
                'ts' => time(),
                'data' => [
                    'mysql' => ['online' => true, 'label' => self::engineLabel('mysql'), 'message' => ''],
                    'postgres' => ['online' => true, 'label' => self::engineLabel('postgres'), 'message' => ''],
                ],
            ];
        }

        return [
            'ok' => $allSynced,
            'mysql_version' => $mysqlVersion,
            'postgres_version' => $postgresVersion,
            'tables' => $tables,
            'total_rows_mysql' => $totalMysql,
            'total_rows_postgres' => $totalPostgres,
        ];
    }

    /**
     * Realinea todas las secuencias IDENTITY de PostgreSQL con el máximo actual de cada tabla.
     */
    public static function syncPostgresSequences(): void
    {
        $postgres = self::connection('postgres');

        foreach (self::TABLES_PK as $table => $pk) {
            $maxId = (int) $postgres->query("SELECT COALESCE(MAX({$pk}), 0) FROM {$table}")->fetchColumn();
            if ($maxId > 0) {
                $stmt = $postgres->prepare('SELECT setval(pg_get_serial_sequence(?, ?), ?, true)');
                self::bindAndExecute($stmt, [$table, $pk, $maxId], 'postgres');
            } else {
                $stmt = $postgres->prepare('SELECT setval(pg_get_serial_sequence(?, ?), 1, false)');
                self::bindAndExecute($stmt, [$table, $pk], 'postgres');
            }
        }
    }

    public static function status(): array
    {
        $status = [];

        foreach (['mysql', 'postgres'] as $engine) {
            try {
                self::connection($engine);
                $status[$engine] = [
                    'online' => true,
                    'label' => self::engineLabel($engine),
                    'message' => '',
                ];
            } catch (Throwable $error) {
                self::$connectionErrors[$engine] = $error;
                $status[$engine] = [
                    'online' => false,
                    'label' => self::engineLabel($engine),
                    'message' => $error->getMessage(),
                ];
            }
        }

        return $status;
    }

    /**
     * Versión cacheada en sesión de status() para evitar abrir un segundo
     * handshake TLS hacia el motor secundario en cada navegación de página.
     */
    public static function cachedStatus(int $ttl = 90, bool $force = false): array
    {
        $canSessionCache = PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE;

        if (!$force && $canSessionCache && isset($_SESSION['_db_status_cache']['ts'], $_SESSION['_db_status_cache']['data'])) {
            $age = time() - (int) $_SESSION['_db_status_cache']['ts'];
            if ($age >= 0 && $age < $ttl && is_array($_SESSION['_db_status_cache']['data'])) {
                $cached = $_SESSION['_db_status_cache']['data'];
                foreach (['mysql', 'postgres'] as $engine) {
                    if (isset(self::$connections[$engine])) {
                        $cached[$engine] = [
                            'online' => true,
                            'label' => self::engineLabel($engine),
                            'message' => '',
                        ];
                    } elseif (isset(self::$connectionErrors[$engine])) {
                        $cached[$engine] = [
                            'online' => false,
                            'label' => self::engineLabel($engine),
                            'message' => self::$connectionErrors[$engine]->getMessage(),
                        ];
                    }
                }

                return $cached;
            }
        }

        $fresh = self::status();
        if ($canSessionCache) {
            $_SESSION['_db_status_cache'] = [
                'ts' => time(),
                'data' => $fresh,
            ];
        }

        return $fresh;
    }

    public static function reset(): void
    {
        self::$connections = [];
        self::$connectionErrors = [];
        self::$dualDepth = 0;
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION['_db_status_cache']);
        }
    }

    private static function executePair(string $sql, array $params): array
    {
        $mysql = self::connection('mysql');
        $postgres = self::connection('postgres');

        $mysqlStatement = $mysql->prepare($sql);
        self::bindAndExecute($mysqlStatement, $params, 'mysql');

        $postgresStatement = $postgres->prepare($sql);
        self::bindAndExecute($postgresStatement, $params, 'postgres');

        $mysqlRows = $mysqlStatement->rowCount();
        $postgresRows = $postgresStatement->rowCount();

        if ($mysqlRows !== $postgresRows) {
            $preview = preg_replace('/\s+/', ' ', mb_substr(trim($sql), 0, 120));
            error_log(sprintf(
                '[paridad dual] rowCount distinto (MySQL=%d, PostgreSQL=%d) en: %s',
                $mysqlRows,
                $postgresRows,
                $preview
            ));
        }

        return [
            'mysql' => $mysqlRows,
            'postgres' => $postgresRows,
        ];
    }

    private static function bindAndExecute(PDOStatement $statement, array $params, string $engine): void
    {
        $index = 1;
        foreach (array_values($params) as $value) {
            if ($value === null) {
                $statement->bindValue($index, null, PDO::PARAM_NULL);
            } elseif (is_bool($value)) {
                if ($engine === 'postgres') {
                    $statement->bindValue($index, $value, PDO::PARAM_BOOL);
                } else {
                    $statement->bindValue($index, $value ? 1 : 0, PDO::PARAM_INT);
                }
            } elseif (is_int($value)) {
                $statement->bindValue($index, $value, PDO::PARAM_INT);
            } else {
                $statement->bindValue($index, (string) $value, PDO::PARAM_STR);
            }
            $index++;
        }

        $statement->execute();
    }

    private static function validIdentifier(string $identifier): bool
    {
        return preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $identifier) === 1;
    }

    private static function engineLabel(string $engine): string
    {
        return $engine === 'postgres' ? 'PostgreSQL' : 'MySQL';
    }

    private static function dsn(string $engine, ?string $dbname = null): string
    {
        $config = self::credentials($engine);
        $database = $dbname ?? $config['dbname'];

        if ($engine === 'mysql') {
            return sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $config['host'],
                $config['port'],
                $database
            );
        }

        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;connect_timeout=8',
            $config['host'],
            $config['port'],
            $database
        );

        $sslmode = trim((string) ($config['sslmode'] ?? ''));
        if ($sslmode !== '' && strtolower($sslmode) !== 'disable') {
            $dsn .= ';sslmode=' . $sslmode;
        }

        return $dsn;
    }

    private static function credentials(string $engine): array
    {
        return $engine === 'postgres' ? PGSQL_CONFIG : MYSQL_CONFIG;
    }

    private static function mysqlSslCaPath(array $config): ?string
    {
        $candidates = [
            trim((string) ($config['ssl_ca'] ?? '')),
            (string) ini_get('openssl.cafile'),
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/cert.pem',
            'C:/xampp/apache/bin/curl-ca-bundle.crt',
        ];

        foreach ($candidates as $path) {
            if ($path !== '' && is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private static function pdoOptions(string $engine): array
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];

        if ($engine === 'mysql') {
            $options[PDO::ATTR_TIMEOUT] = 8;
            if (defined('PDO::MYSQL_ATTR_FOUND_ROWS')) {
                $options[PDO::MYSQL_ATTR_FOUND_ROWS] = true;
            }
            if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
                $options[PDO::MYSQL_ATTR_INIT_COMMAND] = 'SET NAMES utf8mb4';
            }

            $mysqlCfg = self::credentials('mysql');
            if (!empty($mysqlCfg['ssl'])) {
                $caPath = self::mysqlSslCaPath($mysqlCfg);
                if ($caPath !== null && defined('PDO::MYSQL_ATTR_SSL_CA')) {
                    $options[PDO::MYSQL_ATTR_SSL_CA] = $caPath;
                }
                if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = $caPath !== null;
                }
            }
        }

        return $options;
    }
}
