<?php
declare(strict_types=1);

$auth = require __DIR__ . '/auth.php';
$auth->requireAdmin();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/DeltaService.php';

$pdo = db();
$deltaService = new DeltaService($pdo);

$message = null;
$errors = [];

// Liste des imports validés pour sélection
$imports = $pdo->query(
    "SELECT i.id, c.code AS campaign_code, i.period_start, i.period_end, i.imported_at
     FROM imports i
     JOIN campaigns c ON i.campaign_id = c.id
     WHERE i.status = 'validated'
     ORDER BY i.imported_at DESC"
)->fetchAll();

// Traitement du calcul de deltas
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Jeton de sécurité invalide.');
    }

    $importId = (int)($_POST['import_id'] ?? 0);

    $importStmt = $pdo->prepare("SELECT * FROM imports WHERE id = ? AND status = 'validated'");
    $importStmt->execute([$importId]);
    $import = $importStmt->fetch();

    if (!$import) {
        $errors[] = 'Import invalide.';
    } else {
        try {
            $count = $deltaService->calculateDeltasForImport($importId);
            $message = "$count delta(s) calculé(s) et enregistré(s) pour l'import #$importId.";
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$_SESSION['csrf'] = bin2hex(random_bytes(32));
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Calcul des deltas - MEDIA YAB</title>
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
.notice{padding:12px;background:#e9f7ef;margin:12px 0}.error{background:#fdecec;padding:12px;margin:8px 0}
table{border-collapse:collapse;width:100%;margin-top:16px}
td,th{border:1px solid #ddd;padding:8px;text-align:left}
th{background:#f4f6fa;font-weight:bold}
.small{color:#5c6675;font-size:13px}
.empty{color:#5c6675;font-style:italic}
</style>
</head>
<body>
<nav>
  <div style="color:white;font-weight:bold">MEDIA YAB — Administration</div>
  <div>
    <a href="import.php" style="color:white;text-decoration:underline">Retour à l'import</a>
    <a href="logout.php" style="color:white;text-decoration:underline;background:rgba(255,255,255,0.15);padding:6px 12px;border-radius:4px">Déconnexion</a>
  </div>
</nav>
<main>
<h1>Calcul des deltas (différences entre snapshots)</h1>
<p class="small">Les deltas comparent deux snapshots successifs d'une même campagne pour un même agent. Ils permettent de voir l'évolution journalière des métriques.</p>

<?php if ($message): ?><div class="notice"><?=h($message)?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="error"><?=h($error)?></div><?php endforeach; ?>

<div class="card">
<h2 style="margin-top:0">Calculer les deltas d'un import</h2>
<p class="small">Sélectionnez un import validé. Le système recherchera automatiquement l'import précédent de la même campagne pour calculer les différences.</p>

<?php if ($imports): ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>">
<label>Import source (courant)</label>
<select name="import_id" required>
<option value="">Choisir un import</option>
<?php foreach ($imports as $imp): ?>
<option value="<?=$imp['id']?>">
  #<?=$imp['id']?> — <?=h($imp['campaign_code'])?> — <?=h($imp['period_start'])?> au <?=h($imp['period_end'])?> (importé le <?=h($imp['imported_at'])?>)
</option>
<?php endforeach; ?>
</select>
<button type="submit">Calculer les deltas</button>
</form>
<?php else: ?>
<p class="empty">Aucun import validé disponible. Importez d'abord des fichiers Excel.</p>
<?php endif; ?>
</div>

<div class="card">
<h2 style="margin-top:0">À propos des deltas</h2>
<ul class="small">
<li>Un delta est calculé entre deux <strong>snapshots compatibles</strong> : même campagne, même agent, périodes successives (sans chevauchement).</li>
<li>La valeur de chaque métrique est la différence entre l'import courant et l'import précédent (courant − précédent).</li>
<li>Le premier snapshot d'une série ne produit pas de delta (pas de précédent).</li>
<li>Les résultats sont stockés dans la table <code>reporting_deltas</code>.</li>
</ul>
</div>
</main>
</body>
</html>