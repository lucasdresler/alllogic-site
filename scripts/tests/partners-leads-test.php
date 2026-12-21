<?php
declare(strict_types=1);
require_once __DIR__ . '/../../public/api/partners-leads.php';

function leadAssert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function leadDb(): PDO {
    $db = new PDO('sqlite::memory:');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->exec("CREATE TABLE affiliates (id INTEGER PRIMARY KEY, code TEXT UNIQUE, status TEXT, email TEXT)");
    $db->exec("INSERT INTO affiliates VALUES (1, 'AL-A1B2C3D4', 'active', 'afiliado1@example.invalid'), (2, 'AL-B1C2D3E4', 'active', 'afiliado2@example.invalid')");
    $db->exec("CREATE TABLE affiliate_manual_leads (
      id INTEGER PRIMARY KEY AUTOINCREMENT, protocol TEXT UNIQUE, affiliate_id INTEGER,
      normalized_email TEXT, normalized_phone TEXT, company_name TEXT, status TEXT,
      submitted_at TEXT, reviewed_at TEXT, expires_at TEXT, protected_until TEXT,
      reviewer TEXT, review_note TEXT, converted_at TEXT, conversion_reference TEXT,
      created_at TEXT, updated_at TEXT, company_cnpj TEXT, website TEXT, contact_name TEXT,
      product_interest TEXT, lawful_basis_confirmed INTEGER DEFAULT 0, review_due_at TEXT, professional_profile TEXT, person_type TEXT,
      accepted_at TEXT, proposal_sent_at TEXT, proposal_expires_at TEXT,
      last_click_affiliate_id INTEGER, last_click_at TEXT, resolved_affiliate_id INTEGER,
      attribution_outcome TEXT DEFAULT 'pending_review', rejection_reason_code TEXT, affiliate_message TEXT, anonymized_at TEXT
    )");
    $db->exec("CREATE UNIQUE INDEX uq_test_email ON affiliate_manual_leads(normalized_email) WHERE normalized_email IS NOT NULL AND status IN ('submitted','accepted')");
    $db->exec("CREATE UNIQUE INDEX uq_test_phone ON affiliate_manual_leads(normalized_phone) WHERE normalized_phone IS NOT NULL AND status IN ('submitted','accepted')");
    $db->exec("CREATE UNIQUE INDEX uq_test_cnpj ON affiliate_manual_leads(company_cnpj) WHERE company_cnpj IS NOT NULL AND status IN ('submitted','accepted')");
    $db->exec("CREATE TABLE affiliate_manual_lead_audit (
      id INTEGER PRIMARY KEY AUTOINCREMENT, lead_id INTEGER, affiliate_id INTEGER, action TEXT,
      previous_status TEXT, new_status TEXT, operator TEXT, note TEXT, metadata_json TEXT, created_at TEXT
    )");
    $db->exec("CREATE TABLE affiliate_manual_lead_notifications (
      id INTEGER PRIMARY KEY AUTOINCREMENT, lead_id INTEGER, affiliate_id INTEGER, event_type TEXT,
      status TEXT DEFAULT 'pending', attempts INTEGER DEFAULT 0, max_attempts INTEGER DEFAULT 5,
      next_attempt_at TEXT, claimed_at TEXT, sent_at TEXT, last_error_category TEXT, created_at TEXT,
      UNIQUE (lead_id, event_type)
    )");
    $db->exec("CREATE TABLE affiliate_manual_lead_conversion_events (
      event_id TEXT PRIMARY KEY, lead_id INTEGER, affiliate_id INTEGER, payment_reference TEXT, received_at TEXT
    )");
    $db->exec("CREATE TRIGGER trg_test_conversion_events_update BEFORE UPDATE ON affiliate_manual_lead_conversion_events BEGIN SELECT RAISE(ABORT, 'append-only'); END");
    $db->exec("CREATE TRIGGER trg_test_conversion_events_delete BEFORE DELETE ON affiliate_manual_lead_conversion_events BEGIN SELECT RAISE(ABORT, 'append-only'); END");
    $db->exec("CREATE TRIGGER trg_test_audit_update BEFORE UPDATE ON affiliate_manual_lead_audit BEGIN SELECT RAISE(ABORT, 'append-only'); END");
    $db->exec("CREATE TRIGGER trg_test_audit_delete BEFORE DELETE ON affiliate_manual_lead_audit BEGIN SELECT RAISE(ABORT, 'append-only'); END");
    return $db;
}
function leadInput(string $suffix): array {
    return [
      'companyName' => 'Empresa Teste ' . $suffix,
      'cnpj' => '11222333000181',
      'website' => 'https://empresa-' . strtolower($suffix) . '.example',
      'contactName' => 'Contato Comercial',
      'email' => 'contato-' . strtolower($suffix) . '@example.invalid',
      'phone' => '1198765' . str_pad((string)strlen($suffix), 4, '0', STR_PAD_LEFT),
      'productInterest' => 'Agillex Agenda',
      'lawfulBasisConfirmed' => true,
    ];
}

