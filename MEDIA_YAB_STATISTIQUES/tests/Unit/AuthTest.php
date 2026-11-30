<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Auth;

require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../config/database.php';

final class AuthTest extends TestCase {
    private PDO $pdo;
    private Auth $auth;

    protected function setUp(): void {
        // Utiliser SQLite en mémoire pour les tests
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $this->createTables();
        $this->insertTestUser();

        $this->auth = new Auth($this->pdo, [
            'cookie_secure' => false,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_lifetime' => 0,
            'cookie_path' => '/',
            'cookie_domain' => '',
            'max_attempts' => 3,
            'lockout_minutes' => 15,
        ]);
    }

    private function createTables(): void {
        $this->pdo->exec("
            CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username VARCHAR(100) NOT NULL UNIQUE,
                email VARCHAR(190) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                role VARCHAR(20) NOT NULL DEFAULT 'agent',
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $this->pdo->exec("
            CREATE TABLE login_attempts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                identifier VARCHAR(255) NOT NULL,
                success TINYINT(1) NOT NULL DEFAULT 0,
                attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
    }

    private function insertTestUser(): void {
        $hash = password_hash('secret123', PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare(
            "INSERT INTO users (username, email, password_hash, role, status) VALUES (?, ?, ?, 'admin', 'active')"
        );
        $stmt->execute(['testuser', 'test@example.com', $hash]);
    }

    /**
     * @covers \App\Auth::authenticate
     */
    public function testAuthenticateSuccess(): void {
        $user = $this->auth->authenticate('testuser', 'secret123');
        $this->assertNotNull($user);
        $this->assertSame('testuser', $user['username']);
        $this->assertSame('admin', $user['role']);
    }

    /**
     * @covers \App\Auth::authenticate
     */
    public function testAuthenticateWrongPassword(): void {
        $user = $this->auth->authenticate('testuser', 'wrongpassword');
        $this->assertNull($user);
    }

    /**
     * @covers \App\Auth::authenticate
     * @covers \App\Auth::isLockedOut
     * @covers \App\Auth::getLockoutRemainingMinutes
     */
    public function testLockoutAfterMaxAttempts(): void {
        // 3 échecs (max_attempts = 3)
        for ($i = 0; $i < 3; $i++) {
            $this->auth->authenticate('testuser', 'wrongpassword');
        }

        $this->assertTrue($this->auth->isLockedOut('testuser'));
        $this->assertGreaterThan(0, $this->auth->getLockoutRemainingMinutes('testuser'));

        // Même avec le bon mot de passe, l'authentification doit échouer car verrouillé
        $user = $this->auth->authenticate('testuser', 'secret123');
        $this->assertNull($user);
    }

    public function testNoLockoutRemainingBeforeAttemptLimit(): void {
        $this->auth->authenticate('testuser', 'wrongpassword');

        $this->assertSame(0, $this->auth->getLockoutRemainingMinutes('testuser'));
    }

    /**
     * @covers \App\Auth::authenticate
     * @covers \App\Auth::isLockedOut
     */
    public function testNoLockoutAfterSuccessfulLogin(): void {
        // Quelques échecs puis succès
        $this->auth->authenticate('testuser', 'wrongpassword');
        $this->auth->authenticate('testuser', 'wrongpassword');

        $user = $this->auth->authenticate('testuser', 'secret123');
        $this->assertNotNull($user);

        // Après succès, les échecs sont effacés, pas de verrouillage
        $this->assertFalse($this->auth->isLockedOut('testuser'));
    }

    /**
     * @covers \App\Auth::authenticate
     */
    public function testAuthenticateUnknownUser(): void {
        $user = $this->auth->authenticate('unknown', 'password');
        $this->assertNull($user);
    }

    public function testConstructingAuthWithActiveSessionDoesNotEmitWarnings(): void {
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if ($severity === E_WARNING) {
                $warnings[] = $message;
            }
            return true;
        });

        try {
            session_start();
            new Auth($this->pdo, ['cookie_secure' => false]);
        } finally {
            restore_error_handler();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
        }

        $this->assertSame([], $warnings);
    }

    /**
     * @covers \App\Auth::hasRole
     * @covers \App\Auth::hasAnyRole
     * @covers \App\Auth::login
     */
    public function testRoleChecks(): void {
        session_start();
        $_SESSION = [];

        $this->auth->login(['id' => 1, 'username' => 'testuser', 'email' => 'test@example.com', 'role' => 'admin']);

        $this->assertTrue($this->auth->hasRole('admin'));
        $this->assertFalse($this->auth->hasRole('agent'));
        $this->assertTrue($this->auth->hasAnyRole(['admin', 'supervisor']));
        $this->assertFalse($this->auth->hasAnyRole(['agent', 'supervisor']));

        session_destroy();
    }
}