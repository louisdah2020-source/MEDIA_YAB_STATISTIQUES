<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Auth.php';

$pdo = db();
$auth = new Auth($pdo);
$auth->logout();

header('Location: login.php');
exit;