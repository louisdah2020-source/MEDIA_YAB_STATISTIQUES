<?php
declare(strict_types=1);

final class TempImportStorage {
    private const TTL_SECONDS = 3600;

    public function __construct(
        private PDO $pdo,
        private string $tempDir,
        private string $secret
    ) {
        if ($this->secret === '') {
            throw new RuntimeException('APP_SECRET doit être configuré.');
        }

        if (!is_dir($this->tempDir) && !mkdir($this->tempDir, 0770, true) && !is_dir($this->tempDir)) {
            throw new RuntimeException('Impossible de créer le répertoire temporaire.');
        }
    }

    public function store(string $sourceTmpPath, array $preview): string {
        $fileContents = file_get_contents($sourceTmpPath);
        if ($fileContents === false) {
            throw new RuntimeException('Impossible de lire le fichier Excel temporaire.');
        }

        $token = bin2hex(random_bytes(32));
        $expiry = time() + self::TTL_SECONDS;
        $json = json_encode([
            'token' => $token,
            'preview' => $preview,
            'expiry' => $expiry,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            throw new RuntimeException('Impossible de sérialiser l\'aperçu d\'import.');
        }

        $signature = hash_hmac('sha256', $json, $this->secret);
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'pgsql') {
            $sql = "INSERT INTO temp_imports (token, payload, signature, xlsx_data, expires_at)
                    VALUES (?, ?, ?, decode(?, 'base64'), ?)";
        } elseif ($driver === 'mysql') {
            $sql = "INSERT INTO temp_imports (token, payload, signature, xlsx_data, expires_at)
                    VALUES (?, ?, ?, FROM_BASE64(?), ?)";
        } elseif ($driver === 'sqlite') {
            $sql = 'INSERT INTO temp_imports (token, payload, signature, xlsx_data, expires_at)
                    VALUES (?, ?, ?, ?, ?)';
        } else {
            throw new RuntimeException('Pilote de base de données non pris en charge pour les imports temporaires.');
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$token, $json, $signature, base64_encode($fileContents), $expiry]);
        $this->cleanup();

        return $token;
    }

    public function retrieve(string $token): ?array {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'pgsql') {
            $sql = "SELECT payload, signature, encode(xlsx_data, 'base64') AS xlsx_base64, expires_at
                    FROM temp_imports WHERE token = ?";
        } elseif ($driver === 'mysql') {
            $sql = "SELECT payload, signature, TO_BASE64(xlsx_data) AS xlsx_base64, expires_at
                    FROM temp_imports WHERE token = ?";
        } else {
            $sql = 'SELECT payload, signature, xlsx_data AS xlsx_base64, expires_at
                    FROM temp_imports WHERE token = ?';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$token]);
        $stored = $stmt->fetch();

        if (!$stored) {
            return null;
        }

        $payloadJson = (string)$stored['payload'];
        $expectedSignature = hash_hmac('sha256', $payloadJson, $this->secret);
        if (!hash_equals($expectedSignature, (string)$stored['signature'])) {
            throw new RuntimeException('La signature de l\'aperçu d\'import est invalide.');
        }

        $payload = json_decode($payloadJson, true);
        if (!is_array($payload) || ($payload['token'] ?? null) !== $token || !isset($payload['preview'], $payload['expiry'])) {
            throw new RuntimeException('Les données de l\'aperçu d\'import sont invalides.');
        }

        if (time() > (int)$payload['expiry'] || time() > (int)$stored['expires_at']) {
            $this->delete($token);
            return null;
        }

        $base64 = preg_replace('/\s+/', '', (string)$stored['xlsx_base64']);
        $fileContents = is_string($base64) ? base64_decode($base64, true) : false;
        if ($fileContents === false) {
            throw new RuntimeException('Le fichier Excel temporaire est corrompu.');
        }

        $xlsxPath = $this->tempDir . DIRECTORY_SEPARATOR . $token . '.xlsx';
        if (file_put_contents($xlsxPath, $fileContents, LOCK_EX) === false) {
            throw new RuntimeException('Impossible de restaurer le fichier Excel temporaire.');
        }

        return [
            'preview' => $payload['preview'],
            'xlsx_path' => $xlsxPath,
        ];
    }

    public function delete(string $token): void {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return;
        }

        $stmt = $this->pdo->prepare('DELETE FROM temp_imports WHERE token = ?');
        $stmt->execute([$token]);

        $xlsxPath = $this->tempDir . DIRECTORY_SEPARATOR . $token . '.xlsx';
        if (is_file($xlsxPath) && !unlink($xlsxPath)) {
            throw new RuntimeException('Impossible de supprimer le fichier Excel temporaire.');
        }
    }

    public function cleanup(): void {
        $stmt = $this->pdo->prepare('DELETE FROM temp_imports WHERE expires_at <= ?');
        $stmt->execute([time()]);
    }
}
