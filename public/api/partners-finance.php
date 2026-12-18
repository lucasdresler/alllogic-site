<?php
declare(strict_types=1);

/**
 * Cálculos e operações append-only do razão financeiro AllLogic Partners v1.1.
 * As operações de escrita exigem transação do chamador e nunca alteram
 * lançamentos existentes; o webhook legado não consome o contrato v2.
 */
function ap_finance_money($value): float {
    if (!is_numeric($value) || !is_finite((float)$value)) {
        throw new InvalidArgumentException('Valor monetário inválido.');
    }
    return round((float)$value, 2, PHP_ROUND_HALF_UP);
}

function ap_finance_refund_delta($originalGross, $cumulativeDone, $previouslyReconciled): float {
    $original = ap_finance_money($originalGross);
    $current = ap_finance_money($cumulativeDone);
    $previous = ap_finance_money($previouslyReconciled);
    if ($original <= 0 || $current < 0 || $previous < 0 || $current > $original || $previous > $original) {
        throw new InvalidArgumentException('Totais de estorno fora dos limites da cobrança original.');
    }
    if ($current < $previous) {
        throw new DomainException('Total cumulativo DONE regrediu; exige conciliação manual.');
    }
    return round($current - $previous, 2);
}

function ap_finance_commission_for_amount($eligibleAmount, int $rateBps): float {
    $amount = ap_finance_money($eligibleAmount);
    if ($amount < 0 || $rateBps < 1 || $rateBps > 10000) {
        throw new InvalidArgumentException('Base elegível ou taxa inválida.');
    }
    return round($amount * $rateBps / 10000, 2, PHP_ROUND_HALF_UP);
}

function ap_finance_chargeback_reserve($originalGross, $commissionAmount, $alreadyReserved, $affectedGross): float {
    $original = ap_finance_money($originalGross);
    $commission = ap_finance_money($commissionAmount);
    $reserved = ap_finance_money($alreadyReserved);
    $affected = ap_finance_money($affectedGross);
    if ($original <= 0 || $commission < 0 || $reserved < 0 || $affected < 0 || $affected > $original || $reserved > $commission) {
        throw new InvalidArgumentException('Valores de disputa fora dos limites da cobrança.');
    }
    $targetReserve = round($commission * ($affected / $original), 2, PHP_ROUND_HALF_UP);
    return max(0.0, min(round($commission - $reserved, 2), round($targetReserve - $reserved, 2)));
}

function ap_finance_chargeback_release($commissionAmount, $currentlyReserved, $affectedGross, $originalGross): float {
    $commission = ap_finance_money($commissionAmount);
    $reserved = ap_finance_money($currentlyReserved);
    if ($reserved < 0 || $reserved > $commission) throw new InvalidArgumentException('Reserva atual fora dos limites da comissão.');
    $target = ap_finance_chargeback_reserve($originalGross, $commission, 0, $affectedGross);
    return min($reserved, $target);
}

function ap_finance_ledger_append(PDO $pdo, array $entry): bool {
    $required = ['affiliate_id', 'commission_id', 'entry_type', 'amount', 'source_type', 'source_reference', 'effective_at', 'operator', 'note'];
    foreach ($required as $key) {
        if (!array_key_exists($key, $entry)) throw new InvalidArgumentException('Campo de ledger ausente: ' . $key);
    }
    $amount = ap_finance_money($entry['amount']);
    if ($amount == 0.0) throw new InvalidArgumentException('Lançamento de ledger não pode ser zero.');
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO affiliate_financial_ledger
        (affiliate_id, commission_id, entry_type, amount, source_type, source_reference, effective_at, created_at, operator, note)
        VALUES (:affiliate, :commission, :type, :amount, :source_type, :source_reference, :effective, :created, :operator, :note)");
    $stmt->execute([
        ':affiliate' => (int)$entry['affiliate_id'],
        ':commission' => $entry['commission_id'] !== null ? (int)$entry['commission_id'] : null,
        ':type' => (string)$entry['entry_type'],
        ':amount' => $amount,
        ':source_type' => (string)$entry['source_type'],
        ':source_reference' => (string)$entry['source_reference'],
        ':effective' => (string)$entry['effective_at'],
        ':created' => date('c'),
        ':operator' => (string)$entry['operator'],
        ':note' => (string)$entry['note'],
    ]);
    return $stmt->rowCount() === 1;
}

/**
 * Saldo de compensação é a soma de todos os lançamentos compensation do
 * afiliado. Valores negativos não expiram e não recebem juros.
 */
function ap_finance_compensation_balance(PDO $pdo, int $affiliateId): float {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM affiliate_financial_ledger
        WHERE affiliate_id = :affiliate AND entry_type = 'compensation'
          AND source_type IN ('compensation_debt', 'compensation_settlement')");
    $stmt->execute([':affiliate' => $affiliateId]);
    return ap_finance_money($stmt->fetchColumn());
}

