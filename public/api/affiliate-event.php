<?php
declare(strict_types=1);
require_once __DIR__ . '/partners-common.php';

function ap_webhook_secret(): string {
    $secret = getenv('ALLLOGIC_PARTNERS_WEBHOOK_SECRET') ?: '';
    if ($secret !== '') return $secret;
    $privateConfig = dirname(__DIR__, 2) . '/partners-config.php';
    if (is_file($privateConfig)) {
        $config = require $privateConfig;
        if (is_array($config) && !empty($config['webhook_secret'])) {
            return (string)$config['webhook_secret'];
        }
    }
    return '';
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') ap_json(['ok' => false, 'error' => 'Método não permitido.'], 405);

    $raw = ap_read_json_body(65536);
    $timestamp = (string)($_SERVER['HTTP_X_ALLLOGIC_TIMESTAMP'] ?? '');
    $signature = strtolower((string)($_SERVER['HTTP_X_ALLLOGIC_SIGNATURE'] ?? ''));
    $secret = ap_webhook_secret();

    if ($secret === '' || !ctype_digit($timestamp) || abs(time() - (int)$timestamp) > 300) {
        ap_json(['ok' => false, 'error' => 'Autenticação inválida.'], 401);
    }
    $expected = hash_hmac('sha256', $timestamp . '.' . $raw, $secret);
    if (!preg_match('/^[a-f0-9]{64}$/', $signature) || !hash_equals($expected, $signature)) {
        ap_json(['ok' => false, 'error' => 'Autenticação inválida.'], 401);
    }

    $body = json_decode($raw, true);
    if (!is_array($body)) ap_json(['ok' => false, 'error' => 'Payload inválido.'], 400);

    if (($body['schemaVersion'] ?? null) === 2) {
        require_once __DIR__ . '/partners-event-v2.php';
        $pdo = ap_bootstrap(false);
        $pdo->beginTransaction();
        $result = ap_partners_handle_financial_v2($pdo, $body);
        $pdo->commit();
        ap_json($result, 200);
    }

    $eventId = trim((string)($body['eventId'] ?? ''));
    $eventType = trim((string)($body['eventType'] ?? ''));
    $paymentId = trim((string)($body['paymentId'] ?? ''));
    $subscriptionId = trim((string)($body['subscriptionId'] ?? ''));
    $code = strtoupper(trim((string)($body['affiliateCode'] ?? '')));
    $planId = trim((string)($body['planId'] ?? ''));
    $category = trim((string)($body['category'] ?? ''));
    $currency = strtoupper(trim((string)($body['currency'] ?? 'BRL')));
    $amount = $body['amount'] ?? null;

    if ($eventId === '' || strlen($eventId) > 255 || $paymentId === '' || strlen($paymentId) > 100 ||
        !preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $code) || $planId === '' || strlen($planId) > 100 ||
        !in_array($eventType, ['PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED', 'PAYMENT_REFUNDED'], true) ||
        !in_array($category, ['saas', 'hosting', 'website', 'custom'], true) ||
        $currency !== 'BRL' || !is_numeric($amount) || (float)$amount <= 0 || (float)$amount > 10000000) {
        ap_json(['ok' => false, 'error' => 'Dados financeiros inválidos.'], 422);
    }

    $rateBps = $category === 'custom' ? 1500 : 2000;
    $grossAmount = round((float)$amount, 2);
    $commissionAmount = round($grossAmount * $rateBps / 10000, 2);
    $paidAt = trim((string)($body['paidAt'] ?? ''));
    if ($paidAt === '' || strtotime($paidAt) === false) $paidAt = date('c');

    $pdo = ap_bootstrap(false);
    $pdo->beginTransaction();

    $affiliate = $pdo->prepare("SELECT id FROM affiliates WHERE code = :code AND status = 'active' LIMIT 1");
    $affiliate->execute([':code' => $code]);
    $affiliateId = $affiliate->fetchColumn();
    if (!$affiliateId) {
        $pdo->rollBack();
        ap_json(['ok' => false, 'error' => 'Código de parceiro não encontrado ou indisponível.'], 422);
    }

    $receipt = $pdo->prepare('INSERT OR IGNORE INTO affiliate_event_receipts (event_id, event_type, received_at) VALUES (:event_id, :event_type, :received_at)');
    $receipt->execute([':event_id' => $eventId, ':event_type' => $eventType, ':received_at' => date('c')]);
    if ($receipt->rowCount() === 0) {
        $pdo->commit();
        ap_json(['ok' => true, 'duplicate' => true]);
    }

    $status = $eventType === 'PAYMENT_REFUNDED' ? 'reversed' : 'pending';
    $insert = $pdo->prepare("INSERT OR IGNORE INTO affiliate_commissions
        (affiliate_id, event_id, asaas_payment_id, asaas_subscription_id, plan_id, category,
         gross_amount, commission_rate_bps, commission_amount, status, paid_at, created_at, reversed_at, reversal_event_id)
        VALUES (:affiliate_id, :event_id, :payment_id, :subscription_id, :plan_id, :category,
         :gross_amount, :rate_bps, :commission_amount, :status, :paid_at, :created_at, :reversed_at, :reversal_event_id)");
    $insert->execute([
        ':affiliate_id' => $affiliateId,
        ':event_id' => $eventId,
        ':payment_id' => $paymentId,
        ':subscription_id' => $subscriptionId !== '' ? $subscriptionId : null,
        ':plan_id' => $planId,
        ':category' => $category,
        ':gross_amount' => $grossAmount,
        ':rate_bps' => $rateBps,
        ':commission_amount' => $commissionAmount,
        ':status' => $status,
        ':paid_at' => $paidAt,
        ':created_at' => date('c'),
        ':reversed_at' => $status === 'reversed' ? date('c') : null,
        ':reversal_event_id' => $status === 'reversed' ? $eventId : null,
    ]);

    if ($eventType === 'PAYMENT_REFUNDED') {
        $reverse = $pdo->prepare("UPDATE affiliate_commissions
            SET status = 'reversed', reversed_at = COALESCE(reversed_at, :reversed_at),
                reversal_event_id = COALESCE(reversal_event_id, :event_id)
            WHERE asaas_payment_id = :payment_id");
        $reverse->execute([':reversed_at' => date('c'), ':event_id' => $eventId, ':payment_id' => $paymentId]);
    }

    $pdo->commit();
    ap_json(['ok' => true, 'recorded' => true]);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('AllLogic Partners event receiver: ' . $error->getMessage());
    ap_json(['ok' => false, 'error' => 'Não foi possível registrar o evento financeiro.'], 500);
}