$db = leadDb();
leadAssert(ap_lead_valid_cnpj('11222333000181'), 'CNPJ válido aceito');
leadAssert(!ap_lead_valid_cnpj('11111111111111'), 'CNPJ repetido rejeitado');
$friday = new DateTimeImmutable('2026-12-18T10:00:00-03:00');
$deadline = ap_lead_business_deadline($friday, 2);
leadAssert($deadline->format('Y-m-d') === '2026-12-22', 'SLA de dois dias úteis ignora fim de semana');
$regionalHoliday = new DateTimeImmutable('2026-12-21T10:00:00-03:00');
leadAssert(!ap_lead_is_business_day($regionalHoliday, ['2026-12-21']), 'feriado regional configurado é excluído do dia útil');
leadAssert(ap_lead_business_deadline($friday, 1, ['2026-12-21'])->format('Y-m-d') === '2026-12-22', 'SLA respeita feriado estadual/municipal configurado');
leadAssert(ap_lead_is_business_day($regionalHoliday, ['data-invalida']), 'data regional inválida é ignorada sem bloquear calendário');
$spJan25 = new DateTimeImmutable('2027-01-25T10:00:00-03:00');
$spJul9 = new DateTimeImmutable('2026-07-09T10:00:00-03:00');
$spCorpus2026 = new DateTimeImmutable('2026-06-04T10:00:00-03:00');
$spCorpus2027 = new DateTimeImmutable('2027-05-27T10:00:00-03:00');
leadAssert(in_array('2027-01-25', ap_lead_regional_holidays(2027), true) && !ap_lead_is_business_day($spJan25), 'calendário São Paulo capital exclui aniversário municipal em dia útil');
leadAssert(!ap_lead_is_business_day($spJul9), 'calendário São Paulo capital exclui feriado estadual de 9 de julho');
leadAssert(!ap_lead_is_business_day($spCorpus2026), 'Corpus Christi 2026 calculado como feriado municipal');
leadAssert(!ap_lead_is_business_day($spCorpus2027), 'Corpus Christi móvel recalculado para 2027');
leadAssert(!ap_lead_is_business_day(new DateTimeImmutable('2026-11-02T10:00:00-03:00')), 'calendário exclui Finados municipal/nacional');
leadAssert(!ap_lead_is_business_day(new DateTimeImmutable('2026-11-20T10:00:00-03:00')), 'calendário exclui Consciência Negra');
leadAssert(!ap_lead_is_business_day(new DateTimeImmutable('2026-04-03T10:00:00-03:00')), 'Sexta-feira Santa é excluída sem extensão calendar');
leadAssert(ap_lead_business_deadline(new DateTimeImmutable('2026-04-02T10:00:00-03:00'), 1)->format('Y-m-d') === '2026-04-06', 'SLA pula Sexta-feira Santa e fim de semana');

