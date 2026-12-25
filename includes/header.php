<?php
declare(strict_types=1);
$pageTitle = $pageTitle ?? APP_NAME;
$pageDescription = $pageDescription ?? '';
$csrfToken = $csrfToken ?? createCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= escapeHtml($pageDescription) ?>">
    <meta name="csrf-token" content="<?= escapeHtml($csrfToken) ?>">
    <title><?= escapeHtml($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/style.css') ?>" rel="stylesheet">
</head>
<body>
