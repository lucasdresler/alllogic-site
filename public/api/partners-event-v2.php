<?php
declare(strict_types=1);
require_once __DIR__ . '/partners-finance.php';

/** Processa créditos v2 e conciliação cumulativa de reembolsos DONE. Chargebacks permanecem em fluxo separado. */
function ap_partners_handle_financial_v2(PDO $pdo, array $body): array {
    if (($body['schemaVersion'] ?? null) !== 2) {
        throw new InvalidArgumentException('Versão do contrato financeiro não suportada.');
    }
    if (in_array(($body['eventType'] ?? ''), ['PAYMENT_PARTIALLY_REFUNDED', 'PAYMENT_REFUNDED'], true)) {
        return ap_partners_handle_refund_v2($pdo, $body);
    }
    if (in_array(($body['eventType'] ?? ''), ['PAYMENT_CHARGEBACK_REQUESTED', 'PAYMENT_CHARGEBACK_DISPUTE', 'PAYMENT_AWAITING_CHARGEBACK_REVERSAL', 'PAYMENT_RECEIVED'], true)
        && isset($body['chargebackId'])) {
        return ap_partners_handle_chargeback_v2($pdo, $body);
    }
    if (($body['eventType'] ?? '') !== 'PAYMENT_RECEIVED') {
        throw new InvalidArgumentException('Evento financeiro v2 não suportado.');
    }
    $eventId = trim((string)($body['eventId'] ?? ''));
    $paymentId = trim((string)($body['paymentId'] ?? ''));
    $subscriptionId = trim((string)($body['subscriptionId'] ?? ''));
    $code = strtoupper(trim((string)($body['affiliateCode'] ?? '')));
    $planId = trim((string)($body['planId'] ?? ''));
    $category = trim((string)($body['category'] ?? ''));
    $cycle = trim((string)($body['billingCycle'] ?? ''));
    $currency = strtoupper(trim((string)($body['currency'] ?? '')));
    $original = ap_finance_money($body['originalAmount'] ?? null);
    $eligible = ap_finance_money($body['eligibleAmount'] ?? null);
    $amount = ap_finance_money($body['amount'] ?? null);
    $rate = filter_var($body['commissionRateBps'] ?? null, FILTER_VALIDATE_INT);
    $paidAt = trim((string)($body['paidAt'] ?? ''));
    $sourceHash = strtolower(trim((string)($body['pricingSnapshotHash'] ?? '')));
    $installmentHash = strtolower(trim((string)($body['installmentSnapshotHash'] ?? '')));

    if ($eventId === '' || strlen($eventId) > 255 || $paymentId === '' || strlen($paymentId) > 100 ||
        !preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $code) || $planId === '' || strlen($planId) > 100 ||
        !in_array($category, ['saas', 'hosting', 'website', 'custom'], true) ||
        !in_array($cycle, ['monthly', 'yearly', 'one_time'], true) ||
        (($category === 'saas' || $category === 'hosting') && $cycle === 'one_time') ||
        (($category === 'website' || $category === 'custom') && $cycle !== 'one_time') ||
        $currency !== 'BRL' || $original <= 0 || $eligible <= 0 || $eligible > $original || $amount !== $eligible ||
        !in_array($rate, [1000, 1200, 1500], true) ||
        $rate !== ($category === 'saas' ? 1500 : ($category === 'hosting' ? 1200 : 1000)) ||
        !preg_match('/^[a-f0-9]{64}$/', $sourceHash) || !preg_match('/^[a-f0-9]{64}$/', $installmentHash) ||
        $paidAt === '' || strtotime($paidAt) === false) {
        throw new InvalidArgumentException('Dados financeiros v2 inválidos.');
    }

    $expectedCommission = ap_finance_commission_for_amount($eligible, (int)$rate);
    $affiliateStmt = $pdo->prepare("SELECT id FROM affiliates WHERE code = :code AND status = 'active' LIMIT 1");
    $affiliateStmt->execute([':code' => $code]);
    $affiliateId = $affiliateStmt->fetchColumn();
    if (!$affiliateId) throw new DomainException('Afiliado não está habilitado para novos créditos.');

    $receipt = $pdo->prepare('INSERT OR IGNORE INTO affiliate_event_receipts (event_id, event_type, received_at) VALUES (:event_id, :event_type, :received_at)');
    $receipt->execute([':event_id' => $eventId, ':event_type' => 'PAYMENT_RECEIVED', ':received_at' => date('c')]);
    if ($receipt->rowCount() === 0) return ['ok' => true, 'duplicate' => true];

    $sourceReference = 'asaas:payment:' . $paymentId . ':commission_credit:v2';
    $insert = $pdo->prepare('SELECT id, affiliate_id, plan_id, category, gross_amount, commission_rate_bps, commission_amount FROM affiliate_commissions WHERE asaas_payment_id = :payment_id LIMIT 1');
    $pdo->prepare("INSERT OR IGNORE INTO affiliate_commissions
        (affiliate_id, event_id, asaas_payment_id, asaas_subscription_id, plan_id, category,
         gross_amount, original_gross_amount, commission_rate_bps, commission_amount, status,
         paid_at, created_at, commission_source, source_reference)
        VALUES (:affiliate_id, :event_id, :payment_id, :subscription_id, :plan_id, :category,
         :eligible, :original, :rate, :commission, 'pending', :paid_at, :created_at, 'asaas_v2', :source_reference)")->execute([
        ':affiliate_id' => (int)$affiliateId, ':event_id' => $eventId, ':payment_id' => $paymentId,
        ':subscription_id' => $subscriptionId !== '' ? $subscriptionId : null, ':plan_id' => $planId,
        ':category' => $category, ':eligible' => $eligible, ':original' => $original, ':rate' => (int)$rate,
        ':commission' => $expectedCommission, ':paid_at' => date('c', strtotime($paidAt)),
        ':created_at' => date('c'), ':source_reference' => $sourceReference,
    ]);
    $insert->execute([':payment_id' => $paymentId]);
    $commission = $insert->fetch();
    if (!$commission || (int)$commission['affiliate_id'] !== (int)$affiliateId ||
        (string)$commission['plan_id'] !== $planId || (string)$commission['category'] !== $category ||
        abs((float)$commission['gross_amount'] - $eligible) > 0.00001 ||
        (int)$commission['commission_rate_bps'] !== (int)$rate ||
        abs((float)$commission['commission_amount'] - $expectedCommission) > 0.00001) {
        throw new DomainException('Conflito de identidade econômica para paymentId já registrado.');
    }
    $commissionId = (int)$commission['id'];

    $snapshot = $pdo->prepare("INSERT OR IGNORE INTO affiliate_payment_snapshots
        (asaas_payment_id, affiliate_id, affiliate_code, plan_id, category, billing_cycle,
         original_amount, eligible_amount, commission_rate_bps, commission_amount, currency,
         attribution_reference, schema_version, created_at)
        VALUES (:payment_id, :affiliate_id, :code, :plan_id, :category, :cycle,
         :original, :eligible, :rate, :commission, 'BRL', :attribution, 2, :created_at)");
    $snapshot->execute([
        ':payment_id' => $paymentId, ':affiliate_id' => (int)$affiliateId, ':code' => $code,
        ':plan_id' => $planId, ':category' => $category, ':cycle' => $cycle,
        ':original' => $original, ':eligible' => $eligible, ':rate' => (int)$rate,
        ':commission' => $expectedCommission, ':attribution' => $sourceHash . ':' . $installmentHash,
        ':created_at' => date('c'),
    ]);
    $snapshotCheck = $pdo->prepare('SELECT affiliate_id, plan_id, category, original_amount, eligible_amount, commission_rate_bps, attribution_reference FROM affiliate_payment_snapshots WHERE asaas_payment_id = :payment_id');
    $snapshotCheck->execute([':payment_id' => $paymentId]);
    $stored = $snapshotCheck->fetch();
    if (!$stored || (int)$stored['affiliate_id'] !== (int)$affiliateId || (string)$stored['plan_id'] !== $planId ||
        (string)$stored['category'] !== $category || abs((float)$stored['original_amount'] - $original) > 0.00001 ||
        abs((float)$stored['eligible_amount'] - $eligible) > 0.00001 || (int)$stored['commission_rate_bps'] !== (int)$rate ||
        (string)$stored['attribution_reference'] !== $sourceHash . ':' . $installmentHash) {
        throw new DomainException('Conflito com snapshot econômico já persistido.');
    }

    $creditInserted = ap_finance_ledger_append($pdo, [
        'affiliate_id' => (int)$affiliateId, 'commission_id' => $commissionId,
        'entry_type' => 'commission_credit', 'amount' => $expectedCommission,
        'source_type' => 'asaas_v2', 'source_reference' => $sourceReference,
        'effective_at' => date('c', strtotime($paidAt)), 'operator' => 'system',
        'note' => 'Crédito de comissão após liquidação confirmada e snapshot validado.',
    ]);
    if ($creditInserted) {
        ap_finance_compensation_allocate_pending(
            $pdo, (int)$affiliateId, $sourceReference, 'system'
        );
    }
    return $creditInserted
        ? ['ok' => true, 'recorded' => true, 'duplicate' => false]
        : ['ok' => true, 'recorded' => false, 'duplicate' => true];
}