$first = ap_lead_submission($db, 1, leadInput('A'));
leadAssert((bool)preg_match('/^ALP-\d{8}-[A-F0-9]{8}$/', $first['protocol']), 'protocolo único no formato esperado');
$lead = $db->query("SELECT * FROM affiliate_manual_leads WHERE protocol = " . $db->quote($first['protocol']))->fetch();
leadAssert($lead['status'] === 'submitted', 'novo lead inicia submitted');
leadAssert($lead['review_due_at'] !== null, 'prazo de resposta calculado');
leadAssert((int)$lead['lawful_basis_confirmed'] === 1, 'declaração de base legítima persistida');
leadAssert((int)$db->query('SELECT COUNT(*) FROM affiliate_manual_lead_audit')->fetchColumn() === 1, 'submissão auditada');
leadAssert((int)$db->query("SELECT COUNT(*) FROM affiliate_manual_lead_notifications WHERE event_type='submitted' AND status='pending'")->fetchColumn() === 1, 'notificação de protocolo enfileirada na transação');

try {
    ap_lead_submission($db, 2, leadInput('A'));
    throw new RuntimeException('duplicata ativa deveria ser rejeitada');
} catch (DomainException $expected) {}
try {
    $bad = leadInput('BAD'); $bad['cnpj'] = '11111111111111';
    ap_lead_submission($db, 1, $bad);
    throw new RuntimeException('CNPJ inválido deveria ser rejeitado');
} catch (InvalidArgumentException $expected) {}
try {
    $bad = leadInput('NOBASIS'); $bad['lawfulBasisConfirmed'] = false;
    ap_lead_submission($db, 1, $bad);
    throw new RuntimeException('ausência de base legítima deveria ser rejeitada');
} catch (InvalidArgumentException $expected) {}

$accepted = ap_lead_review($db, $first['protocol'], 'accept', 'CRM verificado sem conflito.', 'admin-test', true, false, null, null);
leadAssert($accepted['status'] === 'accepted', 'lead aceito após revisão');
$acceptedRow = $db->query("SELECT * FROM affiliate_manual_leads WHERE protocol = " . $db->quote($first['protocol']))->fetch();
$expectedExpiry = (new DateTimeImmutable($acceptedRow['accepted_at']))->modify('+60 days')->format(DATE_ATOM);
leadAssert($acceptedRow['protected_until'] === $expectedExpiry, 'proteção de 60 dias contada da aceitação');
leadAssert((int)$db->query("SELECT COUNT(*) FROM affiliate_manual_lead_notifications WHERE event_type='accepted' AND status='pending'")->fetchColumn() === 1, 'notificação de aprovação enfileirada');

$proposalExpiry = (new DateTimeImmutable($acceptedRow['accepted_at']))->modify('+80 days')->format(DATE_ATOM);
$proposal = ap_lead_register_proposal($db, $first['protocol'], $proposalExpiry, 'Proposta formal enviada e registrada.', 'admin-test');
leadAssert($proposal['protectedUntil'] === (new DateTimeImmutable($proposalExpiry))->format(DATE_ATOM), 'proposta estende proteção até sua validade');
try {
    $tooLate = (new DateTimeImmutable($acceptedRow['accepted_at']))->modify('+91 days')->format(DATE_ATOM);
    ap_lead_register_proposal($db, $first['protocol'], $tooLate, 'Tentativa de extensão excessiva.', 'admin-test');
    throw new RuntimeException('extensão superior a 30 dias deveria falhar');
} catch (InvalidArgumentException $expected) {}

