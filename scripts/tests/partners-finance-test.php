<?php
declare(strict_types=1);
require_once __DIR__ . '/../../public/api/partners-finance.php';

function sameMoney(float $expected, float $actual, string $label): void {
    if (abs($expected - $actual) > 0.00001) throw new RuntimeException($label . ': esperado ' . $expected . ', obtido ' . $actual);
}
function mustThrow(callable $fn, string $class, string $label): void {
    try { $fn(); } catch (Throwable $error) {
        if ($error instanceof $class) return;
        throw new RuntimeException($label . ': exceção inesperada ' . get_class($error));
    }
    throw new RuntimeException($label . ': deveria falhar');
}

sameMoney(25.00, ap_finance_refund_delta(100, 25, 0), 'primeiro estorno parcial');
sameMoney(15.00, ap_finance_refund_delta(100, 40, 25), 'estorno incremental');
sameMoney(0.00, ap_finance_refund_delta(100, 40, 40), 'reenvio sem efeito');
sameMoney(60.00, ap_finance_refund_delta(100, 100, 40), 'estorno integral incremental');
mustThrow(static function (): void { ap_finance_refund_delta(100, 101, 0); }, InvalidArgumentException::class, 'estorno maior que cobrança');
mustThrow(static function (): void { ap_finance_refund_delta(100, 20, 30); }, DomainException::class, 'regressão de total conciliado');
sameMoney(5.00, ap_finance_commission_for_amount(25, 2000), 'comissão proporcional SaaS');
sameMoney(3.75, ap_finance_commission_for_amount(25, 1500), 'comissão proporcional custom 15%');
sameMoney(5.00, ap_finance_chargeback_reserve(100, 20, 0, 25), 'reserva parcial chargeback');
sameMoney(0.00, ap_finance_chargeback_reserve(100, 20, 5, 25), 'reserva repetida idempotente');
sameMoney(15.00, ap_finance_chargeback_reserve(100, 20, 5, 100), 'reserva cumulativa restante');
sameMoney(5.00, ap_finance_chargeback_release(20, 5, 25, 100), 'liberação de disputa vencida');
sameMoney(0.00, ap_finance_chargeback_release(20, 0, 25, 100), 'liberação sem reserva');

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE affiliate_financial_ledger (id INTEGER PRIMARY KEY, affiliate_id INTEGER, commission_id INTEGER, entry_type TEXT, amount NUMERIC, source_type TEXT, source_reference TEXT, effective_at TEXT, created_at TEXT, operator TEXT, note TEXT, UNIQUE(source_type, source_reference))");
$entry = ['affiliate_id' => 1, 'commission_id' => 7, 'entry_type' => 'commission_credit', 'amount' => 20, 'source_type' => 'asaas_event', 'source_reference' => 'evt-credit-1', 'effective_at' => date('c'), 'operator' => 'system', 'note' => 'Crédito de teste'];
if (!ap_finance_ledger_append($db, $entry)) throw new RuntimeException('primeiro lançamento deveria inserir');
if (ap_finance_ledger_append($db, $entry)) throw new RuntimeException('duplicata de ledger deveria ser ignorada');
sameMoney(20.00, (float)$db->query('SELECT SUM(amount) FROM affiliate_financial_ledger')->fetchColumn(), 'saldo reproduzido pelo ledger');


echo json_encode([
    'partial_refund_incremental' => 'PASS',
    'duplicate_refund_no_effect' => 'PASS',
    'full_refund_incremental' => 'PASS',
    'refund_bounds' => 'PASS',
    'refund_cumulative_regression_fails_closed' => 'PASS',
    'commission_proration' => 'PASS',
    'chargeback_reservation' => 'PASS',
    'chargeback_cumulative_reservation' => 'PASS',
    'chargeback_release' => 'PASS',
    'ledger_append_only_idempotent_source' => 'PASS',
    'ledger_balance_reproducible' => 'PASS',
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
