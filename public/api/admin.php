<?php
declare(strict_types=1);
require_once __DIR__ . '/partners-common.php';
require_once __DIR__ . '/partners-leads.php';

function ap_admin_config(): array {
    $config = [];
    $privateConfig = dirname(__DIR__, 2) . '/partners-config.php';
    if (is_file($privateConfig)) {
        $loaded = require $privateConfig;
        if (is_array($loaded)) $config = $loaded;
    }
    $hash = getenv('ALLLOGIC_PARTNERS_ADMIN_PASSWORD_HASH') ?: ($config['admin_password_hash'] ?? '');
    return ['admin_password_hash' => is_string($hash) ? $hash : ''];
}

function ap_admin_start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_secure', '1');
    ini_set('session.cookie_samesite', 'Strict');
    session_name('alllogic_partner_admin');
    session_start();
}

function ap_admin_csrf(): string {
    if (empty($_SESSION['admin_csrf'])) $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['admin_csrf'];
}

function ap_admin_require_csrf(): void {
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($provided) || empty($_SESSION['admin_csrf']) || !hash_equals((string)$_SESSION['admin_csrf'], $provided)) {
        ap_json(['ok' => false, 'error' => 'Sessão expirada. Atualize a página e tente novamente.'], 419);
    }
}

function ap_admin_require_auth(): void {
    if (empty($_SESSION['partners_admin_authenticated']) || $_SESSION['partners_admin_authenticated'] !== true) {
        ap_json(['ok' => false, 'error' => 'Autenticação administrativa necessária.'], 401);
    }
}