$converted = ap_lead_mark_converted($db, $first['protocol'], 'asaas-payment:pay-event-001', 'Conversão confirmada no Asaas.', 'asaas-webhook', 'evt-lead-conversion-001');
leadAssert($converted['status'] === 'converted' && !empty($converted['eventRecorded']), 'conversão e recibo Asaas registrados juntos');
$convertedDuplicate = ap_lead_mark_converted($db, $first['protocol'], 'asaas-payment:pay-event-001', 'Reentrega idempotente.', 'asaas-webhook', 'evt-lead-conversion-001');
leadAssert(!empty($convertedDuplicate['duplicate']) && !empty($convertedDuplicate['eventDuplicate']), 'replay do mesmo eventId é idempotente');
$paymentDuplicate = ap_lead_mark_converted($db, $first['protocol'], 'asaas-payment:pay-event-001', 'Outro evento do mesmo pagamento.', 'asaas-webhook', 'evt-lead-conversion-002');
leadAssert(!empty($paymentDuplicate['duplicate']) && !empty($paymentDuplicate['eventRecorded']), 'novo eventId para o mesmo pagamento registra recibo sem reconverter');
leadAssert((int)$db->query("SELECT COUNT(*) FROM affiliate_manual_lead_conversion_events WHERE lead_id = " . (int)$acceptedRow['id'])->fetchColumn() === 2, 'dois eventIds distintos ficam registrados para o mesmo pagamento');
$conversionAuditRow = $db->query("SELECT metadata_json FROM affiliate_manual_lead_audit WHERE lead_id = " . (int)$acceptedRow['id'] . " AND action='converted' ORDER BY id DESC LIMIT 1")->fetchColumn();
$conversionAuditMetadata = json_decode((string)$conversionAuditRow, true);
leadAssert(($conversionAuditMetadata['asaas_event_id'] ?? null) === 'evt-lead-conversion-001', 'eventId é preservado nos metadados da auditoria da conversão');
try {
    ap_lead_mark_converted($db, $first['protocol'], 'asaas-payment:pay-different-reference', 'Conflito de referência.', 'asaas-webhook', 'evt-lead-conversion-001');
    throw new RuntimeException('eventId reutilizado com outra referência no mesmo lead deveria falhar');
} catch (DomainException $expected) {}
try {
    ap_lead_mark_converted($db, $first['protocol'], 'asaas-payment:pay-event-001', 'EventId inválido.', 'asaas-webhook', 'invalid event id!');
    throw new RuntimeException('eventId fora do contrato deveria falhar');
} catch (InvalidArgumentException $expected) {}
$collisionProtocol = 'ALP-20261217-EEEEEEEE';
$db->prepare("INSERT INTO affiliate_manual_leads (protocol, affiliate_id, status, submitted_at, created_at, updated_at) VALUES (:protocol, 1, 'submitted', :now, :now, :now)")->execute([':protocol' => $collisionProtocol, ':now' => ap_lead_now()->format(DATE_ATOM)]);
try {
    ap_lead_mark_converted($db, $collisionProtocol, 'asaas-payment:pay-other', 'Conflito de eventId.', 'asaas-webhook', 'evt-lead-conversion-001');
    throw new RuntimeException('reutilização de eventId em outro protocolo deveria falhar');
} catch (DomainException $expected) {}
leadAssert((int)$db->query("SELECT COUNT(*) FROM affiliate_manual_lead_notifications WHERE event_type='converted'")->fetchColumn() === 1, 'notificação de conversão criada uma única vez');
$sentNotifications = [];
$notificationResult = ap_lead_notification_process($db, 20, static function (string $to, string $subject, string $body, string $headers) use (&$sentNotifications): bool {
    $sentNotifications[] = ['to' => $to, 'subject' => $subject, 'body' => $body, 'headers' => $headers];
    return true;
});
leadAssert($notificationResult['sent'] === 3 && count($sentNotifications) === 3, 'worker entrega as três notificações do ciclo de vida');
leadAssert((int)$db->query("SELECT COUNT(*) FROM affiliate_manual_lead_notifications WHERE status='sent'")->fetchColumn() === 3, 'notificações ficam marcadas como enviadas');
leadAssert(strpos($sentNotifications[0]['body'], $first['protocol']) !== false, 'mensagem contém protocolo sem dados pessoais do prospect');
leadAssert((int)$db->query("SELECT COUNT(*) FROM affiliate_manual_lead_audit WHERE lead_id = " . (int)$acceptedRow['id'])->fetchColumn() === 4, 'submissão, aceitação, proposta e conversão auditadas');
$anonymized = ap_lead_anonymize($db, $first['protocol'], 'admin-privacy');
leadAssert(!empty($anonymized['anonymizedAt']), 'anonimização gera timestamp');
$anonymizedRow = $db->query("SELECT normalized_email, normalized_phone, company_name, company_cnpj, contact_name, product_interest, anonymized_at FROM affiliate_manual_leads WHERE protocol = " . $db->quote($first['protocol']))->fetch();
leadAssert($anonymizedRow['normalized_email'] === null && $anonymizedRow['normalized_phone'] === null && $anonymizedRow['company_name'] === null && $anonymizedRow['company_cnpj'] === null && $anonymizedRow['contact_name'] === null && $anonymizedRow['product_interest'] === null && !empty($anonymizedRow['anonymized_at']), 'dados pessoais anonimizados preservando protocolo');
try {
    ap_lead_anonymize($db, $first['protocol'], 'admin-privacy');
    throw new RuntimeException('segunda anonimização deveria ser recusada');
} catch (DomainException $expected) {}

