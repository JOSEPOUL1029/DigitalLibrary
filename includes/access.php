<?php
declare(strict_types=1);
// Pasi ya kusoma: analipa mara moja, anasoma hadi saa 6 usiku.
require_once __DIR__ . '/admin.php';

function dayPrice(PDO $pdo): int
{
    return (int)setting($pdo, 'day_price', '200');
}

function walletBalance(PDO $pdo, int $userId): int
{
    $st = $pdo->prepare("SELECT (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE user_id = ? AND status = 'Paid')
        - (SELECT COALESCE(SUM(price), 0) FROM access_passes WHERE user_id = ?)");
    $st->execute([$userId, $userId]);
    return (int)$st->fetchColumn();
}

function activePass(PDO $pdo, int $userId): ?array
{
    $st = $pdo->prepare('SELECT * FROM access_passes WHERE user_id = ? AND expires_at > ? ORDER BY id DESC LIMIT 1');
    $st->execute([$userId, time()]);
    return $st->fetch() ?: null;
}

// Sekunde zilizobaki kwenye pasi ya leo; 0 = vitabu vyote vimefungwa.
function secondsLeft(PDO $pdo, int $userId): int
{
    $pass = activePass($pdo, $userId);
    return $pass ? (int)$pass['expires_at'] - time() : 0;
}

function buyPass(PDO $pdo, int $userId): bool
{
    $pdo->beginTransaction();
    $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$userId]);
    $price = dayPrice($pdo);
    if (walletBalance($pdo, $userId) < $price) {
        $pdo->rollBack();
        return false;
    }
    $pdo->prepare('INSERT INTO access_passes (user_id, price, starts_at, expires_at) VALUES (?, ?, ?, ?)')
        ->execute([$userId, $price, time(), (new DateTime('tomorrow', new DateTimeZone('Africa/Dar_es_Salaam')))->getTimestamp()]);
    $pdo->commit();
    return true;
}
