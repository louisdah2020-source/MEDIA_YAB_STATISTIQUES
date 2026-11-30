<?php
declare(strict_types=1);

namespace App;

use PDO;
use DateTime;

final class Auth {
    private const MAX_ATTEMPTS_DEFAULT = 5;
    private const LOCKOUT_MINUTES_DEFAULT = 15;
    private const LOCKOUT_CHECK_WINDOW = 900; // 15 minutes

    public function __construct(
        private PDO $pdo,
        private array $securityConfig = []
    ) {
        $this->configureSecureSession();
    }

    /**
     * Configure les paramètres de session sécurisés (HTTPS, HttpOnly, SameSite, strict mode).
     */
    private function configureSecureSession(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $cookieSecure = ($this->securityConfig['cookie_secure'] ?? false) === true;
        $cookieSameSite = $this->securityConfig['cookie_samesite'] ?? 'Lax';
        $cookieHttpOnly = ($this->securityConfig['cookie_httponly'] ?? true) === true;
        $cookieLifetime = (int)($this->securityConfig['cookie_lifetime'] ?? 0);
        $cookiePath = $this->securityConfig['cookie_path'] ?? '/';
        $cookieDomain = $this->securityConfig['cookie_domain'] ?? '';

        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', $cookieHttpOnly ? '1' : '0');
        ini_set('session.cookie_secure', $cookieSecure ? '1' : '0');
        ini_set('session.cookie_samesite', $cookieSameSite);
        ini_set('session.cookie_lifetime', (string)$cookieLifetime);
        ini_set('session.cookie_path', $cookiePath);
        if ($cookieDomain !== '') {
            ini_set('session.cookie_domain', $cookieDomain);
        }
        ini_set('session.use_only_cookies', '1');
    }

