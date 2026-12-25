<?php
declare(strict_types=1);
ini_set('display_errors', '0');
require_once __DIR__ . '/../includes/bootstrap.php';

function failCover(int $status): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Cover not found.';
    exit;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    failCover(400);
}

try {
    $statement = getDatabaseConnection()->prepare('SELECT cover_filename FROM educational_resources WHERE id = :id');
    $statement->execute(['id' => $id]);
    $name = $statement->fetchColumn();
} catch (Throwable $exception) {
    error_log('ElimuHub cover error: ' . $exception->getMessage());
    failCover(500);
}

$path = $name ? COVER_DIR . '/' . basename((string)$name) : '';
if ($path === '' || !is_file($path)) {
    failCover(404);
}

$mimeTypes = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
if (!isset($mimeTypes[$extension])) {
    failCover(404);
}

session_write_close();
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . $mimeTypes[$extension]);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
readfile($path);
exit;
