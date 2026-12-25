<?php
declare(strict_types=1);

/**
 * AllLogic Partners — domínio de leads manuais.
 * Não consulta diretamente o CRM PostgreSQL do Hub: decisões de conflito
 * precisam ser verificadas pelo operador e registradas na auditoria.
 */

function ap_lead_now(): DateTimeImmutable {
    return new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
}

function ap_lead_webhook_secret(): string {
    $secret = getenv('ALLLOGIC_PARTNERS_WEBHOOK_SECRET') ?: '';
    if ($secret !== '') return $secret;
    $privateConfig = dirname(__DIR__, 2) . '/partners-config.php';
    if (is_file($privateConfig)) {
        $config = require $privateConfig;
        if (is_array($config) && !empty($config['webhook_secret'])) return (string)$config['webhook_secret'];
    }
    return '';
}

function ap_lead_hub_sync_url(): string {
    $url = getenv('ALLLOGIC_HUB_MANUAL_LEAD_URL') ?: '';
    if ($url !== '') return $url;
    $privateConfig = dirname(__DIR__, 2) . '/partners-config.php';
    if (is_file($privateConfig)) {
        $config = require $privateConfig;
        if (is_array($config) && !empty($config['hub_manual_lead_url'])) return (string)$config['hub_manual_lead_url'];
    }
    return 'https://hub.agillex.com.br/api/partners/manual-lead';
}

function ap_lead_sync_to_hub(PDO $pdo, int $leadId): array {
    $secret = ap_lead_webhook_secret();
    $endpoint = ap_lead_hub_sync_url();
    if ($secret === '' || $endpoint === '' || !function_exists('curl_init')) {
        return ['synced' => false, 'reason' => 'missing_config_or_curl'];
    }
    $stmt = $pdo->prepare("SELECT l.id, l.protocol, l.company_name, l.contact_name, l.normalized_email, l.normalized_phone,
        l.product_interest, l.professional_profile, l.protected_until, l.affiliate_id,
        a.code AS affiliate_code, a.name AS affiliate_name, a.email AS affiliate_email
        FROM affiliate_manual_leads l
        JOIN affiliates a ON a.id = l.affiliate_id
        WHERE l.id = :id AND l.status = 'accepted'
        LIMIT 1");
    $stmt->execute([':id' => $leadId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['synced' => false, 'reason' => 'lead_not_found_or_not_accepted'];
    }

    $payload = json_encode([
        'protocol' => (string)$row['protocol'],
        'companyName' => (string)($row['company_name'] ?? ''),
        'contactName' => (string)($row['contact_name'] ?? ''),
        'email' => (string)($row['normalized_email'] ?? ''),
        'phone' => (string)($row['normalized_phone'] ?? ''),
        'productInterest' => (string)($row['product_interest'] ?? ''),
        'businessActivity' => (string)($row['professional_profile'] ?? ''),
        'affiliateCode' => (string)($row['affiliate_code'] ?? ''),
        'affiliateName' => (string)($row['affiliate_name'] ?? ''),
        'affiliateEmail' => (string)($row['affiliate_email'] ?? ''),
        'protectedUntil' => (string)($row['protected_until'] ?? ''),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($payload === false) {
        return ['synced' => false, 'reason' => 'json_encode_failed'];
    }

    $timestamp = (string)time();
    $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-AllLogic-Timestamp: ' . $timestamp,
            'X-AllLogic-Signature: ' . $signature,
            'User-Agent: AllLogicPartners/1.0',
        ],
        CURLOPT_POSTFIELDS => $payload,
    ]);
    $respBody = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $decoded = is_string($respBody) ? json_decode($respBody, true) : null;
    $ok = $httpCode >= 200 && $httpCode < 300 && is_array($decoded) && !empty($decoded['ok']);

    ap_lead_audit($pdo, [
        'lead_id' => (int)$row['id'],
        'affiliate_id' => (int)$row['affiliate_id'],
        'action' => $ok ? 'hub_crm_sync' : 'hub_crm_sync_failed',
        'previous_status' => 'accepted',
        'new_status' => 'accepted',
        'operator' => 'system-hub-sync',
        'note' => $ok ? 'Indicação sincronizada com o CRM do Agillex Hub.' : ('Falha ao sincronizar com Hub (HTTP ' . $httpCode . ')'),
        'metadata' => ['http_code' => $httpCode, 'hub_lead_id' => $decoded['leadId'] ?? null, 'error' => $curlErr ?: ($decoded['error'] ?? null)],
        'created_at' => ap_lead_now()->format(DATE_ATOM),
    ]);

    return ['synced' => $ok, 'httpCode' => $httpCode, 'hubLeadId' => $decoded['leadId'] ?? null];
}

function ap_lead_click_proof(string $code, string $clickedAt): ?string {
    $secret = ap_lead_webhook_secret();
    if ($secret === '' || !preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $code)) return null;
    return hash_hmac('sha256', 'click.' . $code . '.' . $clickedAt, $secret);
}

function ap_lead_easter_date(int $year, DateTimeZone $timezone): DateTimeImmutable {
    // Computus gregoriano (Meeus/Jones/Butcher), sem depender da extensão calendar.
    $a = $year % 19;
    $b = intdiv($year, 100);
    $c = $year % 100;
    $d = intdiv($b, 4);
    $e = $b % 4;
    $f = intdiv($b + 8, 25);
    $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4);
    $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $month = intdiv($h + $l - 7 * $m + 114, 31);
    $day = (($h + $l - 7 * $m + 114) % 31) + 1;
    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day), $timezone);
}

