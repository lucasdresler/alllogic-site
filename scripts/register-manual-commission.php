<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/partners-cli-bootstrap.php';
$apiDirectory = alllogic_partners_cli_api_directory();
require_once $apiDirectory . '/partners-common.php';
require_once $apiDirectory . '/partners-finance.php';

function usage(): void {
    fwrite(STDERR, "Uso:\n  php register-manual-commission.php CODE CATEGORY PLAN_ID VALOR_RECEBIDO REFERENCIA_PAGAMENTO JUSTIFICATIVA\n\nCategorias permitidas: website (20%) e custom (10%).\nRegistre somente valores efetivamente recebidos e conciliados. Para parcelas, use uma referência exclusiva por recebimento.\n");
    exit(2);
}

if ($argc !== 7) usage();

[$script, $code, $category, $planId, $rawAmount, $sourceReference, $note] = $argv;
$code = strtoupper(trim($code));
$category = strtolower(trim($category));
$planId = trim($planId);
$sourceReference = trim($sourceReference);
$note = trim($note);
$operator = trim((string)(getenv('ALLLOGIC_PARTNERS_ADMIN_OPERATOR') ?: ''));

if (!preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $code) ||
    !in_array($category, ['website', 'custom'], true) ||
    $planId === '' || strlen($planId) > 100 ||
    !is_numeric($rawAmount) || !is_finite((float)$rawAmount) || (float)$rawAmount <= 0 || (float)$rawAmount > 10000000 ||
    $sourceReference === '' || strlen($sourceReference) > 180 ||
    strlen($note) < 10 || strlen($note) > 500 ||
    $operator === '' || strlen($operator) > 100) {
    fwrite(STDERR, "Dados inválidos. Defina ALLLOGIC_PARTNERS_ADMIN_OPERATOR e informe uma justificativa de 10 a 500 caracteres.\n");
    exit(2);
}

$grossAmount = round((float)$rawAmount, 2);
$rateBps = $category === 'custom' ? 1000 : 2000;
$commissionAmount = round($grossAmount * $rateBps / 10000, 2);
if ($commissionAmount <= 0) {
    fwrite(STDERR, "O valor calculado da comissão é inferior a R$ 0,01.\n");
    exit(2);
}

try {
    $pdo = ap_bootstrap(false);
    $affiliateQuery = $pdo->prepare("SELECT id, name FROM affiliates WHERE code = :code AND status = 'active' LIMIT 1");
    $affiliateQuery->execute([':code' => $code]);
    $affiliate = $affiliateQuery->fetch();
    if (!$affiliate) throw new RuntimeException('Afiliado não encontrado ou não está ativo.');

    $duplicate = $pdo->prepare("SELECT id FROM affiliate_commissions WHERE commission_source = 'manual' AND source_reference = :reference LIMIT 1");
    $duplicate->execute([':reference' => $sourceReference]);
    if ($duplicate->fetch()) throw new RuntimeException('Esta referência de pagamento já foi registrada.');

    fwrite(STDOUT, "Comissão manual — AllLogic Partners\nAfiliado: {$affiliate['name']} ({$code})\nCategoria: {$category}\nPlano/Contrato: {$planId}\nValor recebido: R$ " . number_format($grossAmount, 2, ',', '.') . "\nTaxa: " . ($rateBps / 100) . "%\nComissão: R$ " . number_format($commissionAmount, 2, ',', '.') . "\nReferência: {$sourceReference}\nOperador: {$operator}\n\nConfirme que o pagamento foi efetivamente recebido e conciliado. Digite PAGO: ");
    if (trim((string)fgets(STDIN)) !== 'PAGO') throw new RuntimeException('Operação cancelada; nenhuma comissão foi registrada.');

    $now = date('c');
    $eventId = 'manual:' . hash('sha256', $sourceReference);
    $paymentId = 'MANUAL-' . hash('sha256', $sourceReference);
    $pdo->beginTransaction();
    try {
        $receipt = $pdo->prepare('INSERT INTO affiliate_event_receipts (event_id, event_type, received_at) VALUES (:event, :type, :at)');
        $receipt->execute([':event' => $eventId, ':type' => 'MANUAL_PAYMENT_CONFIRMED', ':at' => $now]);

        $insert = $pdo->prepare("INSERT INTO affiliate_commissions
            (affiliate_id, event_id, asaas_payment_id, plan_id, category, gross_amount,
             commission_rate_bps, commission_amount, status, paid_at, created_at,
             commission_source, source_reference)
            VALUES (:affiliate, :event, :payment, :plan, :category, :gross,
             :rate, :commission, 'pending', :paid_at, :created_at, 'manual', :reference)");
        $insert->execute([
            ':affiliate' => $affiliate['id'], ':event' => $eventId, ':payment' => $paymentId,
            ':plan' => $planId, ':category' => $category, ':gross' => $grossAmount,
            ':rate' => $rateBps, ':commission' => $commissionAmount,
            ':paid_at' => $now, ':created_at' => $now, ':reference' => $sourceReference,
        ]);
        $commissionId = (int)$pdo->lastInsertId();
        ap_finance_ledger_append($pdo, [
            'affiliate_id' => (int)$affiliate['id'],
            'commission_id' => $commissionId,
            'entry_type' => 'commission_credit',
            'amount' => $commissionAmount,
            'source_type' => 'manual_commission',
            'source_reference' => 'manual:commission:' . $commissionId . ':credit',
            'effective_at' => $now,
            'operator' => $operator,
            'note' => 'Crédito de comissão manual após confirmação de recebimento e conciliação.',
        ]);
        ap_finance_compensation_allocate_pending(
            $pdo, (int)$affiliate['id'], 'manual:commission:' . $commissionId . ':compensation', $operator
        );

        $audit = $pdo->prepare('INSERT INTO affiliate_financial_audit (affiliate_id, commission_id, action, amount, operator, source_reference, note, created_at) VALUES (:affiliate, :commission, :action, :amount, :operator, :reference, :note, :created)');
        $audit->execute([
            ':affiliate' => $affiliate['id'], ':commission' => $commissionId,
            ':action' => 'manual_commission_created', ':amount' => $commissionAmount,
            ':operator' => $operator, ':reference' => $sourceReference,
            ':note' => $note, ':created' => $now,
        ]);
        $pdo->commit();
        fwrite(STDOUT, "Comissão registrada com sucesso. ID #{$commissionId}. Saldo pendente de R$ " . number_format($commissionAmount, 2, ',', '.') . ".\n");
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Falha: ' . $error->getMessage() . "\n");
    exit(1);
}
