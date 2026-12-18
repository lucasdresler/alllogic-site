<?php
declare(strict_types=1);

require_once __DIR__ . '/../../public/api/partners-security-notifications.php';

function securityAssert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec("CREATE TABLE affiliate_security_notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_id TEXT NOT NULL UNIQUE,
    affiliate_id INTEGER NOT NULL,
    recipient_email TEXT NOT NULL,
    event_type TEXT NOT NULL CHECK (event_type IN ('pix_key_changed')),
    pix_type TEXT NOT NULL,
    pix_key_suffix TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'processing', 'sent', 'failed')),
    attempts INTEGER NOT NULL DEFAULT 0,
    max_attempts INTEGER NOT NULL DEFAULT 5,
    next_attempt_at TEXT NOT NULL,
    claimed_at TEXT,
    sent_at TEXT,
    last_error_category TEXT,
    created_at TEXT NOT NULL
)");
$now = (new DateTimeImmutable('now'))->format(DATE_ATOM);
$fullKey = '52998224725';
ap_security_notification_enqueue($db, 7, 'affiliate@example.invalid', 'cpf', substr($fullKey, -4), $now);
$row = $db->query('SELECT * FROM affiliate_security_notifications ORDER BY id DESC LIMIT 1')->fetch();
securityAssert($row['status'] === 'pending' && (int)$row['attempts'] === 0, 'notificação criada pendente');
securityAssert($row['pix_key_suffix'] === '4725' && strpos(json_encode($row), $fullKey) === false, 'fila armazena somente sufixo mascarado');
securityAssert($row['recipient_email'] === 'affiliate@example.invalid', 'destinatário é o e-mail cadastrado');

$messages = [];
$sent = ap_security_notification_process($db, 1, static function ($to, $subject, $body, $headers) use (&$messages, $fullKey) {
    $messages[] = compact('to', 'subject', 'body', 'headers');
    return true;
});
securityAssert($sent['sent'] === 1 && count($messages) === 1, 'transporte bem-sucedido marca aviso como enviado');
securityAssert(strpos($messages[0]['body'], 'final 4725') !== false, 'aviso contém apenas identificação parcial');
securityAssert(strpos($messages[0]['body'], $fullKey) === false, 'aviso não contém a chave Pix completa');
securityAssert(strpos($messages[0]['body'], 'contato@alllogiconline.com.br') !== false, 'aviso informa canal para contestação');
securityAssert($db->query("SELECT status FROM affiliate_security_notifications WHERE id = 1")->fetchColumn() === 'sent', 'estado sent persistido');

ap_security_notification_enqueue($db, 7, 'affiliate@example.invalid', 'email', 'test', $now);
$db->exec("UPDATE affiliate_security_notifications SET next_attempt_at='2000-01-01T00:00:00+00:00' WHERE id=2");
$failed = ap_security_notification_process($db, 1, static function () { return false; });
securityAssert($failed['retry'] === 1, 'falha de transporte mantém evento em retry');
$retry = $db->query('SELECT status, attempts, last_error_category FROM affiliate_security_notifications WHERE id=2')->fetch();
securityAssert($retry['status'] === 'pending' && (int)$retry['attempts'] === 1 && $retry['last_error_category'] === 'mail_transport_failed', 'retry registra falha sem dados sensíveis');

$db->exec("UPDATE affiliate_security_notifications SET status='processing', attempts=2, claimed_at='2000-01-01T00:00:00+00:00' WHERE id=2");
$recovered = ap_security_notification_process($db, 1, static function () { return true; });
securityAssert($recovered['recovered'] === 1 && $recovered['sent'] === 1, 'claim abandonado com tentativas disponíveis é recuperado');

ap_security_notification_enqueue($db, 7, 'affiliate@example.invalid', 'cpf', '4725', $now);
$db->exec("UPDATE affiliate_security_notifications SET status='processing', attempts=5, claimed_at='2000-01-01T00:00:00+00:00' WHERE id=3");
$exhausted = ap_security_notification_process($db, 1, static function () { return true; });
securityAssert($exhausted['recovered'] === 1 && $exhausted['failed'] === 0, 'claim esgotado é recuperado como failed sem envio');
securityAssert($db->query("SELECT status FROM affiliate_security_notifications WHERE id=3")->fetchColumn() === 'failed', 'claim no limite encerra definitivamente');

