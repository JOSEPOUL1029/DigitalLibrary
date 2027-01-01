<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
if (!isStudent()) {
    $_SESSION['after_login'] = 'reader.php?id=' . (int)($_GET['id'] ?? 0);
    header('Location: login.php');
    exit;
}

$st = getDatabaseConnection()->prepare("SELECT title FROM educational_resources WHERE id = :id AND file_extension = 'pdf'");
$id = (int)filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$st->execute(['id' => $id]);
$title = $st->fetchColumn();
if ($title === false) {
    header('Location: index.php?view=library');
    exit;
}
require_once __DIR__ . '/includes/access.php';
$left = secondsLeft(adminDb(), (int)$_SESSION['user_id']);
if ($left <= 0) {
    header('Location: pay.php?id=' . $id);
    exit;
}
$last = adminDb()->prepare('SELECT IF(last_page >= total_pages, 1, last_page) FROM reading_history WHERE user_id = ? AND resource_id = ?');
$last->execute([$_SESSION['user_id'], $id]);
$startPage = (int)($last->fetchColumn() ?: 1);
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="<?= LANG ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= escapeHtml((string)$title) ?> | ElimuHub</title>
<link href="assets/css/reader.css" rel="stylesheet">
</head>
<body data-page="<?= t('Page', 'Ukurasa') ?>" data-error="<?= t('The book did not open. Refresh and try again.', 'Kitabu hakikufunguka. Refresh ujaribu tena.') ?>" data-left="<?= $left ?>" data-finished="<?= t('You have finished this book.', 'Umemaliza kitabu hiki.') ?>" data-start="<?= $startPage ?>" data-id="<?= $id ?>" data-token="<?= escapeHtml(createCsrfToken()) ?>" data-user="<?= escapeHtml((string)$_SESSION['username']) ?>">
<header><a href="index.php?view=library">&larr; <?= t('Library', 'Maktaba') ?></a><b><?= escapeHtml((string)$title) ?></b><?= langSwitch() ?></header>
<main id="stage">
    <div id="book"><canvas id="page"></canvas><canvas id="leaf"></canvas></div>
    <p id="msg"><?= t('Opening book...', 'Inafungua kitabu...') ?></p>
</main>
<footer><button id="prev"><?= t('Back', 'Nyuma') ?></button><span id="count"></span><button id="next"><?= t('Next', 'Mbele') ?></button></footer>
<p id="done" hidden style="text-align:center;margin:0"></p>
<div id="shield"><?= t('Content hidden. Click here to continue reading.', 'Maudhui yamefichwa. Bofya hapa kuendelea kusoma.') ?></div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script src="assets/js/reader.js"></script>
</body>
</html>
