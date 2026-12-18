<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/partners-cli-bootstrap.php';
$apiDirectory = alllogic_partners_cli_api_directory();
require_once $apiDirectory . '/partners-common.php';
require_once $apiDirectory . '/partners-payout.php';

function usage(): void {
    fwrite(STDERR, "Uso:\n  php settle-commissions.php report AAAA-MM [DATA_FECHAMENTO]\n  php settle-commissions.php show CODIGO_AFILIADO\n  php settle-commissions.php pay AAAA-MM CODIGO_AFILIADO REFERENCIA_PIX [DATA_FECHAMENTO]\n  php settle-commissions.php report-final AAAA-MM [DATA_FECHAMENTO]\n  php settle-commissions.php final AAAA-MM CODIGO_AFILIADO REFERENCIA_PIX [DATA_FECHAMENTO]\n\nA ação final exige conta encerrada e confirma com LIQUIDAR-FINAL. Informe a data real do último dia útil bancário quando houver feriado; sem ela, usa-se o último dia de segunda a sexta. A baixa só deve ser executada depois que a transferência Pix estiver concluída.\n");
    exit(2);
}

function periodEnd(string $period, ?string $explicitDate = null): string {
    $month = DateTimeImmutable::createFromFormat('!Y-m-d', $period . '-01');
    if (!$month || $month->format('Y-m') !== $period) usage();
    if ($explicitDate !== null) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $explicitDate);
        if (!$date || $date->format('Y-m-d') !== $explicitDate || $date->format('Y-m') !== $period || (int)$date->format('N') > 5) usage();
    } else {
        $date = $month->modify('last day of this month');
        while ((int)$date->format('N') > 5) $date = $date->modify('-1 day');
    }
    return $date->format('Y-m-d') . 'T23:59:59';
}

if ($argc < 3) usage();
$action = $argv[1];
$period = $argv[2];

