<?php
declare(strict_types=1);

require_once __DIR__ . '/partners-finance.php';

/**
 * Retorna comissões pendentes com saldo financeiro líquido positivo; reservas
 * já foram abatidas do ledger, então somente a parcela incontroversa é elegível. Para registros legados sem ledger, usa commission_amount;
 * o crédito de abertura é materializado no ledger quando o payout é confirmado.
 */
function ap_partners_payout_candidates(PDO $pdo, int $affiliateId, string $cutoff): array {
    $stmt = $pdo->prepare("SELECT c.id, c.commission_amount, COALESCE(c.reserved_amount, 0) AS reserved_amount,
        CASE
          WHEN EXISTS (SELECT 1 FROM affiliate_financial_ledger l WHERE l.commission_id = c.id)
          THEN COALESCE((SELECT ROUND(SUM(l.amount), 2) FROM affiliate_financial_ledger l WHERE l.commission_id = c.id), 0)
          ELSE c.commission_amount
        END AS available_amount
      FROM affiliate_commissions c
      WHERE c.affiliate_id = :affiliate_id
        AND c.status = 'pending'
        AND c.paid_at <= :cutoff
      ORDER BY c.paid_at, c.id");
    $stmt->execute([':affiliate_id' => $affiliateId, ':cutoff' => $cutoff]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $eligible = [];
    foreach ($rows as $row) {
        $available = ap_finance_money($row['available_amount']);
        if ($available < -0.001) {
            throw new DomainException('Comissão com saldo financeiro negativo; payout bloqueado para conciliação manual.');
        }
        if ($available <= 0.001) continue;
        $row['available_amount'] = $available;
        $eligible[] = $row;
    }
    return $eligible;
}

/**
 * Registra no ledger o crédito de abertura para comissão histórica sem ledger
 * e, em seguida, o débito do payout. Deve ser chamado dentro da transação que
 * cria o lote e marca as comissões como pagas.
 */
function ap_partners_append_payout_ledger(PDO $pdo, int $affiliateId, int $payoutId, int $transferId, array $commissions): void {
    foreach ($commissions as $commission) {
        $commissionId = (int)$commission['id'];
        $available = ap_finance_money($commission['available_amount']);
        if ($commissionId <= 0 || $available <= 0) {
            throw new InvalidArgumentException('Comissão inválida para lançamento de payout.');
        }

        $exists = $pdo->prepare('SELECT COUNT(*) FROM affiliate_financial_ledger WHERE commission_id = :id');
        $exists->execute([':id' => $commissionId]);
        if ((int)$exists->fetchColumn() === 0) {
            ap_finance_ledger_append($pdo, [
                'affiliate_id' => $affiliateId,
                'commission_id' => $commissionId,
                'entry_type' => 'commission_credit',
                'amount' => $available,
                'source_type' => 'legacy_opening_balance',
                'source_reference' => 'partners:commission:' . $commissionId . ':opening_credit',
                'effective_at' => date('c'),
                'operator' => 'system',
                'note' => 'Saldo de comissão legado reconhecido no ledger na primeira liquidação.',
            ]);
        }

        $item = $pdo->prepare('INSERT INTO affiliate_payout_items (transfer_id, payout_id, commission_id, amount, created_at) VALUES (:transfer, :payout, :commission, :amount, :created)');
        $item->execute([
            ':transfer' => $transferId, ':payout' => $payoutId, ':commission' => $commissionId,
            ':amount' => $available, ':created' => date('c'),
        ]);
        if ($item->rowCount() !== 1) {
            throw new DomainException('Item de payout duplicado; conciliação necessária.');
        }

        $inserted = ap_finance_ledger_append($pdo, [
            'affiliate_id' => $affiliateId,
            'commission_id' => $commissionId,
            'entry_type' => 'payout',
            'amount' => -$available,
            'source_type' => 'affiliate_payout',
            'source_reference' => 'partners:payout:' . $payoutId . ':transfer:' . $transferId . ':commission:' . $commissionId,
            'effective_at' => date('c'),
            'operator' => 'system',
            'note' => 'Baixa financeira da comissão no lote Pix #' . $payoutId . '.',
        ]);
        if (!$inserted) {
            throw new DomainException('Lançamento de payout já existe; conciliação necessária antes de repetir a baixa.');
        }
    }
}


/**
 * Resumo financeiro do painel: separa saldo disponível, saldo retido por
 * disputa, reserva efetiva e valor realmente pago. O ledger prevalece sobre
 * commission_amount; registros legados sem ledger usam o valor histórico.
 */
function ap_partners_commission_dashboard_summary(PDO $pdo, int $affiliateId): array {
    $stmt = $pdo->prepare("SELECT c.id, c.status, c.payout_id, c.commission_amount,
        COALESCE(c.reserved_amount, 0) AS reserved_amount,
        COUNT(l.id) AS ledger_entries,
        COALESCE(SUM(l.amount), 0) AS ledger_balance,
        COALESCE(SUM(CASE WHEN l.entry_type = 'payout' THEN -l.amount ELSE 0 END), 0) AS paid_from_ledger
      FROM affiliate_commissions c
      LEFT JOIN affiliate_financial_ledger l ON l.commission_id = c.id
      WHERE c.affiliate_id = :affiliate
      GROUP BY c.id");
    $stmt->execute([':affiliate' => $affiliateId]);
    $summary = [
        'conversions' => 0,
        'pending_commission' => 0.0,
        'blocked_commission' => 0.0,
        'reserved_commission' => 0.0,
        'paid_commission' => 0.0,
        'compensation_debt' => 0.0,
        'reversed_conversions' => 0,
        'negative_pending_balance' => 0.0,
    ];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $status = (string)$row['status'];
        $commission = ap_finance_money($row['commission_amount']);
        $balance = (int)$row['ledger_entries'] > 0
            ? ap_finance_money($row['ledger_balance'])
            : $commission;
        $reserved = ap_finance_money($row['reserved_amount']);

        if (in_array($status, ['pending', 'paid'], true)) $summary['conversions']++;
        if ($status === 'reversed') $summary['reversed_conversions']++;
        if ($reserved > 0.001) $summary['reserved_commission'] += $reserved;

        if ($status === 'pending') {
            if ($balance < -0.001) {
                $summary['negative_pending_balance'] += abs($balance);
            } else {
                $summary['pending_commission'] += max(0.0, $balance);
                if ($reserved > 0.001) $summary['blocked_commission'] += $reserved;
            }
        } elseif ($status === 'paid' || $row['payout_id'] !== null) {
            $paid = (int)$row['ledger_entries'] > 0 && (float)$row['paid_from_ledger'] > 0
                ? ap_finance_money($row['paid_from_ledger'])
                : $commission;
            $summary['paid_commission'] += $paid;
        }
    }
    $summary['compensation_debt'] = max(0.0, -ap_finance_compensation_balance($pdo, $affiliateId));
    foreach (['pending_commission', 'blocked_commission', 'reserved_commission', 'paid_commission', 'negative_pending_balance', 'compensation_debt'] as $key) {
        $summary[$key] = round($summary[$key], 2);
    }
    return $summary;
}

function ap_partners_pix_key_is_valid(string $type, string $key): bool {
    $type = strtolower(trim($type));
    $key = trim($key);
    if ($key === '' || strlen($key) > 200) return false;

    if ($type === 'email') return filter_var($key, FILTER_VALIDATE_EMAIL) !== false;
    if ($type === 'random') {
        return preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $key) === 1;
    }

    $digits = preg_replace('/\D+/', '', $key);
    if ($type === 'phone') {
        $length = strlen($digits);
        return ($length === 10 || $length === 11 || (($length === 12 || $length === 13) && substr($digits, 0, 2) === '55'));
    }

    if ($type === 'cpf') {
        if (strlen($digits) !== 11 || preg_match('/^(\d)\1{10}$/', $digits)) return false;
        for ($position = 9; $position <= 10; $position++) {
            $sum = 0;
            for ($i = 0; $i < $position; $i++) $sum += (int)$digits[$i] * (($position + 1) - $i);
            $digit = ($sum * 10) % 11;
            if ($digit === 10) $digit = 0;
            if ($digit !== (int)$digits[$position]) return false;
        }
        return true;
    }

    if ($type === 'cnpj') {
        if (strlen($digits) !== 14 || preg_match('/^(\d)\1{13}$/', $digits)) return false;
        $weights = [[5,4,3,2,9,8,7,6,5,4,3,2],[6,5,4,3,2,9,8,7,6,5,4,3,2]];
        for ($position = 12; $position <= 13; $position++) {
            $sum = 0;
            foreach ($weights[$position - 12] as $i => $weight) $sum += (int)$digits[$i] * $weight;
            $remainder = $sum % 11;
            $digit = $remainder < 2 ? 0 : 11 - $remainder;
            if ($digit !== (int)$digits[$position]) return false;
        }
        return true;
    }

    return false;
}
