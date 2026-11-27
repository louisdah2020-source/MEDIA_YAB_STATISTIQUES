<?php
declare(strict_types=1);

/**
 * Charge les variables d'environnement depuis le fichier .env s'il existe.
 * Les variables déjà définies dans l'environnement ne sont pas écrasées.
 */
function loadEnv(): void {
    $envFile = __DIR__ . '/../.env';
    if (!file_exists($envFile)) {
        return;
    }

    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_contains($line, '=')) {
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            // Supprimer les guillemets éventuels
            $value = trim($value, '"\'');
            if (!getenv($key)) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }
}

loadEnv();

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $driver = getenv('DB_DRIVER') ?: 'pgsql';
    $host = getenv('DB_HOST') ?: 'localhost';
    $name = getenv('DB_NAME') ?: 'postgres';
    $user = getenv('DB_USER') ?: 'postgres';
    $pass = getenv('DB_PASS') ?: '';
    $defaultPort = $driver === 'mysql' ? '3306' : '5432';
    $port = getenv('DB_PORT') ?: $defaultPort;
    $emulatePrepares = getenv('DB_PGSQL_EMULATE_PREPARES') === '1';
    $sslMode = getenv('DB_PGSQL_SSLMODE') ?: 'require';

    if ($driver === 'pgsql') {
        if (!in_array($sslMode, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
            throw new RuntimeException('Valeur DB_PGSQL_SSLMODE invalide.');
        }
        $dsn = "pgsql:host={$host};port={$port};dbname={$name};sslmode={$sslMode}";
    } elseif ($driver === 'mysql') {
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    } else {
        throw new RuntimeException("Pilote de base de données non pris en charge : {$driver}");
    }

    $pdo = new PDO(
        $dsn,
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => $driver === 'pgsql' ? $emulatePrepares : false
        ]
    );
    return $pdo;
}
