<?php
declare(strict_types=1);

$auth = require __DIR__ . '/auth.php';
$auth->requireAdmin();

require_once __DIR__ . '/../config/database.php';

$pdo = db();
$message = null;
$errors = [];

// Création ou édition d'un agent
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Jeton de sécurité invalide.');
    }

    $action = $_POST['action'] ?? '';
    $matricule = trim($_POST['matricule'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');
    $normalizedName = trim($_POST['normalized_name'] ?? '');
    $status = $_POST['status'] ?? 'active';
    $agentId = (int)($_POST['agent_id'] ?? 0);

    if ($action === 'create') {
        if ($matricule === '' || $fullName === '' || $normalizedName === '') {
            $errors[] = 'Veuillez remplir tous les champs obligatoires.';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO agents (matricule, full_name, normalized_name, status) VALUES (?, ?, ?, ?)");
                $stmt->execute([$matricule, $fullName, $normalizedName, $status]);
                $message = 'Agent créé avec succès.';
            } catch (Throwable $e) {
                $errors[] = 'Erreur : ' . $e->getMessage();
            }
        }
    } elseif ($action === 'update') {
        if ($agentId <= 0 || $matricule === '' || $fullName === '' || $normalizedName === '') {
            $errors[] = 'Données invalides.';
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE agents SET matricule = ?, full_name = ?, normalized_name = ?, status = ? WHERE id = ?");
                $stmt->execute([$matricule, $fullName, $normalizedName, $status, $agentId]);
                $message = 'Agent mis à jour.';
            } catch (Throwable $e) {
                $errors[] = 'Erreur : ' . $e->getMessage();
            }
        }
    } elseif ($action === 'delete') {
        if ($agentId <= 0) {
            $errors[] = 'Agent invalide.';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM agents WHERE id = ?");
                $stmt->execute([$agentId]);
                $message = 'Agent supprimé.';
            } catch (Throwable $e) {
                $errors[] = 'Erreur : ' . $e->getMessage();
            }
        }
    }
}

// Récupérer la liste des agents
$agents = $pdo->query("SELECT * FROM agents ORDER BY full_name")->fetchAll();

// Récupérer un agent pour édition (si ID passé en GET)
$editAgent = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM agents WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $editAgent = $stmt->fetch();
}

