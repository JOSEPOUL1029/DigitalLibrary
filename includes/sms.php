<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/sms.php';
require_once __DIR__ . '/../config/env.php';

function normalizePhone(string $phone): ?string
{
    $digits = preg_replace('/[\s+\-]/', '', $phone);
    $digits = preg_replace('/^0/', '255', (string)$digits);
    return preg_match('/^255[67]\d{8}$/', (string)$digits) ? $digits : null;
}

function smsTestMode(): bool
{
    return BEEM_API_KEY === '' || BEEM_SECRET_KEY === '';
}

function sendSms(string $phone, string $message): bool
{
    if (smsTestMode()) return false;
    $ch = curl_init('https://apisms.beem.africa/v1/send');
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_USERPWD => BEEM_API_KEY . ':' . BEEM_SECRET_KEY,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['source_addr' => BEEM_SENDER, 'encoding' => 0, 'schedule_time' => '',
            'message' => $message, 'recipients' => [['recipient_id' => 1, 'dest_addr' => $phone]]]),
    ]);
    $response = curl_exec($ch);
    $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
    if (!$ok) error_log('ElimuHub SMS failed: ' . ($response ?: curl_error($ch)));
    curl_close($ch);
    return $ok;
}

// Taarifa inahifadhiwa ndani ya system na kutumwa kwa SMS kama namba ipo.
function notify(PDO $pdo, int $userId, string $message): void
{
    $pdo->prepare('INSERT INTO notifications (user_id, message) VALUES (?, ?)')->execute([$userId, $message]);
    $st = $pdo->prepare('SELECT phone FROM users WHERE id = ?');
    $st->execute([$userId]);
    $phone = (string)$st->fetchColumn();
    if ($phone !== '') sendSms($phone, $message);
}

function sendOtp(PDO $pdo, int $userId, string $phone): void
{
    if (time() - ($_SESSION['otp_sent'] ?? 0) < 60 && ($_SESSION['pending_id'] ?? 0) === $userId) return;
    $_SESSION['pending_id'] = $userId;
    // misimbo 3 kwa saa kwa kila namba, 10 kwa kila kifaa (IP)
    $_SESSION['sms_limited'] = !throttle('otp|' . $phone, 3, 3600) || !throttle('otp-ip|' . clientIp(), 10, 3600);
    if ($_SESSION['sms_limited']) return;
    $code = (string)random_int(100000, 999999);
    $pdo->prepare('UPDATE users SET otp_hash = ?, otp_expires = ?, otp_tries = 0 WHERE id = ?')
        ->execute([password_hash($code, PASSWORD_DEFAULT), time() + 600, $userId]);
    $_SESSION['pending_id'] = $userId;
    $_SESSION['otp_sent'] = time();
    $local = APP_ENV === 'development' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    $_SESSION['test_code'] = smsTestMode() && $local ? $code : null;
    sendSms($phone, "ElimuHub: your verification code is $code. It expires in 10 minutes.");
}
