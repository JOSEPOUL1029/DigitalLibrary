<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/azampay.php';

function azampayEnabled(): bool
{
    return AZAMPAY_APP_NAME !== '' && AZAMPAY_CLIENT_ID !== '' && AZAMPAY_CLIENT_SECRET !== '' && strlen(AZAMPAY_CALLBACK_TOKEN) >= 32;
}

function azampayPost(string $url, array $body, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers), CURLOPT_POSTFIELDS => json_encode($body)]);
    $response = curl_exec($ch);
    if ($response === false || curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) {
        error_log('ElimuHub AzamPay: ' . ($response ?: curl_error($ch)));
    }
    curl_close($ch);
    return json_decode((string)$response, true) ?: [];
}

// Inatuma ombi la PIN kwenye simu ya mwanafunzi.
function azampayCheckout(string $phone, int $amount, string $provider, string $externalId): bool
{
    $auth = AZAMPAY_LIVE ? 'https://authenticator.azampay.co.tz' : 'https://authenticator-sandbox.azampay.co.tz';
    $base = AZAMPAY_LIVE ? 'https://checkout.azampay.co.tz' : 'https://sandbox.azampay.co.tz';
    $token = azampayPost("$auth/AppRegistration/GenerateToken", ['appName' => AZAMPAY_APP_NAME,
        'clientId' => AZAMPAY_CLIENT_ID, 'clientSecret' => AZAMPAY_CLIENT_SECRET])['data']['accessToken'] ?? '';
    if ($token === '') return false;
    $result = azampayPost("$base/azampay/mno/checkout", ['accountNumber' => $phone, 'amount' => (string)$amount, 'currency' => 'TZS',
        'externalId' => $externalId, 'provider' => $provider], ["Authorization: Bearer $token", 'X-API-Key: ' . AZAMPAY_API_KEY]);
    return !empty($result['success']);
}
