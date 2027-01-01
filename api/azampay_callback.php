<?php
declare(strict_types=1);
// AzamPay inaita hapa baada ya mteja kukubali au kukataa. URL: .../api/azampay_callback.php?token=NENO_LA_SIRI
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/azampay.php';

if (!azampayEnabled() || !hash_equals(AZAMPAY_CALLBACK_TOKEN, (string)($_GET['token'] ?? ''))) {
    http_response_code(403);
    exit;
}
$data = json_decode((string)file_get_contents('php://input'), true) ?: [];
$pdo = adminDb();
$st = $pdo->prepare("SELECT * FROM payments WHERE reference = ? AND status = 'Pending'");
$st->execute([(string)($data['utilityref'] ?? '')]);
if ($payment = $st->fetch()) {
    $paid = strtolower((string)($data['transactionstatus'] ?? '')) === 'success' && (int)($data['amount'] ?? 0) === (int)$payment['amount'];
    $update = $pdo->prepare("UPDATE payments SET status = ? WHERE id = ? AND status = 'Pending'");
    $update->execute([$paid ? 'Paid' : 'Failed', $payment['id']]);
    if ($update->rowCount()) {
        notify($pdo, (int)$payment['user_id'], 'ElimuHub: malipo ya TZS ' . $payment['amount'] . ($paid ? ' yamepokelewa. Asante!' : ' hayakufanikiwa.'));
    }
}
echo json_encode(['success' => true]);
