<?php
declare(strict_types=1);

final class PdoSessionHandler implements SessionHandlerInterface {
    public function __construct(private PDO $pdo) {}

    public function open(string $path, string $name): bool {
        return true;
    }

    public function close(): bool {
        return true;
    }

    public function read(string $id): string|false {
        $stmt = $this->pdo->prepare(
            'SELECT payload FROM app_sessions WHERE session_id = ? AND expires_at > ?'
        );
        $stmt->execute([$id, time()]);
        $payload = $stmt->fetchColumn();

        return $payload === false ? '' : (string)$payload;
    }

    public function write(string $id, string $data): bool {
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $expiresAt = time() + (int)ini_get('session.gc_maxlifetime');

        if ($driver === 'pgsql') {
            $sql = 'INSERT INTO app_sessions (session_id, payload, expires_at) VALUES (?, ?, ?)
                    ON CONFLICT (session_id) DO UPDATE
                    SET payload = EXCLUDED.payload, expires_at = EXCLUDED.expires_at';
        } elseif ($driver === 'mysql') {
            $sql = 'INSERT INTO app_sessions (session_id, payload, expires_at) VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE payload = VALUES(payload), expires_at = VALUES(expires_at)';
        } elseif ($driver === 'sqlite') {
            $sql = 'INSERT INTO app_sessions (session_id, payload, expires_at) VALUES (?, ?, ?)
                    ON CONFLICT (session_id) DO UPDATE
                    SET payload = excluded.payload, expires_at = excluded.expires_at';
        } else {
            throw new RuntimeException('Pilote de base de données non pris en charge pour les sessions.');
        }

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([$id, $data, $expiresAt]);
    }

    public function destroy(string $id): bool {
        $stmt = $this->pdo->prepare('DELETE FROM app_sessions WHERE session_id = ?');
        return $stmt->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false {
        $stmt = $this->pdo->prepare('DELETE FROM app_sessions WHERE expires_at <= ?');
        if (!$stmt->execute([time()])) {
            return false;
        }

        return $stmt->rowCount();
    }
}