/**
 * Compensa débitos anteriores usando o saldo disponível das comissões
 * pendentes em ordem cronológica. Reservas já estão abatidas do saldo do ledger.
 * A baixa é de dupla entrada: crédito no saldo de
 * compensação do afiliado e débito vinculado à comissão que absorve o ajuste.
 * Deve ser executada dentro da transação do evento chamador.
 */
function ap_finance_compensation_allocate_pending(
    PDO $pdo,
    int $affiliateId,
    string $sourceReference,
    string $operator = 'system'
): float {
    if ($affiliateId <= 0 || trim($sourceReference) === '') {
        throw new InvalidArgumentException('Referência inválida para compensação.');
    }

    $pending = $pdo->prepare("SELECT id, commission_amount FROM affiliate_commissions
        WHERE affiliate_id = :affiliate AND status = 'pending'
        ORDER BY paid_at, id");
    $pending->execute([':affiliate' => $affiliateId]);
    $allocatedTotal = 0.0;

    foreach ($pending->fetchAll(PDO::FETCH_ASSOC) as $commission) {
        $commissionId = (int)$commission['id'];
        $ledger = $pdo->prepare('SELECT COUNT(*), COALESCE(SUM(amount), 0) FROM affiliate_financial_ledger WHERE commission_id = :id');
        $ledger->execute([':id' => $commissionId]);
        $ledgerState = $ledger->fetch(PDO::FETCH_NUM);

        if ((int)$ledgerState[0] === 0) {
            $openingCredit = ap_finance_money($commission['commission_amount']);
            if ($openingCredit <= 0) continue;
            ap_finance_ledger_append($pdo, [
                'affiliate_id' => $affiliateId,
                'commission_id' => $commissionId,
                'entry_type' => 'commission_credit',
                'amount' => $openingCredit,
                'source_type' => 'legacy_opening_balance',
                'source_reference' => 'partners:commission:' . $commissionId . ':opening_credit',
                'effective_at' => date('c'),
                'operator' => 'system',
                'note' => 'Saldo legado reconhecido antes da aplicação de compensação.',
            ]);
            $available = $openingCredit;
        } else {
            $available = ap_finance_money($ledgerState[1]);
        }
        if ($available <= 0.001) continue;

        // A dívida já reduz o ledger da comissão que a originou; não a alocamos
        // novamente nela. A amortização migra o saldo para outra comissão futura.
        $ownDebt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM affiliate_financial_ledger
            WHERE commission_id = :commission AND entry_type = 'compensation'
              AND source_type IN ('compensation_debt', 'compensation_settlement')");
        $ownDebt->execute([':commission' => $commissionId]);
        if (ap_finance_money($ownDebt->fetchColumn()) < -0.001) continue;

        $debts = $pdo->prepare("SELECT commission_id, MIN(id) AS first_entry, SUM(amount) AS balance
            FROM affiliate_financial_ledger
            WHERE affiliate_id = :affiliate AND entry_type = 'compensation'
              AND source_type IN ('compensation_debt', 'compensation_settlement')
              AND commission_id IS NOT NULL
            GROUP BY commission_id
            HAVING SUM(amount) < -0.001
            ORDER BY first_entry");
        $debts->execute([':affiliate' => $affiliateId]);
        foreach ($debts->fetchAll(PDO::FETCH_ASSOC) as $debt) {
            if ($available <= 0.001) break;
            $debtCommissionId = (int)$debt['commission_id'];
            if ($debtCommissionId === $commissionId) continue;
            $debtAmount = abs(ap_finance_money($debt['balance']));
            $offset = min($available, $debtAmount);
            if ($offset <= 0.001) continue;

            $allocationKey = 'partners:compensation:' . hash('sha256', $sourceReference . ':' . $debtCommissionId . ':' . $commissionId);
            $released = ap_finance_ledger_append($pdo, [
                'affiliate_id' => $affiliateId,
                'commission_id' => $debtCommissionId,
                'entry_type' => 'compensation',
                'amount' => $offset,
                'source_type' => 'compensation_settlement',
                'source_reference' => $allocationKey . ':release',
                'effective_at' => date('c'),
                'operator' => $operator,
                'note' => 'Saldo negativo anterior amortizado por crédito futuro do afiliado.',
            ]);
            $applied = ap_finance_ledger_append($pdo, [
                'affiliate_id' => $affiliateId,
                'commission_id' => $commissionId,
                'entry_type' => 'compensation',
                'amount' => -$offset,
                'source_type' => 'compensation_allocation',
                'source_reference' => $allocationKey . ':apply',
                'effective_at' => date('c'),
                'operator' => $operator,
                'note' => 'Parcela da comissão utilizada para amortizar saldo negativo anterior.',
            ]);
            if (!$released || !$applied) {
                throw new DomainException('Compensação parcialmente registrada; transação deve ser revertida e conciliada.');
            }
            $available = round($available - $offset, 2);
            $allocatedTotal += $offset;
        }
    }

    return round($allocatedTotal, 2);
}