function ap_lead_regional_holidays(int $year): array {
    static $cache = [];
    if (isset($cache[$year])) return $cache[$year];

    $timezone = new DateTimeZone('America/Sao_Paulo');
    $profile = 'sao_paulo_capital';
    $configured = [];
    $privateConfig = dirname(__DIR__, 2) . '/partners-config.php';
    if (is_file($privateConfig)) {
        $config = require $privateConfig;
        if (is_array($config)) {
            $profile = (string)($config['regional_calendar'] ?? $profile);
            $configured = $config['regional_holidays'] ?? [];
        }
    }

    $dates = [];
    if ($profile === 'sao_paulo_capital') {
        // Feriados municipais e estadual permanentes da capital paulista.
        $dates[] = sprintf('%04d-01-25', $year); // Aniversário da cidade
        $dates[] = sprintf('%04d-07-09', $year); // Data Magna estadual
        // Corpus Christi: 60 dias após o Domingo de Páscoa.
        $dates[] = ap_lead_easter_date($year, $timezone)->modify('+60 days')->format('Y-m-d');
    }

    // Datas adicionais excepcionais, informadas em ISO YYYY-MM-DD.
    if (is_array($configured)) {
        foreach ($configured as $candidate) {
            if (!is_string($candidate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidate)) continue;
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $candidate, $timezone);
            $errors = DateTimeImmutable::getLastErrors();
            if ($parsed && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $parsed->format('Y-m-d') === $candidate
                && (int)$parsed->format('Y') === $year) $dates[] = $candidate;
        }
    }
    $cache[$year] = array_values(array_unique($dates));
    return $cache[$year];
}

function ap_lead_is_business_day(DateTimeImmutable $date, ?array $additionalHolidays = null): bool {
    if ((int)$date->format('N') > 5) return false;
    $regionalHolidays = $additionalHolidays ?? ap_lead_regional_holidays((int)$date->format('Y'));
    $validRegionalDates = [];
    foreach ($regionalHolidays as $holiday) {
        if (is_string($holiday) && preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $holiday)) {
            $validRegionalDates[] = $holiday;
        }
    }
    if (in_array($date->format('Y-m-d'), $validRegionalDates, true)) return false;
    $year = (int)$date->format('Y');
    $fixed = [
        sprintf('%04d-01-01', $year), sprintf('%04d-04-21', $year),
        sprintf('%04d-05-01', $year), sprintf('%04d-09-07', $year),
        sprintf('%04d-10-12', $year), sprintf('%04d-11-02', $year),
        sprintf('%04d-11-15', $year), sprintf('%04d-11-20', $year),
        sprintf('%04d-12-25', $year),
    ];
    if (in_array($date->format('Y-m-d'), $fixed, true)) return false;
    $goodFriday = ap_lead_easter_date($year, $date->getTimezone())->modify('-2 days')->format('Y-m-d');
    if ($date->format('Y-m-d') === $goodFriday) return false;
    return true;
}

function ap_lead_business_deadline(DateTimeImmutable $from, int $businessDays, ?array $additionalHolidays = null): DateTimeImmutable {
    $date = $from;
    $remaining = $businessDays;
    while ($remaining > 0) {
        $date = $date->modify('+1 day');
        if (ap_lead_is_business_day($date, $additionalHolidays)) $remaining--;
    }
    return $date;
}

function ap_lead_protocol(): string {
    return 'ALP-' . ap_lead_now()->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
}

function ap_lead_validate_internal_note(string $note): void {
    if (strlen($note) < 10 || strlen($note) > 500 ||
        preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $note) ||
        preg_match('/(?<!\d)\d{10,14}(?!\d)/', $note)) {
        throw new InvalidArgumentException('A justificativa deve ter de 10 a 500 caracteres e não pode conter e-mail, telefone, CPF/CNPJ ou dados pessoais.');
    }
}

function ap_lead_normalize_phone(string $value): string {
    return preg_replace('/\D+/', '', $value) ?? '';
}

function ap_lead_normalize_cnpj(string $value): string {
    return preg_replace('/\D+/', '', $value) ?? '';
}

function ap_lead_valid_cnpj(string $cnpj): bool {
    if (!preg_match('/^\d{14}$/', $cnpj) || preg_match('/^(\d)\1{13}$/', $cnpj)) return false;
    $digits = array_map('intval', str_split($cnpj));
    foreach ([12, 13] as $length) {
        $weights = $length === 12 ? [5,4,3,2,9,8,7,6,5,4,3,2] : [6,5,4,3,2,9,8,7,6,5,4,3,2];
        $sum = 0;
        for ($i = 0; $i < $length; $i++) $sum += $digits[$i] * $weights[$i];
        $remainder = $sum % 11;
        $expected = $remainder < 2 ? 0 : 11 - $remainder;
        if ($digits[$length] !== $expected) return false;
    }
    return true;
}