$second = ap_lead_submission($db, 1, leadInput('B'));
$clickAt = (new DateTimeImmutable($second['submittedAt']))->modify('-2 days')->format(DATE_ATOM);
$precedence = ap_lead_review($db, $second['protocol'], 'accept', 'Last-Click anterior verificado no Hub.', 'admin-test', true, false, 'AL-B1C2D3E4', $clickAt);
leadAssert($precedence['status'] === 'rejected', 'lead manual não supera Last-Click anterior');
leadAssert($precedence['attributionOutcome'] === 'last_click_precedence', 'precedência registrada');
$precedenceRow = $db->query("SELECT resolved_affiliate_id, last_click_affiliate_id, rejection_reason_code FROM affiliate_manual_leads WHERE protocol = " . $db->quote($second['protocol']))->fetch();
leadAssert((int)$precedenceRow['resolved_affiliate_id'] === 2 && (int)$precedenceRow['last_click_affiliate_id'] === 2, 'afiliado do Last-Click preservado como vencedor');
leadAssert($precedenceRow['rejection_reason_code'] === 'prior_last_click', 'motivo de conflito registrado');

$third = ap_lead_submission($db, 1, leadInput('C'));
try {
    ap_lead_review($db, $third['protocol'], 'accept', 'CRM consultado com conflito.', 'admin-test', true, true, null, null);
    throw new RuntimeException('aceitação com conflito no CRM deveria falhar');
} catch (DomainException $expected) {}
try {
    ap_lead_review($db, $third['protocol'], 'accept', 'CRM não consultado.', 'admin-test', false, false, null, null);
    throw new RuntimeException('revisão sem consulta ao CRM deveria falhar');
} catch (InvalidArgumentException $expected) {}
$rejected = ap_lead_review($db, $third['protocol'], 'reject', 'Cliente já consta na base comercial.', 'admin-test', true, true, null, null, 'existing_customer');
leadAssert($rejected['status'] === 'rejected', 'lead em conflito recusado');
leadAssert($db->query("SELECT rejection_reason_code FROM affiliate_manual_leads WHERE protocol = " . $db->quote($third['protocol']))->fetchColumn() === 'existing_customer', 'motivo de recusa codificado');
$rejectedNotificationId = (int)$db->query("SELECT id FROM affiliate_manual_lead_notifications WHERE lead_id = (SELECT id FROM affiliate_manual_leads WHERE protocol = " . $db->quote($third['protocol']) . ") AND event_type='rejected'")->fetchColumn();
$db->exec("UPDATE affiliate_manual_lead_notifications SET next_attempt_at='2999-01-01T00:00:00+00:00' WHERE status='pending'");
$db->exec("UPDATE affiliate_manual_lead_notifications SET next_attempt_at='2000-01-01T00:00:00+00:00' WHERE id = " . $rejectedNotificationId);
$rejectedMessages = [];
$rejectedDelivery = ap_lead_notification_process($db, 1, static function (string $to, string $subject, string $body, string $headers) use (&$rejectedMessages): bool {
    $rejectedMessages[] = $body;
    return true;
});
leadAssert($rejectedDelivery['sent'] === 1 && count($rejectedMessages) === 1, 'notificação genérica de recusa enviada');
leadAssert(strpos($rejectedMessages[0], 'Cliente já consta') === false, 'notificação de recusa não revela justificativa interna do CRM');

