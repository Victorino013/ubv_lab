<?php
declare(strict_types=1);

/**
 * DbSessionHandler - Almacenamiento persistente de sesiones PHP en base de datos
 * para entornos serverless sin disco compartido (ej. Vercel).
 *
 * Usa una tabla interna `_app_sessions` fuera de las 10 tablas académicas 3FN
 * para no alterar la paridad del esquema principal.
 */
final class DbSessionHandler implements SessionHandlerInterface
{
    private ?PDO $pdo = null;
    private string $engine = 'postgres';
    private bool $tableReady = false;

    public function open(string $path, string $name): bool
    {
        return $this->ensureConnection();
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        if (!$this->ensureConnection()) {
            return '';
        }

        try {
            $stmt = $this->pdo->prepare('SELECT payload FROM _app_sessions WHERE id = ? LIMIT 1');
            $stmt->execute([$id]);
            $data = $stmt->fetchColumn();

            return is_string($data) ? $data : '';
        } catch (Throwable $error) {
            registrar_error($error, 'DbSessionHandler::read');
            return '';
        }
    }

    public function write(string $id, string $data): bool
    {
        if (!$this->ensureConnection()) {
            return false;
        }

        try {
            $now = time();
            if ($this->engine === 'postgres') {
                $sql = 'INSERT INTO _app_sessions (id, payload, updated_at)
                        VALUES (?, ?, ?)
                        ON CONFLICT (id) DO UPDATE SET payload = EXCLUDED.payload, updated_at = EXCLUDED.updated_at';
            } else {
                $sql = 'INSERT INTO _app_sessions (id, payload, updated_at)
                        VALUES (?, ?, ?)
                        ON DUPLICATE KEY UPDATE payload = VALUES(payload), updated_at = VALUES(updated_at)';
            }

            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([$id, $data, $now]);
        } catch (Throwable $error) {
            registrar_error($error, 'DbSessionHandler::write');
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        if (!$this->ensureConnection()) {
            return true;
        }

        try {
            $stmt = $this->pdo->prepare('DELETE FROM _app_sessions WHERE id = ?');
            return $stmt->execute([$id]);
        } catch (Throwable $error) {
            registrar_error($error, 'DbSessionHandler::destroy');
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        if (!$this->ensureConnection()) {
            return 0;
        }

        try {
            $cutoff = time() - max(300, $max_lifetime);
            $stmt = $this->pdo->prepare('DELETE FROM _app_sessions WHERE updated_at < ?');
            $stmt->execute([$cutoff]);

            return $stmt->rowCount();
        } catch (Throwable $error) {
            registrar_error($error, 'DbSessionHandler::gc');
            return false;
        }
    }

    private function ensureConnection(): bool
    {
        if ($this->pdo !== null && $this->tableReady) {
            return true;
        }

        try {
            // Priorizar PostgreSQL (Neon) por baja latencia y robustez; fallback a MySQL si PG no responde
            foreach (['postgres', 'mysql'] as $candidate) {
                try {
                    $this->pdo = Database::connection($candidate);
                    $this->engine = $candidate;
                    break;
                } catch (Throwable) {
                    continue;
                }
            }

            if ($this->pdo === null) {
                return false;
            }

            if (!$this->tableReady) {
                $this->pdo->exec(
                    'CREATE TABLE IF NOT EXISTS _app_sessions (
                        id VARCHAR(128) PRIMARY KEY,
                        payload TEXT NOT NULL,
                        updated_at BIGINT NOT NULL
                    )'
                );
                $this->tableReady = true;
            }

            return true;
        } catch (Throwable $error) {
            registrar_error($error, 'DbSessionHandler::ensureConnection');
            return false;
        }
    }
}
