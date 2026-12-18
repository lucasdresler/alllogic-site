<?php
declare(strict_types=1);
function migrationAssert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$source = __DIR__ . '/../../public/api/partners-common.php';
$temp = sys_get_temp_dir() . '/partners-lead-migration-' . bin2hex(random_bytes(5));
if (!mkdir($temp, 0700, true)) throw new RuntimeException('Não foi possível criar diretório temporário.');
try {
    if (!copy($source, $temp . '/partners-common.php')) throw new RuntimeException('Não foi possível copiar common.');
    require $temp . '/partners-common.php';
    $db = ap_bootstrap(false);
    $columns = array_column($db->query('PRAGMA table_info(affiliate_manual_leads)')->fetchAll(), 'name');
    foreach (['company_cnpj','website','contact_name','product_interest','lawful_basis_confirmed','review_due_at','accepted_at','proposal_sent_at','proposal_expires_at','last_click_affiliate_id','last_click_at','resolved_affiliate_id','attribution_outcome','rejection_reason_code','affiliate_message','anonymized_at'] as $column) {
        migrationAssert(in_array($column, $columns, true), 'coluna ausente: ' . $column);
    }
    migrationAssert((int)$db->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='affiliate_manual_lead_conversion_events'")->fetchColumn() === 1, 'tabela de recibos de conversão por evento ausente');
    migrationAssert((int)$db->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='affiliate_security_notifications'")->fetchColumn() === 1, 'outbox de notificações de segurança ausente');
    $triggers = $db->query("SELECT name FROM sqlite_master WHERE type='trigger' AND name LIKE 'trg_manual_lead%'")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['trg_manual_lead_audit_no_update','trg_manual_lead_audit_no_delete','trg_manual_leads_immutable_identity','trg_manual_leads_valid_status_transition','trg_manual_lead_conversion_events_no_update','trg_manual_lead_conversion_events_no_delete'] as $trigger) {
        migrationAssert(in_array($trigger, $triggers, true), 'trigger ausente: ' . $trigger);
    }
    ap_bootstrap(false);
    migrationAssert((int)$db->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='affiliate_manual_lead_audit'")->fetchColumn() === 1, 'migration idempotente');
    $db->exec("INSERT INTO affiliates (code,name,email,phone,pix_type,pix_key,status,registered_at,updated_at) VALUES ('AL-12345','Teste','migration@example.invalid','11999999999','cpf','52998224725','active',datetime('now'),datetime('now'))");
    $affiliateId = (int)$db->lastInsertId();
    $db->exec("INSERT INTO affiliate_manual_leads (protocol,affiliate_id,normalized_email,normalized_phone,company_name,status,submitted_at,created_at,updated_at) VALUES ('ALP-20261217-AAAAAAAA',$affiliateId,'migration-lead@example.invalid','11988887777','Empresa Migration','submitted',datetime('now'),datetime('now'),datetime('now'))");
    $leadId = (int)$db->lastInsertId();
    try {
        $db->exec("UPDATE affiliate_manual_leads SET company_name='alterada' WHERE id=$leadId");
        throw new RuntimeException('identidade do lead deveria ser imutável');
    } catch (PDOException $expected) {}
    try {
        $db->exec("UPDATE affiliate_manual_leads SET status='converted' WHERE id=$leadId");
        throw new RuntimeException('transição submitted para converted deveria falhar');
    } catch (PDOException $expected) {}
    $db->exec("UPDATE affiliate_manual_leads SET company_name=NULL, normalized_email=NULL WHERE id=$leadId");
    migrationAssert($db->query("SELECT company_name FROM affiliate_manual_leads WHERE id=$leadId")->fetchColumn() === null, 'trigger permite anonimização por limpeza de dados');
    $db->exec("INSERT INTO affiliate_manual_lead_conversion_events (event_id,lead_id,affiliate_id,payment_reference,received_at) VALUES ('evt-migration-1',$leadId,$affiliateId,'asaas-payment:migration-1',datetime('now'))");
    try {
        $db->exec("UPDATE affiliate_manual_lead_conversion_events SET payment_reference='tampered' WHERE event_id='evt-migration-1'");
        throw new RuntimeException('recibo de evento deveria impedir UPDATE');
    } catch (PDOException $expected) {}
    try {
        $db->exec("DELETE FROM affiliate_manual_lead_conversion_events WHERE event_id='evt-migration-1'");
        throw new RuntimeException('recibo de evento deveria impedir DELETE');
    } catch (PDOException $expected) {}
    migrationAssert((int)$db->query("SELECT COUNT(*) FROM affiliate_manual_lead_conversion_events WHERE event_id='evt-migration-1'")->fetchColumn() === 1, 'recibo append-only preservado');
    echo json_encode(['migration_columns'=>'PASS','audit_and_immutability_triggers'=>'PASS','status_transition_guard'=>'PASS','privacy_anonymization_clear_only'=>'PASS','conversion_event_receipt_table'=>'PASS','conversion_event_receipt_append_only'=>'PASS','security_notification_outbox'=>'PASS','bootstrap_idempotent'=>'PASS'], JSON_PRETTY_PRINT) . PHP_EOL;
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($temp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    rmdir($temp);
}
