<?php
declare(strict_types=1);
require_once __DIR__ . '/../../public/api/partners-payout.php';

function assertPayout(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function payoutDb(): PDO {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE affiliate_commissions (
        id INTEGER PRIMARY KEY, affiliate_id INTEGER, commission_amount NUMERIC,
        status TEXT, payout_id INTEGER, paid_at TEXT, reserved_amount NUMERIC DEFAULT 0
    )");
    $pdo->exec("CREATE TABLE affiliate_financial_ledger (
        id INTEGER PRIMARY KEY AUTOINCREMENT, affiliate_id INTEGER, commission_id INTEGER,
        entry_type TEXT, amount NUMERIC, source_type TEXT, source_reference TEXT,
        effective_at TEXT, created_at TEXT, operator TEXT, note TEXT,
        UNIQUE(source_type, source_reference)
    )");
    $pdo->exec("CREATE TABLE affiliate_payout_transfers (
        id INTEGER PRIMARY KEY, payout_id INTEGER, affiliate_id INTEGER, amount NUMERIC,
        pix_reference TEXT, operator TEXT, paid_at TEXT, created_at TEXT
    )");
    $pdo->exec("CREATE TABLE affiliate_payout_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT, transfer_id INTEGER, payout_id INTEGER,
        commission_id INTEGER, amount NUMERIC, created_at TEXT, UNIQUE(transfer_id, commission_id)
    )");
    return $pdo;
}
function addLedger(PDO $pdo, int $commissionId, string $type, float $amount, string $ref): void {
    ap_finance_ledger_append($pdo, [
        'affiliate_id' => 1, 'commission_id' => $commissionId, 'entry_type' => $type,
        'amount' => $amount, 'source_type' => 'test', 'source_reference' => $ref,
        'effective_at' => '2026-12-17T00:00:00Z', 'operator' => 'test', 'note' => 'Teste de payout.',
    ]);
}

assertPayout(ap_partners_pix_key_is_valid('cpf', '529.982.247-25'), 'CPF Pix válido');
assertPayout(!ap_partners_pix_key_is_valid('cpf', '111.111.111-11'), 'CPF Pix inválido é rejeitado');
assertPayout(ap_partners_pix_key_is_valid('cnpj', '11.222.333/0001-81'), 'CNPJ Pix válido');
assertPayout(ap_partners_pix_key_is_valid('email', 'financeiro@example.com'), 'e-mail Pix válido');
assertPayout(ap_partners_pix_key_is_valid('phone', '+5511999999999'), 'telefone Pix válido');
assertPayout(ap_partners_pix_key_is_valid('random', '123e4567-e89b-12d3-a456-426614174000'), 'EVP Pix válido');

$db = payoutDb();
$db->exec("INSERT INTO affiliate_commissions VALUES
    (1, 1, 20, 'pending', NULL, '2026-12-01T00:00:00Z', 5),
    (2, 1, 20, 'pending', NULL, '2026-12-02T00:00:00Z', 0),
    (3, 1, 20, 'pending', NULL, '2026-12-03T00:00:00Z', 0),
    (4, 1, 12, 'pending', NULL, '2026-12-04T00:00:00Z', 0)");
addLedger($db, 1, 'commission_credit', 20, 'c1-credit');
addLedger($db, 1, 'chargeback_reserve', -5, 'c1-reserve');
addLedger($db, 2, 'commission_credit', 20, 'c2-credit');
addLedger($db, 2, 'refund_reversal', -4, 'c2-refund');
addLedger($db, 3, 'commission_credit', 20, 'c3-credit');
addLedger($db, 3, 'chargeback_reserve', -5, 'c3-reserve');
addLedger($db, 3, 'chargeback_release', 5, 'c3-release');
addLedger($db, 3, 'chargeback_reversal', -5, 'c3-debit');

$dashboard = ap_partners_commission_dashboard_summary($db, 1);
assertPayout(abs($dashboard['pending_commission'] - 58.00) < 0.001, 'painel soma saldo líquido disponível inclusive parcela incontroversa');
assertPayout(abs($dashboard['blocked_commission'] - 5.00) < 0.001, 'painel separa somente a parcela reservada por disputa');
assertPayout(abs($dashboard['reserved_commission'] - 5.00) < 0.001, 'painel informa reserva efetiva');
assertPayout($dashboard['conversions'] === 4, 'painel mantém contagem de conversões');

$candidates = ap_partners_payout_candidates($db, 1, '2026-12-31T23:59:59');
assertPayout(count($candidates) === 4, 'comissões com parcela incontroversa continuam elegíveis');
assertPayout((int)$candidates[0]['id'] === 1 && abs((float)$candidates[0]['available_amount'] - 15.00) < 0.001, 'somente a parcela reservada fica fora do payout');
assertPayout((int)$candidates[1]['id'] === 2 && abs((float)$candidates[1]['available_amount'] - 16.00) < 0.001, 'estorno parcial reduz valor pagável');
assertPayout((int)$candidates[2]['id'] === 3 && abs((float)$candidates[2]['available_amount'] - 15.00) < 0.001, 'chargeback debitado reduz valor pagável');
assertPayout((int)$candidates[3]['id'] === 4 && abs((float)$candidates[3]['available_amount'] - 12.00) < 0.001, 'comissão legada sem ledger preserva valor original');

ap_finance_ledger_append($db, [
    'affiliate_id' => 1, 'commission_id' => 1, 'entry_type' => 'compensation',
    'amount' => -5, 'source_type' => 'compensation_debt', 'source_reference' => 'post-payout-debt',
    'effective_at' => '2026-12-17T00:00:00Z', 'operator' => 'test', 'note' => 'Dívida de compensação simulada.',
]);
$allocated = ap_finance_compensation_allocate_pending($db, 1, 'test:allocate-existing-pending');
assertPayout(abs($allocated - 5.00) < 0.001, 'compensação é alocada em comissão pendente não reservada');
assertPayout(abs(ap_finance_compensation_balance($db, 1)) < 0.001, 'saldo de compensação é reduzido pela alocação');
$afterCompensation = (float)$db->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE commission_id = 2")->fetchColumn();
assertPayout(abs($afterCompensation - 11.00) < 0.001, 'compensação é alocada na próxima comissão pendente, sem duplicar a dívida original');
$firstCommissionAfterComp = (float)$db->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE commission_id = 1")->fetchColumn();
assertPayout(abs($firstCommissionAfterComp - 15.00) < 0.001, 'comissão original recupera saldo após a baixa da dívida');
assertPayout(abs((float)$db->query("SELECT reserved_amount FROM affiliate_commissions WHERE id = 1")->fetchColumn() - 5.00) < 0.001, 'parcela reservada permanece intacta durante a compensação');

$db->exec("INSERT INTO affiliate_payout_transfers VALUES (88, 77, 1, 12, 'TESTE-PIX-88', 'test', '2026-12-17T00:00:00Z', '2026-12-17T00:00:00Z')");
$db->beginTransaction();
ap_partners_append_payout_ledger($db, 1, 77, 88, [$candidates[3]]);
$db->commit();
$legacyLedger = $db->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE commission_id = 4")->fetchColumn();
assertPayout(abs((float)$legacyLedger) < 0.001, 'comissão legada recebe crédito de abertura e débito de payout');
$payoutEntry = $db->query("SELECT amount FROM affiliate_financial_ledger WHERE commission_id = 4 AND entry_type = 'payout'")->fetchColumn();
assertPayout(abs((float)$payoutEntry + 12.00) < 0.001, 'payout gera lançamento negativo no ledger');

$db->exec("INSERT INTO affiliate_commissions VALUES (5, 1, 10, 'pending', NULL, '2026-12-05T00:00:00Z', 0)");
addLedger($db, 5, 'commission_credit', 10, 'c5-credit');
addLedger($db, 5, 'chargeback_reversal', -11, 'c5-negative');
try {
    ap_partners_payout_candidates($db, 1, '2026-12-31T23:59:59');
    throw new RuntimeException('saldo negativo deve bloquear o lote');
} catch (DomainException $expected) {
    // Fail closed.
}

echo json_encode([
    'only_disputed_portion_excluded' => 'PASS',
    'partial_refund_net_payout' => 'PASS',
    'debited_chargeback_net_payout' => 'PASS',
    'legacy_commission_compatibility' => 'PASS',
    'payout_ledger_debit' => 'PASS',
    'negative_balance_blocks_payout' => 'PASS',
    'dashboard_net_available_balance' => 'PASS',
    'dashboard_separates_reserved_balance' => 'PASS',
    'compensation_allocates_only_to_available_balance' => 'PASS',
    'pix_key_validation' => 'PASS',
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