$fourth = ap_lead_submission($db, 1, leadInput('D'));
$db->exec("UPDATE affiliate_manual_leads SET status='accepted', accepted_at='2026-01-01T10:00:00-03:00', protected_until='2026-02-01T10:00:00-03:00' WHERE protocol = " . $db->quote($fourth['protocol']));
$expired = ap_lead_expire_due($db);
leadAssert($expired === 1, 'proteção vencida expirada automaticamente');
leadAssert($db->query("SELECT status FROM affiliate_manual_leads WHERE protocol = " . $db->quote($fourth['protocol']))->fetchColumn() === 'expired', 'status expired persistido');
leadAssert(ap_lead_expire_due($db) === 0, 'expiração idempotente');
leadAssert((int)$db->query("SELECT COUNT(*) FROM affiliate_manual_lead_notifications WHERE lead_id = (SELECT id FROM affiliate_manual_leads WHERE protocol = " . $db->quote($fourth['protocol']) . ") AND event_type='expired'")->fetchColumn() === 1, 'expiração enfileira notificação ao afiliado');

$retryInput = leadInput('RETRY');
$retryInput['cnpj'] = '';
$retryInput['personType'] = 'pf';
$retryInput['document'] = '52998224725';
$retryInput['professionalProfile'] = 'https://professional.example/perfil';
$retryInput['website'] = 'https://retry-company.example';
$retryLead = ap_lead_submission($db, 1, $retryInput);
$retryNotificationId = (int)$db->query("SELECT id FROM affiliate_manual_lead_notifications WHERE lead_id = (SELECT id FROM affiliate_manual_leads WHERE protocol = " . $db->quote($retryLead['protocol']) . ") AND event_type='submitted'")->fetchColumn();
$db->exec("UPDATE affiliate_manual_lead_notifications SET next_attempt_at='2999-01-01T00:00:00+00:00' WHERE status='pending'");
$db->exec("UPDATE affiliate_manual_lead_notifications SET next_attempt_at='2000-01-01T00:00:00+00:00' WHERE id = " . $retryNotificationId);
$failedDelivery = ap_lead_notification_process($db, 1, static function (): bool { return false; });
leadAssert($failedDelivery['retry'] === 1, 'falha de transporte mantém notificação para retry');
$retryRow = $db->query("SELECT status, attempts, last_error_category FROM affiliate_manual_lead_notifications WHERE id = " . $retryNotificationId)->fetch();
leadAssert($retryRow['status'] === 'pending' && (int)$retryRow['attempts'] === 1 && $retryRow['last_error_category'] === 'mail_transport_failed', 'falha de envio registra retry sem expor conteúdo');
$db->exec("UPDATE affiliate_manual_lead_notifications SET next_attempt_at='2000-01-01T00:00:00+00:00' WHERE id = " . $retryNotificationId);
$recoveredDelivery = ap_lead_notification_process($db, 1, static function (): bool { return true; });
leadAssert($recoveredDelivery['sent'] === 1, 'retry recupera envio após falha temporária');

