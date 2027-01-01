<?php
declare(strict_types=1);
// Profile na Settings za mwanafunzi.
require_once __DIR__ . '/access.php';

function accountUser(PDO $db): array
{
    $st = $db->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$_SESSION['user_id']]);
    return $st->fetch() ?: [];
}

// Inashughulikia fomu za Settings; inaelekeza upya baada ya kila kitendo.
function handleSettings(PDO $db): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;
    $me = accountUser($db);
    $id = (int)$me['id'];
    $action = (string)($_POST['action'] ?? '');
    $current = (string)($_POST['current'] ?? '');
    $msg = t('Saved.', 'Imehifadhiwa.');
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $msg = t('Session expired. Try again.', 'Muda umeisha. Jaribu tena.');
    } elseif ($action === 'name') {
        $name = trim((string)($_POST['full_name'] ?? ''));
        if (preg_match("/^[\p{L} .']{3,60}$/u", $name)) {
            $db->prepare('UPDATE users SET full_name = ? WHERE id = ?')->execute([$name, $id]);
            $_SESSION['username'] = $name;
        } else $msg = t('Enter your full name.', 'Andika jina lako kamili.');
    } elseif ($action === 'password' || $action === 'phone') {
        if (!throttle('account|' . $id, 5, 900)) {
            $msg = t('Too many attempts. Try again in 15 minutes.', 'Majaribio ni mengi mno. Jaribu tena baada ya dakika 15.');
        } elseif (!password_verify($current, (string)$me['password_hash'])) {
            $msg = t('Current password is wrong.', 'Password ya sasa si sahihi.');
        } elseif ($action === 'password') {
            $new = (string)($_POST['password'] ?? '');
            if (strlen($new) < 6 || $new !== ($_POST['confirm'] ?? '')) {
                $msg = t('New password needs 6 characters and both must match.', 'Password mpya iwe na herufi 6 na zifanane.');
            } else {
                $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $id]);
                session_regenerate_id(true);
                notify($db, $id, t('ElimuHub: your password has been changed.', 'ElimuHub: password yako imebadilishwa.'));
            }
        } else {
            $phone = normalizePhone((string)($_POST['phone'] ?? ''));
            $st = $db->prepare('SELECT id FROM users WHERE (phone = ? OR username = ?) AND id <> ?');
            $st->execute([$phone, $phone, $id]);
            if (!$phone || $st->fetch()) {
                $msg = t('That phone number is invalid or already used.', 'Namba hiyo si sahihi au inatumika.');
            } else {
                unset($_SESSION['test_code'], $_SESSION['pending_id']);
                sendOtp($db, $id, $phone);
                unset($_SESSION['pending_id']);
                if (!empty($_SESSION['sms_limited'])) {
                    $msg = t('Code limit reached. Try again in an hour.', 'Umefikia kikomo cha misimbo. Jaribu baada ya saa moja.');
                } else {
                    $_SESSION['new_phone'] = $phone;
                    $msg = t('Enter the code sent to your new number.', 'Andika msimbo uliotumwa kwenye namba mpya.');
                }
            }
        }
    } elseif ($action === 'confirm_phone' && !empty($_SESSION['new_phone'])) {
        $phone = $_SESSION['new_phone'];
        if ($me['otp_tries'] >= 5 || $me['otp_expires'] < time() || !password_verify(trim((string)($_POST['code'] ?? '')), (string)$me['otp_hash'])) {
            $db->prepare('UPDATE users SET otp_tries = otp_tries + 1 WHERE id = ?')->execute([$id]);
            $msg = t('Wrong or expired code.', 'Msimbo si sahihi au umeisha muda.');
        } else {
            // username iliyokuwa namba ya zamani inabadilika pia
            $db->prepare('UPDATE users SET username = IF(username = phone, ?, username), phone = ?, phone_verified = 1, otp_hash = NULL, otp_expires = 0 WHERE id = ?')
                ->execute([$phone, $phone, $id]);
            unset($_SESSION['new_phone'], $_SESSION['test_code']);
            notify($db, $id, t('ElimuHub: this is now your account number.', 'ElimuHub: hii sasa ni namba ya akaunti yako.'));
        }
    } elseif ($action === 'cancel_phone') {
        unset($_SESSION['new_phone'], $_SESSION['test_code']);
    }
    $_SESSION['flash'] = $msg;
    header('Location: index.php?view=settings');
    exit;
}

