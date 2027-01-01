<?php
declare(strict_types=1);
// Inatoa PDF kwa msomaji tu (POST + token); haifunguki kwa kuandika URL.
require_once __DIR__ . '/../includes/api.php';

requireMethod('POST');
requireCsrf();
if (!isStudent()) {
    jsonResponse(['success' => false, 'message' => 'Please log in.'], 401);
}

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
require_once __DIR__ . '/../includes/access.php';
if (secondsLeft(adminDb(), (int)$_SESSION['user_id']) <= 0) {
    jsonResponse(['success' => false, 'message' => 'Payment required.'], 402);
}
$st = getDatabaseConnection()->prepare("SELECT stored_filename FROM educational_resources WHERE id = :id AND file_extension = 'pdf'");
$st->execute(['id' => $id ?: 0]);
$name = $st->fetchColumn();
$path = $name ? UPLOAD_DIR . '/' . basename((string)$name) : '';
if ($path === '' || !is_file($path)) {
    jsonResponse(['success' => false, 'message' => 'Kitabu hakipatikani.'], 404);
}
session_write_close();
header('Content-Type: application/octet-stream');
header('Content-Length: ' . filesize($path));
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
readfile($path);
