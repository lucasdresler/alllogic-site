<?php
declare(strict_types=1);

// Ferramenta administrativa temporária, restrita ao terminal SSH.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once __DIR__ . '/partners-cli-bootstrap.php';
$apiDirectory = alllogic_partners_cli_api_directory();
require_once $apiDirectory . '/partners-common.php';

function usage(): void {
    fwrite(STDERR, "Uso:\n  php manage-affiliates.php list [STATUS]\n  php manage-affiliates.php show CODIGO\n  php manage-affiliates.php approve CODIGO [OBSERVACAO]\n  php manage-affiliates.php reject CODIGO [OBSERVACAO]\n  php manage-affiliates.php suspend CODIGO [OBSERVACAO]\n  php manage-affiliates.php reactivate CODIGO [OBSERVACAO]\n\nA ferramenta só funciona em CLI/SSH. Nenhuma ação movimenta dinheiro.\n");
    exit(2);
}

$command = $argv[1] ?? '';
$code = strtoupper(trim((string)($argv[2] ?? '')));
$note = trim(implode(' ', array_slice($argv, 3)));
$operator = getenv('USER') ?: 'ssh-operator';
$pdo = ap_bootstrap(false);

if ($command === 'list') {
    $status = trim((string)($argv[2] ?? ''));
    if ($status !== '') {
        $stmt = $pdo->prepare('SELECT code, name, email, status, registered_at FROM affiliates WHERE status = :status ORDER BY registered_at');
        $stmt->execute([':status' => $status]);
    } else {
        $stmt = $pdo->query('SELECT code, name, email, status, registered_at FROM affiliates ORDER BY registered_at DESC');
    }
    foreach ($stmt->fetchAll() as $row) {
        printf("%-13s %-18s %-34s %-18s %s\n", $row['code'], mb_substr($row['name'], 0, 17), $row['email'], $row['status'], $row['registered_at']);
    }
    exit(0);
}

if (!in_array($command, ['show', 'approve', 'reject', 'suspend', 'reactivate'], true) || !preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $code)) usage();
$stmt = $pdo->prepare('SELECT * FROM affiliates WHERE code = :code LIMIT 1');
$stmt->execute([':code' => $code]);
$affiliate = $stmt->fetch();
if (!$affiliate) {
    fwrite(STDERR, "Afiliado não encontrado.\n");
    exit(1);
}

if ($command === 'show') {
    printf("Código: %s\nNome: %s\nE-mail: %s\nTelefone: %s\nTipo: %s\nStatus: %s\nCadastro: %s\nAceite dos termos: %s\n", $affiliate['code'], $affiliate['name'], $affiliate['email'], $affiliate['phone'], strtoupper($affiliate['person_type']), $affiliate['status'], $affiliate['registered_at'], $affiliate['terms_accepted_at'] ?? 'não registrado');
    exit(0);
}

$transitions = [
    'approve' => [['pending_approval'], 'active'],
    'reject' => [['pending_approval', 'legacy_pending'], 'rejected'],
    'suspend' => [['active'], 'suspended'],
    'reactivate' => [['suspended'], 'active'],
];
[$allowedStatuses, $newStatus] = $transitions[$command];
$previousStatus = (string)$affiliate['status'];
if (!in_array($previousStatus, $allowedStatuses, true)) {
    fwrite(STDERR, "Transição não permitida: {$previousStatus} -> {$newStatus}.\n");
    exit(1);
}
if ($note === '') {
    fwrite(STDERR, "Informe uma observação/motivo para auditoria como terceiro argumento.\n");
    exit(2);
}
$confirm = strtoupper(trim((string)readline("Confirmar {$command} de {$code} ({$previousStatus} -> {$newStatus})? Digite SIM: ")));
if ($confirm !== 'SIM') {
    fwrite(STDOUT, "Operação cancelada.\n");
    exit(0);
}

$pdo->beginTransaction();
try {
    $placeholders = implode(',', array_fill(0, count($allowedStatuses), '?'));
    $update = $pdo->prepare("UPDATE affiliates SET status = ?, updated_at = ? WHERE id = ? AND status IN ({$placeholders})");
    $update->execute(array_merge([$newStatus, date('c'), $affiliate['id']], $allowedStatuses));
    if ($update->rowCount() !== 1) throw new RuntimeException('O status foi alterado concorrentemente; nenhuma ação foi concluída.');
    $audit = $pdo->prepare('INSERT INTO affiliate_admin_audit (affiliate_id, action, previous_status, new_status, operator, note, created_at) VALUES (:id, :action, :previous, :new, :operator, :note, :created)');
    $audit->execute([':id' => $affiliate['id'], ':action' => $command, ':previous' => $previousStatus, ':new' => $newStatus, ':operator' => $operator, ':note' => $note, ':created' => date('c')]);
    $pdo->commit();
    fwrite(STDOUT, "Status atualizado: {$code} {$previousStatus} -> {$newStatus}. Auditoria registrada.\n");
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Falha: {$error->getMessage()}\n");
    exit(1);
}