try {
    $pdo = ap_bootstrap(false);
    ap_admin_start_session();
    $config = ap_admin_config();
    $action = (string)($_GET['action'] ?? '');

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if ($action === 'csrf') ap_json(['ok' => true, 'csrf' => ap_admin_csrf()]);
        if ($action === 'lead-list') {
            ap_admin_require_auth();
            ap_lead_expire_due($pdo);
            $status = trim((string)($_GET['status'] ?? ''));
            $allowedLeadStatuses = ['', 'submitted', 'accepted', 'rejected', 'expired', 'converted'];
            if (!in_array($status, $allowedLeadStatuses, true)) ap_json(['ok' => false, 'error' => 'Filtro de leads inválido.'], 422);
            $sql = "SELECT l.protocol, l.company_name, l.company_cnpj, l.website, l.professional_profile, l.contact_name, l.person_type,
                    l.normalized_email, l.normalized_phone, l.product_interest, l.status, l.submitted_at,
                    l.review_due_at, l.reviewed_at, l.protected_until, l.proposal_expires_at,
                    l.converted_at, l.conversion_reference, l.review_note, l.anonymized_at, a.code AS affiliate_code,
                    a.name AS affiliate_name, resolved.code AS resolved_affiliate_code,
                    l.attribution_outcome, l.rejection_reason_code
                FROM affiliate_manual_leads l
                JOIN affiliates a ON a.id = l.affiliate_id
                LEFT JOIN affiliates resolved ON resolved.id = l.resolved_affiliate_id";
            if ($status === '') {
                $stmt = $pdo->query($sql . ' ORDER BY l.submitted_at DESC LIMIT 300');
            } else {
                $stmt = $pdo->prepare($sql . ' WHERE l.status = :status ORDER BY l.submitted_at DESC LIMIT 300');
                $stmt->execute([':status' => $status]);
            }
            ap_json(['ok' => true, 'leads' => $stmt->fetchAll(), 'csrf' => ap_admin_csrf()]);
        }
        if ($action === 'withdrawal-list') {
            ap_admin_require_auth();
            $stmt = $pdo->query("SELECT w.id, w.amount, w.pix_type, w.pix_key_last4, w.status, w.transfer_reference, w.note, w.requested_at, w.reviewed_at,
                    a.code AS affiliate_code, a.name AS affiliate_name, a.email AS affiliate_email, a.document_number
                FROM affiliate_withdrawal_requests w
                JOIN affiliates a ON a.id = w.affiliate_id
                ORDER BY CASE WHEN w.status = 'requested' THEN 0 ELSE 1 END, w.id DESC LIMIT 200");
            ap_json(['ok' => true, 'withdrawals' => $stmt->fetchAll(), 'csrf' => ap_admin_csrf()]);
        }
        if ($action === 'list') {
            ap_admin_require_auth();
            $status = trim((string)($_GET['status'] ?? ''));
            $allowed = ['', 'pending_approval', 'active', 'suspended', 'rejected', 'legacy_pending', 'closed'];
            if (!in_array($status, $allowed, true)) ap_json(['ok' => false, 'error' => 'Filtro inválido.'], 422);
            $cols = 'code, name, email, phone, person_type, document_number, trade_name, tax_regime, promotion_channel, website_url, address_city, address_state, status, registered_at';
            if ($status === '') {
                $stmt = $pdo->query("SELECT {$cols} FROM affiliates ORDER BY registered_at DESC LIMIT 500");
            } else {
                $stmt = $pdo->prepare("SELECT {$cols} FROM affiliates WHERE status = :status ORDER BY registered_at DESC LIMIT 500");
                $stmt->execute([':status' => $status]);
            }
            ap_json(['ok' => true, 'affiliates' => $stmt->fetchAll(), 'csrf' => ap_admin_csrf()]);
        }
        ap_json(['ok' => false, 'error' => 'Ação não encontrada.'], 404);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') ap_json(['ok' => false, 'error' => 'Método não permitido.'], 405);
    $body = ap_body();
    ap_admin_require_csrf();

    if ($action === 'login') {
        $hash = (string)$config['admin_password_hash'];
        if ($hash === '' || !password_get_info($hash)['algo']) {
            ap_json(['ok' => false, 'error' => 'A autenticação administrativa ainda não foi configurada no servidor.'], 503);
        }
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $attemptKey = hash('sha256', 'admin|' . $ip);
        $throttle = $pdo->prepare('SELECT attempts, window_started_at, blocked_until FROM auth_throttle WHERE attempt_key = :key LIMIT 1');
        $throttle->execute([':key' => $attemptKey]);
        $attemptState = $throttle->fetch();
        if ($attemptState && (int)$attemptState['blocked_until'] > time()) {
            ap_json(['ok' => false, 'error' => 'Muitas tentativas. Aguarde 15 minutos.'], 429);
        }
        $password = (string)($body['password'] ?? '');
        if (!password_verify($password, $hash)) {
            $now = time();
            $attempts = $attemptState && ($now - (int)$attemptState['window_started_at']) < 900 ? (int)$attemptState['attempts'] + 1 : 1;
            $started = $attempts === 1 ? $now : (int)$attemptState['window_started_at'];
            $blocked = $attempts >= 8 ? $now + 900 : 0;
            $save = $pdo->prepare('INSERT OR REPLACE INTO auth_throttle (attempt_key, attempts, window_started_at, blocked_until) VALUES (:key, :attempts, :started, :blocked)');
            $save->execute([':key' => $attemptKey, ':attempts' => $attempts, ':started' => $started, ':blocked' => $blocked]);
            ap_json(['ok' => false, 'error' => 'Senha administrativa inválida.'], 401);
        }
        $pdo->prepare('DELETE FROM auth_throttle WHERE attempt_key = :key')->execute([':key' => $attemptKey]);
        session_regenerate_id(true);
        $_SESSION['partners_admin_authenticated'] = true;
        $_SESSION['partners_admin_operator'] = getenv('ALLLOGIC_PARTNERS_ADMIN_OPERATOR') ?: 'admin-web';
        unset($_SESSION['admin_csrf']);
        ap_json(['ok' => true, 'csrf' => ap_admin_csrf()]);
    }

    ap_admin_require_auth();

    if ($action === 'change-password') {
        if (getenv('ALLLOGIC_PARTNERS_ADMIN_PASSWORD_HASH')) {
            ap_json(['ok' => false, 'error' => 'A senha administrativa é gerenciada por variável de ambiente neste servidor.'], 409);
        }
        $currentPassword = (string)($body['currentPassword'] ?? '');
        $newPassword = (string)($body['newPassword'] ?? '');
        $hash = (string)$config['admin_password_hash'];
        if ($hash === '' || !password_verify($currentPassword, $hash)) {
            ap_json(['ok' => false, 'error' => 'A senha atual está incorreta.'], 401);
        }
        if (strlen($newPassword) < 10 || strlen($newPassword) > 200) {
            ap_json(['ok' => false, 'error' => 'A nova senha deve ter entre 10 e 200 caracteres.'], 422);
        }
        $privateConfig = dirname(__DIR__, 2) . '/partners-config.php';
        if (!is_file($privateConfig)) {
            ap_json(['ok' => false, 'error' => 'Arquivo de configuração privada não encontrado.'], 500);
        }
        $loaded = require $privateConfig;
        if (!is_array($loaded)) {
            ap_json(['ok' => false, 'error' => 'Configuração privada inválida.'], 500);
        }
        $loaded['admin_password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
        $exported = "<?php\nreturn " . var_export($loaded, true) . ";\n";
        if (file_put_contents($privateConfig, $exported, LOCK_EX) === false) {
            ap_json(['ok' => false, 'error' => 'Não foi possível salvar a nova senha no servidor.'], 500);
        }
        @chmod($privateConfig, 0600);
        session_regenerate_id(true);
        ap_json(['ok' => true, 'csrf' => ap_admin_csrf()]);
    }

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], true, true);
        }
        session_destroy();
        ap_json(['ok' => true]);
    }

    if ($action === 'lead-review') {
        try {
            $result = ap_lead_review(
                $pdo,
                trim((string)($body['protocol'] ?? '')),
                trim((string)($body['decision'] ?? '')),
                trim((string)($body['note'] ?? '')),
                (string)($_SESSION['partners_admin_operator'] ?? 'admin-web'),
                ($body['crmChecked'] ?? false) === true,
                ($body['crmConflict'] ?? false) === true,
                isset($body['lastClickAffiliateCode']) ? (string)$body['lastClickAffiliateCode'] : null,
                isset($body['lastClickAt']) ? (string)$body['lastClickAt'] : null,
                trim((string)($body['rejectionReasonCode'] ?? 'admin_rejected'))
            );
            ap_json(['ok' => true, 'lead' => $result, 'csrf' => ap_admin_csrf()]);
        } catch (InvalidArgumentException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 422);
        } catch (OutOfBoundsException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 404);
        } catch (DomainException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 409);
        }
    }

    if ($action === 'lead-proposal') {
        try {
            $result = ap_lead_register_proposal(
                $pdo, trim((string)($body['protocol'] ?? '')),
                trim((string)($body['proposalExpiresAt'] ?? '')),
                trim((string)($body['note'] ?? '')),
                (string)($_SESSION['partners_admin_operator'] ?? 'admin-web')
            );
            ap_json(['ok' => true, 'lead' => $result, 'csrf' => ap_admin_csrf()]);
        } catch (InvalidArgumentException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 422);
        } catch (OutOfBoundsException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 404);
        } catch (DomainException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 409);
        }
    }

    if ($action === 'lead-anonymize') {
        try {
            $result = ap_lead_anonymize(
                $pdo, trim((string)($body['protocol'] ?? '')),
                (string)($_SESSION['partners_admin_operator'] ?? 'admin-web')
            );
            ap_json(['ok' => true, 'lead' => $result, 'csrf' => ap_admin_csrf()]);
        } catch (InvalidArgumentException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 422);
        } catch (OutOfBoundsException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 404);
        } catch (DomainException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 409);
        }
    }

    if ($action === 'lead-converted') {
        try {
            $result = ap_lead_mark_converted(
                $pdo, trim((string)($body['protocol'] ?? '')),
                trim((string)($body['conversionReference'] ?? '')),
                trim((string)($body['note'] ?? '')),
                (string)($_SESSION['partners_admin_operator'] ?? 'admin-web')
            );
            ap_json(['ok' => true, 'lead' => $result, 'csrf' => ap_admin_csrf()]);
        } catch (InvalidArgumentException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 422);
        } catch (OutOfBoundsException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 404);
        } catch (DomainException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 409);
        }
    }

    if ($action === 'status') {
        $code = strtoupper(trim((string)($body['code'] ?? '')));
        $operation = trim((string)($body['operation'] ?? ''));
        $note = trim((string)($body['note'] ?? ''));
        if (!preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $code) || strlen($note) < 10 || strlen($note) > 500) {
            ap_json(['ok' => false, 'error' => 'Código ou justificativa inválida (informe de 10 a 500 caracteres).'], 422);
        }
        $transitions = [
            'approve' => [['pending_approval'], 'active'],
            'reject' => [['pending_approval', 'legacy_pending'], 'rejected'],
            'suspend' => [['active'], 'suspended'],
            'reactivate' => [['suspended'], 'active'],
            'close' => [['active', 'suspended'], 'closed'],
        ];
        if (!isset($transitions[$operation])) ap_json(['ok' => false, 'error' => 'Operação inválida.'], 422);
        [$allowedStatuses, $newStatus] = $transitions[$operation];
        $pdo->beginTransaction();
        try {
            $find = $pdo->prepare('SELECT id, status, name, email FROM affiliates WHERE code = :code LIMIT 1');
            $find->execute([':code' => $code]);
            $affiliate = $find->fetch();
            if (!$affiliate) {
                $pdo->rollBack();
                ap_json(['ok' => false, 'error' => 'Afiliado não encontrado.'], 404);
            }
            $previousStatus = (string)$affiliate['status'];
            if (!in_array($previousStatus, $allowedStatuses, true)) {
                $pdo->rollBack();
                ap_json(['ok' => false, 'error' => 'Transição de status não permitida.'], 409);
            }
            $placeholders = implode(',', array_fill(0, count($allowedStatuses), '?'));
            $now = date('c');
            $temporaryPassword = null;
            if ($operation === 'approve') {
                $temporaryPassword = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
                $approveStatusParams = [];
                $approveStatusPlaceholders = [];
                foreach ($allowedStatuses as $index => $allowedStatus) {
                    $parameter = ':approve_status_' . $index;
                    $approveStatusPlaceholders[] = $parameter;
                    $approveStatusParams[$parameter] = $allowedStatus;
                }
                $approvePlaceholders = implode(',', $approveStatusPlaceholders);
                $update = $pdo->prepare("UPDATE affiliates SET status = 'active', password_hash = :password_hash,
                    must_change_password = 1, updated_at = :updated
                    WHERE id = :id AND status IN ({$approvePlaceholders})");
                $update->execute(array_merge([
                    ':password_hash' => password_hash($temporaryPassword, PASSWORD_DEFAULT),
                    ':updated' => $now, ':id' => $affiliate['id'],
                ], $approveStatusParams));
            } else {
                $update = $pdo->prepare("UPDATE affiliates SET status = ?, updated_at = ?,
                    closed_at = CASE WHEN ? = 'closed' THEN ? ELSE closed_at END,
                    close_reason = CASE WHEN ? = 'closed' THEN ? ELSE close_reason END
                    WHERE id = ? AND status IN ({$placeholders})");
                $update->execute(array_merge([$newStatus, $now, $newStatus, $now, $newStatus, $newStatus === 'closed' ? $note : null, $affiliate['id']], $allowedStatuses));
            }
            if ($update->rowCount() !== 1) throw new RuntimeException('Alteração concorrente de status.');
            $audit = $pdo->prepare('INSERT INTO affiliate_admin_audit (affiliate_id, action, previous_status, new_status, operator, note, created_at) VALUES (:id, :action, :previous, :new, :operator, :note, :created)');
            $audit->execute([
                ':id' => $affiliate['id'], ':action' => $operation, ':previous' => $previousStatus,
                ':new' => $newStatus, ':operator' => (string)($_SESSION['partners_admin_operator'] ?? 'admin-web'),
                ':note' => $note, ':created' => date('c'),
            ]);
            $pdo->commit();
            if ($operation === 'approve') {
                $welcomeBody = implode("\n", [
                    'Olá, ' . (string)$affiliate['name'] . '!',
                    '',
                    'Sua solicitação para participar do Programa de Afiliados AllLogic Partners foi aprovada.',
                    'Acesse o Painel do Afiliado: https://alllogiconline.com.br/painel-afiliado/',
                    '',
                    'Login: ' . (string)$affiliate['email'],
                    'Senha provisória: ' . $temporaryPassword,
                    '',
                    'Por segurança, no primeiro acesso será obrigatório cadastrar uma nova senha.',
                    'Após entrar no painel, utilize o botão “Gerar meu link” para criar seu link exclusivo de indicação.',
                    '',
                    'Se não reconhece esta solicitação, entre em contato com contato@alllogiconline.com.br.',
                    '',
                    'AllLogic Online — Programa de Afiliados',
                ]);
                $welcomeHeaders = "From: AllLogic Online <contato@alllogiconline.com.br>\r\n" .
                    "Content-Type: text/plain; charset=UTF-8\r\n" .
                    "X-Auto-Response-Suppress: All\r\n";
                $mailSent = false;
                try {
                    $mailSent = mail((string)$affiliate['email'], 'Bem-vindo ao Programa de Afiliados AllLogic Partners', $welcomeBody, $welcomeHeaders);
                } catch (Throwable $mailError) {
                    $mailSent = false;
                }
                if (!$mailSent) {
                    try {
                        $pdo->beginTransaction();
                        $revert = $pdo->prepare("UPDATE affiliates SET status = 'pending_approval', password_hash = NULL, must_change_password = 0, updated_at = :updated WHERE id = :id AND status = 'active' AND must_change_password = 1");
                        $revert->execute([':updated' => date('c'), ':id' => $affiliate['id']]);
                        if ($revert->rowCount() === 1) {
                            $failureAudit = $pdo->prepare('INSERT INTO affiliate_admin_audit (affiliate_id, action, previous_status, new_status, operator, note, created_at) VALUES (:id, :action, :previous, :new, :operator, :note, :created)');
                            $failureAudit->execute([
                                ':id' => $affiliate['id'], ':action' => 'approval_email_failed',
                                ':previous' => 'active', ':new' => 'pending_approval',
                                ':operator' => (string)($_SESSION['partners_admin_operator'] ?? 'admin-web'),
                                ':note' => 'E-mail de boas-vindas não foi aceito pelo serviço de envio; aprovação revertida automaticamente.',
                                ':created' => date('c'),
                            ]);
                        }
                        $pdo->commit();
                    } catch (Throwable $revertError) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        error_log('AllLogic Partners: falha ao reverter aprovação sem e-mail.');
                    }
                    ap_json(['ok' => false, 'error' => 'Não foi possível encaminhar o e-mail de boas-vindas. A aprovação foi revertida quando possível; verifique o serviço de e-mail antes de tentar novamente.'], 503);
                }
            }
            ap_json(['ok' => true, 'code' => $code, 'previousStatus' => $previousStatus, 'status' => $newStatus, 'csrf' => ap_admin_csrf()]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    if ($action === 'withdrawal-resolve') {
        ap_admin_require_auth();
        $id = (int)($body['id'] ?? 0);
        $operation = trim((string)($body['operation'] ?? ''));
        $transferReference = trim((string)($body['transferReference'] ?? ''));
        $note = trim((string)($body['note'] ?? ''));
        if ($id <= 0 || !in_array($operation, ['approve_paid', 'reject'], true)) {
            ap_json(['ok' => false, 'error' => 'Dados da solicitação inválidos.'], 422);
        }
        if ($operation === 'approve_paid' && $transferReference === '') {
            ap_json(['ok' => false, 'error' => 'Informe a referência da transferência Pix para marcar como pago.'], 422);
        }
        if ($operation === 'reject' && strlen($note) < 5) {
            ap_json(['ok' => false, 'error' => 'Informe uma justificativa para recusar a solicitação.'], 422);
        }
        $stmt = $pdo->prepare('SELECT * FROM affiliate_withdrawal_requests WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $reqRow = $stmt->fetch();
        if (!$reqRow || ($reqRow['status'] ?? '') !== 'requested') {
            ap_json(['ok' => false, 'error' => 'Solicitação de saque não encontrada ou já processada.'], 409);
        }
        $newStatus = $operation === 'approve_paid' ? 'paid' : 'rejected';
        $now = date('c');
        $operator = (string)($_SESSION['partners_admin_operator'] ?? 'admin-web');
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("UPDATE affiliate_withdrawal_requests SET status = :status, transfer_reference = :ref, note = :note, reviewed_at = :reviewed, reviewed_by = :operator WHERE id = :id AND status = 'requested'");
            $upd->execute([
                ':status' => $newStatus,
                ':ref' => $transferReference,
                ':note' => $note,
                ':reviewed' => $now,
                ':operator' => $operator,
                ':id' => $id,
            ]);
            $audit = $pdo->prepare('INSERT INTO affiliate_admin_audit (affiliate_id, action, previous_status, new_status, operator, note, created_at) VALUES (:id, :action, :previous, :new, :operator, :note, :created)');
            $audit->execute([
                ':id' => (int)$reqRow['affiliate_id'],
                ':action' => $operation === 'approve_paid' ? 'withdrawal_paid' : 'withdrawal_rejected',
                ':previous' => 'requested',
                ':new' => $newStatus,
                ':operator' => $operator,
                ':note' => $operation === 'approve_paid' ? ('Saque #' . $id . ' pago. Ref Pix: ' . $transferReference) : ('Saque #' . $id . ' recusado: ' . $note),
                ':created' => $now,
            ]);
            $pdo->commit();
        } catch (Throwable $err) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $err;
        }
        ap_json(['ok' => true, 'id' => $id, 'status' => $newStatus, 'csrf' => ap_admin_csrf()]);
    }

    ap_json(['ok' => false, 'error' => 'Ação não encontrada.'], 404);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('AllLogic Partners admin API: ' . $error->getMessage());
    ap_json(['ok' => false, 'error' => 'Não foi possível concluir a operação.'], 500);
}
