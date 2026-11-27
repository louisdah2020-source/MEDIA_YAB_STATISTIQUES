<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/../src/PdoSessionHandler.php';

function startAppSession(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => (int)(getenv('SESSION_COOKIE_LIFETIME') ?: 0),
        'path' => getenv('SESSION_COOKIE_PATH') ?: '/',
        'domain' => getenv('SESSION_COOKIE_DOMAIN') ?: '',
        'secure' => (getenv('SESSION_COOKIE_SECURE') ?: '0') === '1',
        'httponly' => (getenv('SESSION_COOKIE_HTTPONLY') ?: '1') === '1',
        'samesite' => getenv('SESSION_COOKIE_SAMESITE') ?: 'Lax',
    ]);

    session_set_save_handler(new PdoSessionHandler(db()), true);
    if (!session_start()) {
        throw new RuntimeException('Impossible de démarrer la session.');
    }
}
