<?php
declare(strict_types=1);
// Login, register na verify ($mode).
require_once __DIR__ . '/admin.php';

if (isStudent()) {
    header('Location: index.php');
    exit;
}
if ($mode === 'verify' && empty($_SESSION['pending_id'])) {
    header('Location: login.php');
    exit;
}

function signIn(array $row): void
{
    session_regenerate_id(true);
    unset($_SESSION['is_admin'], $_SESSION['pending_id'], $_SESSION['test_code']);
    $_SESSION['user_id'] = (int)$row['id'];
    $_SESSION['username'] = $row['full_name'] ?: $row['username'];
    $next = $_SESSION['after_login'] ?? 'index.php';
    unset($_SESSION['after_login']);
    header('Location: ' . $next);
    exit;
}

$error = '';
$name = trim((string)($_POST['full_name'] ?? ''));
$login = trim((string)($_POST['phone'] ?? ''));
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $password = (string)($_POST['password'] ?? '');
    $phone = normalizePhone($login);
    try {
        $pdo = adminDb();
        $find = function (string $sql, array $args) use ($pdo) {
            $st = $pdo->prepare($sql);
            $st->execute($args);
            return $st->fetch();
        };
        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            $error = t('Session expired. Try again.', 'Muda umeisha. Jaribu tena.');
        } elseif ($mode === 'verify') {
            $row = $find('SELECT * FROM users WHERE id = ?', [$_SESSION['pending_id']]);
            if (isset($_POST['resend'])) {
                sendOtp($pdo, (int)$row['id'], (string)$row['phone']);
                header('Location: verify.php');
                exit;
            }
            if (!$row || $row['otp_tries'] >= 5 || $row['otp_expires'] < time()) {
                $error = t('Code expired. Request a new one.', 'Msimbo umeisha muda. Omba mwingine.');
            } elseif (!password_verify(trim((string)($_POST['code'] ?? '')), (string)$row['otp_hash'])) {
                $pdo->prepare('UPDATE users SET otp_tries = otp_tries + 1 WHERE id = ?')->execute([$row['id']]);
                $error = t('Wrong code.', 'Msimbo si sahihi.');
            } else {
                $pdo->prepare('UPDATE users SET phone_verified = 1, otp_hash = NULL WHERE id = ?')->execute([$row['id']]);
                notify($pdo, (int)$row['id'], t('ElimuHub: your registration is verified. Welcome!', 'ElimuHub: usajili wako umethibitishwa. Karibu!'));
                signIn($row);
            }
        } elseif ($mode === 'register') {
            $old = $phone ? $find('SELECT * FROM users WHERE phone = ? OR username = ?', [$phone, $phone]) : false;
            if (!preg_match("/^[\p{L} .']{3,60}$/u", $name)) $error = t('Enter your full name.', 'Andika jina lako kamili.');
            elseif (!$phone) $error = t('Enter a valid phone number, e.g. 0712345678.', 'Andika namba sahihi ya simu, mfano 0712345678.');
            elseif (strlen($password) < 6) $error = t('Password must be at least 6 characters.', 'Password iwe na angalau herufi 6.');
            elseif ($password !== ($_POST['confirm'] ?? '')) $error = t('Passwords do not match.', 'Password hazifanani.');
            elseif ($old && $old['phone_verified']) $error = t('That phone number is already registered.', 'Namba hiyo imeshasajiliwa.');
            else {
                // usajili ambao haujathibitishwa unaandikwa upya
                $hash = password_hash($password, PASSWORD_DEFAULT);
                if ($old) {
                    $pdo->prepare('UPDATE users SET full_name = ?, password_hash = ? WHERE id = ?')->execute([$name, $hash, $old['id']]);
                    $id = (int)$old['id'];
                } else {
                    $pdo->prepare('INSERT INTO users (username, full_name, phone, password_hash) VALUES (?, ?, ?, ?)')->execute([$phone, $name, $phone, $hash]);
                    $id = (int)$pdo->lastInsertId();
                }
                sendOtp($pdo, $id, $phone);
                header('Location: verify.php');
                exit;
            }
        } else {
            $row = $find('SELECT * FROM users WHERE phone = ? OR username = ?', [$phone ?? $login, $login]);
            $key = 'login|' . strtolower($phone ?? $login) . '|' . clientIp();
            if (!throttle($key, 5, 900) || !throttle('login-ip|' . clientIp(), 30, 900)) {
                $error = t('Too many attempts. Try again in 15 minutes.', 'Majaribio ni mengi mno. Jaribu tena baada ya dakika 15.');
            } elseif (!$row || !$row['is_active'] || !password_verify($password, $row['password_hash'])) {
                $error = t('Wrong phone number or password.', 'Namba ya simu au password si sahihi.');
            } elseif ($row['phone'] && !$row['phone_verified']) {
                sendOtp($pdo, (int)$row['id'], $row['phone']);
                header('Location: verify.php');
                exit;
            } else {
                throttleClear($key);
                signIn($row);
            }
        }
    } catch (Throwable $e) {
        error_log('ElimuHub auth: ' . $e->getMessage());
        $error = t('Something went wrong. Check that MySQL is running.', 'Imeshindikana. Hakikisha MySQL inafanya kazi.');
    }
}
$title = ['register' => t('Register', 'Jisajili'), 'login' => t('Log in', 'Ingia'), 'verify' => t('Verify', 'Thibitisha')][$mode];

