<?php
declare(strict_types=1);

$auth = require __DIR__ . '/auth.php';
$auth->requireAdminOrSupervisor();

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/ExcelImportService.php';
require_once __DIR__ . '/../src/TempImportStorage.php';

$pdo = db();
$campaigns = $pdo->query("SELECT id, code, name, expected_filter FROM campaigns WHERE status='active' ORDER BY code")->fetchAll();
$message = null;
$errors = [];
$preview = null;
$confirmToken = null;

$tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'media-yab-imports';
$secret = getenv('APP_SECRET') ?: '';
$storage = new TempImportStorage($pdo, $tempDir, $secret);
$storage->cleanup();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Jeton de sécurité invalide.');
    }

    // Étape de confirmation : on récupère l'aperçu stocké temporairement
    if (isset($_POST['confirm']) && $_POST['confirm'] === 'yes') {
        $token = $_POST['token'] ?? '';
        $stored = $storage->retrieve($token);
        if (!$stored) {
            $errors[] = 'L\'aperçu a expiré ou est invalide. Veuillez relancer l\'analyse du fichier.';
        } else {
            $preview = $stored['preview'];
            $campaignId = (int)($preview['campaign_id'] ?? 0);
            $campaignStmt = $pdo->prepare("SELECT * FROM campaigns WHERE id=? AND status='active'");
            $campaignStmt->execute([$campaignId]);
            $campaign = $campaignStmt->fetch();

            if (!$campaign) {
                $errors[] = 'Campagne invalide.';
            } else {
                try {
                    $service = new ExcelImportService($pdo);
                    $service->save($preview, $campaign, (int)$_SESSION['user_id']);
                    $storage->delete($token);
                    $message = 'Importation enregistrée. Les résultats sont stockés comme snapshot cumulatif.';
                } catch (Throwable $e) {
                    $errors[] = $e->getMessage();
                }
            }
        }
    } else {
        // Étape d'analyse : on analyse le fichier et on stocke l'aperçu temporairement
        $campaignId = (int)($_POST['campaign_id'] ?? 0);
        $campaignStmt = $pdo->prepare("SELECT * FROM campaigns WHERE id=? AND status='active'");
        $campaignStmt->execute([$campaignId]);
        $campaign = $campaignStmt->fetch();

        if (!$campaign) {
            $errors[] = 'Campagne invalide.';
        } elseif (!isset($_FILES['excel']) || $_FILES['excel']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Fichier non reçu correctement.';
        } else {
            $file = $_FILES['excel'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['xlsx','xls'], true) || $file['size'] > 10 * 1024 * 1024) {
                $errors[] = 'Format refusé. Utilisez un fichier XLSX/XLS de 10 Mo maximum.';
            } else {
                try {
                    $service = new ExcelImportService($pdo);
                    $preview = $service->preview($file['tmp_name'], $file['name'], $campaign);
                    $confirmToken = $storage->store($file['tmp_name'], $preview);
                } catch (Throwable $e) {
                    $errors[] = $e->getMessage();
                }
            }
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
<title>Import reporting - MEDIA YAB</title>
<style>
body{font:15px Arial,sans-serif;background:#f4f6fa;margin:0;color:#182230}
main{max-width:900px;margin:35px auto;padding:24px;background:white;border-radius:12px}
label{display:block;margin:14px 0 6px;font-weight:bold}
input,select,button{padding:11px;width:100%;box-sizing:border-box}
button{background:#174ea6;color:white;border:0;border-radius:6px;margin-top:16px;cursor:pointer}
.notice{padding:12px;background:#e9f7ef;margin:12px 0}.error{background:#fdecec;padding:12px;margin:8px 0}
table{border-collapse:collapse;width:100%;margin-top:16px}td,th{border:1px solid #ddd;padding:8px;text-align:left}
small{color:#5c6675}
</style>
</head>
<body>
<nav style="background:#174ea6;padding:12px 24px;display:flex;justify-content:space-between;align-items:center">
  <div style="color:white;font-weight:bold">MEDIA YAB — Import reporting</div>
  <div style="color:#cfe3ff">Connecté en tant que <strong><?=htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8')?></strong> (<em><?=htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES, 'UTF-8')?></em>)</div>
  <a href="logout.php" style="color:white;text-decoration:underline;background:rgba(255,255,255,0.15);padding:6px 12px;border-radius:4px">Déconnexion</a>
</nav>
<main>
<h1>Importer un reporting Excel</h1>
<p><small>Les imports sont enregistrés comme snapshots cumulatifs. La feuille utilisée est « Recap Mois ».</small></p>
<?php if ($message): ?><div class="notice"><?=h($message)?></div><?php endif; ?>
<?php foreach ($errors as $error): ?><div class="error"><?=h($error)?></div><?php endforeach; ?>

<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>">
<label>Campagne concernée</label>
<select name="campaign_id" required>
<option value="">Choisir une campagne</option>
<?php foreach ($campaigns as $c): ?>
<option value="<?=$c['id']?>"><?=h($c['code'].' — '.$c['name'])?></option>
<?php endforeach; ?>
</select>
<label>Fichier Excel</label>
<input type="file" name="excel" accept=".xlsx,.xls" required>
<button type="submit">Analyser le fichier</button>
</form>

<?php if ($preview): ?>
<h2>Prévisualisation</h2>
<p>Période : <strong><?=h($preview['period_start'])?></strong> au <strong><?=h($preview['period_end'])?></strong></p>
<p>Filtre détecté : <strong><?=h($preview['source_filter'] ?: 'Non détecté')?></strong></p>
<p>Agents détectés : <strong><?=count($preview['rows'])?></strong></p>
<?php if ($preview['filter_warning']): ?>
<div class="error">Attention : le filtre du fichier ne correspond pas au filtre attendu de la campagne. Vérifiez impérativement la campagne avant confirmation.</div>
<?php endif; ?>
<?php if ($preview['unmatched']): ?>
<div class="error">Agents non reconnus : <?=h(implode(', ', $preview['unmatched']))?>. Créez ou corrigez leur matricule/nom avant de recommencer l'import.</div>
<?php endif; ?>
<table><thead><tr><th>Agent</th><th>Heures prod</th><th>CU</th><th>MT DON</th></tr></thead><tbody>
<?php foreach (array_slice($preview['rows'],0,15) as $r): ?>
<tr><td><?=h($r['agent_name'])?></td><td><?=h((string)$r['heures_prod'])?></td><td><?=h((string)$r['cu'])?></td><td><?=h((string)$r['mt_don'])?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php if (!$preview['unmatched'] && !$preview['filter_warning']): ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>">
<input type="hidden" name="confirm" value="yes">
<input type="hidden" name="token" value="<?=h($confirmToken ?? '')?>">
<button type="submit">Confirmer l'importation</button>
</form>
<p class="error">L'aperçu est conservé temporairement pendant 1 heure maximum. Passé ce délai, vous devrez relancer l'analyse.</p>
<?php endif; ?>
<?php endif; ?>
</main></body></html>
