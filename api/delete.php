<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/api.php';

requireMethod('POST');
requireCsrf();
if (!isAdmin()) {
    jsonResponse(['success' => false, 'message' => 'Please log in as admin.'], 401);
}

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    jsonResponse(['success' => false, 'message' => 'Invalid resource.'], 422);
}

$pdo = getDatabaseConnection();
ensureSchema($pdo);
$find = $pdo->prepare('SELECT stored_filename, cover_filename FROM educational_resources WHERE id = :id');
$find->execute(['id' => $id]);
$row = $find->fetch();

if (!$row) {
    jsonResponse(['success' => false, 'message' => 'This resource no longer exists.'], 404);
}

$pdo->prepare('DELETE FROM educational_resources WHERE id = :id')->execute(['id' => $id]);

$storedName = $row['stored_filename'];
$path = UPLOAD_DIR . '/' . basename((string)$storedName);
if (is_file($path) && !@unlink($path)) {
    error_log('ElimuHub: could not delete file ' . $path);
}

if (!empty($row['cover_filename'])) {
    @unlink(COVER_DIR . '/' . basename((string)$row['cover_filename']));
}

jsonResponse(['success' => true, 'message' => 'Resource deleted.']);
