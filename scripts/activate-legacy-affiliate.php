<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/partners-cli-bootstrap.php';
$apiDirectory = alllogic_partners_cli_api_directory();
require_once $apiDirectory . '/partners-common.php';

try {
    $pdo = ap_bootstrap(false);
    fwrite(STDOUT, "E-mail do afiliado legado: ");
    $email = strtolower(trim((string)fgets(STDIN)));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "E-mail inválido.\n");
        exit(1);
    }

    fwrite(STDOUT, "Nova senha (mínimo 10 caracteres): ");
    exec('stty -echo 2>/dev/null', $output, $sttyStatus);
    if ($sttyStatus !== 0) {
        fwrite(STDERR, "\nNão foi possível ocultar a senha neste terminal. Operação cancelada.\n");
        exit(1);
    }
    $password = trim((string)fgets(STDIN));
    exec('stty echo 2>/dev/null');
    fwrite(STDOUT, "\n");

    if (strlen($password) < 10 || strlen($password) > 200) {
        fwrite(STDERR, "A senha deve ter entre 10 e 200 caracteres.\n");
        exit(1);
    }

    $pdo->beginTransaction();
    $find = $pdo->prepare("SELECT id FROM affiliates WHERE email = :email AND status = 'legacy_pending' LIMIT 1");
    $find->execute([':email' => $email]);
    $affiliateId = $find->fetchColumn();
    if (!$affiliateId) {
        $pdo->rollBack();
        fwrite(STDERR, "Nenhum cadastro legado pendente foi encontrado para esse e-mail.\n");
        exit(1);
    }

    $now = date('c');
    $update = $pdo->prepare("UPDATE affiliates
        SET password_hash = :password_hash, status = 'active', updated_at = :updated_at
        WHERE id = :id AND status = 'legacy_pending'");
    $update->execute([
        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ':updated_at' => $now,
        ':id' => $affiliateId,
    ]);
    if ($update->rowCount() !== 1) throw new RuntimeException('O cadastro foi alterado concorrentemente.');

    $audit = $pdo->prepare('INSERT INTO affiliate_admin_audit (affiliate_id, action, previous_status, new_status, operator, note, created_at) VALUES (:id, :action, :previous, :new, :operator, :note, :created)');
    $audit->execute([
        ':id' => $affiliateId,
        ':action' => 'activate_legacy_with_password',
        ':previous' => 'legacy_pending',
        ':new' => 'active',
        ':operator' => getenv('ALLLOGIC_PARTNERS_ADMIN_OPERATOR') ?: 'admin-cli-legacy',
        ':note' => 'Ativação de cadastro legado com definição inicial de senha via CLI.',
        ':created' => $now,
    ]);
    $pdo->commit();

    fwrite(STDOUT, "Acesso legado ativado e auditoria registrada. O afiliado já pode entrar em /painel-afiliado/.\n");
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Falha ao ativar o cadastro: " . $error->getMessage() . "\n");
    exit(1);
}
