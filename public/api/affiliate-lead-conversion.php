<?php
declare(strict_types=1);
require_once __DIR__ . '/partners-common.php';
require_once __DIR__ . '/partners-leads.php';
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') ap_json(['ok' => false, 'error' => 'Método não permitido.'], 405);
    $raw = ap_read_json_body(16384);
    $timestamp = (string)($_SERVER['HTTP_X_ALLLOGIC_TIMESTAMP'] ?? '');
    $signature = strtolower((string)($_SERVER['HTTP_X_ALLLOGIC_SIGNATURE'] ?? ''));
    $secret = ap_lead_webhook_secret();
    if ($secret === '' || !ctype_digit($timestamp) || abs(time() - (int)$timestamp) > 300) ap_json(['ok' => false, 'error' => 'Autenticação inválida.'], 401);
    $expected = hash_hmac('sha256', $timestamp . '.' . $raw, $secret);
    if (!preg_match('/^[a-f0-9]{64}$/', $signature) || !hash_equals($expected, $signature)) ap_json(['ok' => false, 'error' => 'Autenticação inválida.'], 401);
    $body = json_decode($raw, true);
    if (!is_array($body) || ($body['schemaVersion'] ?? null) !== 1) ap_json(['ok' => false, 'error' => 'Payload inválido.'], 400);
    $protocol = trim((string)($body['protocol'] ?? ''));
    $reference = trim((string)($body['reference'] ?? ''));
    $affiliateCode = strtoupper(trim((string)($body['affiliateCode'] ?? '')));
    $eventId = trim((string)($body['eventId'] ?? ''));
    if (!preg_match('/^ALP-\d{8}-[A-F0-9]{8}$/', $protocol)
        || !preg_match('/^asaas-payment:[A-Za-z0-9_-]{1,150}$/', $reference)
        || !preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $affiliateCode)
        || !preg_match('/^[A-Za-z0-9_-]{1,190}$/', $eventId)) ap_json(['ok' => false, 'error' => 'Identificadores de conversão inválidos.'], 422);
    $pdo = ap_bootstrap(false);
    $check = $pdo->prepare("SELECT a.code FROM affiliate_manual_leads l JOIN affiliates a ON a.id = l.affiliate_id WHERE l.protocol = :protocol LIMIT 1");
    $check->execute([':protocol' => $protocol]);
    $expectedCode = $check->fetchColumn();
    if (!$expectedCode || !hash_equals((string)$expectedCode, $affiliateCode)) ap_json(['ok' => false, 'error' => 'A atribuição não corresponde ao protocolo informado.'], 409);
    $result = ap_lead_mark_converted($pdo, $protocol, $reference,
        'Conversão confirmada por pagamento liquidado no Asaas.', 'asaas-webhook', $eventId);
    ap_json(['ok' => true] + $result, 200);
} catch (InvalidArgumentException $error) {
    ap_json(['ok' => false, 'error' => $error->getMessage()], 422);
} catch (DomainException $error) {
    ap_json(['ok' => false, 'error' => $error->getMessage()], 409);
} catch (Throwable $error) {
    error_log('AllLogic Partners lead conversion: ' . $error->getMessage());
    ap_json(['ok' => false, 'error' => 'Não foi possível confirmar a conversão da indicação.'], 500);
}
