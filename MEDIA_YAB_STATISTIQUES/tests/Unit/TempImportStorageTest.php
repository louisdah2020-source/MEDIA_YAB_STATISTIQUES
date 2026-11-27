<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/TempImportStorage.php';

final class TempImportStorageTest extends TestCase {
    private PDO $pdo;
    private string $tempDir;

    protected function setUp(): void {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE temp_imports (
                token CHAR(64) PRIMARY KEY,
                payload TEXT NOT NULL,
                signature CHAR(64) NOT NULL,
                xlsx_data BLOB NOT NULL,
                expires_at BIGINT NOT NULL
            )'
        );
        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'media-yab-test-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void {
        if (is_dir($this->tempDir)) {
            foreach (scandir($this->tempDir) ?: [] as $file) {
                if ($file !== '.' && $file !== '..') {
                    unlink($this->tempDir . DIRECTORY_SEPARATOR . $file);
                }
            }
            rmdir($this->tempDir);
        }
    }

    public function testImportFileAndPreviewSurviveStorageRoundTrip(): void {
        $storage = new TempImportStorage($this->pdo, $this->tempDir, 'test-secret');
        $source = tempnam(sys_get_temp_dir(), 'media-yab-source-');
        $contents = "excel-file-content\0binary";
        file_put_contents($source, $contents);
        $preview = ['campaign_id' => 3, 'rows' => [['cu' => 12]]];

        try {
            $token = $storage->store($source, $preview);
            unlink($source);

            $stored = $storage->retrieve($token);
            $this->assertNotNull($stored);
            $this->assertSame($preview, $stored['preview']);
            $this->assertSame($contents, file_get_contents($stored['xlsx_path']));

            $storage->delete($token);
            $this->assertNull($storage->retrieve($token));
        } finally {
            if (is_file($source)) {
                unlink($source);
            }
        }
    }

    public function testInvalidTokenIsRejected(): void {
        $storage = new TempImportStorage($this->pdo, $this->tempDir, 'test-secret');

        $this->assertNull($storage->retrieve('../invalid'));
    }
}
