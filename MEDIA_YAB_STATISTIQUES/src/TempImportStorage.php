<?php
declare(strict_types=1);

final class TempImportStorage {
    private const TTL_SECONDS = 3600; // 1 heure de validité

    public function __construct(
        private string $tempDir,
        private string $secret
    ) {
        if (!is_dir($this->tempDir)) {
            @mkdir($this->tempDir, 0770, true);
        }
    }

    /**
     * Stocke le fichier uploadé et les données d'aperçu, retourne un token signé.
     */
    public function store(string $sourceTmpPath, array $preview): string {
        $token = bin2hex(random_bytes(32));
        $expiry = time() + self::TTL_SECONDS;

        $payload = [
            'token' => $token,
            'preview' => $preview,
            'expiry' => $expiry,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Impossible de sérialiser l\'aperçu d\'import.');
        }

        $sig = hash_hmac('sha256', $json, $this->secret);
        $fileName = $token . '.json';
        $filePath = $this->tempDir . DIRECTORY_SEPARATOR . $fileName;

        if (!file_put_contents($filePath, $json . "\n" . $sig, LOCK_EX)) {
            throw new RuntimeException('Impossible d\'écrire le fichier temporaire.');
        }

        // Déplacer le fichier Excel uploadé vers le stockage temporaire
        $xlsxPath = $this->tempDir . DIRECTORY_SEPARATOR . $token . '.xlsx';
        if (!rename($sourceTmpPath, $xlsxPath)) {
            @unlink($filePath);
            throw new RuntimeException('Impossible de déplacer le fichier Excel temporaire.');
        }

        $this->cleanup();

        return $token;
    }

    /**
     * Récupère et valide les données d'aperçu à partir du token.
     * Retourne null si le token est invalide, expiré ou corrompu.
     * Retourne un tableau ['preview' => ..., 'xlsx_path' => ...] ou null.
     */
    public function retrieve(string $token): ?array {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        $filePath = $this->tempDir . DIRECTORY_SEPARATOR . $token . '.json';
        if (!file_exists($filePath)) {
            return null;
        }

        $content = file_get_contents($filePath);
        if ($content === false) {
            return null;
        }

        $parts = explode("\n", trim($content), 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$json, $sig] = $parts;

        $expectedSig = hash_hmac('sha256', $json, $this->secret);
        if (!hash_equals($expectedSig, $sig)) {
            return null;
        }

        $payload = json_decode($json, true);
        if ($payload === null || !isset($payload['preview'], $payload['expiry'])) {
            return null;
        }

        if (time() > (int)$payload['expiry']) {
            $this->delete($token);
            return null;
        }

        $xlsxPath = $this->tempDir . DIRECTORY_SEPARATOR . $token . '.xlsx';
        if (!file_exists($xlsxPath)) {
            return null;
        }

        return [
            'preview' => $payload['preview'],
            'xlsx_path' => $xlsxPath,
        ];
    }

    /**
     * Supprime les fichiers temporaires associés à un token.
     */
    public function delete(string $token): void {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return;
        }
        @unlink($this->tempDir . DIRECTORY_SEPARATOR . $token . '.json');
        @unlink($this->tempDir . DIRECTORY_SEPARATOR . $token . '.xlsx');
    }

    /**
     * Supprime les fichiers expirés.
     */
    public function cleanup(): void {
        if (!is_dir($this->tempDir)) {
            return;
        }

        $files = scandir($this->tempDir);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $filePath = $this->tempDir . DIRECTORY_SEPARATOR . $file;

            // On ne nettoie que les .json (les .xlsx seront orphelins mais supprimés avec cleanup côté json si nécessaire)
            if (pathinfo($file, PATHINFO_EXTENSION) !== 'json') {
                continue;
            }

            $content = @file_get_contents($filePath);
            if ($content === false) {
                @unlink($filePath);
                continue;
            }

            $parts = explode("\n", trim($content), 2);
            if (count($parts) !== 2) {
                @unlink($filePath);
                continue;
            }

            $payload = json_decode($parts[0], true);
            if ($payload === null || !isset($payload['expiry'])) {
                @unlink($filePath);
                continue;
            }

            if (time() > (int)$payload['expiry']) {
                $token = pathinfo($file, PATHINFO_FILENAME);
                $this->delete($token);
            }
        }
    }
}