$_SESSION['csrf'] = bin2hex(random_bytes(32));
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Gestion des agents - MEDIA YAB</title>
<style>
body{font:15px Arial,sans-serif;background:#f4f6fa;margin:0;color:#182230}
nav{background:#174ea6;padding:12px 24px;display:flex;justify-content:space-between;align-items:center}
nav a{color:white;text-decoration:none;margin-left:16px}
nav a:hover{text-decoration:underline}
main{max-width:900px;margin:35px auto;padding:24px;background:white;border-radius:12px}
h1{font-size:20px;margin-bottom:16px}
.card{background:#fff;border:1px solid #e1e4e8;border-radius:8px;padding:16px;margin-bottom:20px}
label{display:block;margin:14px 0 6px;font-weight:bold}
input,select,button{padding:11px;width:100%;box-sizing:border-box}
button{background:#174ea6;color:white;border:0;border-radius:6px;margin-top:16px;cursor:pointer}
button.secondary{background:#6c757d;margin-top:8px}
.notice{padding:12px;background:#e9f7ef;margin:12px 0}.error{background:#fdecec;padding:12px;margin:8px 0}
table{border-collapse:collapse;width:100%;margin-top:16px}
td,th{border:1px solid #ddd;padding:8px;text-align:left}
th{background:#f4f6fa;font-weight:bold}
.small{color:#5c6675;font-size:13px}
.badge{display:inline-block;padding:2px 8px;border-radius:4px;font-size:12px;font-weight:bold}
.badge-active{background:#e9f7ef;color:#1a5e2a}
.badge-inactive{background:#fdecec;color:#a00}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
@media(max-width:600px){.form-row{grid-template-columns:1fr}}
</style>
</head>
<body>
<nav>
  <div style="color:white;font-weight:bold">MEDIA YAB — Administration</div>
  <div>
    <a href="import.php" style="color:white;text-decoration:underline">Retour à l'import</a>
    <a href="deltas.php" style="color:white;text-decoration:underline">Deltas</a>
    <a href="logout.php" style="color:white;text-decoration:underline;background:rgba(255,255,255,0.15);padding:6px 12px;border-radius:4px">Déconnexion</a>
  </div>
</nav>
<main>
<h1>Gestion des agents</h1>

<?php if ($message): ?><div class="notice"><?=h($message)?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="error"><?=h($error)?></div><?php endforeach; ?>

<div class="card">
<h2 style="margin-top:0"><?= $editAgent ? 'Modifier l\'agent' : 'Créer un agent' ?></h2>
<form method="post">
<input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>">
<?php if ($editAgent): ?><input type="hidden" name="agent_id" value="<?=$editAgent['id']?>"><?php endif; ?>
<input type="hidden" name="action" value="<?= $editAgent ? 'update' : 'create' ?>">

<div class="form-row">
<div>
<label>Matricule</label>
<input type="text" name="matricule" required value="<?=h($editAgent['matricule'] ?? '')?>" placeholder="Ex: 12345">
</div>
<div>
<label>Nom complet</label>
<input type="text" name="full_name" required value="<?=h($editAgent['full_name'] ?? '')?>" placeholder="Ex: Jean Dupont">
</div>
</div>

<div>
<label>Nom normalisé (pour le matching Excel)</label>
<input type="text" name="normalized_name" required value="<?=h($editAgent['normalized_name'] ?? '')?>" placeholder="Ex: jean dupont">
<p class="small">Doit correspondre au nom affiché dans la colonne TA du fichier Excel (sans accents, minuscules).</p>
</div>

<div>
<label>Statut</label>
<select name="status">
<option value="active" <?= ($editAgent['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Actif</option>
<option value="inactive" <?= ($editAgent['status'] ?? 'active') === 'inactive' ? 'selected' : '' ?>>Inactif</option>
</select>
</div>

<button type="submit"><?= $editAgent ? 'Enregistrer les modifications' : 'Créer l\'agent' ?></button>
<?php if ($editAgent): ?>
<a href="agents.php" class="button secondary" style="text-decoration:none;display:inline-block;text-align:center">Annuler</a>
<?php endif; ?>
</form>
</div>

<div class="card">
<h2 style="margin-top:0">Liste des agents</h2>
<?php if ($agents): ?>
<table>
<thead>
<tr><th>Matricule</th><th>Nom</th><th>Nom normalisé</th><th>Statut</th><th>Actions</th></tr>
</thead>
<tbody>
<?php foreach ($agents as $a): ?>
<tr>
<td><?=h($a['matricule'])?></td>
<td><?=h($a['full_name'])?></td>
<td><?=h($a['normalized_name'])?></td>
<td><span class="badge <?= $a['status'] === 'active' ? 'badge-active' : 'badge-inactive' ?>"><?=h($a['status'])?></span></td>
<td>
<a href="agents.php?edit=<?=$a['id']?>" style="text-decoration:underline;color:#174ea6">Modifier</a>
<?php if (!$editAgent || $editAgent['id'] !== $a['id']): ?>
<form method="post" style="display:inline" onsubmit="return confirm('Supprimer cet agent ?')">
<input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>">
<input type="hidden" name="action" value="delete">
<input type="hidden" name="agent_id" value="<?=$a['id']?>">
<button type="submit" style="background:#a00;padding:4px 8px;font-size:12px">Supprimer</button>
</form>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php else: ?>
<p class="empty">Aucun agent enregistré.</p>
<?php endif; ?>
</div>
</main>
</body>
</html>