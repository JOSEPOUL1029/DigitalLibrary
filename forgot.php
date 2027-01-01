<?php
declare(strict_types=1);
// Umesahau password: simu -> msimbo kwa SMS -> password mpya.
require_once __DIR__ . '/includes/admin.php';

if (isStudent()) {
    header('Location: index.php');
    exit;
}

$error = '';
$done = false;
if (isset($_GET['restart'])) unset($_SESSION['reset_id'], $_SESSION['test_code']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $pdo = adminDb();
        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            $error = t('Session expired. Try again.', 'Muda umeisha. Jaribu tena.');
        } elseif (isset($_POST['phone'])) {
            $phone = normalizePhone((string)$_POST['phone']);
            if (!$phone) {
                $error = t('Enter a valid phone number, e.g. 0712345678.', 'Andika namba sahihi ya simu, mfano 0712345678.');
            } else {
                $st = $pdo->prepare('SELECT * FROM users WHERE phone = ? AND is_active = 1');
                $st->execute([$phone]);
                $row = $st->fetch();
                unset($_SESSION['test_code'], $_SESSION['pending_id']);
                // msimbo mpya mara moja tu kwa sekunde 60
                if ($row && $row['otp_expires'] - 540 < time()) sendOtp($pdo, (int)$row['id'], $phone);
                unset($_SESSION['pending_id']);
                // 0 = namba haipo; ukurasa unaonekana sawa ili namba zisibainike
                $_SESSION['reset_id'] = $row ? (int)$row['id'] : 0;
            }
        } elseif (isset($_SESSION['reset_id'])) {
            $st = $pdo->prepare('SELECT * FROM users WHERE id = ? AND is_active = 1');
            $st->execute([$_SESSION['reset_id']]);
            $row = $st->fetch();
            $password = (string)($_POST['password'] ?? '');
            if (strlen($password) < 6) {
                $error = t('Password must be at least 6 characters.', 'Password iwe na angalau herufi 6.');
            } elseif ($password !== ($_POST['confirm'] ?? '')) {
                $error = t('Passwords do not match.', 'Password hazifanani.');
            } elseif (!$row || $row['otp_tries'] >= 5 || $row['otp_expires'] < time() || !password_verify(trim((string)($_POST['code'] ?? '')), (string)$row['otp_hash'])) {
                if ($row) $pdo->prepare('UPDATE users SET otp_tries = otp_tries + 1 WHERE id = ?')->execute([$row['id']]);
                $error = t('Wrong or expired code.', 'Msimbo si sahihi au umeisha muda.');
            } else {
                $pdo->prepare('UPDATE users SET password_hash = ?, phone_verified = 1, otp_hash = NULL, otp_expires = 0 WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
                notify($pdo, (int)$row['id'], t('ElimuHub: your password has been changed.', 'ElimuHub: password yako imebadilishwa.'));
                unset($_SESSION['reset_id'], $_SESSION['test_code']);
                $done = true;
            }
        }
    } catch (Throwable $e) {
        error_log('ElimuHub reset: ' . $e->getMessage());
        $error = t('Something went wrong. Check that MySQL is running.', 'Imeshindikana. Hakikisha MySQL inafanya kazi.');
    }
}

function field(string $name, string $label, string $type = 'text'): void
{
    echo '<label class="form-label" for="' . $name . '">' . $label . '</label><input class="form-control mb-3" id="' . $name . '" name="' . $name . '" type="' . $type . '" required>';
}
?>
<!doctype html>
<html lang="<?= LANG ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ElimuHub | <?= t('Reset password', 'Badili password') ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex align-items-center min-vh-100 p-3" style="background:#0b1f57">
<form method="post" action="forgot.php" class="bg-white rounded-4 p-4 mx-auto w-100" style="max-width:380px">
    <h1 class="h4 fw-bold text-center mb-3"><?= t('Reset password', 'Badili password') ?></h1>
    <?php if ($error): ?><div class="alert alert-danger py-2" role="alert"><?= escapeHtml($error) ?></div><?php endif; ?>
    <input type="hidden" name="csrf_token" value="<?= escapeHtml(createCsrfToken()) ?>">
    <?php if ($done): ?>
        <div class="alert alert-success"><?= t('Password changed. You can now log in.', 'Password imebadilishwa. Sasa unaweza kuingia.') ?></div>
    <?php else: ?>
        <?php if (isset($_SESSION['reset_id'])):
            echo '<p>' . t('If the number is registered, a code has been sent to it.', 'Kama namba imesajiliwa, msimbo umetumwa.') . '</p>';
            if (!empty($_SESSION['test_code'])) echo '<div class="alert alert-warning">TEST MODE: ' . $_SESSION['test_code'] . '</div>';
            field('code', t('Code', 'Msimbo'));
            field('password', t('New password', 'Password mpya'), 'password');
            field('confirm', t('Repeat password', 'Rudia password'), 'password');
        else:
            field('phone', t('Phone number', 'Namba ya simu'), 'tel');
        endif; ?>
        <button class="btn btn-primary w-100"><?= t('Continue', 'Endelea') ?></button>
    <?php endif; ?>
    <p class="text-center mt-3 mb-1"><a href="login.php"><?= t('Log in', 'Ingia') ?></a> · <a href="forgot.php?restart=1"><?= t('Start again', 'Anza tena') ?></a></p>
    <p class="text-center small mb-0"><?= langSwitch() ?></p>
</form>
</body>
</html>
