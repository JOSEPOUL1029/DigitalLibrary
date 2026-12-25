<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$target = ($_GET['from'] ?? '') === 'student' ? 'index.php' : 'admin/login/';
$_SESSION = [];
session_destroy();
header('Location: ' . $target);
exit;