function settingsForm(string $action, string $title, array $fields, string $button): void
{
    echo '<form method="post" action="index.php?view=settings" class="box p-4 mb-3" style="max-width:520px"><h2 class="h5">' . $title . '</h2>'
        . '<input type="hidden" name="csrf_token" value="' . escapeHtml(createCsrfToken()) . '"><input type="hidden" name="action" value="' . $action . '">';
    foreach ($fields as [$name, $label, $type, $value]) {
        echo '<label class="form-label">' . $label . '</label><input class="form-control mb-2" name="' . $name . '" type="' . $type . '" value="' . escapeHtml($value) . '" required>';
    }
    echo '<button class="btn btn-primary">' . $button . '</button></form>';
}

function renderAccount(PDO $db, string $view, int $balance, int $books): void
{
    $me = accountUser($db);
    $name = (string)($me['full_name'] ?: $me['username']);
    if ($view === 'profile') {
        $pass = activePass($db, (int)$me['id']);
        $rows = [
            t('Full name', 'Jina kamili') => $name,
            t('Phone number', 'Namba ya simu') => $me['phone'] ? $me['phone'] . ($me['phone_verified'] ? ' ✓' : '') : t('Not added', 'Haijawekwa'),
            t('Registered on', 'Alijisajili') => date('M j, Y', strtotime($me['created_at'])),
            t('Balance', 'Salio') => 'TZS ' . number_format($balance),
            t('Today\'s pass', 'Pasi ya leo') => $pass ? t('Active until midnight', 'Inatumika hadi saa 6 usiku') : t('Not paid', 'Haijalipiwa'),
            t('Books read', 'Vitabu vilivyosomwa') => (string)$books,
        ];
        echo '<h1 class="h3 fw-bold">' . t('Profile', 'Wasifu') . '</h1><div class="box p-4" style="max-width:520px">';
        foreach ($rows as $label => $value) echo '<div class="d-flex justify-content-between border-bottom py-2 gap-3"><span class="text-muted">' . $label . '</span><b>' . escapeHtml((string)$value) . '</b></div>';
        echo '<a class="btn btn-primary mt-3" href="index.php?view=settings">' . t('Edit', 'Badilisha') . '</a></div>';
        return;
    }
    echo '<h1 class="h3 fw-bold">' . t('Settings', 'Mipangilio') . '</h1>';
    if (!empty($_SESSION['flash'])) {
        echo '<div class="alert alert-info">' . escapeHtml($_SESSION['flash']) . '</div>';
        unset($_SESSION['flash']);
    }
    $current = ['current', t('Current password', 'Password ya sasa'), 'password', ''];
    settingsForm('name', t('Name', 'Jina'), [['full_name', t('Full name', 'Jina kamili'), 'text', $name]], t('Save', 'Hifadhi'));
    settingsForm('password', 'Password', [$current, ['password', t('New password', 'Password mpya'), 'password', ''], ['confirm', t('Repeat password', 'Rudia password'), 'password', '']], t('Change', 'Badilisha'));
    if (!empty($_SESSION['new_phone'])) {
        if (!empty($_SESSION['test_code'])) echo '<div class="alert alert-warning">TEST MODE: ' . $_SESSION['test_code'] . '</div>';
        settingsForm('confirm_phone', t('Confirm new number', 'Thibitisha namba mpya') . ' ' . escapeHtml($_SESSION['new_phone']), [['code', t('Code', 'Msimbo'), 'text', '']], t('Verify', 'Thibitisha'));
        echo '<form method="post" action="index.php?view=settings" class="mb-3"><input type="hidden" name="csrf_token" value="' . escapeHtml(createCsrfToken()) . '"><input type="hidden" name="action" value="cancel_phone"><button class="btn btn-link p-0">' . t('Cancel number change', 'Acha kubadili namba') . '</button></form>';
    } else {
        settingsForm('phone', t('Phone number', 'Namba ya simu'), [$current, ['phone', t('New phone number', 'Namba mpya'), 'tel', '']], t('Send code', 'Tuma msimbo'));
    }
    echo '<div class="box p-4" style="max-width:520px"><h2 class="h5">' . t('Language', 'Lugha') . '</h2>' . langSwitch() . '</div>';
}