function field(string $name, string $label, string $type = 'text', string $value = ''): void
{
    echo '<label class="form-label" for="' . $name . '">' . $label . '</label><input class="form-control mb-3" id="' . $name . '" name="' . $name . '" type="' . $type . '" value="' . escapeHtml($value) . '" required>';
}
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
    <h1 class="h3 fw-bold text-center">Elimu<span class="text-warning">Hub</span></h1>
    <?php if ($error): ?><div class="alert alert-danger py-2" role="alert"><?= escapeHtml($error) ?></div><?php endif; ?>
    <input type="hidden" name="csrf_token" value="<?= escapeHtml(createCsrfToken()) ?>">
    <?php
    if ($mode === 'verify') {
        echo '<p>' . t('Enter the 6-digit code sent to your phone.', 'Andika msimbo wa namba 6 uliotumwa kwenye simu yako.') . '</p>';
        if (!empty($_SESSION['sms_limited'])) echo '<div class="alert alert-warning">' . t('Code limit reached. Use the last code or try again after an hour.', 'Umefikia kikomo cha misimbo. Tumia msimbo wa mwisho au jaribu baada ya saa moja.') . '</div>';
        if (!empty($_SESSION['test_code'])) echo '<div class="alert alert-warning">TEST MODE: ' . $_SESSION['test_code'] . '</div>';
        field('code', t('Code', 'Msimbo'));
    } else {
        if ($mode === 'register') field('full_name', t('Full name', 'Jina kamili'), 'text', $name);
        field('phone', t('Phone number', 'Namba ya simu'), $mode === 'register' ? 'tel' : 'text', $login);
        field('password', 'Password', 'password');
        if ($mode === 'register') field('confirm', t('Repeat password', 'Rudia password'), 'password');
    }
    ?>
    <button class="btn btn-primary w-100"><?= $title ?></button>
    <?php if ($mode === 'verify'): ?><button class="btn btn-link w-100" name="resend" value="1" formnovalidate><?= t('Resend code (after 60 seconds)', 'Tuma tena (baada ya sekunde 60)') ?></button><?php endif; ?>
    <?php if ($mode === 'login'): ?><p class="text-center mt-2 mb-0"><a href="forgot.php"><?= t('Forgot password?', 'Umesahau password?') ?></a></p><?php endif; ?>
    <p class="text-center mt-3 mb-1"><a href="<?= $mode === 'login' ? 'register.php' : 'login.php' ?>"><?= $mode === 'login' ? t('Register', 'Jisajili') : t('Log in', 'Ingia') ?></a> · <a href="index.php"><?= t('Dashboard', 'Dashibodi') ?></a></p>
    <p class="text-center small mb-0"><?= langSwitch() ?></p>
</form>
</body>
</html>
