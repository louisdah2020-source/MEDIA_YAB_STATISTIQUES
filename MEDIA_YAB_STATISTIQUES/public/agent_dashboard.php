<?php
declare(strict_types=1);

$auth = require __DIR__ . '/auth.php';
$auth->requireLogin();

require_once __DIR__ . '/../config/database.php';

$pdo = db();

// Récupérer l'agent lié à l'utilisateur connecté
$agentStmt = $pdo->prepare(
    "SELECT a.id, a.matricule, a.full_name, a.normalized_name, a.status
     FROM agents a
     WHERE a.user_id = ?
     LIMIT 1"
);
$agentStmt->execute([$_SESSION['user_id']]);
$agent = $agentStmt->fetch();

if (!$agent) {
    http_response_code(403);
    exit('Aucun agent n\'est lié à votre compte. Contactez un administrateur.');
}

// Récupérer les dernières imports pour cet agent
$importsStmt = $pdo->prepare(
    "SELECT i.id, c.code AS campaign_code, i.period_start, i.period_end, i.imported_at, i.status
     FROM reporting_rows r
     JOIN imports i ON r.import_id = i.id
     JOIN campaigns c ON i.campaign_id = c.id
     WHERE r.agent_id = ?
     GROUP BY i.id, c.code, i.period_start, i.period_end, i.imported_at, i.status
     ORDER BY i.imported_at DESC
     LIMIT 10"
);
$importsStmt->execute([$agent['id']]);
$imports = $importsStmt->fetchAll();

// Récupérer les totaux globaux de l'agent (dernier import)
$totalsStmt = $pdo->prepare(
    "SELECT r.*, c.code AS campaign_code, i.period_start, i.period_end
     FROM reporting_rows r
     JOIN imports i ON r.import_id = i.id
     JOIN campaigns c ON i.campaign_id = c.id
     WHERE r.agent_id = ?
     ORDER BY i.imported_at DESC
     LIMIT 1"
);
$totalsStmt->execute([$agent['id']]);
$latest = $totalsStmt->fetch();
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Tableau de bord agent - MEDIA YAB</title>
<style>
body{font:15px Arial,sans-serif;background:#f4f6fa;margin:0;color:#182230}
nav{background:#174ea6;padding:12px 24px;display:flex;justify-content:space-between;align-items:center}
nav a{color:white;text-decoration:none;margin-left:16px}
nav a:hover{text-decoration:underline}
main{max-width:900px;margin:35px auto;padding:24px;background:white;border-radius:12px}
h1{font-size:20px;margin-bottom:16px}
.card{background:#fff;border:1px solid #e1e4e8;border-radius:8px;padding:16px;margin-bottom:20px}
table{border-collapse:collapse;width:100%;margin-top:16px}
td,th{border:1px solid #ddd;padding:8px;text-align:left}
th{background:#f4f6fa;font-weight:bold}
.badge{display:inline-block;padding:2px 8px;border-radius:4px;font-size:12px;font-weight:bold}
.badge-active{background:#e9f7ef;color:#1a5e2a}
.badge-inactive{background:#fdecec;color:#a00}
.empty{color:#5c6675;font-style:italic}
.small{color:#5c6675;font-size:13px}
</style>
</head>
<body>
<nav>
  <div style="color:white;font-weight:bold">MEDIA YAB — Mon tableau de bord</div>
  <div>
    <a href="logout.php" style="color:white;text-decoration:underline;background:rgba(255,255,255,0.15);padding:6px 12px;border-radius:4px">Déconnexion</a>
  </div>
</nav>
<main>
<h1>Mes statistiques</h1>
<p class="small">Bienvenue, <strong><?=htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8')?></strong> (<?=htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8')?>).</p>

<div class="card">
<h2 style="margin-top:0">Profil agent</h2>
<p><strong>Matricule :</strong> <?=htmlspecialchars($agent['matricule'], ENT_QUOTES, 'UTF-8')?></p>
<p><strong>Nom :</strong> <?=htmlspecialchars($agent['full_name'], ENT_QUOTES, 'UTF-8')?></p>
<p><strong>Statut :</strong> <span class="badge <?= $agent['status'] === 'active' ? 'badge-active' : 'badge-inactive' ?>"><?=htmlspecialchars($agent['status'], ENT_QUOTES, 'UTF-8')?></span>
</div>

<?php if ($latest): ?>
<div class="card">
<h2 style="margin-top:0">Dernier import disponible</h2>
<p><strong>Campagne :</strong> <?=htmlspecialchars($latest['campaign_code'], ENT_QUOTES, 'UTF-8')?></p>
<p><strong>Période :</strong> <?=htmlspecialchars($latest['period_start'], ENT_QUOTES, 'UTF-8')?> au <?=htmlspecialchars($latest['period_end'], ENT_QUOTES, 'UTF-8')?></p>
<table>
<thead>
<tr><th>Métrique</th><th>Valeur</th></tr>
</thead>
<tbody>
<tr><td>Heures prod</td><td><?=number_format((float)$latest['heures_prod'], 3)?></td></tr>
<tr><td>Heures panne</td><td><?=number_format((float)$latest['panne'], 3)?></td></tr>
<tr><td>Heures briefs</td><td><?=number_format((float)$latest['heures_briefs'], 3)?></td></tr>
<tr><td>CU</td><td><?=number_format((float)$latest['cu'], 3)?></td></tr>
<tr><td>CU+</td><td><?=number_format((float)$latest['cu_plus'], 3)?></td></tr>
<tr><td>DP</td><td><?=number_format((float)$latest['dp'], 3)?></td></tr>
<tr><td>PA</td><td><?=number_format((float)$latest['pa'], 3)?></td></tr>
<tr><td>Dons en ligne</td><td><?=number_format((float)$latest['don_en_ligne'], 3)?></td></tr>
<tr><td>PA en ligne</td><td><?=number_format((float)$latest['pa_en_ligne'], 3)?></td></tr>
<tr><td>Refus</td><td><?=number_format((float)$latest['refus'], 3)?></td></tr>
<tr><td>RAC</td><td><?=number_format((float)$latest['rac'], 3)?></td></tr>
<tr><td>MT DON</td><td><?=number_format((float)$latest['mt_don'], 3)?></td></tr>
<tr><td>MT PA</td><td><?=number_format((float)$latest['mt_pa'], 3)?></td></tr>
</tbody>
</table>
</div>
<?php else: ?>
<p class="empty">Aucune donnée d'import disponible pour le moment.</p>
<?php endif; ?>

<div class="card">
<h2 style="margin-top:0">Historique des imports</h2>
<?php if ($imports): ?>
<table>
<thead>
<tr><th>Campagne</th><th>Période</th><th>Statut</th><th>Date d'import</th></tr>
</thead>
<tbody>
<?php foreach ($imports as $imp): ?>
<tr>
<td><?=htmlspecialchars($imp['campaign_code'], ENT_QUOTES, 'UTF-8')?></td>
<td><?=htmlspecialchars($imp['period_start'], ENT_QUOTES, 'UTF-8')?> au <?=htmlspecialchars($imp['period_end'], ENT_QUOTES, 'UTF-8')?></td>
<td><span class="badge <?= $imp['status'] === 'validated' ? 'badge-active' : 'badge-inactive' ?>"><?=htmlspecialchars($imp['status'], ENT_QUOTES, 'UTF-8')?></span></td>
<td><?=htmlspecialchars($imp['imported_at'], ENT_QUOTES, 'UTF-8')?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php else: ?>
<p class="empty">Aucun import enregistré.</p>
<?php endif; ?>
</div>
</main>
</body>
</html>