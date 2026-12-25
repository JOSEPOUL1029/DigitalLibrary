<?php
declare(strict_types=1);
// Fomu moja inatumika kwa login.php na register.php ($mode).
require_once __DIR__ . '/bootstrap.php';

if (isStudent()) {
    header('Location: index.php');
    exit;
}

$register = $mode === 'register';
$error = '';
$username = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = t('Session expired. Try again.', 'Muda umeisha. Jaribu tena.');
    } elseif ($register && !preg_match('/^[A-Za-z0-9_ .]{3,30}$/', $username)) {
        $error = t('Username must be 3 to 30 characters (letters, numbers, spaces, _ or .).', 'Username iwe herufi 3 hadi 30 (herufi, namba, nafasi, _ au .).');
    } elseif ($register && strlen($password) < 6) {
        $error = t('Password must be at least 6 characters.', 'Password iwe na angalau herufi 6.');
    } elseif ($register && $password !== ($_POST['confirm'] ?? '')) {
        $error = t('Passwords do not match.', 'Password hazifanani.');
    } else {
        try {
            $pdo = getDatabaseConnection();
            $pdo->exec((string)file_get_contents(__DIR__ . '/../database/migrations/002_add_users.sql'));
            $find = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE username = :u');
            $find->execute(['u' => $username]);
            $row = $find->fetch();
            $id = 0;
            if ($register && $row) {
                $error = t('That username is already taken.', 'Username hiyo imeshatumika.');
            } elseif ($register) {
                $add = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (:u, :p)');
                $add->execute(['u' => $username, 'p' => password_hash($password, PASSWORD_DEFAULT)]);
                $id = (int)$pdo->lastInsertId();
            } elseif ($row && password_verify($password, $row['password_hash'])) {
                $id = (int)$row['id'];
                $username = $row['username'];
            } else {
                $error = t('Wrong username or password.', 'Username au password si sahihi.');
            }
            if ($id > 0) {
                session_regenerate_id(true);
                unset($_SESSION['is_admin']);
                $_SESSION['user_id'] = $id;
                $_SESSION['username'] = $username;
                $next = $_SESSION['after_login'] ?? 'index.php';
                unset($_SESSION['after_login']);
                header('Location: ' . $next);
                exit;
            }
        } catch (Throwable $e) {
            error_log('ElimuHub auth: ' . $e->getMessage());
            $error = t('Something went wrong. Check that MySQL is running, then try again.', 'Imeshindikana. Hakikisha MySQL inafanya kazi, kisha jaribu tena.');
        }
    }
}
$title = $register ? t('Register', 'Jisajili') : t('Log in', 'Ingia');
?>
<!doctype html>
<html lang="<?= LANG ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ElimuHub | <?= $title ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex align-items-center min-vh-100 p-3" style="background:#0b1f57">
<form method="post" class="bg-white rounded-4 p-4 mx-auto w-100" style="max-width:380px">
    <h1 class="h3 fw-bold text-center mb-0">Elimu<span class="text-warning">Hub</span></h1>
    <p class="text-center text-muted"><?= $register ? t('Create a student account', 'Fungua akaunti ya mwanafunzi') : t('Log in to continue reading', 'Ingia kuendelea kusoma') ?></p>
    <?php if ($error): ?><div class="alert alert-danger py-2" role="alert"><?= escapeHtml($error) ?></div><?php endif; ?>
    <input type="hidden" name="csrf_token" value="<?= escapeHtml(createCsrfToken()) ?>">
    <label class="form-label" for="u">Username</label>
    <input class="form-control mb-3" id="u" name="username" value="<?= escapeHtml($username) ?>" maxlength="30" autocomplete="username" required>
    <label class="form-label" for="p">Password</label>
    <input class="form-control mb-3" id="p" type="password" name="password" autocomplete="<?= $register ? 'new-password' : 'current-password' ?>" required>
    <?php if ($register): ?>
    <label class="form-label" for="c"><?= t('Repeat password', 'Rudia password') ?></label>
    <input class="form-control mb-3" id="c" type="password" name="confirm" autocomplete="new-password" required>
    <?php endif; ?>
    <button class="btn btn-primary w-100"><?= $title ?></button>
    <p class="text-center mt-3 mb-0"><?php if ($register): ?><?= t('Have an account?', 'Una akaunti?') ?> <a href="login.php"><?= t('Log in', 'Ingia') ?></a><?php else: ?><?= t('No account?', 'Huna akaunti?') ?> <a href="register.php"><?= t('Register', 'Jisajili') ?></a><?php endif; ?></p>
    <p class="text-center small mt-2 mb-0"><a href="index.php"><?= t('Back to dashboard', 'Rudi kwenye dashibodi') ?></a></p>
    <p class="text-center small mt-2 mb-0"><?= langSwitch() ?></p>
</form>
</body>
</html>