$db->exec("CREATE TABLE affiliates (
    id INTEGER PRIMARY KEY,
    email TEXT NOT NULL,
    phone TEXT NOT NULL,
    pix_type TEXT NOT NULL,
    pix_key TEXT NOT NULL,
    password_hash TEXT NOT NULL,
    status TEXT NOT NULL,
    updated_at TEXT
)");
$db->exec("CREATE TABLE affiliate_admin_audit (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    affiliate_id INTEGER NOT NULL,
    action TEXT NOT NULL,
    previous_status TEXT NOT NULL,
    new_status TEXT NOT NULL,
    operator TEXT NOT NULL,
    note TEXT,
    created_at TEXT NOT NULL
)");
$profilePassword = 'testpass123';
$profileKey = '52998224725';
$profileInsert = $db->prepare("INSERT INTO affiliates
    (id,email,phone,pix_type,pix_key,password_hash,status)
    VALUES (1,'profile@example.invalid','11987654321','cpf','',:hash,'active')");
$profileInsert->execute([':hash' => password_hash($profilePassword, PASSWORD_DEFAULT)]);
$affiliate = ['id' => 1, 'status' => 'active'];

$phoneOnly = ap_affiliate_profile_update($db, $affiliate, [
    'phone' => '11987654322', 'pixType' => 'cnpj', 'pixKey' => '', 'currentPassword' => '',
]);
securityAssert(empty($phoneOnly['pixChanged']), 'telefone pode ser atualizado sem chave Pix ou senha atual');
securityAssert($db->query('SELECT pix_type FROM affiliates WHERE id=1')->fetchColumn() === 'cpf', 'tipo Pix não muda enquanto chave estiver vazia');

try {
    ap_affiliate_profile_update($db, $affiliate, [
        'phone' => '11987654322', 'pixType' => 'cpf', 'pixKey' => $profileKey, 'currentPassword' => 'wrong',
    ]);
    throw new RuntimeException('senha atual incorreta deveria bloquear alteração Pix');
} catch (UnexpectedValueException $expected) {}
securityAssert($db->query('SELECT pix_key FROM affiliates WHERE id=1')->fetchColumn() === '', 'falha de reautenticação não altera chave Pix');

$profileChange = ap_affiliate_profile_update($db, $affiliate, [
    'phone' => '11987654322', 'pixType' => 'cpf', 'pixKey' => $profileKey, 'currentPassword' => $profilePassword,
]);
securityAssert(!empty($profileChange['pixChanged']) && is_string($profileChange['eventId']), 'senha atual válida permite alteração e gera evento de segurança');
securityAssert($db->query('SELECT pix_key FROM affiliates WHERE id=1')->fetchColumn() === $profileKey, 'nova chave Pix é persistida após reautenticação');
$profileAudit = $db->query("SELECT note FROM affiliate_admin_audit WHERE action='affiliate_pix_key_changed' LIMIT 1")->fetchColumn();
securityAssert(is_string($profileAudit) && strpos($profileAudit, $profileKey) === false, 'auditoria não armazena chave Pix completa');

try {
    ap_affiliate_profile_update($db, $affiliate, [
        'phone' => '11987654322', 'pixType' => 'cpf', 'pixKey' => '', 'currentPassword' => $profilePassword,
    ]);
    throw new RuntimeException('remoção direta de chave Pix cadastrada deveria ser recusada');
} catch (InvalidArgumentException $expected) {}

$profileMail = [];
$profileDelivery = ap_security_notification_process($db, 10, static function ($to, $subject, $body, $headers) use (&$profileMail) {
    $profileMail[] = compact('to', 'subject', 'body');
    return true;
});
$profileNotification = $db->prepare('SELECT status FROM affiliate_security_notifications WHERE event_id = :event');
$profileNotification->execute([':event' => $profileChange['eventId']]);
securityAssert($profileNotification->fetchColumn() === 'sent' && count($profileMail) === 1, 'alteração Pix gera aviso ao e-mail cadastrado');
securityAssert($profileMail[0]['to'] === 'profile@example.invalid' && strpos($profileMail[0]['body'], $profileKey) === false, 'aviso vai ao endereço cadastrado sem expor a chave completa');

$secondProfile = $db->prepare("INSERT INTO affiliates
    (id,email,phone,pix_type,pix_key,password_hash,status)
    VALUES (2,'rollback@example.invalid','11987654321','cpf','',:hash,'active')");
$secondProfile->execute([':hash' => password_hash($profilePassword, PASSWORD_DEFAULT)]);
$db->exec("CREATE TRIGGER force_security_notice_failure BEFORE INSERT ON affiliate_security_notifications
    WHEN NEW.affiliate_id = 2 BEGIN SELECT RAISE(ABORT, 'simulated outbox failure'); END");
try {
    ap_affiliate_profile_update($db, ['id' => 2, 'status' => 'active'], [
        'phone' => '11987654322', 'pixType' => 'cpf', 'pixKey' => $profileKey, 'currentPassword' => $profilePassword,
    ]);
    throw new RuntimeException('falha simulada no outbox deveria reverter atualização Pix');
} catch (PDOException $expected) {}
securityAssert($db->query('SELECT pix_key FROM affiliates WHERE id=2')->fetchColumn() === '', 'falha no outbox reverte atualização da chave Pix');
securityAssert((int)$db->query("SELECT COUNT(*) FROM affiliate_admin_audit WHERE affiliate_id=2")->fetchColumn() === 0, 'falha no outbox também reverte auditoria do perfil');
$db->exec('DROP TRIGGER force_security_notice_failure');

echo json_encode([
    'notification_outbox_enqueue' => 'PASS',
    'masked_key_only_in_storage' => 'PASS',
    'registered_email_recipient' => 'PASS',
    'successful_delivery' => 'PASS',
    'masked_key_only_in_email' => 'PASS',
    'security_contact_included' => 'PASS',
    'delivery_status_persisted' => 'PASS',
    'failed_delivery_retry' => 'PASS',
    'stale_claim_recovery' => 'PASS',
    'max_attempts_enforced' => 'PASS',
    'phone_update_without_pix_or_stepup' => 'PASS',
    'pix_type_unchanged_without_key' => 'PASS',
    'wrong_password_blocks_pix_change' => 'PASS',
    'valid_password_allows_pix_change' => 'PASS',
    'pix_key_excluded_from_audit' => 'PASS',
    'pix_removal_requires_support' => 'PASS',
    'pix_change_notice_sent_to_registered_email' => 'PASS',
    'pix_change_notice_excludes_full_key' => 'PASS',
    'profile_and_outbox_transaction_atomicity' => 'PASS',
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
