<?php
declare(strict_types=1);

use App\Auth;

require_once __DIR__ . '/../config/session.php';
startAppSession();

require_once __DIR__ . '/../src/Auth.php';

$pdo = db();
$auth = new Auth($pdo);
$auth->logout();

header('Location: login.php');
exit;