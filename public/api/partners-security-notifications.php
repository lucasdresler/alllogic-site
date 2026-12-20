<?php
declare(strict_types=1);

/**
 * Transactional outbox for security notices. The queue stores only a masked
 * suffix of the Pix key; the full key is never copied into notification data.
 */
function ap_security_notification_enqueue(
    PDO $pdo,
    int $affiliateId,
    string $recipientEmail,
    string $pixType,
    string $pixKeySuffix,
    string $createdAt
): string {
    if ($affiliateId < 1 || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL) ||
        !in_array($pixType, ['cpf', 'cnpj', 'phone', 'email', 'random'], true)) {
        throw new InvalidArgumentException('Dados inválidos para notificação de segurança.');
    }

    $insert = $pdo->prepare("INSERT INTO affiliate_security_notifications
        (event_id, affiliate_id, recipient_email, event_type, pix_type, pix_key_suffix,
         status, attempts, max_attempts, next_attempt_at, created_at)
        VALUES (:event, :affiliate, :email, 'pix_key_changed', :type, :suffix,
         'pending', 0, 5, :next_attempt, :created)");
    $eventId = bin2hex(random_bytes(16));
    $insert->execute([
        ':event' => $eventId,
        ':affiliate' => $affiliateId,
        ':email' => strtolower($recipientEmail),
        ':type' => $pixType,
        ':suffix' => substr($pixKeySuffix, -4),
        ':next_attempt' => $createdAt,
        ':created' => $createdAt,
    ]);
    return $eventId;
}