putenv('ALLLOGIC_PARTNERS_WEBHOOK_SECRET=partners-lead-test-secret');
$fifth = ap_lead_submission($db, 1, leadInput('E'));
$db->exec("UPDATE affiliate_manual_leads SET status='accepted', accepted_at=datetime('now'), protected_until=datetime('now','+50 days'), submitted_at=datetime('now','-2 days'), attribution_outcome='manual_accepted' WHERE protocol = " . $db->quote($fifth['protocol']));
$beforeClick = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->modify('-3 days')->format(DATE_ATOM);
$beforeProof = ap_lead_click_proof('AL-B1C2D3E4', $beforeClick);
$priorResult = ap_lead_resolve_attribution($db, [
    'email' => 'contato-e@example.invalid', 'phone' => '11987650001', 'cnpj' => '11222333000181',
    'currentAffiliateCode' => 'AL-B1C2D3E4', 'currentAffiliateClickedAt' => $beforeClick,
    'currentAffiliateClickProof' => $beforeProof,
]);
leadAssert($priorResult['affiliateCode'] === 'AL-B1C2D3E4' && $priorResult['source'] === 'prior_last_click', 'Last-Click anterior assinado prevalece');
$afterClick = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->modify('-1 day')->format(DATE_ATOM);
$afterProof = ap_lead_click_proof('AL-B1C2D3E4', $afterClick);
$manualResult = ap_lead_resolve_attribution($db, [
    'email' => 'contato-e@example.invalid', 'phone' => '11987650001', 'cnpj' => '11222333000181',
    'currentAffiliateCode' => 'AL-B1C2D3E4', 'currentAffiliateClickedAt' => $afterClick,
    'currentAffiliateClickProof' => $afterProof,
]);
leadAssert($manualResult['affiliateCode'] === 'AL-A1B2C3D4' && $manualResult['source'] === 'manual_lead', 'lead manual prevalece sobre clique posterior assinado');
$manualWithoutClick = ap_lead_resolve_attribution($db, [
    'email' => 'contato-e@example.invalid', 'phone' => '11987650001', 'cnpj' => '11222333000181',
]);
leadAssert($manualWithoutClick['affiliateCode'] === 'AL-A1B2C3D4', 'lead manual prevalece sem clique concorrente');
$unverified = ap_lead_resolve_attribution($db, [
    'email' => 'contato-e@example.invalid', 'phone' => '11987650001', 'cnpj' => '11222333000181',
    'currentAffiliateCode' => 'AL-B1C2D3E4', 'currentAffiliateClickedAt' => $afterClick,
    'currentAffiliateClickProof' => str_repeat('0', 64),
]);
leadAssert($unverified['affiliateCode'] === 'AL-B1C2D3E4' && $unverified['source'] === 'last_click_proof_unverified', 'prova de clique inválida preserva Last-Click e falha fechado');
// Claims abandonados: recupera somente quando ainda há tentativas disponíveis.
// Isola a fila para que notificações pendentes de cenários anteriores não contaminem a contagem.
$db->exec("UPDATE affiliate_manual_lead_notifications SET next_attempt_at = '2999-01-01T00:00:00+00:00' WHERE status = 'pending'");
// Isola a fila para que notificações pendentes de cenários anteriores não contaminem a contagem.
$retryLeadRow = $db->query("SELECT id, affiliate_id FROM affiliate_manual_leads WHERE protocol = " . $db->quote($retryLead['protocol']))->fetch();
$staleRecoverableId = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM affiliate_manual_lead_notifications")->fetchColumn();
$staleExhaustedId = $staleRecoverableId + 1;
$staleInsert = $db->prepare("INSERT INTO affiliate_manual_lead_notifications
    (id, lead_id, affiliate_id, event_type, status, attempts, max_attempts, claimed_at, created_at)
    VALUES (:id, :lead, :affiliate, :event, 'processing', :attempts, 5, '2000-01-01T00:00:00+00:00', :created)");
$staleInsert->execute([':id' => $staleRecoverableId, ':lead' => (int)$retryLeadRow['id'], ':affiliate' => (int)$retryLeadRow['affiliate_id'], ':event' => 'accepted', ':attempts' => 2, ':created' => ap_lead_now()->format(DATE_ATOM)]);
$staleInsert->execute([':id' => $staleExhaustedId, ':lead' => (int)$retryLeadRow['id'], ':affiliate' => (int)$retryLeadRow['affiliate_id'], ':event' => 'rejected', ':attempts' => 5, ':created' => ap_lead_now()->format(DATE_ATOM)]);
$staleSent = [];
$staleResult = ap_lead_notification_process($db, 10, static function (string $to, string $subject, string $body, string $headers) use (&$staleSent): bool {
    $staleSent[] = $subject;
    return true;
});
$recoverableRow = $db->query("SELECT status, attempts, claimed_at FROM affiliate_manual_lead_notifications WHERE id = " . $staleRecoverableId)->fetch();
$exhaustedRow = $db->query("SELECT status, attempts, claimed_at, last_error_category FROM affiliate_manual_lead_notifications WHERE id = " . $staleExhaustedId)->fetch();
leadAssert($recoverableRow['status'] === 'sent' && (int)$recoverableRow['attempts'] === 3 && $recoverableRow['claimed_at'] === null, 'claim interrompido com tentativas disponíveis é recuperado');
leadAssert($exhaustedRow['status'] === 'failed' && (int)$exhaustedRow['attempts'] === 5 && $exhaustedRow['claimed_at'] === null && $exhaustedRow['last_error_category'] === 'max_attempts_reached_after_interruption', 'claim interrompido no limite encerra sem uma sexta tentativa');
leadAssert(count($staleSent) === 1 && $staleResult['sent'] === 1, 'worker não envia notificação após esgotar tentativas');

try {
    $db->exec('UPDATE affiliate_manual_lead_audit SET note = "tampered" WHERE id = 1');
    throw new RuntimeException('auditoria append-only deveria impedir UPDATE');
} catch (PDOException $expected) {}
try {
    $db->exec("UPDATE affiliate_manual_lead_conversion_events SET payment_reference='tampered' WHERE event_id='evt-lead-conversion-001'");
    throw new RuntimeException('recibo de conversão append-only deveria impedir UPDATE');
} catch (PDOException $expected) {}
try {
    $db->exec("DELETE FROM affiliate_manual_lead_conversion_events WHERE event_id='evt-lead-conversion-001'");
    throw new RuntimeException('recibo de conversão append-only deveria impedir DELETE');
} catch (PDOException $expected) {}
leadAssert((int)$db->query("SELECT COUNT(*) FROM affiliate_manual_lead_conversion_events WHERE lead_id = " . (int)$acceptedRow['id'])->fetchColumn() === 2, 'recibos permanecem íntegros após tentativas de alteração/exclusão');

echo json_encode([
  'protocol_and_sla' => 'PASS',
  'good_friday_business_day_exclusion' => 'PASS',
  'good_friday_deadline_skips_holiday' => 'PASS',
  'cnpj_and_lawful_basis_validation' => 'PASS',
  'duplicate_active_lead_guard' => 'PASS',
  'two_business_day_deadline' => 'PASS',
  'sixty_day_protection' => 'PASS',
  'proposal_extension_max_thirty_days' => 'PASS',
  'last_click_precedence' => 'PASS',
  'crm_review_required' => 'PASS',
  'rejection_reason_audit' => 'PASS',
  'automatic_expiry_idempotent' => 'PASS',
  'conversion_audit' => 'PASS',
  'asaas_event_receipt_persistence' => 'PASS',
  'same_event_idempotency' => 'PASS',
  'different_event_same_payment' => 'PASS',
  'event_id_cross_lead_collision_rejected' => 'PASS',
  'event_id_same_lead_reference_collision_rejected' => 'PASS',
  'event_id_format_validation' => 'PASS',
  'event_id_in_audit_metadata' => 'PASS',
  'conversion_event_receipts_append_only' => 'PASS',
  'append_only_audit' => 'PASS',
  'privacy_anonymization_preserves_protocol_and_audit' => 'PASS',
  'signed_click_pre_protocol_precedence' => 'PASS',
  'signed_click_post_protocol_manual_precedence' => 'PASS',
  'manual_lead_without_click' => 'PASS',
  'invalid_click_proof_fails_closed' => 'PASS',
  'stale_notification_claim_recovery' => 'PASS',
  'stale_notification_attempt_limit' => 'PASS',
  'no_sixth_notification_attempt_after_interruption' => 'PASS',
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
