<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/admin.php';

$error = '';
if (!isAdmin() && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Muda umeisha. Jaribu tena.';
    } elseif (!throttle('admin|' . clientIp(), 5, 900)) {
        $error = 'Majaribio ni mengi mno. Jaribu tena baada ya dakika 15.';
    } elseif (($_POST['username'] ?? '') === ADMIN_USERNAME && checkAdminPassword((string)($_POST['password'] ?? ''))) {
        session_regenerate_id(true);
        throttleClear('admin|' . clientIp());
        $_SESSION['is_admin'] = true;
    } else {
        $error = 'Username au password si sahihi.';
    }
}
if (isAdmin()) {
    header('Location: ../../admin.php');
    exit;
}
?>
<!doctype html>
<html lang="sw">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ElimuHub | Admin Login</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex align-items-center min-vh-100" style="background:#0b1f57">
<form method="post" class="bg-white rounded-4 p-4 mx-auto w-100" style="max-width:360px">
    <h1 class="h4 fw-bold text-center mb-3">ElimuHub Admin</h1>
    <?php if ($error): ?><div class="alert alert-danger py-2"><?= escapeHtml($error) ?></div><?php endif; ?>
    <input type="hidden" name="csrf_token" value="<?= escapeHtml(createCsrfToken()) ?>">
    <label class="form-label" for="u">Username</label>
    <input class="form-control mb-3" id="u" name="username" required autofocus>
    <label class="form-label" for="p">Password</label>
    <input class="form-control mb-3" id="p" type="password" name="password" required>
    <button class="btn btn-primary w-100">Ingia</button>
</form>
</body>
</html>
