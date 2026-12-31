<?php
declare(strict_types=1);
// Inahifadhi ukurasa na muda wa kusoma wa mwanafunzi.
require_once __DIR__ . '/../includes/api.php';
require_once __DIR__ . '/../includes/admin.php';

requireMethod('POST');
requireCsrf();
if (!isStudent()) jsonResponse(['success' => false], 401);

$id = (int)($_POST['id'] ?? 0);
$page = max(1, (int)($_POST['page'] ?? 1));
$pages = max($page, (int)($_POST['pages'] ?? 1));
$seconds = min(60, max(0, (int)($_POST['seconds'] ?? 0)));
adminDb()->prepare('INSERT INTO reading_history (user_id, resource_id, last_page, max_page, total_pages, seconds) VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE last_page = VALUES(last_page), max_page = GREATEST(max_page, VALUES(max_page)),
    total_pages = VALUES(total_pages), seconds = seconds + VALUES(seconds), updated_at = CURRENT_TIMESTAMP')
    ->execute([$_SESSION['user_id'], $id, $page, $page, $pages, $seconds]);
if (!empty($_POST['finished']) && $page >= $pages) {
    adminDb()->prepare('UPDATE reading_history SET finished_at = ? WHERE user_id = ? AND resource_id = ?')->execute([time(), $_SESSION['user_id'], $id]);
}
jsonResponse(['success' => true]);