/**
 * Concilia o total cumulativo de refunds DONE por paymentId.
 * O chamador deve envolver esta função em transação. PENDING/CANCELLED nunca
 * chegam como valor conciliado: o contrato exige refundEvidence=present.
 */
function ap_partners_handle_refund_v2(PDO $pdo, array $body): array {
    $eventId = trim((string)($body['eventId'] ?? ''));
    $eventType = trim((string)($body['eventType'] ?? ''));
    $paymentId = trim((string)($body['paymentId'] ?? ''));
    $currency = strtoupper(trim((string)($body['currency'] ?? '')));
    $evidence = (string)($body['refundEvidence'] ?? '');
    $cumulativeRaw = $body['cumulativeRefundedAmount'] ?? null;

    if ($eventId === '' || strlen($eventId) > 255 || $paymentId === '' || strlen($paymentId) > 100 ||
        !in_array($eventType, ['PAYMENT_PARTIALLY_REFUNDED', 'PAYMENT_REFUNDED'], true) ||
        $currency !== 'BRL' || $evidence !== 'present' || !is_numeric($cumulativeRaw)) {
        throw new InvalidArgumentException('Evidência cumulativa de reembolso ausente ou inválida.');
    }
    $cumulative = ap_finance_money($cumulativeRaw);
    if ($cumulative <= 0) throw new InvalidArgumentException('Total cumulativo DONE deve ser positivo.');

    $receipt = $pdo->prepare('INSERT OR IGNORE INTO affiliate_event_receipts (event_id, event_type, received_at) VALUES (:event_id, :event_type, :received_at)');
    $receipt->execute([':event_id' => $eventId, ':event_type' => $eventType, ':received_at' => date('c')]);
    if ($receipt->rowCount() === 0) return ['ok' => true, 'duplicate' => true];

    $lookup = $pdo->prepare("SELECT c.id AS commission_id, c.affiliate_id, c.gross_amount,
        c.original_gross_amount, c.commission_rate_bps, c.commission_amount,
        c.status, c.payout_id, COALESCE(c.reserved_amount, 0) AS reserved_amount,
        COALESCE(c.cumulative_refunded_amount, 0) AS cumulative_refunded_amount,
        s.original_amount, s.eligible_amount, s.commission_rate_bps AS snapshot_rate,
        s.currency
      FROM affiliate_commissions c
      INNER JOIN affiliate_payment_snapshots s ON s.asaas_payment_id = c.asaas_payment_id
      WHERE c.asaas_payment_id = :payment_id LIMIT 1");
    $lookup->execute([':payment_id' => $paymentId]);
    $row = $lookup->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new DomainException('Snapshot/comissão da cobrança não encontrado; reembolso exige conciliação manual.');

    $original = ap_finance_money($row['original_amount']);
    if (($eventType === 'PAYMENT_REFUNDED' && abs($cumulative - $original) > 0.001) ||
        ($eventType === 'PAYMENT_PARTIALLY_REFUNDED' && $cumulative >= $original)) {
        throw new DomainException('Tipo de evento não corresponde ao acumulado de reembolso informado.');
    }
    $eligible = ap_finance_money($row['eligible_amount']);
    $previous = ap_finance_money($row['cumulative_refunded_amount']);
    $commissionAmount = ap_finance_money($row['commission_amount']);
    $rate = (int)$row['commission_rate_bps'];
    if ($original <= 0 || $eligible <= 0 || $eligible > $original ||
        $currency !== strtoupper((string)$row['currency']) ||
        $rate !== (int)$row['snapshot_rate'] ||
        abs(ap_finance_money($row['original_gross_amount']) - $original) > 0.001) {
        throw new DomainException('Snapshot financeiro inconsistente; reembolso bloqueado.');
    }
    $deltaGross = ap_finance_refund_delta($original, $cumulative, $previous);
    if ($deltaGross <= 0) return ['ok' => true, 'recorded' => false, 'duplicate' => true, 'delta' => 0.0];

    // Sem discriminação por item, não presumimos que um reembolso parcial de
    // pacote misto atingiu proporcionalmente a parte comissionável.
    if ($cumulative < $original && abs($eligible - $original) > 0.001) {
        throw new DomainException('Reembolso parcial em base mista sem rateio por item; exige conciliação manual.');
    }

    $targetReversal = $cumulative >= $original
        ? $commissionAmount
        : ap_finance_commission_for_amount($cumulative, $rate);
    $alreadyReversed = ap_finance_commission_for_amount($previous, $rate);
    if ($previous >= $original) $alreadyReversed = $commissionAmount;
    $deltaCommission = round($targetReversal - $alreadyReversed, 2, PHP_ROUND_HALF_UP);
    if ($deltaCommission < 0 || $targetReversal > $commissionAmount + 0.001) {
        throw new DomainException('Reversão cumulativa incompatível com a comissão original.');
    }
    if ($deltaCommission > 0 && ap_finance_money($row['reserved_amount']) > 0.001) {
        throw new DomainException('Refund durante disputa de chargeback aberta exige conciliação manual; nenhuma baixa foi aplicada.');
    }
    $remainingStmt = $pdo->prepare("SELECT
        COALESCE(SUM(CASE WHEN entry_type IN ('refund_reversal', 'chargeback_reversal', 'compensation') THEN amount ELSE 0 END), 0) AS reversals,
        COALESCE(SUM(CASE WHEN entry_type = 'payout' THEN -amount ELSE 0 END), 0) AS paid
        FROM affiliate_financial_ledger WHERE commission_id = :commission");
    $remainingStmt->execute([':commission' => (int)$row['commission_id']]);
    $remainingState = $remainingStmt->fetch(PDO::FETCH_ASSOC);
    $remainingTotal = max(0.0, round($commissionAmount + ap_finance_money($remainingState['reversals']), 2));
    $deltaCommission = min($deltaCommission, $remainingTotal);
    $remainingUnpaid = max(0.0, round($remainingTotal - ap_finance_money($remainingState['paid']), 2));
    $unpaidDelta = min($deltaCommission, $remainingUnpaid);
    $compensationDelta = round($deltaCommission - $unpaidDelta, 2);
    $refundReference = 'asaas:payment:' . $paymentId . ':refund_cumulative:' . number_format($cumulative, 2, '.', '');

    if ($unpaidDelta > 0.001) {
        ap_finance_ledger_append($pdo, [
            'affiliate_id' => (int)$row['affiliate_id'],
            'commission_id' => (int)$row['commission_id'],
            'entry_type' => 'refund_reversal',
            'amount' => -$unpaidDelta,
            'source_type' => 'asaas_refund_v2',
            'source_reference' => $refundReference . ':unpaid',
            'effective_at' => date('c'),
            'operator' => 'system',
            'note' => 'Reversão de refund aplicada ao saldo de comissão ainda não pago.',
        ]);
    }
    if ($compensationDelta > 0.001) {
        ap_finance_ledger_append($pdo, [
            'affiliate_id' => (int)$row['affiliate_id'],
            'commission_id' => (int)$row['commission_id'],
            'entry_type' => 'compensation',
            'amount' => -$compensationDelta,
            'source_type' => 'compensation_debt',
            'source_reference' => $refundReference . ':compensation',
            'effective_at' => date('c'),
            'operator' => 'system',
            'note' => 'Refund posterior ao payout; ajuste negativo transferido para compensação futura sem juros ou expiração.',
        ]);
    }

    $update = $pdo->prepare('UPDATE affiliate_commissions SET cumulative_refunded_amount = :cumulative WHERE id = :id');
    $update->execute([':cumulative' => $cumulative, ':id' => (int)$row['commission_id']]);
    $isFull = $cumulative >= $original;
    if ($isFull) {
        $close = $pdo->prepare("UPDATE affiliate_commissions SET status = 'reversed',
            reversed_at = COALESCE(reversed_at, :now), reversal_event_id = COALESCE(reversal_event_id, :event_id)
            WHERE id = :id");
        $close->execute([':now' => date('c'), ':event_id' => $eventId, ':id' => (int)$row['commission_id']]);
    }
    ap_finance_compensation_allocate_pending(
        $pdo, (int)$row['affiliate_id'],
        'asaas:payment:' . $paymentId . ':refund-event:' . $eventId,
        'system'
    );

    return ['ok' => true, 'recorded' => true, 'deltaGross' => $deltaGross, 'deltaCommission' => $deltaCommission, 'cumulativeRefunded' => $cumulative];
}

/**
 * Processa estados de chargeback com reserva separada da perda financeira.
 * REQUESTED/IN_DISPUTE: reserva proporcional.
 * DISPUTE_LOST: apenas marca débito pendente; não reverte comissão.
 * DONE: confirma débito e reverte a comissão ainda não revertida.
 * REVERSED: libera reserva somente quando o evento confirmar recuperação.
 */
function ap_partners_handle_chargeback_v2(PDO $pdo, array $body): array {
    $eventId = trim((string)($body['eventId'] ?? ''));
    $eventType = trim((string)($body['eventType'] ?? ''));
    $paymentId = trim((string)($body['paymentId'] ?? ''));
    $chargebackId = trim((string)($body['chargebackId'] ?? ''));
    $state = trim((string)($body['chargebackState'] ?? 'unknown'));
    $currency = strtoupper(trim((string)($body['currency'] ?? '')));
    $affectedRaw = $body['chargebackAmount'] ?? null;
    if ($eventId === '' || strlen($eventId) > 255 || $paymentId === '' || strlen($paymentId) > 100 ||
        $chargebackId === '' || strlen($chargebackId) > 100 || $currency !== 'BRL' ||
        !in_array($eventType, ['PAYMENT_CHARGEBACK_REQUESTED', 'PAYMENT_CHARGEBACK_DISPUTE', 'PAYMENT_AWAITING_CHARGEBACK_REVERSAL', 'PAYMENT_RECEIVED'], true) ||
        !in_array($state, ['opened', 'debit_pending', 'won_pending_reversal', 'released', 'debited'], true) ||
        !is_numeric($affectedRaw)) {
        throw new InvalidArgumentException('Dados de chargeback v2 inválidos.');
    }
    $affected = ap_finance_money($affectedRaw);
    if ($affected <= 0) throw new InvalidArgumentException('Valor contestado deve ser positivo.');

    $lookup = $pdo->prepare("SELECT c.id AS commission_id, c.affiliate_id, c.commission_amount,
        c.reserved_amount, c.gross_amount, c.original_gross_amount, c.status, c.payout_id,
        s.original_amount, s.currency
      FROM affiliate_commissions c
      INNER JOIN affiliate_payment_snapshots s ON s.asaas_payment_id = c.asaas_payment_id
      WHERE c.asaas_payment_id = :payment_id LIMIT 1");
    $lookup->execute([':payment_id' => $paymentId]);
    $row = $lookup->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new DomainException('Snapshot/comissão da cobrança não encontrado; chargeback exige conciliação manual.');

    $original = ap_finance_money($row['original_amount']);
    $eligible = ap_finance_money($row['gross_amount']);
    $commission = ap_finance_money($row['commission_amount']);
    $reserved = ap_finance_money($row['reserved_amount']);
    if ($original <= 0 || $eligible <= 0 || abs($eligible - $original) > 0.001 ||
        $affected > $original || $currency !== strtoupper((string)$row['currency']) || $reserved < 0) {
        throw new DomainException('Snapshot misto ou valor contestado inconsistente; chargeback exige rateio por item ou conciliação manual.');
    }

    $receipt = $pdo->prepare('INSERT OR IGNORE INTO affiliate_event_receipts (event_id, event_type, received_at) VALUES (:event_id, :event_type, :received_at)');
    $receipt->execute([':event_id' => $eventId, ':event_type' => $eventType, ':received_at' => date('c')]);
    if ($receipt->rowCount() === 0) return ['ok' => true, 'duplicate' => true];

    // O Asaas pode reutilizar o mesmo chargeback.id em várias parcelas.
    // A identidade financeira precisa ser composta por cobrança/parcela + disputa.
    $disputeRef = 'asaas:payment:' . $paymentId . ':chargeback:' . $chargebackId;
    $dispute = $pdo->prepare('SELECT id, status, affected_amount, reserved_amount FROM affiliate_disputes WHERE dispute_reference = :ref');
    $dispute->execute([':ref' => $disputeRef]);
    $existing = $dispute->fetch(PDO::FETCH_ASSOC);
    $previousAffected = $existing ? ap_finance_money($existing['affected_amount']) : 0.0;
    $now = date('c');

    if ($state === 'opened' || $state === 'debit_pending' || $state === 'won_pending_reversal') {
        if ($existing && in_array($existing['status'], ['debited', 'released', 'lost', 'closed'], true)) {
            throw new DomainException('Disputa já encerrada não pode voltar ao estado aberto sem conciliação manual.');
        }
        $newAffected = max($previousAffected, $affected);
        $disputeReserved = $existing ? ap_finance_money($existing['reserved_amount']) : 0.0;
        $reversedStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM affiliate_financial_ledger
            WHERE commission_id = :commission AND entry_type IN ('refund_reversal', 'chargeback_reversal', 'compensation')");
        $reversedStmt->execute([':commission' => (int)$row['commission_id']]);
        $remainingCommission = max(0.0, round($commission + ap_finance_money($reversedStmt->fetchColumn()), 2));
        // Reservas concorrentes compartilham o teto da comissão. Reembolsos já
        // conciliados reduzem a base ainda disponível para uma nova disputa.
        $targetReserve = min(round($commission * ($newAffected / $original), 2, PHP_ROUND_HALF_UP), $remainingCommission);
        $desiredDelta = max(0.0, round($targetReserve - $disputeReserved, 2));
        $availableToReserve = max(0.0, round($remainingCommission - $reserved, 2));
        $reserveDelta = min($desiredDelta, $availableToReserve);
        if ($reserveDelta > 0) {
            ap_finance_ledger_append($pdo, [
                'affiliate_id' => (int)$row['affiliate_id'], 'commission_id' => (int)$row['commission_id'],
                'entry_type' => 'chargeback_reserve', 'amount' => -$reserveDelta,
                'source_type' => 'asaas_chargeback_v2',
                'source_reference' => $disputeRef . ':reserve:' . number_format($newAffected, 2, '.', ''),
                'effective_at' => $now, 'operator' => 'system',
                'note' => 'Reserva de comissão por disputa de chargeback; sem reversão definitiva.',
            ]);
            $pdo->prepare('UPDATE affiliate_commissions SET reserved_amount = reserved_amount + :delta WHERE id = :id')
                ->execute([':delta' => $reserveDelta, ':id' => (int)$row['commission_id']]);
        }
        $status = $state === 'opened' ? 'opened' : ($state === 'debit_pending' ? 'lost' : 'won_pending_reversal');
        if ($existing) {
            $pdo->prepare('UPDATE affiliate_disputes SET affected_amount = :amount, reserved_amount = reserved_amount + :reserve, status = :status, updated_at = :now, last_event_reference = :event WHERE id = :id')
                ->execute([':amount' => $newAffected, ':reserve' => $reserveDelta, ':status' => $status, ':now' => $now, ':event' => $eventId, ':id' => (int)$existing['id']]);
        } else {
            $pdo->prepare('INSERT INTO affiliate_disputes (dispute_reference, asaas_payment_id, commission_id, affected_amount, reserved_amount, status, opened_at, updated_at, last_event_reference) VALUES (:ref, :payment, :commission, :amount, :reserved, :status, :now, :now, :event)')
                ->execute([':ref' => $disputeRef, ':payment' => $paymentId, ':commission' => (int)$row['commission_id'], ':amount' => $newAffected, ':reserved' => $reserveDelta, ':status' => $status, ':now' => $now, ':event' => $eventId]);
        }
        return ['ok' => true, 'reserved' => $reserveDelta, 'status' => $status, 'debited' => false];
    }

    if (!$existing) throw new DomainException('Disputa não encontrada; não é permitido debitar ou liberar reserva sem abertura registrada.');
    if ($state === 'debited') {
        if (in_array($existing['status'], ['debited', 'closed'], true)) return ['ok' => true, 'duplicate' => true];
        $disputeReserved = ap_finance_money($existing['reserved_amount']);
        $reversedStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM affiliate_financial_ledger
            WHERE commission_id = :commission AND entry_type IN ('refund_reversal', 'chargeback_reversal', 'compensation')");
        $reversedStmt->execute([':commission' => (int)$row['commission_id']]);
        $remainingCommission = max(0.0, round($commission + ap_finance_money($reversedStmt->fetchColumn()), 2));
        $paidStmt = $pdo->prepare("SELECT COALESCE(SUM(-amount), 0) FROM affiliate_financial_ledger
            WHERE commission_id = :commission AND entry_type = 'payout'");
        $paidStmt->execute([':commission' => (int)$row['commission_id']]);
        $paidAmount = ap_finance_money($paidStmt->fetchColumn());
        $debit = min($disputeReserved, $remainingCommission);
        $remainingUnpaid = max(0.0, round($remainingCommission - $paidAmount, 2));
        $unpaidDebit = min($debit, $remainingUnpaid);
        $paidDebit = round($debit - $unpaidDebit, 2);

        if ($disputeReserved > 0) {
            ap_finance_ledger_append($pdo, [
                'affiliate_id' => (int)$row['affiliate_id'], 'commission_id' => (int)$row['commission_id'],
                'entry_type' => 'chargeback_release', 'amount' => $disputeReserved,
                'source_type' => 'asaas_chargeback_v2',
                'source_reference' => $disputeRef . ':reserve_consumed',
                'effective_at' => $now, 'operator' => 'system',
                'note' => 'Baixa contábil integral da reserva individual antes da resolução financeira.',
            ]);
            if ($unpaidDebit > 0.001) {
                ap_finance_ledger_append($pdo, [
                    'affiliate_id' => (int)$row['affiliate_id'], 'commission_id' => (int)$row['commission_id'],
                    'entry_type' => 'chargeback_reversal', 'amount' => -$unpaidDebit,
                    'source_type' => 'asaas_chargeback_v2',
                    'source_reference' => $disputeRef . ':debited:unpaid',
                    'effective_at' => $now, 'operator' => 'system',
                    'note' => 'Débito de chargeback aplicado à parcela da comissão ainda não paga.',
                ]);
            }
            if ($paidDebit > 0.001) {
                ap_finance_ledger_append($pdo, [
                    'affiliate_id' => (int)$row['affiliate_id'], 'commission_id' => (int)$row['commission_id'],
                    'entry_type' => 'compensation', 'amount' => -$paidDebit,
                    'source_type' => 'compensation_debt',
                    'source_reference' => $disputeRef . ':debited:compensation',
                    'effective_at' => $now, 'operator' => 'system',
                    'note' => 'Chargeback posterior ao payout; ajuste negativo transferido para compensação futura sem juros ou expiração.',
                ]);
            }

            $remainingAfter = max(0.0, round($remainingCommission - $debit, 2));
            $remainingUnpaidAfter = max(0.0, round($remainingUnpaid - $unpaidDebit, 2));
            $reservedAfter = max(0.0, round(ap_finance_money($row['reserved_amount']) - $disputeReserved, 2));
            $nextStatus = (string)$row['status'];
            if ($reservedAfter <= 0.001 && $remainingAfter <= 0.001) {
                $nextStatus = 'reversed';
            } elseif ($reservedAfter <= 0.001 && $remainingUnpaidAfter <= 0.001 && $paidAmount > 0.001) {
                $nextStatus = 'paid';
            }
            $pdo->prepare("UPDATE affiliate_commissions SET reserved_amount = MAX(0, reserved_amount - :release),
                status = :status,
                reversed_at = CASE WHEN :status = 'reversed' THEN COALESCE(reversed_at, :now) ELSE reversed_at END,
                reversal_event_id = CASE WHEN :status = 'reversed' THEN COALESCE(reversal_event_id, :event) ELSE reversal_event_id END
                WHERE id = :id")
                ->execute([':release' => $disputeReserved, ':status' => $nextStatus,
                    ':now' => $now, ':event' => $eventId, ':id' => (int)$row['commission_id']]);
            $pdo->prepare('UPDATE affiliate_disputes SET reserved_amount = 0 WHERE id = :id')
                ->execute([':id' => (int)$existing['id']]);
        }
        $pdo->prepare("UPDATE affiliate_disputes SET status = 'debited', updated_at = :now, resolved_at = :now, last_event_reference = :event WHERE id = :id")
            ->execute([':now' => $now, ':event' => $eventId, ':id' => (int)$existing['id']]);
        ap_finance_compensation_allocate_pending(
            $pdo, (int)$row['affiliate_id'], $disputeRef . ':debited-event:' . $eventId, 'system'
        );
        return ['ok' => true, 'debited' => true, 'reversedAmount' => $debit];
    }

    if ($state === 'released') {
        if ($existing['status'] === 'released') return ['ok' => true, 'duplicate' => true];
        if (!in_array($existing['status'], ['won_pending_reversal', 'opened', 'lost'], true)) {
            throw new DomainException('Estado da disputa não permite liberação.');
        }
        $reservedNow = ap_finance_money($row['reserved_amount']);
        $rateStmt = $pdo->prepare('SELECT commission_rate_bps FROM affiliate_commissions WHERE id = :id');
        $rateStmt->execute([':id' => (int)$row['commission_id']]);
        $disputeReserved = ap_finance_money($existing['reserved_amount']);
        $release = min($reservedNow, $disputeReserved);
        if ($release > 0) {
            ap_finance_ledger_append($pdo, [
                'affiliate_id' => (int)$row['affiliate_id'], 'commission_id' => (int)$row['commission_id'],
                'entry_type' => 'chargeback_release', 'amount' => $release,
                'source_type' => 'asaas_chargeback_v2',
                'source_reference' => $disputeRef . ':released',
                'effective_at' => $now, 'operator' => 'system',
                'note' => 'Reserva liberada após confirmação de recuperação da disputa.',
            ]);
            $pdo->prepare('UPDATE affiliate_commissions SET reserved_amount = MAX(0, reserved_amount - :release) WHERE id = :id')
                ->execute([':release' => $release, ':id' => (int)$row['commission_id']]);
            $pdo->prepare('UPDATE affiliate_disputes SET reserved_amount = 0 WHERE id = :id')
                ->execute([':id' => (int)$existing['id']]);
        }
        $pdo->prepare("UPDATE affiliate_disputes SET status = 'released', updated_at = :now, resolved_at = :now, last_event_reference = :event WHERE id = :id")
            ->execute([':now' => $now, ':event' => $eventId, ':id' => (int)$existing['id']]);
        ap_finance_compensation_allocate_pending(
            $pdo, (int)$row['affiliate_id'], $disputeRef . ':released-event:' . $eventId, 'system'
        );
        return ['ok' => true, 'released' => $release, 'status' => 'released'];
    }
    throw new DomainException('Transição de chargeback não suportada.');
}
