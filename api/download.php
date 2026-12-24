<?php
declare(strict_types=1);
ini_set('display_errors', '0');
require_once __DIR__ . '/../includes/bootstrap.php';
if (!isAdmin()) {
    http_response_code(403);
    exit('Forbidden');
}

function failPlain(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$inlineRequested = ($_GET['mode'] ?? 'download') === 'view';
if (!$id || $id < 1) {
    failPlain(400, 'Invalid resource.');
}

try {
    $statement = getDatabaseConnection()->prepare(
        'SELECT original_filename, stored_filename, file_extension, mime_type FROM educational_resources WHERE id = :id'
    );
    $statement->execute(['id' => $id]);
    $row = $statement->fetch();
} catch (Throwable $exception) {
    error_log('ElimuHub download error: ' . $exception->getMessage());
    failPlain(500, 'The library is temporarily unavailable.');
}

if (!$row) {
    failPlain(404, 'Resource not found.');
}

$path = UPLOAD_DIR . '/' . basename((string)$row['stored_filename']);
if (!is_file($path)) {
    failPlain(404, 'The file is missing from the server.');
}

session_write_close(); // do not lock the session while streaming a large file
while (ob_get_level() > 0) {
    ob_end_clean();
}

$inline = $inlineRequested && $row['file_extension'] === 'pdf'; // only PDFs open in the browser
$asciiName = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string)$row['original_filename']) ?: 'resource.' . $row['file_extension'];

header('Content-Type: ' . $row['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
    . '; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode((string)$row['original_filename']));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($path);
exit;
