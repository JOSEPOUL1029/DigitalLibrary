<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/lang.php';

if (!function_exists('createCsrfToken') || !function_exists('presentResource')) {
    http_response_code(500);
    exit('ElimuHub setup error: includes/functions.php is outdated or incomplete. Delete the old elimuhub folder in htdocs and copy the full folder from the new zip.');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function isAdmin(): bool
{
    return !empty($_SESSION['is_admin']);
}

function isStudent(): bool
{
    if (empty($_SESSION['user_id'])) {
        return false;
    }
    try {
        $st = getDatabaseConnection()->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([$_SESSION['user_id']]);
        $row = $st->fetch();
        return $row && ($row['is_active'] ?? 1);
    } catch (Throwable $e) {
        return true;
    }
}
