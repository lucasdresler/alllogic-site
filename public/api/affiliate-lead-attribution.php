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
    if ($secret === '' || !ctype_digit($timestamp) || abs(time() - (int)$timestamp) > 300) {
        ap_json(['ok' => false, 'error' => 'Autenticação inválida.'], 401);
    }
    $expected = hash_hmac('sha256', $timestamp . '.' . $raw, $secret);
    if (!preg_match('/^[a-f0-9]{64}$/', $signature) || !hash_equals($expected, $signature)) {
        ap_json(['ok' => false, 'error' => 'Autenticação inválida.'], 401);
    }
    $body = json_decode($raw, true);
    if (!is_array($body) || ($body['schemaVersion'] ?? null) !== 1) {
        ap_json(['ok' => false, 'error' => 'Payload inválido.'], 400);
    }
    $pdo = ap_bootstrap(false);
    $result = ap_lead_resolve_attribution($pdo, $body);
    ap_json(['ok' => true] + $result, 200);
} catch (InvalidArgumentException $error) {
    ap_json(['ok' => false, 'error' => $error->getMessage()], 422);
} catch (Throwable $error) {
    error_log('AllLogic Partners lead attribution: ' . $error->getMessage());
    ap_json(['ok' => false, 'error' => 'Não foi possível resolver a atribuição manual.'], 500);
}
