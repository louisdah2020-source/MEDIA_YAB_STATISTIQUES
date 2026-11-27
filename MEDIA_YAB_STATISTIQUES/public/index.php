<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';
startAppSession();

if (!empty($_SESSION['user_id'])) {
    header('Location: agent_dashboard.php');
    exit;
}

header('Location: login.php');
exit;