    /**
     * Vérifie les identifiants et retourne l'utilisateur si valide.
     * Retourne null en cas d'échec (et enregistre l'échec pour le rate limiting).
     */
    public function authenticate(string $username, string $password): ?array {
        if ($this->isLockedOut($username)) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            "SELECT id, username, email, password_hash, role, status
             FROM users
             WHERE username = ? AND status = 'active'
             LIMIT 1"
        );
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $this->recordFailedAttempt($username);
            return null;
        }

        $this->clearFailedAttempts($username);
        $this->recordSuccessfulAttempt($username);
        return $user;
    }

    /**
     * Vérifie si l'identifiant est verrouillé à cause de trop d'échecs.
     * Retourne true si verrouillé, false sinon.
     */
    public function isLockedOut(string $identifier): bool {
        $maxAttempts = (int)($this->securityConfig['max_attempts'] ?? self::MAX_ATTEMPTS_DEFAULT);
        $lockoutMinutes = (int)($this->securityConfig['lockout_minutes'] ?? self::LOCKOUT_MINUTES_DEFAULT);

        $this->ensureLoginAttemptsTable();

        $dateThreshold = date('Y-m-d H:i:s', strtotime("-{$lockoutMinutes} minutes"));

        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS attempts
             FROM login_attempts
             WHERE identifier = ? AND success = FALSE
               AND attempted_at > ?"
        );
        $stmt->execute([$identifier, $dateThreshold]);
        $row = $stmt->fetch();

        if (!$row) {
            return false;
        }

        return (int)$row['attempts'] >= $maxAttempts;
    }

    /**
     * Retourne le nombre de minutes restantes avant déverrouillage, ou 0 si pas verrouillé.
     */
    public function getLockoutRemainingMinutes(string $identifier): int {
        $maxAttempts = (int)($this->securityConfig['max_attempts'] ?? self::MAX_ATTEMPTS_DEFAULT);
        $lockoutMinutes = (int)($this->securityConfig['lockout_minutes'] ?? self::LOCKOUT_MINUTES_DEFAULT);

        $this->ensureLoginAttemptsTable();

        $dateThreshold = date('Y-m-d H:i:s', strtotime("-{$lockoutMinutes} minutes"));

        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS attempts, MAX(attempted_at) AS last_attempt
             FROM login_attempts
             WHERE identifier = ? AND success = FALSE
               AND attempted_at > ?"
        );
        $stmt->execute([$identifier, $dateThreshold]);
        $row = $stmt->fetch();

        if (!$row || (int)$row['attempts'] < $maxAttempts || !$row['last_attempt']) {
            return 0;
        }

        $lastAttempt = new DateTime($row['last_attempt']);
        $now = new DateTime();
        $diff = $now->getTimestamp() - $lastAttempt->getTimestamp();
        $remaining = ($lockoutMinutes * 60) - $diff;

        return $remaining > 0 ? (int)ceil($remaining / 60) : 0;
    }

    /**
     * Enregistre une tentative de connexion échouée.
     */
    private function recordFailedAttempt(string $identifier): void {
        $this->ensureLoginAttemptsTable();

        $stmt = $this->pdo->prepare(
            "INSERT INTO login_attempts (identifier, success, attempted_at) VALUES (?, FALSE, ?)"
        );
        $stmt->execute([$identifier, date('Y-m-d H:i:s')]);
    }

    /**
     * Efface les tentatives échouées pour un identifiant (connexion réussie).
     */
    private function clearFailedAttempts(string $identifier): void {
        $this->ensureLoginAttemptsTable();

        $stmt = $this->pdo->prepare(
            "DELETE FROM login_attempts WHERE identifier = ? AND success = FALSE"
        );
        $stmt->execute([$identifier]);
    }

    /**
     * Enregistre une tentative réussie.
     */
    public function recordSuccessfulAttempt(string $identifier): void {
        $this->ensureLoginAttemptsTable();

        $stmt = $this->pdo->prepare(
            "INSERT INTO login_attempts (identifier, success, attempted_at) VALUES (?, TRUE, ?)"
        );
        $stmt->execute([$identifier, date('Y-m-d H:i:s')]);
    }

    /**
     * Crée la table login_attempts si elle n'existe pas.
     * Compatible MySQL et SQLite.
     */
    private function ensureLoginAttemptsTable(): void {
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'pgsql') {
            $this->pdo->exec(
                "CREATE TABLE IF NOT EXISTS login_attempts (
                    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                    identifier VARCHAR(255) NOT NULL,
                    success BOOLEAN NOT NULL DEFAULT FALSE,
                    attempted_at TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW()
                )"
            );
            $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_login_attempts_identifier ON login_attempts(identifier, attempted_at)");
            $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_login_attempts_success ON login_attempts(success, attempted_at)");
        } elseif ($driver === 'mysql') {
            $this->pdo->exec(
                "CREATE TABLE IF NOT EXISTS login_attempts (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    identifier VARCHAR(255) NOT NULL,
                    success TINYINT(1) NOT NULL DEFAULT 0,
                    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB"
            );
            foreach ([
                'idx_login_attempts_identifier' => 'identifier, attempted_at',
                'idx_login_attempts_success' => 'success, attempted_at',
            ] as $indexName => $columns) {
                $stmt = $this->pdo->prepare(
                    "SELECT COUNT(*) FROM information_schema.statistics
                     WHERE table_schema = DATABASE() AND table_name = 'login_attempts' AND index_name = ?"
                );
                $stmt->execute([$indexName]);
                if ((int)$stmt->fetchColumn() === 0) {
                    $this->pdo->exec("CREATE INDEX {$indexName} ON login_attempts ({$columns})");
                }
            }
        } else {
            $this->pdo->exec(
                "CREATE TABLE IF NOT EXISTS login_attempts (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    identifier VARCHAR(255) NOT NULL,
                    success INTEGER NOT NULL DEFAULT 0,
                    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                )"
            );
            $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_identifier_attempted ON login_attempts(identifier, attempted_at)");
            $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_success_attempted ON login_attempts(success, attempted_at)");
        }
    }

    /**
     * Connecte un utilisateur : régénère l'ID de session et stocke ses données.
     */
    public function login(array $user): void {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['auth_time'] = time();
    }

    /**
     * Déconnecte l'utilisateur courant et détruit la session.
     */
    public function logout(): void {
        $_SESSION = [];
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
        session_destroy();
    }

    public function isLoggedIn(): bool {
        return !empty($_SESSION['user_id']);
    }

    public function hasRole(string $role): bool {
        return ($_SESSION['role'] ?? '') === $role;
    }

    public function hasAnyRole(array $roles): bool {
        return in_array($_SESSION['role'] ?? '', $roles, true);
    }

    public function getCurrentUser(): ?array {
        if (!$this->isLoggedIn()) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            "SELECT id, username, email, role, status FROM users WHERE id = ?"
        );
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch();
    }

    /**
     * Vérifie que l'utilisateur est connecté, sinon redirige vers login.
     */
    public function requireLogin(): void {
        if (!$this->isLoggedIn()) {
            header('Location: login.php');
            exit;
        }
    }

    /**
     * Vérifie que l'utilisateur a le rôle admin, sinon erreur 403.
     */
    public function requireAdmin(): void {
        $this->requireLogin();
        if (!$this->hasRole('admin')) {
            http_response_code(403);
            exit('Accès réservé aux administrateurs.');
        }
    }

    /**
     * Vérifie que l'utilisateur a un rôle autorisé (admin ou supervisor), sinon 403.
     */
    public function requireAdminOrSupervisor(): void {
        $this->requireLogin();
        if (!$this->hasAnyRole(['admin', 'supervisor'])) {
            http_response_code(403);
            exit('Accès réservé aux administrateurs et superviseurs.');
        }
    }
}