try {
    $pdo = ap_bootstrap(false);
    if ($action === 'report' && ($argc === 3 || $argc === 4)) {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) usage();
        $cutoff = periodEnd($period, $argv[3] ?? null);
        $affiliates = $pdo->query("SELECT id, code, name, pix_type FROM affiliates WHERE status <> 'closed' ORDER BY name COLLATE NOCASE")->fetchAll(PDO::FETCH_ASSOC);
        $rows = [];
        foreach ($affiliates as $affiliateRow) {
            $candidates = ap_partners_payout_candidates($pdo, (int)$affiliateRow['id'], $cutoff);
            $amount = round(array_sum(array_column($candidates, 'available_amount')), 2);
            if ($amount >= 100) {
                $rows[] = [
                    'code' => $affiliateRow['code'], 'name' => $affiliateRow['name'],
                    'pix_type' => $affiliateRow['pix_type'], 'commission_count' => count($candidates),
                    'amount' => $amount,
                ];
            }
        }
        if (!$rows) {
            fwrite(STDOUT, "Nenhum afiliado atingiu o saldo mínimo de R$ 100,00 até o fechamento {$period}.\n");
            exit(0);
        }
        fwrite(STDOUT, "Fechamento {$period} — saldos pendentes elegíveis (Pix manual):\n\n");
        foreach ($rows as $row) {
            fwrite(STDOUT, sprintf("%-14s | %-28s | %3d comissões | R$ %s | chave Pix: %s\n",
                $row['code'], substr($row['name'], 0, 28), (int)$row['commission_count'],
                number_format((float)$row['amount'], 2, ',', '.'), $row['pix_type']));
        }
        exit(0);
    }

    if ($action === 'report-final' && ($argc === 3 || $argc === 4)) {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) usage();
        $cutoff = periodEnd($period, $argv[3] ?? null);
        $closed = $pdo->query("SELECT id, code, name, pix_type FROM affiliates WHERE status = 'closed' AND closed_at IS NOT NULL AND TRIM(COALESCE(close_reason, '')) <> '' ORDER BY name COLLATE NOCASE")->fetchAll(PDO::FETCH_ASSOC);
        $rows = [];
        foreach ($closed as $affiliateRow) {
            $candidates = ap_partners_payout_candidates($pdo, (int)$affiliateRow['id'], $cutoff);
            $amount = round(array_sum(array_column($candidates, 'available_amount')), 2);
            if ($amount > 0.001) $rows[] = [
                'code' => $affiliateRow['code'], 'name' => $affiliateRow['name'],
                'pix_type' => $affiliateRow['pix_type'], 'commission_count' => count($candidates), 'amount' => $amount,
            ];
        }
        if (!$rows) {
            fwrite(STDOUT, "Nenhum saldo residual incontroverso disponível para liquidação final em {$period}.\n");
            exit(0);
        }
        fwrite(STDOUT, "Liquidação final — contas encerradas, parcelas incontroversas (sem mínimo de R$ 100):\n\n");
        foreach ($rows as $row) {
            fwrite(STDOUT, sprintf("%-14s | %-28s | %3d comissões | R$ %s | chave Pix: %s\n",
                $row['code'], substr($row['name'], 0, 28), (int)$row['commission_count'],
                number_format((float)$row['amount'], 2, ',', '.'), $row['pix_type']));
        }
        exit(0);
    }

    if ($action === 'show' && $argc === 3) {
        $code = strtoupper(trim($period));
        if (!preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $code)) usage();
        $stmt = $pdo->prepare('SELECT code, name, email, pix_type, pix_key, status FROM affiliates WHERE code = :code LIMIT 1');
        $stmt->execute([':code' => $code]);
        $affiliate = $stmt->fetch();
        if (!$affiliate) throw new RuntimeException('Afiliado não encontrado.');
        fwrite(STDOUT, "Dados para conferência manual do Pix (uso restrito ao operador):\n");
        fwrite(STDOUT, "Código: {$affiliate['code']}\nNome: {$affiliate['name']}\nE-mail: {$affiliate['email']}\nTipo da chave: {$affiliate['pix_type']}\nChave Pix: {$affiliate['pix_key']}\nStatus: {$affiliate['status']}\n");
        exit(0);
    }

    if (!preg_match('/^\\d{4}-(0[1-9]|1[0-2])$/', $period)) usage();
    if (!in_array($action, ['pay', 'final'], true) || !in_array($argc, [5, 6], true)) usage();
    $cutoff = periodEnd($period, $argv[5] ?? null);
    $code = strtoupper(trim($argv[3]));
    $pixReference = trim($argv[4]);
    if (!preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $code) || $pixReference === '' || strlen($pixReference) > 180) usage();

    $affiliateQuery = $pdo->prepare('SELECT id, name, status, closed_at, close_reason, pix_type, pix_key FROM affiliates WHERE code = :code LIMIT 1');
    $affiliateQuery->execute([':code' => $code]);
    $affiliate = $affiliateQuery->fetch(PDO::FETCH_ASSOC);
    if (!$affiliate) throw new RuntimeException('Afiliado não encontrado.');
    if (!ap_partners_pix_key_is_valid((string)$affiliate['pix_type'], (string)$affiliate['pix_key'])) {
        throw new RuntimeException('Chave Pix cadastrada inválida; saldo preservado. Corrija os dados cadastrais antes de transferir.');
    }
    if ($action === 'final' && ((string)$affiliate['status'] !== 'closed' || empty($affiliate['closed_at']))) {
        throw new RuntimeException('Liquidação final exige encerramento administrativo registrado da conta.');
    }
    if ($action === 'pay' && (string)$affiliate['status'] === 'closed') {
        throw new RuntimeException('Conta encerrada; utilize a ação final para liquidar somente o saldo residual.');
    }

    $pdo->exec('BEGIN IMMEDIATE');
    $immediateTransactionOpen = true;
    try {
        $commissions = ap_partners_payout_candidates($pdo, (int)$affiliate['id'], $cutoff);
        $count = count($commissions);
        $amount = round(array_sum(array_map(static fn(array $row): float => (float)$row['available_amount'], $commissions)), 2);
        if ($count === 0 || $amount <= 0.001) throw new RuntimeException('Nenhum saldo financeiro positivo e incontroverso disponível.');
        if ($action === 'pay' && $amount < 100) throw new RuntimeException('Saldo pendente inferior a R$ 100,00; use a liquidação final somente após encerramento da conta.');

        $confirmationToken = $action === 'final' ? 'LIQUIDAR-FINAL' : 'PAGO';
        $operationLabel = $action === 'final' ? 'LIQUIDAÇÃO FINAL' : 'PAYOUT MENSAL';
        fwrite(STDOUT, sprintf("%s\nAfiliado: %s (%s)\nPeríodo de fechamento: %s (até %s)\nComissões: %d\nValor incontroverso: R$ %s\nParcela reservada que permanecerá bloqueada: R$ %s\nTipo da chave Pix: %s\nReferência Pix: %s\n\nConfirme que a transferência Pix já foi concluída. Digite %s: ",
            $operationLabel, $affiliate['name'], $code, $period, substr($cutoff, 0, 10), $count,
            number_format($amount, 2, ',', '.'),
            number_format(array_sum(array_map(static fn(array $row): float => (float)$row['reserved_amount'], $commissions)), 2, ',', '.'),
            $affiliate['pix_type'], $pixReference, $confirmationToken));
        $confirmation = trim((string)fgets(STDIN));
        if ($confirmation !== $confirmationToken) throw new RuntimeException('Operação cancelada; nenhuma comissão foi alterada.');

        $now = date('c');
        $batchQuery = $pdo->prepare('SELECT id FROM affiliate_payouts WHERE affiliate_id = :affiliate AND period = :period LIMIT 1');
        $batchQuery->execute([':affiliate' => (int)$affiliate['id'], ':period' => $period]);
        $payoutId = (int)$batchQuery->fetchColumn();
        if ($payoutId <= 0) {
            $createBatch = $pdo->prepare("INSERT INTO affiliate_payouts
                (affiliate_id, period, closing_date, amount, commission_count, pix_reference, paid_at, created_at)
                VALUES (?, ?, ?, 0, 0, 'MULTIPLOS', ?, ?)");
            $createBatch->execute([(int)$affiliate['id'], $period, substr($cutoff, 0, 10), $now, $now]);
            $payoutId = (int)$pdo->lastInsertId();
        }

        $transfer = $pdo->prepare('INSERT INTO affiliate_payout_transfers (payout_id, affiliate_id, amount, pix_reference, operator, paid_at, created_at) VALUES (:payout, :affiliate, :amount, :reference, :operator, :paid, :created)');
        $transfer->execute([
            ':payout' => $payoutId, ':affiliate' => (int)$affiliate['id'], ':amount' => $amount,
            ':reference' => $pixReference, ':operator' => (string)(getenv('ALLLOGIC_PARTNERS_PAYOUT_OPERATOR') ?: 'cli'),
            ':paid' => $now, ':created' => $now,
        ]);
        $transferId = (int)$pdo->lastInsertId();

        ap_partners_append_payout_ledger($pdo, (int)$affiliate['id'], $payoutId, $transferId, $commissions);

        $batchSummary = $pdo->prepare("SELECT ROUND(COALESCE(SUM(t.amount), 0), 2) AS amount,
                COUNT(DISTINCT i.commission_id) AS commission_count,
                COUNT(DISTINCT t.id) AS transfer_count,
                MAX(t.paid_at) AS paid_at
            FROM affiliate_payout_transfers t
            LEFT JOIN affiliate_payout_items i ON i.transfer_id = t.id
            WHERE t.payout_id = :payout");
        $batchSummary->execute([':payout' => $payoutId]);
        $summary = $batchSummary->fetch(PDO::FETCH_ASSOC);
        $lastReference = $pdo->prepare('SELECT pix_reference FROM affiliate_payout_transfers WHERE payout_id = :payout ORDER BY id DESC LIMIT 1');
        $lastReference->execute([':payout' => $payoutId]);
        $referenceSummary = (int)$summary['transfer_count'] > 1 ? 'MULTIPLOS' : (string)$lastReference->fetchColumn();
        $updateBatch = $pdo->prepare('UPDATE affiliate_payouts SET amount = :amount, commission_count = :count, pix_reference = :reference, paid_at = :paid WHERE id = :id');
        $updateBatch->execute([
            ':amount' => (float)$summary['amount'], ':count' => (int)$summary['commission_count'],
            ':reference' => $referenceSummary, ':paid' => (string)$summary['paid_at'], ':id' => $payoutId,
        ]);

        $ids = array_map(static fn(array $row): int => (int)$row['id'], $commissions);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $update = $pdo->prepare("UPDATE affiliate_commissions
            SET payout_id = ?,
                status = CASE
                    WHEN COALESCE(reserved_amount, 0) <= 0.00001
                     AND COALESCE((SELECT SUM(l.amount) FROM affiliate_financial_ledger l WHERE l.commission_id = affiliate_commissions.id), 0) <= 0.001
                    THEN 'paid' ELSE 'pending' END
            WHERE status = 'pending' AND id IN ({$placeholders})");
        $update->execute(array_merge([$payoutId], $ids));
        $verify = $pdo->prepare("SELECT COUNT(*) FROM affiliate_commissions WHERE id IN ({$placeholders}) AND payout_id = ? AND status IN ('pending','paid')");
        $verify->execute(array_merge($ids, [$payoutId]));
        if ((int)$verify->fetchColumn() !== $count) throw new RuntimeException('A quantidade de comissões mudou durante a baixa; operação revertida.');

        $pdo->exec('COMMIT');
        $immediateTransactionOpen = false;
        fwrite(STDOUT, "Transferência registrada. Lote #{$payoutId}; transferência #{$transferId}; {$count} itens; R$ " . number_format($amount, 2, ',', '.') . ".\n");
    } catch (Throwable $error) {
        if ($immediateTransactionOpen) {
            try { $pdo->exec('ROLLBACK'); } catch (Throwable $rollbackError) { /* preserve original failure */ }
        }
        throw $error;
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Falha: ' . $error->getMessage() . "\n");
    exit(1);
}
