<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/PdoSessionHandler.php';

final class PdoSessionHandlerTest extends TestCase {
    private PDO $pdo;
    private PdoSessionHandler $handler;

    protected function setUp(): void {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE app_sessions (
                session_id VARCHAR(128) PRIMARY KEY,
                payload TEXT NOT NULL,
                expires_at BIGINT NOT NULL
            )'
        );
        $this->handler = new PdoSessionHandler($this->pdo);
    }

    public function testSessionDataCanBeReadUpdatedAndDestroyed(): void {
        $this->assertTrue($this->handler->write('session-one', 'first'));
        $this->assertSame('first', $this->handler->read('session-one'));

        $this->assertTrue($this->handler->write('session-one', 'updated'));
        $this->assertSame('updated', $this->handler->read('session-one'));

        $this->assertTrue($this->handler->destroy('session-one'));
        $this->assertSame('', $this->handler->read('session-one'));
    }

    public function testExpiredSessionsAreCollected(): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO app_sessions (session_id, payload, expires_at) VALUES (?, ?, ?)'
        );
        $stmt->execute(['expired', 'payload', time() - 1]);

        $this->assertSame(1, $this->handler->gc(1));
        $this->assertSame('', $this->handler->read('expired'));
    }
}