function ap_affiliate_profile_update(PDO $pdo, array $affiliate, array $body): array {
    $phone = preg_replace('/\D+/', '', (string)($body['phone'] ?? ''));
    $pixType = (string)($body['pixType'] ?? '');
    $pixKey = trim((string)($body['pixKey'] ?? ''));
    $currentPassword = (string)($body['currentPassword'] ?? '');

    if (strlen($phone) < 10 || strlen($phone) > 13 ||
        !in_array($pixType, ['cpf', 'cnpj', 'phone', 'email', 'random'], true) ||
        strlen($pixKey) > 200) {
        throw new InvalidArgumentException('Informe um telefone válido e uma chave Pix compatível com o tipo selecionado.');
    }

    $stored = $pdo->prepare('SELECT email, password_hash, pix_type, pix_key FROM affiliates WHERE id = :id LIMIT 1');
    $stored->execute([':id' => (int)$affiliate['id']]);
    $securityState = $stored->fetch();
    if (!$securityState || !$securityState['password_hash']) {
        throw new DomainException('Não foi possível validar a senha da conta. Contate o suporte.');
    }

    if ($pixKey === '' && (string)$securityState['pix_key'] !== '') {
        throw new InvalidArgumentException('Para remover uma chave Pix já cadastrada, solicite atendimento à equipe AllLogic Online.');
    }
    if ($pixKey === '' && (string)$securityState['pix_key'] === '') {
        $pixType = (string)$securityState['pix_type'];
    }

    $pixChanged = !hash_equals((string)$securityState['pix_type'], $pixType) ||
        !hash_equals((string)$securityState['pix_key'], $pixKey);
    if ($pixChanged && !password_verify($currentPassword, (string)$securityState['password_hash'])) {
        throw new UnexpectedValueException('Confirme sua senha atual para cadastrar ou alterar a chave Pix.');
    }

    $now = date('c');
    $eventId = null;
    $pdo->beginTransaction();
    try {
        $update = $pdo->prepare('UPDATE affiliates SET phone = :phone, pix_type = :pix_type, pix_key = :pix_key, updated_at = :updated WHERE id = :id');
        $update->execute([
            ':phone' => $phone,
            ':pix_type' => $pixType,
            ':pix_key' => $pixKey,
            ':updated' => $now,
            ':id' => (int)$affiliate['id'],
        ]);

        $actionName = $pixChanged ? 'affiliate_pix_key_changed' : 'affiliate_profile_updated';
        $note = $pixChanged
            ? 'Chave Pix cadastrada/alterada pelo próprio afiliado após reautenticação; valor integral não armazenado na auditoria.'
            : 'Telefone atualizado pelo próprio afiliado.';
        $audit = $pdo->prepare('INSERT INTO affiliate_admin_audit (affiliate_id, action, previous_status, new_status, operator, note, created_at) VALUES (:id, :action, :previous, :new, :operator, :note, :created)');
        $audit->execute([
            ':id' => (int)$affiliate['id'],
            ':action' => $actionName,
            ':previous' => (string)$affiliate['status'],
            ':new' => (string)$affiliate['status'],
            ':operator' => 'affiliate-self',
            ':note' => $note,
            ':created' => $now,
        ]);

        if ($pixChanged) {
            $suffix = substr(preg_replace('/\s+/', '', $pixKey), -4);
            $eventId = ap_security_notification_enqueue(
                $pdo,
                (int)$affiliate['id'],
                (string)$securityState['email'],
                $pixType,
                $suffix,
                $now
            );
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }

    return ['pixChanged' => $pixChanged, 'eventId' => $eventId];
}

function ap_security_notification_process(PDO $pdo, int $limit = 20, ?callable $transport = null): array {
    $limit = max(1, min(100, $limit));
    $now = new DateTimeImmutable('now');
    $nowText = $now->format(DATE_ATOM);
    $staleBefore = $now->modify('-15 minutes')->format(DATE_ATOM);

    $recover = $pdo->prepare("UPDATE affiliate_security_notifications
        SET status = CASE WHEN attempts >= max_attempts THEN 'failed' ELSE 'pending' END,
            claimed_at = NULL,
            next_attempt_at = :now,
            last_error_category = CASE WHEN attempts >= max_attempts
                THEN 'max_attempts_reached_after_interruption'
                ELSE 'recovered_stale_claim' END
        WHERE status = 'processing' AND claimed_at < :stale");
    $recover->execute([':now' => $nowText, ':stale' => $staleBefore]);

    $result = ['sent' => 0, 'retry' => 0, 'failed' => 0, 'recovered' => $recover->rowCount()];
    for ($i = 0; $i < $limit; $i++) {
        $pdo->beginTransaction();
        try {
            $select = $pdo->prepare("SELECT id FROM affiliate_security_notifications
                WHERE status = 'pending' AND next_attempt_at <= :now
                ORDER BY id ASC LIMIT 1");
            $select->execute([':now' => $nowText]);
            $id = $select->fetchColumn();
            if (!$id) {
                $pdo->commit();
                break;
            }

            $claim = $pdo->prepare("UPDATE affiliate_security_notifications
                SET status = 'processing', attempts = attempts + 1, claimed_at = :claimed
                WHERE id = :id AND status = 'pending'");
            $claim->execute([':claimed' => $nowText, ':id' => (int)$id]);
            if ($claim->rowCount() !== 1) {
                $pdo->rollBack();
                continue;
            }

            $read = $pdo->prepare('SELECT * FROM affiliate_security_notifications WHERE id = :id LIMIT 1');
            $read->execute([':id' => (int)$id]);
            $notification = $read->fetch();
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }

        if (!$notification) continue;
        $suffix = trim((string)$notification['pix_key_suffix']);
        $masked = $suffix === '' ? 'não disponível' : 'final ' . $suffix;
        $date = (new DateTimeImmutable((string)$notification['created_at']))->format('d/m/Y H:i');
        $body = implode("\n", [
            'Olá,',
            '',
            'Este é um aviso de segurança: a chave Pix cadastrada na sua conta AllLogic Partners foi cadastrada ou alterada em ' . $date . '.',
            'Tipo da chave: ' . strtoupper((string)$notification['pix_type']) . '.',
            'Identificação parcial: ' . $masked . '.',
            '',
            'Por segurança, a chave Pix completa não é incluída neste e-mail.',
            'Se você realizou essa alteração, nenhuma ação adicional é necessária.',
            'Se não reconhece a alteração, entre em contato imediatamente com contato@alllogiconline.com.br e solicite o bloqueio preventivo dos repasses.',
            '',
            'AllLogic Online — Segurança do Programa de Parceiros',
        ]);
        $headers = "From: AllLogic Online <contato@alllogiconline.com.br>\r\n" .
            "Content-Type: text/plain; charset=UTF-8\r\n" .
            "X-Auto-Response-Suppress: All\r\n";

        $sent = false;
        try {
            $sent = $transport
                ? (bool)$transport((string)$notification['recipient_email'], 'AllLogic Partners - Aviso de seguranca: chave Pix alterada', $body, $headers)
                : mail((string)$notification['recipient_email'], 'AllLogic Partners - Aviso de seguranca: chave Pix alterada', $body, $headers);
        } catch (Throwable $error) {
            $sent = false;
        }

        if ($sent) {
            $update = $pdo->prepare("UPDATE affiliate_security_notifications
                SET status = 'sent', sent_at = :sent, claimed_at = NULL, last_error_category = NULL
                WHERE id = :id AND status = 'processing'");
            $update->execute([':sent' => (new DateTimeImmutable('now'))->format(DATE_ATOM), ':id' => (int)$notification['id']]);
            $result['sent']++;
            continue;
        }

        $attempts = (int)$notification['attempts'];
        $maxAttempts = (int)$notification['max_attempts'];
        $exhausted = $attempts >= $maxAttempts;
        $delay = min(3600, 60 * (2 ** max(0, $attempts - 1)));
        $update = $pdo->prepare("UPDATE affiliate_security_notifications
            SET status = :status, claimed_at = NULL, next_attempt_at = :next_attempt,
                last_error_category = 'mail_transport_failed'
            WHERE id = :id AND status = 'processing'");
        $update->execute([
            ':status' => $exhausted ? 'failed' : 'pending',
            ':next_attempt' => (new DateTimeImmutable('now'))->modify('+' . $delay . ' seconds')->format(DATE_ATOM),
            ':id' => (int)$notification['id'],
        ]);
        $result[$exhausted ? 'failed' : 'retry']++;
    }

    return $result;
}
