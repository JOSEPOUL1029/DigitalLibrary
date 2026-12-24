<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$st = getDatabaseConnection()->prepare("SELECT title FROM educational_resources WHERE id = :id AND file_extension = 'pdf'");
$id = (int)filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$st->execute(['id' => $id]);
$title = $st->fetchColumn();
if ($title === false) {
    header('Location: index.php?view=library');
    exit;
}
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="sw">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= escapeHtml((string)$title) ?> | ElimuHub</title>
<link href="assets/css/reader.css" rel="stylesheet">
</head>
<body data-id="<?= $id ?>" data-token="<?= escapeHtml(createCsrfToken()) ?>" data-user="Joseph paul">
<header><a href="index.php?view=library">&larr; Library</a><b><?= escapeHtml((string)$title) ?></b></header>
<main id="stage">
    <div id="book"><canvas id="page"></canvas><canvas id="leaf"></canvas></div>
    <p id="msg">Inafungua kitabu...</p>
</main>
<footer><button id="prev">Nyuma</button><span id="count"></span><button id="next">Mbele</button></footer>
<div id="shield">Maudhui yamefichwa. Bofya hapa kuendelea kusoma.</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script src="assets/js/reader.js"></script>
</body>
</html>
