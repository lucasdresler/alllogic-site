<?php
declare(strict_types=1);
require_once __DIR__ . '/../../public/api/partners-event-v2.php';
require_once __DIR__ . '/../../public/api/partners-payout.php';

function assertV2(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function buildV2Db(): PDO {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE affiliates (id INTEGER PRIMARY KEY, code TEXT UNIQUE, status TEXT)");
    $pdo->exec("INSERT INTO affiliates (id, code, status) VALUES (1, 'AL-A1B2C3D4', 'active')");
    $pdo->exec("CREATE TABLE affiliate_event_receipts (event_id TEXT PRIMARY KEY, event_type TEXT, received_at TEXT)");
    $pdo->exec("CREATE TABLE affiliate_commissions (
      id INTEGER PRIMARY KEY AUTOINCREMENT, affiliate_id INTEGER, event_id TEXT, asaas_payment_id TEXT UNIQUE,
      asaas_subscription_id TEXT, plan_id TEXT, category TEXT, gross_amount NUMERIC,
      original_gross_amount NUMERIC, commission_rate_bps INTEGER, commission_amount NUMERIC,
      status TEXT, paid_at TEXT, created_at TEXT, commission_source TEXT, source_reference TEXT UNIQUE, payout_id INTEGER,
      cumulative_refunded_amount NUMERIC NOT NULL DEFAULT 0, reserved_amount NUMERIC NOT NULL DEFAULT 0, reversed_at TEXT, reversal_event_id TEXT
    )");
    $pdo->exec("CREATE TABLE affiliate_payment_snapshots (
      id INTEGER PRIMARY KEY AUTOINCREMENT, asaas_payment_id TEXT UNIQUE, affiliate_id INTEGER,
      affiliate_code TEXT, plan_id TEXT, category TEXT, billing_cycle TEXT, original_amount NUMERIC,
      eligible_amount NUMERIC, commission_rate_bps INTEGER, commission_amount NUMERIC, currency TEXT,
      attribution_reference TEXT, schema_version INTEGER, created_at TEXT
    )");
    $pdo->exec("CREATE TABLE affiliate_financial_ledger (
      id INTEGER PRIMARY KEY AUTOINCREMENT, affiliate_id INTEGER, commission_id INTEGER, entry_type TEXT,
      amount NUMERIC, source_type TEXT, source_reference TEXT, effective_at TEXT, created_at TEXT,
      operator TEXT, note TEXT, UNIQUE(source_type, source_reference)
    )");
    $pdo->exec("CREATE TABLE affiliate_disputes (
      id INTEGER PRIMARY KEY AUTOINCREMENT, dispute_reference TEXT UNIQUE, asaas_payment_id TEXT,
      commission_id INTEGER, affected_amount NUMERIC, reserved_amount NUMERIC NOT NULL DEFAULT 0,
      status TEXT, opened_at TEXT, updated_at TEXT, resolved_at TEXT, last_event_reference TEXT
    )");
    return $pdo;
}
function validV2Payload(): array {
    return [
      'schemaVersion' => 2, 'eventId' => 'evt-v2-1', 'eventType' => 'PAYMENT_RECEIVED',
      'paymentId' => 'pay-v2-1', 'subscriptionId' => 'sub-v2-1', 'affiliateCode' => 'AL-A1B2C3D4',
      'planId' => 'atende_starter', 'category' => 'saas', 'billingCycle' => 'monthly',
      'currency' => 'BRL', 'originalAmount' => 99.90, 'eligibleAmount' => 89.90,
      'amount' => 89.90, 'commissionRateBps' => 2000, 'paidAt' => '2026-12-17T12:00:00Z',
      'pricingSnapshotHash' => str_repeat('a', 64), 'installmentSnapshotHash' => str_repeat('b', 64),
    ];
}

$db = buildV2Db();
$db->beginTransaction();
$result = ap_partners_handle_financial_v2($db, validV2Payload());
$db->commit();
assertV2($result['recorded'] === true, 'primeiro evento deve ser registrado');
assertV2((int)$db->query('SELECT COUNT(*) FROM affiliate_commissions')->fetchColumn() === 1, 'uma comissão');
assertV2((int)$db->query('SELECT COUNT(*) FROM affiliate_payment_snapshots')->fetchColumn() === 1, 'um snapshot');
assertV2((int)$db->query('SELECT COUNT(*) FROM affiliate_financial_ledger')->fetchColumn() === 1, 'um crédito no ledger');
assertV2(abs((float)$db->query('SELECT gross_amount FROM affiliate_commissions')->fetchColumn() - 89.90) < 0.001, 'gross elegível');
assertV2(abs((float)$db->query('SELECT original_gross_amount FROM affiliate_commissions')->fetchColumn() - 99.90) < 0.001, 'original bruto preservado');
assertV2(abs((float)$db->query('SELECT amount FROM affiliate_financial_ledger')->fetchColumn() - 17.98) < 0.001, 'crédito de 20% da base elegível');

$second = validV2Payload();
$second['eventId'] = 'evt-v2-1-replayed';
$db->beginTransaction();
$duplicate = ap_partners_handle_financial_v2($db, $second);
$db->commit();
assertV2($duplicate['duplicate'] === true, 'segundo evento para mesmo paymentId deve ser duplicado');
assertV2((int)$db->query('SELECT COUNT(*) FROM affiliate_financial_ledger')->fetchColumn() === 1, 'ledger não duplica crédito');

// VPS/Nuvem Dedicada usa a categoria hosting e gera comissão recorrente mensal de 20%.
$vpsDb = buildV2Db();
$vps = validV2Payload();
$vps['eventId'] = 'evt-vps-monthly';
$vps['paymentId'] = 'pay-vps-monthly';
$vps['subscriptionId'] = 'sub-vps-monthly';
$vps['planId'] = 'vps_managed_monthly';
$vps['category'] = 'hosting';
$vps['billingCycle'] = 'monthly';
$vpsDb->beginTransaction();
ap_partners_handle_financial_v2($vpsDb, $vps);
$vpsDb->commit();
assertV2((int)$vpsDb->query('SELECT commission_rate_bps FROM affiliate_commissions')->fetchColumn() === 2000, 'VPS mensal aplica 20%');
assertV2(abs((float)$vpsDb->query('SELECT amount FROM affiliate_financial_ledger')->fetchColumn() - 17.98) < 0.001, 'VPS mensal credita 20% da base elegível');

// Categorias pontuais: Website 20% e custom 15%, sem recorrência.
foreach ([['website', 2000, 20.00], ['custom', 1500, 15.00]] as [$category, $rateBps, $expected]) {
    $pointDb = buildV2Db();
    $point = validV2Payload();
    $point['eventId'] = 'evt-point-' . $category;
    $point['paymentId'] = 'pay-point-' . $category;
    $point['subscriptionId'] = '';
    $point['planId'] = $category . '_project';
    $point['category'] = $category;
    $point['billingCycle'] = 'one_time';
    $point['originalAmount'] = 100.00;
    $point['eligibleAmount'] = 100.00;
    $point['amount'] = 100.00;
    $point['commissionRateBps'] = $rateBps;
    $pointDb->beginTransaction();
    ap_partners_handle_financial_v2($pointDb, $point);
    $pointDb->commit();
    assertV2(abs((float)$pointDb->query('SELECT amount FROM affiliate_financial_ledger')->fetchColumn() - $expected) < 0.001, $category . ' pontual aplica taxa correta');
}

$invalid = validV2Payload();
$invalid['eventId'] = 'evt-v2-invalid-rate';
$invalid['commissionRateBps'] = 2500;
$db->beginTransaction();
try {
    ap_partners_handle_financial_v2($db, $invalid);
    throw new RuntimeException('taxa incompatível deveria falhar');
} catch (InvalidArgumentException $expected) {
    $db->rollBack();
}

$conflict = validV2Payload();
$conflict['eventId'] = 'evt-v2-conflict';
$conflict['eligibleAmount'] = 80.00;
$conflict['amount'] = 80.00;
$db->beginTransaction();
try {
    ap_partners_handle_financial_v2($db, $conflict);
    throw new RuntimeException('conflito de paymentId deveria falhar');
} catch (DomainException $expected) {
    $db->rollBack();
}

$db->exec("UPDATE affiliates SET status = 'suspended' WHERE id = 1");
$inactive = validV2Payload();
$inactive['eventId'] = 'evt-v2-inactive';
$inactive['paymentId'] = 'pay-v2-inactive';
$db->beginTransaction();
try {
    ap_partners_handle_financial_v2($db, $inactive);
    throw new RuntimeException('afiliado suspenso não deve receber crédito');
} catch (DomainException $expected) {
    $db->rollBack();
}


// Reembolso parcial cumulativo: apenas a diferença gera nova reversão.
$refundDb = buildV2Db();
$refundDb->beginTransaction();
$refundCredit = validV2Payload();
$refundCredit['eligibleAmount'] = 99.90;
$refundCredit['amount'] = 99.90;
ap_partners_handle_financial_v2($refundDb, $refundCredit);
$refundDb->commit();
$refund = [
  'schemaVersion' => 2, 'eventId' => 'evt-refund-1',
  'eventType' => 'PAYMENT_PARTIALLY_REFUNDED', 'paymentId' => 'pay-v2-1',
  'currency' => 'BRL', 'refundEvidence' => 'present', 'cumulativeRefundedAmount' => 20.00,
];
$refundDb->beginTransaction();
$partial = ap_partners_handle_financial_v2($refundDb, $refund);
$refundDb->commit();
assertV2(abs($partial['deltaCommission'] - 4.00) < 0.001, 'reversão parcial de 20%');
assertV2(abs((float)$refundDb->query("SELECT amount FROM affiliate_financial_ledger WHERE entry_type='refund_reversal'")->fetchColumn() + 4.00) < 0.001, 'ledger registra reversão negativa');
$refund['eventId'] = 'evt-refund-2';
$refund['cumulativeRefundedAmount'] = 35.00;
$refundDb->beginTransaction();
$next = ap_partners_handle_financial_v2($refundDb, $refund);
$refundDb->commit();
assertV2(abs($next['deltaCommission'] - 3.00) < 0.001, 'segunda conciliação calcula somente delta');
assertV2((int)$refundDb->query("SELECT COUNT(*) FROM affiliate_financial_ledger WHERE entry_type='refund_reversal'")->fetchColumn() === 2, 'dois deltas distintos no ledger');
$refund['eventId'] = 'evt-refund-replay';
$refundDb->beginTransaction();
$replay = ap_partners_handle_financial_v2($refundDb, $refund);
$refundDb->commit();
assertV2($replay['delta'] === 0.0, 'mesmo acumulado não gera nova reversão');
assertV2((int)$refundDb->query("SELECT COUNT(*) FROM affiliate_financial_ledger WHERE entry_type='refund_reversal'")->fetchColumn() === 2, 'reentrega cumulativa não duplica ledger');

// Chargeback: abertura reserva; DISPUTE_LOST não reverte; DONE converte a reserva em débito.
$cbDb = buildV2Db();
$cbDb->beginTransaction();
$cbCredit = validV2Payload();
$cbCredit['eligibleAmount'] = 99.90;
$cbCredit['amount'] = 99.90;
ap_partners_handle_financial_v2($cbDb, $cbCredit);
$cbDb->commit();
$cb = [
  'schemaVersion' => 2, 'eventId' => 'evt-cb-open', 'eventType' => 'PAYMENT_CHARGEBACK_REQUESTED',
  'paymentId' => 'pay-v2-1', 'chargebackId' => 'cb-1', 'chargebackState' => 'opened',
  'chargebackAmount' => 25.00, 'currency' => 'BRL',
];
$cbDb->beginTransaction();
$opened = ap_partners_handle_financial_v2($cbDb, $cb);
$cbDb->commit();
assertV2(abs($opened['reserved'] - 5.00) < 0.001, 'abertura reserva proporcional');
assertV2(abs((float)$cbDb->query("SELECT reserved_amount FROM affiliate_commissions")->fetchColumn() - 5.00) < 0.001, 'reserva fica segregada na comissão');
assertV2((int)$cbDb->query("SELECT COUNT(*) FROM affiliate_financial_ledger WHERE entry_type='chargeback_reversal'")->fetchColumn() === 0, 'abertura não reverte comissão');

$cb['eventId'] = 'evt-cb-lost';
$cb['eventType'] = 'PAYMENT_CHARGEBACK_DISPUTE';
$cb['chargebackState'] = 'debit_pending';
$cbDb->beginTransaction();
$lost = ap_partners_handle_financial_v2($cbDb, $cb);
$cbDb->commit();
assertV2($lost['debited'] === false, 'DISPUTE_LOST não é débito efetivo');
assertV2((int)$cbDb->query("SELECT COUNT(*) FROM affiliate_financial_ledger WHERE entry_type='chargeback_reversal'")->fetchColumn() === 0, 'DISPUTE_LOST não gera reversão');

$cb['eventId'] = 'evt-cb-done';
$cb['chargebackState'] = 'debited';
$cbDb->beginTransaction();
$debited = ap_partners_handle_financial_v2($cbDb, $cb);
$cbDb->commit();
assertV2(abs($debited['reversedAmount'] - 5.00) < 0.001, 'DONE converte reserva em débito');
assertV2(abs((float)$cbDb->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE entry_type IN ('chargeback_reserve','chargeback_release','chargeback_reversal')")->fetchColumn() + 5.00) < 0.001, 'saldo líquido do chargeback é uma única reversão');
assertV2(abs((float)$cbDb->query("SELECT reserved_amount FROM affiliate_commissions")->fetchColumn()) < 0.001, 'reserva baixada após débito');

// Mesmo chargeback.id pode atingir parcelas diferentes: a chave inclui paymentId.
$multiDb = buildV2Db();
$multiDb->beginTransaction();
ap_partners_handle_financial_v2($multiDb, $cbCredit);
$multiDb->commit();
$secondInstallment = validV2Payload();
$secondInstallment['eventId'] = 'evt-v2-installment-2';
$secondInstallment['paymentId'] = 'pay-v2-installment-2';
$secondInstallment['eligibleAmount'] = 99.90;
$secondInstallment['amount'] = 99.90;
$multiDb->beginTransaction();
ap_partners_handle_financial_v2($multiDb, $secondInstallment);
$multiDb->commit();
$sharedChargeback = $cb;
$sharedChargeback['eventId'] = 'evt-cb-shared-payment-1';
$sharedChargeback['chargebackId'] = 'cb-shared-installments';
$sharedChargeback['chargebackState'] = 'opened';
$multiDb->beginTransaction();
ap_partners_handle_financial_v2($multiDb, $sharedChargeback);
$multiDb->commit();
$sharedChargeback['eventId'] = 'evt-cb-shared-payment-2';
$sharedChargeback['paymentId'] = 'pay-v2-installment-2';
$multiDb->beginTransaction();
ap_partners_handle_financial_v2($multiDb, $sharedChargeback);
$multiDb->commit();
assertV2((int)$multiDb->query("SELECT COUNT(*) FROM affiliate_disputes WHERE dispute_reference LIKE '%cb-shared-installments'")->fetchColumn() === 2, 'mesmo chargebackId em parcelas distintas cria disputas independentes');
assertV2(abs((float)$multiDb->query("SELECT SUM(reserved_amount) FROM affiliate_commissions")->fetchColumn() - 10.00) < 0.001, 'reservas das parcelas são segregadas');


// Disputas simultâneas da mesma comissão não podem reservar acima do crédito.
$capDb = buildV2Db();
$capDb->beginTransaction();
ap_partners_handle_financial_v2($capDb, $cbCredit);
$capDb->commit();
$cap = $cb;
$cap['eventId'] = 'evt-cb-cap-1';
$cap['chargebackId'] = 'cb-cap-1';
$cap['chargebackAmount'] = 75.00;
$cap['chargebackState'] = 'opened';
$capDb->beginTransaction();
ap_partners_handle_financial_v2($capDb, $cap);
$capDb->commit();
$cap['eventId'] = 'evt-cb-cap-2';
$cap['chargebackId'] = 'cb-cap-2';
$capDb->beginTransaction();
ap_partners_handle_financial_v2($capDb, $cap);
$capDb->commit();
assertV2(abs((float)$capDb->query("SELECT reserved_amount FROM affiliate_commissions")->fetchColumn() - 19.98) < 0.001, 'reservas agregadas nunca excedem a comissão');


// Reembolso parcial anterior reduz o saldo disponível para reserva/débito de chargeback.
$crossDb = buildV2Db();
$crossDb->beginTransaction();
ap_partners_handle_financial_v2($crossDb, $cbCredit);
$crossDb->commit();
$crossRefund = [
  'schemaVersion' => 2, 'eventId' => 'evt-cross-refund',
  'eventType' => 'PAYMENT_PARTIALLY_REFUNDED', 'paymentId' => 'pay-v2-1',
  'currency' => 'BRL', 'refundEvidence' => 'present', 'cumulativeRefundedAmount' => 89.90,
];
$crossDb->beginTransaction();
ap_partners_handle_financial_v2($crossDb, $crossRefund);
$crossDb->commit();
$crossCb = $cb;
$crossCb['eventId'] = 'evt-cross-cb-open';
$crossCb['chargebackId'] = 'cb-after-refund';
$crossCb['chargebackAmount'] = 49.95;
$crossCb['chargebackState'] = 'opened';
$crossDb->beginTransaction();
$crossOpen = ap_partners_handle_financial_v2($crossDb, $crossCb);
$crossDb->commit();
assertV2(abs($crossOpen['reserved'] - 2.00) < 0.001, 'reserva fica limitada à comissão remanescente após refund');
$crossCb['eventId'] = 'evt-cross-cb-done';
$crossCb['eventType'] = 'PAYMENT_CHARGEBACK_DISPUTE';
$crossCb['chargebackState'] = 'debited';
$crossDb->beginTransaction();
$crossDone = ap_partners_handle_financial_v2($crossDb, $crossCb);
$crossDb->commit();
assertV2(abs($crossDone['reversedAmount'] - 2.00) < 0.001, 'débito de chargeback não ultrapassa comissão remanescente');
assertV2(abs((float)$crossDb->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE commission_id = 1")->fetchColumn()) < 0.001, 'refund e chargeback combinados não geram reversão excedente');


// Refund depois do payout gera compensação, que é amortizada por créditos futuros.
$compDb = buildV2Db();
$compCredit = validV2Payload();
$compCredit['eligibleAmount'] = 99.90;
$compCredit['amount'] = 99.90;
$compDb->beginTransaction();
ap_partners_handle_financial_v2($compDb, $compCredit);
$compDb->commit();
ap_finance_ledger_append($compDb, [
    'affiliate_id' => 1, 'commission_id' => 1, 'entry_type' => 'payout',
    'amount' => -19.98, 'source_type' => 'test_payout', 'source_reference' => 'comp-test-payout-1',
    'effective_at' => '2026-12-17T12:00:00Z', 'operator' => 'test', 'note' => 'Payout simulado para teste.',
]);
$compDb->exec("UPDATE affiliate_commissions SET status = 'paid', payout_id = 77 WHERE id = 1");
$paidRefund = [
    'schemaVersion' => 2, 'eventId' => 'evt-paid-refund-1',
    'eventType' => 'PAYMENT_PARTIALLY_REFUNDED', 'paymentId' => 'pay-v2-1',
    'currency' => 'BRL', 'refundEvidence' => 'present', 'cumulativeRefundedAmount' => 49.95,
];
$compDb->beginTransaction();
$paidRefundResult = ap_partners_handle_financial_v2($compDb, $paidRefund);
$compDb->commit();
assertV2(abs($paidRefundResult['deltaCommission'] - 9.99) < 0.001, 'refund posterior ao payout calcula ajuste negativo correto');
assertV2(abs(ap_finance_compensation_balance($compDb, 1) + 9.99) < 0.001, 'refund pós-payout cria saldo de compensação sem juros');
assertV2((int)$compDb->query("SELECT COUNT(*) FROM affiliate_financial_ledger WHERE commission_id = 1 AND entry_type = 'refund_reversal'")->fetchColumn() === 0, 'refund pós-payout não duplica reversão na comissão liquidada');

$futureCredit = validV2Payload();
$futureCredit['eventId'] = 'evt-v2-future-credit';
$futureCredit['paymentId'] = 'pay-v2-future-credit';
$futureCredit['eligibleAmount'] = 99.90;
$futureCredit['amount'] = 99.90;
$compDb->beginTransaction();
ap_partners_handle_financial_v2($compDb, $futureCredit);
$compDb->commit();
assertV2(abs(ap_finance_compensation_balance($compDb, 1)) < 0.001, 'novo crédito amortiza integralmente a compensação anterior');
$futureCommissionBalance = (float)$compDb->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE commission_id = 2")->fetchColumn();
assertV2(abs($futureCommissionBalance - 9.99) < 0.001, 'novo crédito fica disponível somente após abatimento da compensação');
$futureCandidates = ap_partners_payout_candidates($compDb, 1, '2026-12-31T23:59:59');
assertV2(count($futureCandidates) === 1 && abs($futureCandidates[0]['available_amount'] - 9.99) < 0.001, 'payout futuro usa o saldo líquido após compensação');
$compSummary = ap_partners_commission_dashboard_summary($compDb, 1);
assertV2(abs($compSummary['paid_commission'] - 19.98) < 0.001, 'painel preserva histórico do payout mesmo após ajuste posterior');
assertV2(abs($compSummary['compensation_debt']) < 0.001, 'painel zera saldo de compensação após amortização');
$refundAfterOffset = [
    'schemaVersion' => 2, 'eventId' => 'evt-refund-after-offset',
    'eventType' => 'PAYMENT_PARTIALLY_REFUNDED', 'paymentId' => 'pay-v2-future-credit',
    'currency' => 'BRL', 'refundEvidence' => 'present', 'cumulativeRefundedAmount' => 49.95,
];
$compDb->beginTransaction();
ap_partners_handle_financial_v2($compDb, $refundAfterOffset);
$compDb->commit();
$balanceAfterRefund = (float)$compDb->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE commission_id = 2")->fetchColumn();
assertV2(abs($balanceAfterRefund) < 0.001, 'refund posterior à compensação não reverte além do saldo remanescente');
$refundAfterOffset['eventId'] = 'evt-refund-after-offset-2';
$refundAfterOffset['cumulativeRefundedAmount'] = 79.92;
$compDb->beginTransaction();
ap_partners_handle_financial_v2($compDb, $refundAfterOffset);
$compDb->commit();
$balanceAfterSecondRefund = (float)$compDb->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE commission_id = 2")->fetchColumn();
assertV2($balanceAfterSecondRefund >= -0.001, 'refund cumulativo subsequente não cria saldo artificialmente negativo');


// Dívida criada após payout também amortiza comissões pendentes já existentes.
$existingPendingDb = buildV2Db();
$existingPaid = validV2Payload();
$existingPaid['eligibleAmount'] = 99.90;
$existingPaid['amount'] = 99.90;
$existingPendingDb->beginTransaction();
ap_partners_handle_financial_v2($existingPendingDb, $existingPaid);
$existingPendingDb->commit();
$existingPending = validV2Payload();
$existingPending['eventId'] = 'evt-existing-pending';
$existingPending['paymentId'] = 'pay-existing-pending';
$existingPendingDb->beginTransaction();
ap_partners_handle_financial_v2($existingPendingDb, $existingPending);
$existingPendingDb->commit();
ap_finance_ledger_append($existingPendingDb, [
    'affiliate_id' => 1, 'commission_id' => 1, 'entry_type' => 'payout',
    'amount' => -19.98, 'source_type' => 'test_payout', 'source_reference' => 'existing-pending-payout',
    'effective_at' => '2026-12-17T12:00:00Z', 'operator' => 'test', 'note' => 'Payout simulado.',
]);
$existingPendingDb->exec("UPDATE affiliate_commissions SET status = 'paid', payout_id = 88 WHERE id = 1");
$existingPaidRefund = $paidRefund;
$existingPaidRefund['eventId'] = 'evt-existing-paid-refund';
$existingPendingDb->beginTransaction();
ap_partners_handle_financial_v2($existingPendingDb, $existingPaidRefund);
$existingPendingDb->commit();
$existingPendingBalance = (float)$existingPendingDb->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE commission_id = 2")->fetchColumn();
assertV2(abs($existingPendingBalance - 7.99) < 0.001, 'compensação também abate comissão pendente já existente');
assertV2(abs(ap_finance_compensation_balance($existingPendingDb, 1)) < 0.001, 'saldo de compensação é baixado após alocação em comissão existente');


// Refund concorrente com reserva de chargeback ativa é rejeitado sem mutação.
$overlapDb = buildV2Db();
$overlapDb->beginTransaction();
ap_partners_handle_financial_v2($overlapDb, $cbCredit);
$overlapDb->commit();
$overlapOpen = [
    'schemaVersion' => 2, 'eventId' => 'evt-overlap-cb-open',
    'eventType' => 'PAYMENT_CHARGEBACK_REQUESTED', 'paymentId' => 'pay-v2-1',
    'chargebackId' => 'cb-overlap', 'chargebackState' => 'opened',
    'chargebackAmount' => 25.00, 'currency' => 'BRL',
];
$overlapDb->beginTransaction();
ap_partners_handle_financial_v2($overlapDb, $overlapOpen);
$overlapDb->commit();
$overlapRefund = [
    'schemaVersion' => 2, 'eventId' => 'evt-overlap-refund',
    'eventType' => 'PAYMENT_PARTIALLY_REFUNDED', 'paymentId' => 'pay-v2-1',
    'currency' => 'BRL', 'refundEvidence' => 'present', 'cumulativeRefundedAmount' => 49.95,
];
$overlapRejected = false;
$overlapDb->beginTransaction();
try {
    ap_partners_handle_financial_v2($overlapDb, $overlapRefund);
    $overlapDb->commit();
} catch (DomainException $error) {
    $overlapDb->rollBack();
    $overlapRejected = true;
}
assertV2($overlapRejected, 'refund durante chargeback aberto é rejeitado para conciliação manual');
assertV2((float)$overlapDb->query("SELECT cumulative_refunded_amount FROM affiliate_commissions WHERE id = 1")->fetchColumn() === 0.0, 'refund concorrente não altera acumulado');
assertV2((int)$overlapDb->query("SELECT COUNT(*) FROM affiliate_financial_ledger WHERE commission_id = 1 AND entry_type IN ('refund_reversal','compensation')")->fetchColumn() === 0, 'refund concorrente não grava débito parcial');

// Refund após payout parcial divide a reversão entre saldo não pago e compensação.
$partialRefundDb = buildV2Db();
$partialRefundDb->beginTransaction();
ap_partners_handle_financial_v2($partialRefundDb, $cbCredit);
$partialRefundDb->commit();
ap_finance_ledger_append($partialRefundDb, [
    'affiliate_id' => 1, 'commission_id' => 1, 'entry_type' => 'payout',
    'amount' => -14.98, 'source_type' => 'test_payout', 'source_reference' => 'partial-refund-payout',
    'effective_at' => '2026-12-17T12:00:00Z', 'operator' => 'test', 'note' => 'Payout parcial.',
]);
$partialRefundDb->exec("UPDATE affiliate_commissions SET payout_id = 102 WHERE id = 1");
$partialRefundEvent = [
    'schemaVersion' => 2, 'eventId' => 'evt-partial-refund-after-payout',
    'eventType' => 'PAYMENT_PARTIALLY_REFUNDED', 'paymentId' => 'pay-v2-1',
    'currency' => 'BRL', 'refundEvidence' => 'present', 'cumulativeRefundedAmount' => 49.95,
];
$partialRefundDb->beginTransaction();
$partialRefundResult = ap_partners_handle_financial_v2($partialRefundDb, $partialRefundEvent);
$partialRefundDb->commit();
assertV2(abs($partialRefundResult['deltaCommission'] - 9.99) < 0.001, 'refund após payout parcial calcula reversão total do delta');
assertV2(abs((float)$partialRefundDb->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE commission_id = 1 AND entry_type = 'refund_reversal'")->fetchColumn() + 5.00) < 0.001, 'refund primeiro consome saldo não pago');
assertV2(abs(ap_finance_compensation_balance($partialRefundDb, 1) + 4.99) < 0.001, 'somente a parcela já paga vira compensação');
$partialRefundFuture = validV2Payload();
$partialRefundFuture['eventId'] = 'evt-partial-refund-future';
$partialRefundFuture['paymentId'] = 'pay-partial-refund-future';
$partialRefundDb->beginTransaction();
ap_partners_handle_financial_v2($partialRefundDb, $partialRefundFuture);
$partialRefundDb->commit();
$partialRefundFutureBalance = (float)$partialRefundDb->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE commission_id = 2")->fetchColumn();
assertV2(abs($partialRefundFutureBalance - 12.99) < 0.001, 'crédito futuro amortiza apenas a parcela compensável do refund');

// Payout parcial paga a parcela incontroversa e mantém apenas a disputa reservada.
$partialPaidDb = buildV2Db();
$partialPaidDb->beginTransaction();
ap_partners_handle_financial_v2($partialPaidDb, $cbCredit);
$partialPaidDb->commit();
$partialOpen = [
    'schemaVersion' => 2, 'eventId' => 'evt-partial-payout-cb-open',
    'eventType' => 'PAYMENT_CHARGEBACK_REQUESTED', 'paymentId' => 'pay-v2-1',
    'chargebackId' => 'cb-partial-payout', 'chargebackState' => 'opened',
    'chargebackAmount' => 25.00, 'currency' => 'BRL',
];
$partialPaidDb->beginTransaction();
ap_partners_handle_financial_v2($partialPaidDb, $partialOpen);
$partialPaidDb->commit();
$partialCandidates = ap_partners_payout_candidates($partialPaidDb, 1, '2026-12-31T23:59:59');
assertV2(count($partialCandidates) === 1 && abs($partialCandidates[0]['available_amount'] - 14.98) < 0.001, 'payout pode pagar parcela incontroversa enquanto reserva permanece');
ap_finance_ledger_append($partialPaidDb, [
    'affiliate_id' => 1, 'commission_id' => 1, 'entry_type' => 'payout',
    'amount' => -14.98, 'source_type' => 'test_payout', 'source_reference' => 'partial-undisputed-payout',
    'effective_at' => '2026-12-17T12:00:00Z', 'operator' => 'test', 'note' => 'Payout parcial da parcela incontroversa.',
]);
$partialPaidDb->exec("UPDATE affiliate_commissions SET payout_id = 101 WHERE id = 1");
$partialOpen['eventId'] = 'evt-partial-payout-cb-done';
$partialOpen['eventType'] = 'PAYMENT_CHARGEBACK_DISPUTE';
$partialOpen['chargebackState'] = 'debited';
$partialPaidDb->beginTransaction();
$partialDone = ap_partners_handle_financial_v2($partialPaidDb, $partialOpen);
$partialPaidDb->commit();
assertV2(abs($partialDone['reversedAmount'] - 5.00) < 0.001, 'chargeback posterior ao payout parcial debita a reserva');
assertV2(abs(ap_finance_compensation_balance($partialPaidDb, 1)) < 0.001, 'parcela reservada não gera dívida quando ainda não foi paga');
assertV2((string)$partialPaidDb->query("SELECT status FROM affiliate_commissions WHERE id = 1")->fetchColumn() === 'paid', 'comissão fica liquidada após payout incontroverso e débito da reserva');
assertV2((int)$partialPaidDb->query("SELECT COUNT(*) FROM affiliate_financial_ledger WHERE entry_type = 'compensation_debt'")->fetchColumn() === 0, 'chargeback pré-payout não gera compensação indevida');

// Chargeback debitado depois do payout gera compensação futura, não saldo negativo perdido.
$paidCbDb = buildV2Db();
$paidCbCredit = $cbCredit;
$paidCbDb->beginTransaction();
ap_partners_handle_financial_v2($paidCbDb, $paidCbCredit);
$paidCbDb->commit();
ap_finance_ledger_append($paidCbDb, [
    'affiliate_id' => 1, 'commission_id' => 1, 'entry_type' => 'payout',
    'amount' => -19.98, 'source_type' => 'test_payout', 'source_reference' => 'paid-cb-payout',
    'effective_at' => '2026-12-17T12:00:00Z', 'operator' => 'test', 'note' => 'Payout simulado.',
]);
$paidCbDb->exec("UPDATE affiliate_commissions SET status = 'paid', payout_id = 99 WHERE id = 1");
$paidCb = $cb;
$paidCb['eventId'] = 'evt-paid-cb-open';
$paidCb['chargebackId'] = 'cb-paid-after-payout';
$paidCb['eventType'] = 'PAYMENT_CHARGEBACK_REQUESTED';
$paidCb['chargebackState'] = 'opened';
$paidCbDb->beginTransaction();
ap_partners_handle_financial_v2($paidCbDb, $paidCb);
$paidCbDb->commit();
$paidCb['eventId'] = 'evt-paid-cb-done';
$paidCb['eventType'] = 'PAYMENT_CHARGEBACK_DISPUTE';
$paidCb['chargebackState'] = 'debited';
$paidCbDb->beginTransaction();
$paidCbResult = ap_partners_handle_financial_v2($paidCbDb, $paidCb);
$paidCbDb->commit();
assertV2(abs($paidCbResult['reversedAmount'] - 5.00) < 0.001, 'chargeback pós-payout calcula débito efetivo');
assertV2(abs(ap_finance_compensation_balance($paidCbDb, 1) + 5.00) < 0.001, 'chargeback pós-payout cria dívida de compensação');
assertV2((int)$paidCbDb->query("SELECT COUNT(*) FROM affiliate_financial_ledger WHERE commission_id = 1 AND entry_type = 'chargeback_reversal'")->fetchColumn() === 0, 'chargeback pós-payout usa compensation em vez de duplicar reversão');

$paidCbFuture = validV2Payload();
$paidCbFuture['eventId'] = 'evt-paid-cb-future-credit';
$paidCbFuture['paymentId'] = 'pay-paid-cb-future';
$paidCbDb->beginTransaction();
ap_partners_handle_financial_v2($paidCbDb, $paidCbFuture);
$paidCbDb->commit();
$paidCbFutureBalance = (float)$paidCbDb->query("SELECT SUM(amount) FROM affiliate_financial_ledger WHERE commission_id = 2")->fetchColumn();
assertV2(abs($paidCbFutureBalance - 12.98) < 0.001, 'crédito futuro amortiza chargeback debitado após payout');
assertV2(abs(ap_finance_compensation_balance($paidCbDb, 1)) < 0.001, 'dívida de chargeback fica quitada após amortização');


$wonDb = buildV2Db();
$wonDb->beginTransaction();
ap_partners_handle_financial_v2($wonDb, $cbCredit);
$wonDb->commit();
$won = $cb;
$won['eventId'] = 'evt-cb-won-waiting';
$won['chargebackId'] = 'cb-2';
$won['chargebackState'] = 'won_pending_reversal';
$wonDb->beginTransaction();
ap_partners_handle_financial_v2($wonDb, $won);
$wonDb->commit();
$won['eventId'] = 'evt-cb-recovered';
$won['eventType'] = 'PAYMENT_RECEIVED';
$won['chargebackState'] = 'released';
$wonDb->beginTransaction();
$released = ap_partners_handle_financial_v2($wonDb, $won);
$wonDb->commit();
assertV2(abs($released['released'] - 5.00) < 0.001, 'recuperação confirmada libera reserva');
assertV2(abs((float)$wonDb->query("SELECT reserved_amount FROM affiliate_commissions")->fetchColumn()) < 0.001, 'reserva zerada após recuperação');

$pending = $refund;
$pending['eventId'] = 'evt-refund-no-evidence';
$pending['refundEvidence'] = 'missing';
$refundDb->beginTransaction();
try {
    ap_partners_handle_financial_v2($refundDb, $pending);
    throw new RuntimeException('ausência de evidência deve falhar fechado');
} catch (InvalidArgumentException $expected) {
    $refundDb->rollBack();
}
$regression = $refund;
$regression['eventId'] = 'evt-refund-regression';
$regression['cumulativeRefundedAmount'] = 10.00;
$refundDb->beginTransaction();
try {
    ap_partners_handle_financial_v2($refundDb, $regression);
    throw new RuntimeException('regressão cumulativa deve falhar');
} catch (DomainException $expected) {
    $refundDb->rollBack();
}
$full = $refund;
$full['eventId'] = 'evt-refund-full';
$full['eventType'] = 'PAYMENT_REFUNDED';
$full['cumulativeRefundedAmount'] = 99.90;
$refundDb->beginTransaction();
$fullResult = ap_partners_handle_financial_v2($refundDb, $full);
$refundDb->commit();
assertV2(abs($fullResult['deltaCommission'] - 12.98) < 0.001, 'reembolso integral reverte comissão remanescente');
assertV2((string)$refundDb->query("SELECT status FROM affiliate_commissions WHERE asaas_payment_id='pay-v2-1'")->fetchColumn() === 'reversed', 'reembolso integral marca comissão reversed; status=' . (string)$refundDb->query("SELECT status FROM affiliate_commissions WHERE asaas_payment_id='pay-v2-1'")->fetchColumn());

echo json_encode([
  'v2_credit_and_snapshot_atomic' => 'PASS',
  'eligible_base_commission' => 'PASS',
  'payment_idempotency' => 'PASS',
  'rate_validation' => 'PASS',
  'payment_identity_conflict' => 'PASS',
  'inactive_affiliate_fail_closed' => 'PASS',
  'cumulative_partial_refund_delta' => 'PASS',
  'refund_idempotency' => 'PASS',
  'missing_refund_evidence_fail_closed' => 'PASS',
  'cumulative_regression_fail_closed' => 'PASS',
  'full_refund_reverses_remaining_commission' => 'PASS',
  'chargeback_open_reserves_only' => 'PASS',
  'dispute_lost_is_not_debit' => 'PASS',
  'chargeback_done_converts_reserve_once' => 'PASS',
  'confirmed_recovery_releases_reserve' => 'PASS',
  'same_chargeback_id_separate_installments' => 'PASS',
  'aggregate_reservation_cap' => 'PASS',
  'refund_chargeback_no_double_reversal' => 'PASS',
  'post_payout_refund_creates_compensation' => 'PASS',
  'future_credit_amortizes_compensation' => 'PASS',
  'payout_and_dashboard_use_compensated_balance' => 'PASS',
  'existing_pending_commission_amortizes_compensation' => 'PASS',
  'post_payout_chargeback_creates_compensation' => 'PASS',
  'refund_after_compensation_is_capped_to_remaining_balance' => 'PASS',
  'partial_payout_preserves_only_disputed_reserve' => 'PASS',
  'partial_payout_refund_splits_paid_and_unpaid_parts' => 'PASS',
  'refund_during_open_chargeback_fails_closed' => 'PASS',
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
