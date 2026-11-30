<?php
declare(strict_types=1);

use App\Auth;

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../src/Auth.php';

startAppSession();
$pdo = db();

$securityConfig = [
    'cookie_secure' => (getenv('SESSION_COOKIE_SECURE') ?: '0') === '1',
    'cookie_httponly' => (getenv('SESSION_COOKIE_HTTPONLY') ?: '1') === '1',
    'cookie_samesite' => getenv('SESSION_COOKIE_SAMESITE') ?: 'Lax',
    'cookie_lifetime' => (int)(getenv('SESSION_COOKIE_LIFETIME') ?: 0),
    'cookie_path' => getenv('SESSION_COOKIE_PATH') ?: '/',
    'cookie_domain' => getenv('SESSION_COOKIE_DOMAIN') ?: '',
    'max_attempts' => (int)(getenv('LOGIN_MAX_ATTEMPTS') ?: 5),
    'lockout_minutes' => (int)(getenv('LOGIN_LOCKOUT_MINUTES') ?: 15),
];

$auth = new Auth($pdo, $securityConfig);

$auth->requireLogin();

return $auth;