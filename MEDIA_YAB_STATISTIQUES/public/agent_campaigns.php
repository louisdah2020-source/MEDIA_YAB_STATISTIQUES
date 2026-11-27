<?php
declare(strict_types=1);

$auth = require __DIR__ . '/auth.php';
$auth->requireAdmin();

require_once __DIR__ . '/../config/database.php';

$pdo = db();
$message = null;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Jeton de sécurité invalide.');
    }

    $action = $_POST['action'] ?? '';
    $agentId = (int)($_POST['agent_id'] ?? 0);
    $campaignId = (int)($_POST['campaign_id'] ?? 0);

    if ($action === 'assign') {
        if ($agentId <= 0 || $campaignId <= 0) {
            $errors[] = 'Agent et campagne requis.';
        } else {
            try {
                $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                $sql = $driver === 'pgsql'
                    ? "INSERT INTO agent_campaigns (agent_id, campaign_id) VALUES (?, ?) ON CONFLICT (agent_id, campaign_id) DO NOTHING"
                    : ($driver === 'mysql'
                        ? "INSERT IGNORE INTO agent_campaigns (agent_id, campaign_id) VALUES (?, ?)"
                        : "INSERT OR IGNORE INTO agent_campaigns (agent_id, campaign_id) VALUES (?, ?)");
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$agentId, $campaignId]);
                $message = 'Agent associé à la campagne.';
            } catch (Throwable $e) {
                $errors[] = 'Erreur : ' . $e->getMessage();
            }
        }
    } elseif ($action === 'unassign') {
        if ($agentId <= 0 || $campaignId <= 0) {
            $errors[] = 'Données invalides.';
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM agent_campaigns WHERE agent_id = ? AND campaign_id = ?");
                $stmt->execute([$agentId, $campaignId]);
                $message = 'Association supprimée.';
            } catch (Throwable $e) {
                $errors[] = 'Erreur : ' . $e->getMessage();
            }
        }
    }
}

$agents = $pdo->query("SELECT id, matricule, full_name FROM agents WHERE status='active' ORDER BY full_name")->fetchAll();
$campaigns = $pdo->query("SELECT id, code, name FROM campaigns WHERE status='active' ORDER BY code")->fetchAll();
$assignments = $pdo->query(
    "SELECT ac.id, a.id AS agent_id, c.id AS campaign_id, a.matricule, a.full_name, c.code AS campaign_code
     FROM agent_campaigns ac
     JOIN agents a ON ac.agent_id = a.id
     JOIN campaigns c ON ac.campaign_id = c.id
     ORDER BY a.full_name, c.code"
)->fetchAll();

$_SESSION['csrf'] = bin2hex(random_bytes(32));
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Associations agents - campagnes - MEDIA YAB</title>
<style>
body{font:15px Arial,sans-serif;background:#f4f6fa;margin:0;color:#182230}
nav{background:#174ea6;padding:12px 24px;display:flex;justify-content:space-between;align-items:center}
nav a{color:white;text-decoration:none;margin-left:16px}
nav a:hover{text-decoration:underline}
main{max-width:900px;margin:35px auto;padding:24px;background:white;border-radius:12px}
h1{font-size:20px;margin-bottom:16px}
.card{background:#fff;border:1px solid #e1e4e8;border-radius:8px;padding:16px;margin-bottom:20px}
label{display:block;margin:14px 0 6px;font-weight:bold}
select,button{padding:11px;width:100%;box-sizing:border-box}
button{background:#174ea6;color:white;border:0;border-radius:6px;margin-top:16px;cursor:pointer}
button.secondary{background:#6c757d;margin-top:8px}
.notice{padding:12px;background:#e9f7ef;margin:12px 0}.error{background:#fdecec;padding:12px;margin:8px 0}
table{border-collapse:collapse;width:100%;margin-top:16px}
td,th{border:1px solid #ddd;padding:8px;text-align:left}
th{background:#f4f6fa;font-weight:bold}
.small{color:#5c6675;font-size:13px}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
@media(max-width:600px){.form-row{grid-template-columns:1fr}}
</style>
</head>
<body>
<nav>
  <div style="color:white;font-weight:bold">MEDIA YAB — Administration</div>
  <div>
    <a href="agents.php" style="color:white;text-decoration:underline">Gérer les agents</a>
    <a href="import.php" style="color:white;text-decoration:underline">Retour à l'import</a>
    <a href="deltas.php" style="color:white;text-decoration:underline">Deltas</a>
    <a href="logout.php" style="color:white;text-decoration:underline;background:rgba(255,255,255,0.15);padding:6px 12px;border-radius:4px">Déconnexion</a>
  </div>
</nav>
<main>
<h1>Associer agents et campagnes</h1>

<?php if ($message): ?><div class="notice"><?=h($message)?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="error"><?=h($error)?></div><?php endforeach; ?>

<div class="card">
<h2 style="margin-top:0">Nouvelle association</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>">
<input type="hidden" name="action" value="assign">
<div class="form-row">
<div>
<label>Agent</label>
<select name="agent_id" required>
<option value="">Choisir un agent</option>
<?php foreach ($agents as $a): ?>
<option value="<?=$a['id']?>"><?=h($a['matricule'] . ' — ' . $a['full_name'])?></option>
<?php endforeach; ?>
</select>
</div>
<div>
<label>Campagne</label>
<select name="campaign_id" required>
<option value="">Choisir une campagne</option>
<?php foreach ($campaigns as $c): ?>
<option value="<?=$c['id']?>"><?=h($c['code'] . ' — ' . $c['name'])?></option>
<?php endforeach; ?>
</select>
</div>
</div>
<button type="submit">Associer</button>
</form>
</div>

<div class="card">
<h2 style="margin-top:0">Associations existantes</h2>
<?php if ($assignments): ?>
<table>
<thead>
<tr><th>Agent</th><th>Matricule</th><th>Campagne</th><th>Action</th></tr>
</thead>
<tbody>
<?php foreach ($assignments as $ass): ?>
<tr>
<td><?=h($ass['full_name'])?></td>
<td><?=h($ass['matricule'])?></td>
<td><?=h($ass['campaign_code'])?></td>
<td>
<form method="post" style="display:inline" onsubmit="return confirm('Dissocier cet agent de cette campagne ?')">
<input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>">
<input type="hidden" name="action" value="unassign">
<input type="hidden" name="agent_id" value="<?=$ass['agent_id']?>">
<input type="hidden" name="campaign_id" value="<?=$ass['campaign_id']?>">
<button type="submit" style="background:#a00;padding:4px 8px;font-size:12px">Dissocier</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php else: ?>
<p class="empty">Aucune association enregistrée.</p>
<?php endif; ?>
</div>
</main>
</body>
</html>