<?php
declare(strict_types=1);

use App\Auth;

require_once __DIR__ . '/../config/session.php';
startAppSession();

require_once __DIR__ . '/../src/Auth.php';

$pdo = db();
$auth = new Auth($pdo);

// Si un utilisateur existe déjà, bloquer l'accès à cette page d'installation
$count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
if ($count > 0) {
    header('Location: login.php');
    exit;
}

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $email === '' || $password === '') {
        $error = 'Veuillez remplir tous les champs.';
    } elseif (strlen($password) < 8) {
        $error = 'Le mot de passe doit contenir au moins 8 caractères.';
    } else {
        try {
            $existing = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
            $existing->execute([$username, $email]);
            if ($existing->fetch()) {
                $error = 'Cet identifiant ou cet email existe déjà.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    "INSERT INTO users (username, email, password_hash, role, status) VALUES (?, ?, ?, 'admin', 'active')"
                );
                $stmt->execute([$username, $email, $hash]);
                $success = 'Compte administrateur créé avec succès. Vous pouvez maintenant vous connecter.';
            }
        } catch (Throwable $e) {
            $error = 'Erreur lors de la création du compte : ' . $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Installation - MEDIA YAB</title>
<style>
body{font:15px Arial,sans-serif;background:#f4f6fa;margin:0;color:#182230;display:flex;align-items:center;justify-content:center;min-height:100vh}
.setup-card{background:white;padding:32px;border-radius:12px;box-shadow:0 4px 12px rgba(0,0,0,0.1);width:100%;max-width:450px}
h1{font-size:20px;margin-bottom:20px;text-align:center}
label{display:block;margin:14px 0 6px;font-weight:bold}
input{padding:11px;width:100%;box-sizing:border-box}
button{background:#174ea6;color:white;border:0;border-radius:6px;padding:12px;width:100%;cursor:pointer;font-size:15px;margin-top:20px}
button:hover{background:#144390}
.error{background:#fdecec;padding:12px;margin:12px 0;border-radius:6px;color:#a00}
.success{background:#e9f7ef;padding:12px;margin:12px 0;border-radius:6px;color:#1a5e2a}
a{color:#174ea6;text-decoration:none}
a:hover{text-decoration:underline}
</style>
</head>
<body>
<div class="setup-card">
<h1>Premier administrateur</h1>

<?php if ($error): ?><div class="error"><?=htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?></div><?php endif; ?>
<?php if ($success): ?><div class="success"><?=htmlspecialchars($success, ENT_QUOTES, 'UTF-8')?></div><?php endif; ?>

<?php if (!$success): ?>
<form method="post">
<label>Identifiant (username)</label>
<input type="text" name="username" required>
<label>Email</label>
<input type="email" name="email" required>
<label>Mot de passe (min 8 caractères)</label>
<input type="password" name="password" required>
<button type="submit">Créer le compte administrateur</button>
</form>
<p style="margin-top:16px;text-align:center;color:#5c6675">
Déjà un compte ? <a href="login.php">Se connecter</a>
</p>
<?php else: ?>
<p style="text-align:center"><a href="login.php">Aller à la connexion</a></p>
<?php endif; ?>
</div>
</body>
</html>