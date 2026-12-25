<?php
declare(strict_types=1);

// Bootstrap for JSON endpoints: never print PHP errors into the response body.
ini_set('display_errors', '0');

require_once __DIR__ . '/bootstrap.php';

set_exception_handler(function (Throwable $exception): void {
    error_log('ElimuHub API error: ' . $exception->getMessage());
    $message = 'An unexpected server error occurred. Please try again.';
    if ($exception instanceof PDOException) {
        if ((int)($exception->errorInfo[1] ?? 0) === 1146) {
            $message = 'The database tables are missing. Import database/elimuhub_db.sql in phpMyAdmin.';
        }
    } elseif ($exception instanceof RuntimeException) {
        $message = $exception->getMessage();
    }
    jsonResponse(['success' => false, 'message' => $message], 500);
});
