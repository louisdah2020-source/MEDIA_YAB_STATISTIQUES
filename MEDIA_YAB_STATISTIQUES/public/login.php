<?php
declare(strict_types=1);

use App\Auth;

require_once __DIR__ . '/../config/session.php';
startAppSession();

// Si déjà connecté, rediriger vers l'import
if (!empty($_SESSION['user_id'])) {
    header('Location: import.php');
    exit;
}

require_once __DIR__ . '/../src/Auth.php';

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

$error = null;
$lockoutMinutes = 0;
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($auth->isLockedOut($username)) {
        $lockoutMinutes = $auth->getLockoutRemainingMinutes($username);
        $error = 'Compte temporairement verrouillé après trop de tentatives échouées. Réessayez dans ' . $lockoutMinutes . ' minute(s).';
    } elseif ($username === '' || $password === '') {
        $error = 'Veuillez remplir tous les champs.';
    } else {
        $user = $auth->authenticate($username, $password);
        if ($user) {
            $auth->login($user);
            header('Location: import.php');
            exit;
        } else {
            $lockoutMinutes = $auth->getLockoutRemainingMinutes($username);
            $error = 'Identifiant ou mot de passe incorrect.';
            if ($lockoutMinutes > 0) {
                $error .= ' Compte verrouillé pour ' . $lockoutMinutes . ' minute(s).';
            }
        }
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Connexion - MEDIA YAB</title>
<style>
body{font:15px Arial,sans-serif;background:#f4f6fa;margin:0;color:#182230;display:flex;align-items:center;justify-content:center;min-height:100vh}
.login-card{background:white;padding:32px;border-radius:12px;box-shadow:0 4px 12px rgba(0,0,0,0.1);width:100%;max-width:400px}
h1{font-size:20px;margin-bottom:20px;text-align:center}
label{display:block;margin:14px 0 6px;font-weight:bold}
input{padding:11px;width:100%;box-sizing:border-box}
button{background:#174ea6;color:white;border:0;border-radius:6px;padding:12px;width:100%;cursor:pointer;font-size:15px;margin-top:20px}
button:hover{background:#144390}
button:disabled{opacity:0.6;cursor:not-allowed}
.error{background:#fdecec;padding:12px;margin:12px 0;border-radius:6px;color:#a00}
a{color:#174ea6;text-decoration:none}
a:hover{text-decoration:underline}
</style>
</head>
<body>
<div class="login-card">
<h1>Connexion</h1>
<?php if ($error): ?><div class="error"><?=htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?></div><?php endif; ?>
<form method="post">
<label>Identifiant</label>
<input type="text" name="username" required value="<?=htmlspecialchars($username, ENT_QUOTES, 'UTF-8')?>" <?= $lockoutMinutes > 0 ? 'disabled' : '' ?>>
<label>Mot de passe</label>
<input type="password" name="password" required <?= $lockoutMinutes > 0 ? 'disabled' : '' ?>>
<button type="submit" <?= $lockoutMinutes > 0 ? 'disabled' : '' ?>>Se connecter</button>
</form>
<?php if ($lockoutMinutes > 0): ?>
<p class="error">Trop de tentatives échouées. Réessayez dans <?=(int)$lockoutMinutes?> minute(s).</p>
<?php endif; ?>
<p style="margin-top:16px;text-align:center;color:#5c6675">
Première utilisation ? <a href="setup.php">Créer le premier administrateur</a>
</p>
</div>
</body>
</html>