<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/access.php';
if (!isStudent()) {
    header('Location: login.php');
    exit;
}
$pdo = adminDb();
$user = (int)$_SESSION['user_id'];
$id = (int)($_GET['id'] ?? 0);
if (secondsLeft($pdo, $user) > 0) {
    header('Location: reader.php?id=' . $id);
    exit;
}
$price = dayPrice($pdo);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? null) && buyPass($pdo, $user)) {
    notify($pdo, $user, t("ElimuHub: TZS $price paid. You can read until midnight.", "ElimuHub: umelipa TZS $price. Unaweza kusoma hadi saa 6 usiku."));
    header('Location: reader.php?id=' . $id);
    exit;
}
$balance = walletBalance($pdo, $user);
?>
<!doctype html>
<html lang="<?= LANG ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ElimuHub | <?= t('Pay to read', 'Lipa usome') ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex align-items-center min-vh-100 p-3" style="background:#0b1f57">
<div class="bg-white rounded-4 p-4 mx-auto w-100 text-center" style="max-width:380px">
    <h1 class="h4 fw-bold"><?= t('This material is locked', 'Material haya yamefungwa') ?></h1>
    <p><?= t("Pay TZS $price to read until midnight tonight.", "Lipa TZS $price usome hadi saa 6 usiku wa leo.") ?></p>
    <p><?= t('Wallet balance', 'Salio la wallet') ?>: <b>TZS <?= number_format($balance) ?></b></p>
    <?php if ($balance >= $price): ?>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= escapeHtml(createCsrfToken()) ?>"><button class="btn btn-success w-100">
        <?= t("Pay TZS $price", "Lipa TZS $price") ?></button></form>
    <?php else: ?>
    <a class="btn btn-primary w-100" href="index.php?view=wallet"><?= t('Top up wallet', 'Ongeza salio') ?></a>
    <?php endif; ?>
    <a class="d-block mt-3" href="index.php?view=library"><?= t('Back to library', 'Rudi maktaba') ?></a>
</div>
</body>
</html>