function ap_lead_audit(PDO $pdo, array $entry): void {
    $stmt = $pdo->prepare("INSERT INTO affiliate_manual_lead_audit
        (lead_id, affiliate_id, action, previous_status, new_status, operator, note, metadata_json, created_at)
        VALUES (:lead, :affiliate, :action, :previous, :new, :operator, :note, :metadata, :created)");
    $stmt->execute([
        ':lead' => (int)$entry['lead_id'],
        ':affiliate' => (int)$entry['affiliate_id'],
        ':action' => (string)$entry['action'],
        ':previous' => $entry['previous_status'] ?? null,
        ':new' => (string)$entry['new_status'],
        ':operator' => (string)$entry['operator'],
        ':note' => $entry['note'] ?? null,
        ':metadata' => json_encode($entry['metadata'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':created' => (string)($entry['created_at'] ?? ap_lead_now()->format(DATE_ATOM)),
    ]);
}

function ap_lead_notification_enqueue(PDO $pdo, int $leadId, int $affiliateId, string $eventType, ?string $createdAt = null): void {
    if (!in_array($eventType, ['submitted','accepted','rejected','expired','converted'], true)) {
        throw new InvalidArgumentException('Tipo de notificação de lead inválido.');
    }
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO affiliate_manual_lead_notifications
        (lead_id, affiliate_id, event_type, status, created_at)
        VALUES (:lead, :affiliate, :event, 'pending', :created)");
    $stmt->execute([
        ':lead' => $leadId,
        ':affiliate' => $affiliateId,
        ':event' => $eventType,
        ':created' => $createdAt ?: ap_lead_now()->format(DATE_ATOM),
    ]);
}

function ap_lead_notification_process(PDO $pdo, int $limit = 50, ?callable $sender = null): array {
    $limit = max(1, min(200, $limit));
    $now = ap_lead_now();
    $nowText = $now->format(DATE_ATOM);
    $staleBefore = $now->modify('-15 minutes')->format(DATE_ATOM);
    $pdo->prepare("UPDATE affiliate_manual_lead_notifications
        SET status = CASE WHEN attempts >= max_attempts THEN 'failed' ELSE 'pending' END,
            claimed_at = NULL,
            next_attempt_at = CASE WHEN attempts >= max_attempts THEN next_attempt_at ELSE :now END,
            last_error_category = CASE
                WHEN attempts >= max_attempts THEN 'max_attempts_reached_after_interruption'
                ELSE 'worker_interrupted'
            END
        WHERE status = 'processing' AND claimed_at < :stale")->execute([
            ':now' => $nowText, ':stale' => $staleBefore,
        ]);
    $select = $pdo->prepare("SELECT id FROM affiliate_manual_lead_notifications
        WHERE status = 'pending' AND (next_attempt_at IS NULL OR next_attempt_at <= :now)
        ORDER BY created_at ASC, id ASC LIMIT :limit");
    $select->bindValue(':now', $nowText);
    $select->bindValue(':limit', $limit, PDO::PARAM_INT);
    $select->execute();
    $ids = $select->fetchAll(PDO::FETCH_COLUMN);
    $result = ['claimed' => 0, 'sent' => 0, 'retry' => 0, 'failed' => 0];

    if ($sender === null) {
        $sender = static function (string $to, string $subject, string $body, string $headers): bool {
            return mail($to, $subject, $body, $headers);
        };
    }

    foreach ($ids as $idValue) {
        $id = (int)$idValue;
        $pdo->beginTransaction();
        try {
            $claim = $pdo->prepare("UPDATE affiliate_manual_lead_notifications
                SET status = 'processing', attempts = attempts + 1, claimed_at = :now
                WHERE id = :id AND status = 'pending'
                  AND (next_attempt_at IS NULL OR next_attempt_at <= :now)");
            $claim->execute([':now' => $nowText, ':id' => $id]);
            if ($claim->rowCount() !== 1) {
                $pdo->rollBack();
                continue;
            }
            $pdo->commit();
            $result['claimed']++;

            $read = $pdo->prepare("SELECT n.event_type, n.attempts, n.max_attempts,
                    l.protocol, l.review_due_at, l.protected_until, a.email, a.name AS affiliate_name
                FROM affiliate_manual_lead_notifications n
                JOIN affiliate_manual_leads l ON l.id = n.lead_id
                JOIN affiliates a ON a.id = n.affiliate_id
                WHERE n.id = :id LIMIT 1");
            $read->execute([':id' => $id]);
            $row = $read->fetch();
            if (!$row || !filter_var((string)($row['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
                $pdo->prepare("UPDATE affiliate_manual_lead_notifications
                    SET status = 'failed', claimed_at = NULL, last_error_category = 'recipient_invalid'
                    WHERE id = :id AND status = 'processing'")->execute([':id' => $id]);
                $result['failed']++;
                continue;
            }

            $protocol = (string)$row['protocol'];
            $event = (string)$row['event_type'];
            $affiliateName = trim((string)($row['affiliate_name'] ?? '')) ?: 'Afiliado(a)';
            $panelUrl = 'https://alllogiconline.com.br/painel-afiliado/';
            $formatBrDate = static function (?string $iso): string {
                if (!$iso) return '';
                try {
                    return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y \à\s H:i');
                } catch (Throwable $e) {
                    return (string)$iso;
                }
            };
            $reviewDueBr = $formatBrDate((string)($row['review_due_at'] ?? ''));
            $protectedUntilBr = $formatBrDate((string)($row['protected_until'] ?? ''));
            $buildEmail = static function (string $intro) use ($affiliateName, $panelUrl): string {
                return implode("\n", [
                    'Olá, ' . $affiliateName . '!',
                    '',
                    $intro,
                    '',
                    'Acompanhe a situação pelo Painel do Afiliado: ' . $panelUrl,
                    '',
                    'Em caso de dúvidas, entre em contato com contato@alllogiconline.com.br.',
                    '',
                    'https://alllogiconline.com.br',
                    '(11) 96638-1915',
                    'AllLogic Online — Programa de Afiliados',
                ]);
            };
            $messages = [
                'submitted' => [
                    'Indicação recebida — Programa de Afiliados AllLogic Partners',
                    $buildEmail("Recebemos a sua indicação comercial.\nProtocolo: {$protocol}\nPrazo estimado para resposta: {$reviewDueBr}"),
                ],
                'accepted' => [
                    'Indicação aprovada — Programa de Afiliados AllLogic Partners',
                    $buildEmail("Sua indicação {$protocol} foi aprovada e está protegida até {$protectedUntilBr}."),
                ],
                'rejected' => [
                    'Atualização da indicação — Programa de Afiliados AllLogic Partners',
                    $buildEmail("A indicação {$protocol} foi analisada e não pôde ser aprovada conforme os critérios do programa. Consulte o painel para ver a situação atual."),
                ],
                'expired' => [
                    'Proteção encerrada — Programa de Afiliados AllLogic Partners',
                    $buildEmail("O período de proteção da indicação {$protocol} foi encerrado."),
                ],
                'converted' => [
                    'Conversão confirmada — Programa de Afiliados AllLogic Partners',
                    $buildEmail("A conversão da indicação {$protocol} foi confirmada e já pode ser acompanhada no histórico do painel."),
                ],
            ];
            [$subject, $body] = $messages[$event] ?? [
                'Atualização — Programa de Afiliados AllLogic Partners',
                $buildEmail("Há uma atualização para a indicação {$protocol}."),
            ];
            $headers = "From: AllLogic Online <contato@alllogiconline.com.br>\r\n"
                . "Reply-To: contato@alllogiconline.com.br\r\n"
                . "MIME-Version: 1.0\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "X-Auto-Response-Suppress: All";
            $sent = false;
            try {
                $sent = (bool)$sender((string)$row['email'], $subject, $body, $headers);
            } catch (Throwable $sendError) {
                $sent = false;
            }
            if ($sent) {
                $pdo->prepare("UPDATE affiliate_manual_lead_notifications
                    SET status = 'sent', sent_at = :now, claimed_at = NULL, last_error_category = NULL
                    WHERE id = :id AND status = 'processing'")->execute([':now' => $nowText, ':id' => $id]);
                $result['sent']++;
            } else {
                $attempts = (int)$row['attempts'];
                $maxAttempts = (int)$row['max_attempts'];
                $permanent = $attempts >= $maxAttempts;
                $delayMinutes = min(360, 5 * (2 ** max(0, $attempts - 1)));
                $next = $now->modify('+' . $delayMinutes . ' minutes')->format(DATE_ATOM);
                $pdo->prepare("UPDATE affiliate_manual_lead_notifications
                    SET status = :status, next_attempt_at = :next, claimed_at = NULL,
                        last_error_category = 'mail_transport_failed'
                    WHERE id = :id AND status = 'processing'")->execute([
                        ':status' => $permanent ? 'failed' : 'pending',
                        ':next' => $next,
                        ':id' => $id,
                    ]);
                $result[$permanent ? 'failed' : 'retry']++;
            }
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $result['failed']++;
        }
    }
    return $result;
}

function ap_lead_expire_due(PDO $pdo): int {
    $now = ap_lead_now()->format(DATE_ATOM);
    $stmt = $pdo->prepare("SELECT id, affiliate_id, status FROM affiliate_manual_leads
        WHERE status = 'accepted' AND protected_until IS NOT NULL AND protected_until < :now");
    $stmt->execute([':now' => $now]);
    $rows = $stmt->fetchAll();
    if (!$rows) return 0;
    $pdo->beginTransaction();
    try {
        $update = $pdo->prepare("UPDATE affiliate_manual_leads SET status = 'expired', affiliate_message = 'O período de proteção da indicação foi encerrado.', updated_at = :now
            WHERE id = :id AND status = 'accepted'");
        foreach ($rows as $row) {
            $update->execute([':now' => $now, ':id' => (int)$row['id']]);
            if ($update->rowCount() === 1) {
                ap_lead_audit($pdo, [
                    'lead_id' => (int)$row['id'], 'affiliate_id' => (int)$row['affiliate_id'],
                    'action' => 'expired', 'previous_status' => 'accepted', 'new_status' => 'expired',
                    'operator' => 'system-expiry', 'note' => 'Prazo de proteção encerrado sem conversão.',
                    'created_at' => $now,
                ]);
                ap_lead_notification_enqueue($pdo, (int)$row['id'], (int)$row['affiliate_id'], 'expired', $now);
            }
        }
        $pdo->commit();
        return count($rows);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function ap_lead_valid_cpf(string $cpf): bool {
    $cpf = preg_replace('/\D+/', '', $cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) return false;
    for ($t = 9; $t < 11; $t++) {
        $sum = 0;
        for ($i = 0; $i < $t; $i++) $sum += (int)$cpf[$i] * (($t + 1) - $i);
        $digit = ((10 * $sum) % 11) % 10;
        if ((int)$cpf[$t] !== $digit) return false;
    }
    return true;
}

function ap_lead_submission(PDO $pdo, int $affiliateId, array $body): array {
    $personType = (string)($body['personType'] ?? 'pj');
    $company = trim((string)($body['companyName'] ?? ''));
    $document = preg_replace('/\D+/', '', (string)($body['document'] ?? $body['cnpj'] ?? ''));
    $cnpj = $personType === 'pj' ? $document : '';
    $website = strtolower(trim((string)($body['website'] ?? '')));
    $professionalProfile = trim((string)($body['businessSector'] ?? $body['professionalProfile'] ?? ''));
    $contact = trim((string)($body['contactName'] ?? ''));
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $phone = ap_lead_normalize_phone((string)($body['phone'] ?? ''));
    $interest = trim((string)($body['productInterest'] ?? ''));
    $lawfulBasis = ($body['lawfulBasisConfirmed'] ?? false) === true;

    if (!in_array($personType, ['pf', 'pj'], true)) {
        throw new InvalidArgumentException('Tipo de indicado inválido.');
    }
    if ($company === '' || strlen($company) > 180) {
        throw new InvalidArgumentException($personType === 'pf' ? 'Informe o nome completo.' : 'Informe a razão social / nome comercial.');
    }
    if ($personType === 'pf' && !ap_lead_valid_cpf($document)) {
        throw new InvalidArgumentException('O CPF informado é inválido. Confira os dígitos e tente novamente.');
    }
    if ($personType === 'pj' && !ap_lead_valid_cnpj($document)) {
        throw new InvalidArgumentException('O CNPJ informado é inválido. Confira os dígitos e tente novamente.');
    }
    if ($professionalProfile === '' || strlen($professionalProfile) > 255) {
        throw new InvalidArgumentException('Informe o ramo de atividade.');
    }
    if ($website && (strlen($website) > 255 || !preg_match('/^(?:https?:\/\/)?[a-z0-9][a-z0-9.-]*\.[a-z]{2,}(?:\/[^\s]*)?$/i', $website))) {
        throw new InvalidArgumentException('Informe uma URL válida para o site (ex.: https://empresa.com.br).');
    }
    if ($personType === 'pj' && ($contact === '' || strlen($contact) > 140)) {
        throw new InvalidArgumentException('Informe o nome do contato.');
    }
    if ($contact === '' || strlen($contact) > 140) {
        throw new InvalidArgumentException('Informe o nome.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        throw new InvalidArgumentException('Informe um e-mail válido.');
    }
    if (strlen($phone) < 10 || strlen($phone) > 13) {
        throw new InvalidArgumentException('Informe um telefone válido com DDD.');
    }
    if ($interest === '' || strlen($interest) > 500) {
        throw new InvalidArgumentException('Informe o produto ou solução de interesse.');
    }
    if (!$lawfulBasis) {
        throw new InvalidArgumentException('Confirme a base legítima para compartilhar os dados.');
    }

    $duplicate = $pdo->prepare("SELECT protocol FROM affiliate_manual_leads
        WHERE status IN ('submitted','accepted')
          AND (normalized_email = :email OR normalized_phone = :phone OR (:document_check <> '' AND company_cnpj = :document))
        ORDER BY submitted_at DESC LIMIT 1");
    $duplicate->execute([':email' => $email, ':phone' => $phone, ':document_check' => $document, ':document' => $document]);
    if ($duplicate->fetch()) {
        throw new DomainException('Já existe um registro ativo para dados deste contato. A equipe verificará a solicitação sem revelar informações de terceiros.');
    }

    $now = ap_lead_now();
    $submittedAt = $now->format(DATE_ATOM);
    $reviewDueAt = ap_lead_business_deadline($now, 2)->format(DATE_ATOM);
    $protocol = ap_lead_protocol();
    $pdo->beginTransaction();
    try {
        $insert = $pdo->prepare("INSERT INTO affiliate_manual_leads
            (protocol, affiliate_id, normalized_email, normalized_phone, company_name, status,
             submitted_at, review_due_at, created_at, updated_at, company_cnpj, website, professional_profile,
             contact_name, product_interest, lawful_basis_confirmed, attribution_outcome, resolved_affiliate_id, person_type)
            VALUES (:protocol, :affiliate, :email, :phone, :company, 'submitted',
             :submitted, :due, :created, :updated, :cnpj, :website, :profile,
             :contact, :interest, 1, 'pending_review', :resolved, :person_type)");
        $insert->execute([
            ':protocol' => $protocol, ':affiliate' => $affiliateId, ':email' => $email,
            ':phone' => $phone, ':company' => $company, ':submitted' => $submittedAt,
            ':due' => $reviewDueAt, ':created' => $submittedAt, ':updated' => $submittedAt,
            ':cnpj' => $document, ':website' => $website ?: null, ':profile' => $professionalProfile ?: null,
            ':contact' => $contact, ':interest' => $interest, ':resolved' => $affiliateId, ':person_type' => $personType,
        ]);
        $leadId = (int)$pdo->lastInsertId();
        ap_lead_audit($pdo, [
            'lead_id' => $leadId, 'affiliate_id' => $affiliateId,
            'action' => 'submitted', 'new_status' => 'submitted',
            'operator' => 'affiliate:' . $affiliateId,
            'note' => 'Lead manual submetido pelo painel autenticado.',
            'metadata' => ['protocol' => $protocol, 'person_type' => $personType, 'lawful_basis_confirmed' => true],
            'created_at' => $submittedAt,
        ]);
        ap_lead_notification_enqueue($pdo, $leadId, $affiliateId, 'submitted', $submittedAt);
        $pdo->commit();
        return ['protocol' => $protocol, 'status' => 'submitted', 'submittedAt' => $submittedAt, 'reviewDueAt' => $reviewDueAt];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && stripos($error->getMessage(), 'unique') !== false) throw new DomainException('Já existe um registro ativo para dados deste contato. A equipe verificará a solicitação sem revelar informações de terceiros.');
        throw $error;
    }
}

function ap_lead_review(PDO $pdo, string $protocol, string $decision, string $note, string $operator, bool $crmChecked, bool $crmConflict, ?string $lastClickCode, ?string $lastClickAt, string $rejectionReasonCode = 'admin_rejected'): array {
    if (!preg_match('/^ALP-\d{8}-[A-F0-9]{8}$/', $protocol) || !in_array($decision, ['accept','reject'], true) ||
        !$crmChecked) {
        throw new InvalidArgumentException('Protocolo, decisão e confirmação da consulta ao CRM são obrigatórios.');
    }
    ap_lead_validate_internal_note($note);
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare("SELECT * FROM affiliate_manual_leads WHERE protocol = :protocol LIMIT 1");
        $find->execute([':protocol' => $protocol]);
        $lead = $find->fetch();
        if (!$lead) throw new OutOfBoundsException('Protocolo não encontrado.');
        if ($lead['status'] !== 'submitted') throw new DomainException('Este protocolo já foi analisado ou não está mais pendente.');
        if ($decision === 'accept' && $crmConflict) throw new DomainException('O lead não pode ser aceito: foi identificado conflito no CRM. Registre a recusa com o motivo correspondente.');
        if ($decision === 'reject' && $crmConflict && !in_array($rejectionReasonCode, ['existing_customer','active_crm_opportunity'], true)) throw new InvalidArgumentException('Selecione o motivo de conflito encontrado no CRM.');
        $now = ap_lead_now();
        $nowText = $now->format(DATE_ATOM);
        $previous = 'submitted';
        $status = 'rejected';
        $reasonCode = $decision === 'reject' ? $rejectionReasonCode : null;
        if ($decision === 'reject' && !in_array($reasonCode, ['existing_customer','active_crm_opportunity','prior_last_click','other','admin_rejected'], true)) throw new InvalidArgumentException('Motivo de recusa inválido.');
        $resolvedAffiliateId = (int)$lead['affiliate_id'];
        $lastClickAffiliateId = null;
        $lastClickTime = null;
        $outcome = 'manual_rejected';

        if ($decision === 'accept' || ($decision === 'reject' && $reasonCode === 'prior_last_click')) {
            if ($lastClickCode !== null && trim($lastClickCode) !== '') {
                $code = strtoupper(trim($lastClickCode));
                if (!preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $code) || !$lastClickAt) {
                    throw new InvalidArgumentException('Informe código e data/hora do Last-Click anterior verificado.');
                }
                if (!preg_match('/T.*(?:Z|[+-]\d{2}:\d{2})$/', $lastClickAt)) throw new InvalidArgumentException('A data/hora do Last-Click deve incluir fuso horário ISO 8601.');
                try { $clickTime = new DateTimeImmutable($lastClickAt); } catch (Throwable $error) { throw new InvalidArgumentException('Data/hora do Last-Click inválida.'); }
                $submitted = new DateTimeImmutable((string)$lead['submitted_at']);
                $age = $submitted->getTimestamp() - $clickTime->getTimestamp();
                if ($age < 0 || $age > 60 * 86400) throw new InvalidArgumentException('O Last-Click informado não ocorreu antes do protocolo dentro da janela válida de 60 dias.');
                $findAffiliate = $pdo->prepare("SELECT id FROM affiliates WHERE code = :code AND status IN ('active','suspended','closed') LIMIT 1");
                $findAffiliate->execute([':code' => $code]);
                $lastClickAffiliateId = (int)$findAffiliate->fetchColumn();
                if ($lastClickAffiliateId < 1) throw new InvalidArgumentException('Código de afiliado do Last-Click não encontrado.');
                $lastClickTime = $clickTime->format(DATE_ATOM);
                $resolvedAffiliateId = $lastClickAffiliateId;
                $reasonCode = 'prior_last_click';
                $outcome = 'last_click_precedence';
                // A solicitação manual não cria uma segunda proteção; a atribuição anterior prevalece.
            } elseif ($decision === 'accept') {
                $status = 'accepted';
                $reasonCode = null;
                $outcome = 'manual_accepted';
            } else {
                throw new InvalidArgumentException('Informe código e data/hora do Last-Click anterior verificado.');
            }
        }

        $protectedUntil = $status === 'accepted' ? $now->modify('+60 days')->format(DATE_ATOM) : null;
        $update = $pdo->prepare("UPDATE affiliate_manual_leads SET status = :status, reviewed_at = :reviewed,
            accepted_at = :accepted, expires_at = :expires, protected_until = :protected,
            reviewer = :reviewer, review_note = :note, affiliate_message = :affiliate_message, updated_at = :updated,
            last_click_affiliate_id = :last_click_id, last_click_at = :last_click_at,
            resolved_affiliate_id = :resolved, attribution_outcome = :outcome, rejection_reason_code = :reason
            WHERE id = :id AND status = 'submitted'");
        $update->execute([
            ':status' => $status, ':reviewed' => $nowText, ':accepted' => $status === 'accepted' ? $nowText : null,
            ':expires' => $protectedUntil, ':protected' => $protectedUntil,
            ':reviewer' => $operator, ':note' => $note,
            ':affiliate_message' => $status === 'accepted' ? 'Indicação aprovada. A proteção segue até ' . $protectedUntil . '.' : 'Indicação não elegível conforme os critérios do programa.',
            ':updated' => $nowText,
            ':last_click_id' => $lastClickAffiliateId, ':last_click_at' => $lastClickTime,
            ':resolved' => $resolvedAffiliateId, ':outcome' => $outcome, ':reason' => $reasonCode,
            ':id' => (int)$lead['id'],
        ]);
        if ($update->rowCount() !== 1) throw new RuntimeException('O protocolo foi alterado por outra sessão.');
        ap_lead_audit($pdo, [
            'lead_id' => (int)$lead['id'], 'affiliate_id' => (int)$lead['affiliate_id'],
            'action' => $outcome, 'previous_status' => $previous, 'new_status' => $status,
            'operator' => $operator, 'note' => $note,
            'metadata' => ['crm_checked' => true, 'resolved_affiliate_id' => $resolvedAffiliateId,
                'last_click_at' => $lastClickTime, 'last_click_affiliate_id' => $lastClickAffiliateId],
            'created_at' => $nowText,
        ]);
        ap_lead_notification_enqueue($pdo, (int)$lead['id'], (int)$lead['affiliate_id'],
            $status === 'accepted' ? 'accepted' : 'rejected', $nowText);
        $pdo->commit();
        $hubSync = $status === 'accepted' ? ap_lead_sync_to_hub($pdo, (int)$lead['id']) : null;
        return ['protocol' => $protocol, 'status' => $status, 'attributionOutcome' => $outcome, 'protectedUntil' => $protectedUntil, 'hubSync' => $hubSync];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function ap_lead_register_proposal(PDO $pdo, string $protocol, string $proposalExpiry, string $note, string $operator): array {
    ap_lead_expire_due($pdo);
    if (!preg_match('/^ALP-\d{8}-[A-F0-9]{8}$/', $protocol)) throw new InvalidArgumentException('Protocolo inválido.');
    ap_lead_validate_internal_note($note);
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare("SELECT * FROM affiliate_manual_leads WHERE protocol = :protocol LIMIT 1");
        $find->execute([':protocol' => $protocol]);
        $lead = $find->fetch();
        if (!$lead || $lead['status'] !== 'accepted' || empty($lead['accepted_at']) || empty($lead['protected_until'])) {
            throw new DomainException('Somente leads aceitos e ainda protegidos podem receber extensão.');
        }
        $accepted = new DateTimeImmutable((string)$lead['accepted_at']);
        if (empty($lead['protected_until']) || new DateTimeImmutable((string)$lead['protected_until']) < ap_lead_now()) throw new DomainException('A proteção original já expirou; não é possível registrar extensão retroativa.');
        $baseExpiry = $accepted->modify('+60 days');
        $maximumExpiry = $accepted->modify('+90 days');
        if (!preg_match('/T.*(?:Z|[+-]\d{2}:\d{2})$/', $proposalExpiry)) throw new InvalidArgumentException('A validade da proposta deve usar ISO 8601 com fuso horário.');
        try { $proposal = new DateTimeImmutable($proposalExpiry); } catch (Throwable $error) { throw new InvalidArgumentException('Data de validade da proposta inválida.'); }
        $now = ap_lead_now();
        if ($proposal <= $baseExpiry || $proposal > $maximumExpiry || $proposal <= $now) {
            throw new InvalidArgumentException('A validade da proposta deve ultrapassar os 60 dias originais e não exceder 30 dias adicionais.');
        }
        $effectiveExpiry = $proposal < $maximumExpiry ? $proposal : $maximumExpiry;
        $nowText = $now->format(DATE_ATOM);
        $update = $pdo->prepare("UPDATE affiliate_manual_leads SET proposal_sent_at = :sent,
            proposal_expires_at = :proposal_expiry, protected_until = :protected,
            expires_at = :expires, affiliate_message = 'A validade da proteção foi atualizada conforme a proposta formal registrada.', updated_at = :updated WHERE id = :id AND status = 'accepted'");
        $update->execute([
            ':sent' => $nowText, ':proposal_expiry' => $proposal->format(DATE_ATOM),
            ':protected' => $effectiveExpiry->format(DATE_ATOM), ':expires' => $effectiveExpiry->format(DATE_ATOM),
            ':updated' => $nowText, ':id' => (int)$lead['id'],
        ]);
        ap_lead_audit($pdo, [
            'lead_id' => (int)$lead['id'], 'affiliate_id' => (int)$lead['affiliate_id'],
            'action' => 'proposal_extension', 'previous_status' => 'accepted', 'new_status' => 'accepted',
            'operator' => $operator, 'note' => $note,
            'metadata' => ['proposal_sent_at' => $nowText, 'proposal_expires_at' => $proposal->format(DATE_ATOM),
                'protected_until' => $effectiveExpiry->format(DATE_ATOM)],
            'created_at' => $nowText,
        ]);
        $pdo->commit();
        return ['protocol' => $protocol, 'protectedUntil' => $effectiveExpiry->format(DATE_ATOM)];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function ap_lead_mark_converted(PDO $pdo, string $protocol, string $reference, string $note, string $operator, ?string $eventId = null): array {
    if (!preg_match('/^ALP-\d{8}-[A-F0-9]{8}$/', $protocol) || $reference === '' || strlen($reference) > 190) {
        throw new InvalidArgumentException('Protocolo e referência da conversão são obrigatórios.');
    }
    if ($eventId !== null && !preg_match('/^[A-Za-z0-9_-]{1,190}$/', $eventId)) {
        throw new InvalidArgumentException('Identificador do evento de conversão inválido.');
    }
    ap_lead_validate_internal_note($note);
    ap_lead_expire_due($pdo);
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare("SELECT * FROM affiliate_manual_leads WHERE protocol = :protocol LIMIT 1");
        $find->execute([':protocol' => $protocol]);
        $lead = $find->fetch();
        if (!$lead) throw new DomainException('Protocolo de indicação não encontrado.');

        if ($eventId !== null) {
            $receipt = $pdo->prepare("SELECT event_id, lead_id, payment_reference
                FROM affiliate_manual_lead_conversion_events WHERE event_id = :event LIMIT 1");
            $receipt->execute([':event' => $eventId]);
            $existingReceipt = $receipt->fetch();
            if ($existingReceipt) {
                if ((int)$existingReceipt['lead_id'] !== (int)$lead['id']
                    || !hash_equals((string)$existingReceipt['payment_reference'], $reference)) {
                    throw new DomainException('Identificador de evento já utilizado para outra conversão.');
                }
                $pdo->commit();
                return ['protocol' => $protocol, 'status' => (string)$lead['status'], 'duplicate' => true, 'eventDuplicate' => true];
            }
        }

        if ($lead['status'] === 'converted' && hash_equals((string)$lead['conversion_reference'], $reference)) {
            if ($eventId !== null) {
                $receiptInsert = $pdo->prepare("INSERT INTO affiliate_manual_lead_conversion_events
                    (event_id, lead_id, affiliate_id, payment_reference, received_at)
                    VALUES (:event, :lead, :affiliate, :reference, :received)");
                $receiptInsert->execute([
                    ':event' => $eventId, ':lead' => (int)$lead['id'], ':affiliate' => (int)$lead['affiliate_id'],
                    ':reference' => $reference, ':received' => ap_lead_now()->format(DATE_ATOM),
                ]);
            }
            $pdo->commit();
            return ['protocol' => $protocol, 'status' => 'converted', 'duplicate' => true, 'eventRecorded' => $eventId !== null];
        }
        if ($lead['status'] !== 'accepted') throw new DomainException('Somente leads aceitos e ainda protegidos podem ser marcados como convertidos.');
        if (empty($lead['protected_until']) || new DateTimeImmutable((string)$lead['protected_until']) < ap_lead_now()) throw new DomainException('A proteção da indicação expirou.');
        $now = ap_lead_now()->format(DATE_ATOM);
        $update = $pdo->prepare("UPDATE affiliate_manual_leads SET status = 'converted', converted_at = :now,
            conversion_reference = :reference, affiliate_message = 'Conversão confirmada pela equipe AllLogic Online.', updated_at = :now WHERE id = :id AND status = 'accepted'");
        $update->execute([':now' => $now, ':reference' => $reference, ':id' => (int)$lead['id']]);
        if ($update->rowCount() !== 1) throw new RuntimeException('O protocolo foi alterado por outra sessão.');
        ap_lead_audit($pdo, [
            'lead_id' => (int)$lead['id'], 'affiliate_id' => (int)$lead['affiliate_id'],
            'action' => 'converted', 'previous_status' => 'accepted', 'new_status' => 'converted',
            'operator' => $operator, 'note' => $note,
            'metadata' => ['conversion_reference' => $reference] + ($eventId !== null ? ['asaas_event_id' => $eventId] : []),
            'created_at' => $now,
        ]);
        ap_lead_notification_enqueue($pdo, (int)$lead['id'], (int)$lead['affiliate_id'], 'converted', $now);
        if ($eventId !== null) {
            $receiptInsert = $pdo->prepare("INSERT INTO affiliate_manual_lead_conversion_events
                (event_id, lead_id, affiliate_id, payment_reference, received_at)
                VALUES (:event, :lead, :affiliate, :reference, :received)");
            $receiptInsert->execute([
                ':event' => $eventId, ':lead' => (int)$lead['id'], ':affiliate' => (int)$lead['affiliate_id'],
                ':reference' => $reference, ':received' => $now,
            ]);
        }
        $pdo->commit();
        return ['protocol' => $protocol, 'status' => 'converted', 'eventRecorded' => $eventId !== null];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function ap_lead_anonymize(PDO $pdo, string $protocol, string $operator): array {
    if (!preg_match('/^ALP-\d{8}-[A-F0-9]{8}$/', $protocol)) {
        throw new InvalidArgumentException('Protocolo inválido.');
    }
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare('SELECT * FROM affiliate_manual_leads WHERE protocol = :protocol LIMIT 1');
        $find->execute([':protocol' => $protocol]);
        $lead = $find->fetch();
        if (!$lead) throw new OutOfBoundsException('Protocolo não encontrado.');
        if (!in_array($lead['status'], ['rejected','expired','converted'], true)) {
            throw new DomainException('Somente indicações encerradas podem ter os dados pessoais anonimizados.');
        }
        if (!empty($lead['anonymized_at'])) throw new DomainException('Os dados deste protocolo já foram anonimizados.');
        $now = ap_lead_now()->format(DATE_ATOM);
        $update = $pdo->prepare("UPDATE affiliate_manual_leads SET normalized_email = NULL, normalized_phone = NULL,
            company_name = NULL, company_cnpj = NULL, website = NULL, contact_name = NULL,
            product_interest = NULL, review_note = NULL, affiliate_message = 'Dados pessoais anonimizados conforme solicitação de privacidade.',
            anonymized_at = :now, updated_at = :now WHERE id = :id");
        $update->execute([':now' => $now, ':id' => (int)$lead['id']]);
        ap_lead_audit($pdo, [
            'lead_id' => (int)$lead['id'], 'affiliate_id' => (int)$lead['affiliate_id'],
            'action' => 'privacy_anonymized', 'previous_status' => (string)$lead['status'],
            'new_status' => (string)$lead['status'], 'operator' => $operator,
            'note' => 'Dados pessoais anonimizados após solicitação de privacidade.',
            'metadata' => ['protocol' => $protocol], 'created_at' => $now,
        ]);
        $pdo->commit();
        return ['protocol' => $protocol, 'status' => (string)$lead['status'], 'anonymizedAt' => $now];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function ap_lead_resolve_attribution(PDO $pdo, array $payload): array {
    $email = strtolower(trim((string)($payload['email'] ?? '')));
    $phone = ap_lead_normalize_phone((string)($payload['phone'] ?? ''));
    $cnpj = ap_lead_normalize_cnpj((string)($payload['cnpj'] ?? ''));
    $currentCode = strtoupper(trim((string)($payload['currentAffiliateCode'] ?? '')));
    $clickedAtRaw = trim((string)($payload['currentAffiliateClickedAt'] ?? ''));
    $clickProof = strtolower(trim((string)($payload['currentAffiliateClickProof'] ?? '')));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 ||
        strlen($phone) < 10 || strlen($phone) > 13 ||
        ($cnpj !== '' && !preg_match('/^\d{14}$/', $cnpj))) {
        throw new InvalidArgumentException('Dados mínimos de identificação do prospect inválidos.');
    }
    if ($currentCode !== '' && !preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $currentCode)) $currentCode = '';
    if ($currentCode !== '') {
        $validCurrent = $pdo->prepare("SELECT id FROM affiliates WHERE code = :code AND status IN ('active','suspended','closed') LIMIT 1");
        $validCurrent->execute([':code' => $currentCode]);
        if (!$validCurrent->fetchColumn()) $currentCode = '';
    }

    ap_lead_expire_due($pdo);
    $now = ap_lead_now();
    $stmt = $pdo->prepare("SELECT l.id, l.protocol, l.submitted_at, l.protected_until,
            l.affiliate_id, a.code AS affiliate_code
        FROM affiliate_manual_leads l
        JOIN affiliates a ON a.id = l.affiliate_id
        WHERE l.status = 'accepted' AND l.attribution_outcome = 'manual_accepted'
          AND l.protected_until >= :now
          AND (
            (:cnpj_check <> '' AND l.company_cnpj = :cnpj_match)
            OR (l.normalized_email = :email AND l.normalized_phone = :phone)
          )
        ORDER BY l.accepted_at DESC, l.id DESC LIMIT 2");
    $stmt->execute([':now' => $now->format(DATE_ATOM), ':cnpj_check' => $cnpj, ':cnpj_match' => $cnpj, ':email' => $email, ':phone' => $phone]);
    $matches = $stmt->fetchAll();
    if (count($matches) > 1) {
        return ['affiliateCode' => $currentCode ?: null, 'source' => $currentCode ? 'last_click_ambiguous_manual_lead' : 'unassigned_ambiguous_manual_lead', 'protocol' => null, 'manualLeadFound' => true];
    }
    if (!$matches) {
        return ['affiliateCode' => $currentCode ?: null, 'source' => $currentCode ? 'last_click' : 'unassigned', 'protocol' => null, 'manualLeadFound' => false];
    }

    $lead = $matches[0];
    if ($currentCode !== '') {
        // Sem timestamp confiável, preserva a atribuição existente em vez de sobrescrevê-la.
        if ($clickedAtRaw === '' || !preg_match('/T.*(?:Z|[+-]\d{2}:\d{2})$/', $clickedAtRaw)) {
            return ['affiliateCode' => $currentCode, 'source' => 'last_click_timestamp_unverified', 'protocol' => $lead['protocol'], 'manualLeadFound' => true];
        }
        $expectedClickProof = ap_lead_click_proof($currentCode, $clickedAtRaw);
        if (!$expectedClickProof || !preg_match('/^[a-f0-9]{64}$/', $clickProof) || !hash_equals($expectedClickProof, $clickProof)) {
            return ['affiliateCode' => $currentCode, 'source' => 'last_click_proof_unverified', 'protocol' => $lead['protocol'], 'manualLeadFound' => true];
        }
        try { $clickedAt = new DateTimeImmutable($clickedAtRaw); } catch (Throwable $error) {
            return ['affiliateCode' => $currentCode, 'source' => 'last_click_timestamp_invalid', 'protocol' => $lead['protocol'], 'manualLeadFound' => true];
        }
        $age = $now->getTimestamp() - $clickedAt->getTimestamp();
        if ($age < -300) {
            return ['affiliateCode' => $currentCode, 'source' => 'last_click_timestamp_future', 'protocol' => $lead['protocol'], 'manualLeadFound' => true];
        }
        if ($age <= 60 * 86400 && $clickedAt->getTimestamp() < (new DateTimeImmutable((string)$lead['submitted_at']))->getTimestamp()) {
            return ['affiliateCode' => $currentCode, 'source' => 'prior_last_click', 'protocol' => $lead['protocol'], 'manualLeadFound' => true];
        }
        if ($age > 60 * 86400) $currentCode = '';
    }

    return [
        'affiliateCode' => (string)$lead['affiliate_code'],
        'source' => 'manual_lead',
        'protocol' => (string)$lead['protocol'],
        'manualLeadFound' => true,
    ];
}
