<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/api.php';

requireMethod('GET');

$q = cleanLine($_GET['q'] ?? '');
$level = (string)($_GET['level'] ?? '');
$subject = cleanLine($_GET['subject'] ?? '');
$type = (string)($_GET['type'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = RESOURCES_PER_PAGE;

$where = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '\\%_') . '%';
    $where[] = '(title LIKE :q1 OR author LIKE :q2 OR subject LIKE :q3)';
    $params['q1'] = $params['q2'] = $params['q3'] = $like;
}
if (isset(EDUCATION_LEVELS[$level])) {
    $where[] = 'educational_level = :level';
    $params['level'] = $level;
}
if ($subject !== '') {
    $where[] = 'subject = :subject';
    $params['subject'] = $subject;
}
if (in_array($type, RESOURCE_TYPES, true)) {
    $where[] = 'resource_type = :type';
    $params['type'] = $type;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$pdo = getDatabaseConnection();
ensureSchema($pdo);

$count = $pdo->prepare("SELECT COUNT(*) FROM educational_resources $whereSql");
$count->execute($params);
$total = (int)$count->fetchColumn();

$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$list = $pdo->prepare(
    "SELECT * FROM educational_resources $whereSql
     ORDER BY created_at DESC, id DESC
     LIMIT " . (int)$perPage . ' OFFSET ' . (int)$offset
);
$list->execute($params);
$items = array_map('presentResource', $list->fetchAll());

$stats = $pdo->query(
    'SELECT COUNT(*) AS total, COALESCE(SUM(file_size), 0) AS bytes, COUNT(DISTINCT subject) AS subjects
     FROM educational_resources'
)->fetch();
$subjects = $pdo->query('SELECT DISTINCT subject FROM educational_resources ORDER BY subject')->fetchAll(PDO::FETCH_COLUMN);

jsonResponse([
    'success' => true,
    'items' => $items,
    'total' => $total,
    'page' => $page,
    'pages' => $pages,
    'per_page' => $perPage,
    'subjects' => $subjects,
    'stats' => [
        'total' => (int)$stats['total'],
        'storage_label' => formatBytes((int)$stats['bytes']),
        'subjects' => (int)$stats['subjects'],
    ],
]);
