<?php
declare(strict_types=1);
require_once __DIR__ . '/partners-common.php';
require_once __DIR__ . '/partners-payout.php';
require_once __DIR__ . '/partners-leads.php';
require_once __DIR__ . '/partners-security-notifications.php';

try {
    $pdo = ap_bootstrap();
    $body = ap_body();
    $action = (string)($_GET['action'] ?? '');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        if ($action === 'csrf') ap_json(['ok' => true, 'csrf' => ap_csrf()]);
        ap_json(['ok' => false, 'error' => 'Método não permitido.'], 405);
    }

    if ($action === 'register') {
        ap_require_csrf();
        $name = trim((string)($body['name'] ?? ''));
        $email = strtolower(trim((string)($body['email'] ?? '')));
        $phone = preg_replace('/\D+/', '', (string)($body['phone'] ?? ''));
        $personType = (string)($body['personType'] ?? 'pf');
        $password = (string)($body['password'] ?? '');
        $terms = ($body['termsAccepted'] ?? false) === true;

        if ($name === '' || strlen($name) > 180 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 190 || strlen($phone) < 10 || strlen($phone) > 13 ||
            !in_array($personType, ['pf', 'pj'], true) ||
            strlen($password) < 10 || strlen($password) > 200 || !$terms) {
            ap_json(['ok' => false, 'error' => 'Confira os dados, aceite os termos e use uma senha com pelo menos 10 caracteres.'], 422);
        }

        $exists = $pdo->prepare('SELECT id FROM affiliates WHERE email = :email LIMIT 1');
        $exists->execute([':email' => $email]);
        if ($exists->fetch()) ap_json(['ok' => false, 'error' => 'Este e-mail já possui cadastro. Use a opção de acesso ao painel.'], 409);

        do {
            $code = 'AL-' . strtoupper(bin2hex(random_bytes(4)));
            $check = $pdo->prepare('SELECT id FROM affiliates WHERE code = :code');
            $check->execute([':code' => $code]);
        } while ($check->fetch());

        $now = date('c');
        $insert = $pdo->prepare("INSERT INTO affiliates
            (code, name, email, phone, person_type, pix_type, pix_key, password_hash, status, terms_accepted_at, registered_at, updated_at)
            VALUES (:code, :name, :email, :phone, :person_type, 'cpf', '', :password_hash, 'pending_approval', :terms_at, :registered_at, :updated_at)");
        $insert->execute([
            ':code' => $code, ':name' => $name, ':email' => $email, ':phone' => $phone,
            ':person_type' => $personType,
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ':terms_at' => $now, ':registered_at' => $now, ':updated_at' => $now,
        ]);

        $notificationBody = implode("\n", [
            'Novo cadastro no AllLogic Partners.',
            'Código: ' . $code,
            'Nome: ' . $name,
            'E-mail: ' . $email,
            'Telefone: ' . $phone,
            'Tipo de pessoa: ' . strtoupper($personType),
            'Data: ' . $now,
            'Situação: aguardando aprovação administrativa.',
        ]);
        @mail(
            'contato@alllogiconline.com.br',
            'Novo cadastro de afiliado — AllLogic Partners',
            $notificationBody,
            "From: contato@alllogiconline.com.br\r\nReply-To: " . $email . "\r\nContent-Type: text/plain; charset=UTF-8"
        );

        ap_json(['ok' => true, 'affiliate' => [
            'code' => $code, 'name' => $name, 'status' => 'pending_approval'
        ], 'message' => 'Cadastro recebido. A equipe AllLogic analisará as informações e liberará o acesso após a aprovação.'], 201);
    }

    if ($action === 'login') {
        ap_require_csrf();
        $email = strtolower(trim((string)($body['email'] ?? '')));
        $password = (string)($body['password'] ?? '');
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $attemptKey = hash('sha256', $email . '|' . $ip);
        $throttle = $pdo->prepare('SELECT attempts, window_started_at, blocked_until FROM auth_throttle WHERE attempt_key = :key LIMIT 1');
        $throttle->execute([':key' => $attemptKey]);
        $attemptState = $throttle->fetch();
        if ($attemptState && (int)$attemptState['blocked_until'] > time()) {
            ap_json(['ok' => false, 'error' => 'Muitas tentativas. Aguarde 15 minutos antes de tentar novamente.'], 429);
        }

        $stmt = $pdo->prepare('SELECT id, password_hash, status FROM affiliates WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $account = $stmt->fetch();
        if (!$account || !$account['password_hash'] || !password_verify($password, $account['password_hash']) || $account['status'] !== 'active') {
            $now = time();
            $attempts = $attemptState && ($now - (int)$attemptState['window_started_at']) < 900
                ? (int)$attemptState['attempts'] + 1
                : 1;
            $windowStarted = $attempts === 1 ? $now : (int)$attemptState['window_started_at'];
            $blockedUntil = $attempts >= 8 ? $now + 900 : 0;
            $saveAttempt = $pdo->prepare('INSERT OR REPLACE INTO auth_throttle (attempt_key, attempts, window_started_at, blocked_until) VALUES (:key, :attempts, :started, :blocked)');
            $saveAttempt->execute([':key' => $attemptKey, ':attempts' => $attempts, ':started' => $windowStarted, ':blocked' => $blockedUntil]);
            ap_json(['ok' => false, 'error' => 'E-mail ou senha inválidos. O cadastro pode estar aguardando aprovação ou os dados de acesso podem estar incorretos.'], 401);
        }
        $clearAttempts = $pdo->prepare('DELETE FROM auth_throttle WHERE attempt_key = :key');
        $clearAttempts->execute([':key' => $attemptKey]);
        if (password_needs_rehash($account['password_hash'], PASSWORD_DEFAULT)) {
            $update = $pdo->prepare('UPDATE affiliates SET password_hash = :hash, updated_at = :updated WHERE id = :id');
            $update->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':updated' => date('c'), ':id' => $account['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['affiliate_id'] = (int)$account['id'];
        unset($_SESSION['csrf']);
        ap_json(['ok' => true, 'csrf' => ap_csrf()]);
    }

    ap_require_csrf();

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], true, true);
        }
        session_destroy();
        ap_json(['ok' => true]);
    }

    if ($action === 'me') {
        $affiliate = ap_current($pdo);
        ap_json(['ok' => true, 'csrf' => ap_csrf(), 'affiliate' => $affiliate]);
    }

    if ($action === 'profile') {
        $affiliate = ap_current($pdo);
        try {
            $profileUpdate = ap_affiliate_profile_update($pdo, $affiliate, $body);
        } catch (InvalidArgumentException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 422);
        } catch (UnexpectedValueException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 401);
        } catch (DomainException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 409);
        }

        $pixChanged = !empty($profileUpdate['pixChanged']);
        $securityEventId = $profileUpdate['eventId'] ?? null;
        $notificationResult = null;
        if ($pixChanged) {
            try {
                $notificationResult = ap_security_notification_process($pdo, 1);
            } catch (Throwable $notificationError) {
                error_log('Partners: falha ao processar notificação de alteração Pix; evento permanece na fila.');
            }
        }
        $notificationStatus = 'pending';
        if ($securityEventId !== null) {
            $notificationState = $pdo->prepare('SELECT status FROM affiliate_security_notifications WHERE event_id = :event LIMIT 1');
            $notificationState->execute([':event' => $securityEventId]);
            $notificationStatus = (string)$notificationState->fetchColumn();
        }
        $notificationQueued = $pixChanged && $notificationStatus !== 'sent';
        $message = !$pixChanged
            ? 'Telefone atualizado.'
            : ($notificationQueued
                ? 'Chave Pix atualizada. O aviso de segurança ficou na fila para nova tentativa de envio.'
                : 'Chave Pix atualizada. O aviso de segurança foi enviado ao e-mail cadastrado.');
        ap_json(['ok' => true, 'message' => $message, 'notificationQueued' => $notificationQueued, 'csrf' => ap_csrf()]);
    }

    if ($action === 'change-password') {
        $affiliate = ap_current($pdo);
        $currentPassword = (string)($body['currentPassword'] ?? '');
        $newPassword = (string)($body['newPassword'] ?? '');
        $stored = $pdo->prepare('SELECT password_hash FROM affiliates WHERE id = :id LIMIT 1');
        $stored->execute([':id' => $affiliate['id']]);
        $passwordHash = $stored->fetchColumn();
        if (!$passwordHash || !password_verify($currentPassword, (string)$passwordHash)) {
            ap_json(['ok' => false, 'error' => 'Senha atual incorreta.'], 401);
        }
        if (strlen($newPassword) < 10 || strlen($newPassword) > 200 || hash_equals($currentPassword, $newPassword)) {
            ap_json(['ok' => false, 'error' => 'A nova senha deve ter entre 10 e 200 caracteres e ser diferente da atual.'], 422);
        }
        $now = date('c');
        $pdo->beginTransaction();
        try {
            $update = $pdo->prepare('UPDATE affiliates SET password_hash = :hash, updated_at = :updated WHERE id = :id');
            $update->execute([':hash' => password_hash($newPassword, PASSWORD_DEFAULT), ':updated' => $now, ':id' => $affiliate['id']]);
            $audit = $pdo->prepare('INSERT INTO affiliate_admin_audit (affiliate_id, action, previous_status, new_status, operator, note, created_at) VALUES (:id, :action, :previous, :new, :operator, :note, :created)');
            $audit->execute([':id' => $affiliate['id'], ':action' => 'affiliate_password_changed', ':previous' => $affiliate['status'], ':new' => $affiliate['status'], ':operator' => 'affiliate-self', ':note' => 'Senha alterada pelo próprio afiliado após autenticação.', ':created' => $now]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        ap_json(['ok' => true, 'message' => 'Senha alterada com sucesso.', 'csrf' => ap_csrf()]);
    }

    if ($action === 'lead-submit') {
        $affiliate = ap_current($pdo);
        try {
            $lead = ap_lead_submission($pdo, (int)$affiliate['id'], $body);
            ap_json(['ok' => true, 'lead' => $lead, 'message' => 'Indicação registrada. Guarde o protocolo; a equipe responderá em até dois dias úteis.'], 201);
        } catch (InvalidArgumentException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 422);
        } catch (DomainException $error) {
            ap_json(['ok' => false, 'error' => $error->getMessage()], 409);
        }
    }

    if ($action === 'lead-list') {
        $affiliate = ap_current($pdo);
        ap_lead_expire_due($pdo);
        $stmt = $pdo->prepare("SELECT protocol, company_name, product_interest, status, submitted_at,
                review_due_at, reviewed_at, protected_until, proposal_expires_at, converted_at, affiliate_message
            FROM affiliate_manual_leads WHERE affiliate_id = :affiliate
            ORDER BY submitted_at DESC LIMIT 100");
        $stmt->execute([':affiliate' => (int)$affiliate['id']]);
        ap_json(['ok' => true, 'leads' => $stmt->fetchAll(), 'csrf' => ap_csrf()]);
    }

    if ($action === 'dashboard') {
        $affiliate = ap_current($pdo);
        $clicks = $pdo->prepare('SELECT COUNT(*) FROM referral_clicks WHERE affiliate_id = :id');
        $clicks->execute([':id' => $affiliate['id']]);
        $recent = $pdo->prepare('SELECT landing_path, clicked_at FROM referral_clicks WHERE affiliate_id = :id ORDER BY id DESC LIMIT 10');
        $recent->execute([':id' => $affiliate['id']]);
        $totals = ap_partners_commission_dashboard_summary($pdo, (int)$affiliate['id']);
        $recentCommissions = $pdo->prepare("SELECT c.plan_id, c.category, c.gross_amount, c.commission_amount,
                c.commission_source, c.source_reference, c.status, c.paid_at,
                COALESCE(c.reserved_amount, 0) AS reserved_amount,
                CASE WHEN EXISTS (SELECT 1 FROM affiliate_financial_ledger l WHERE l.commission_id = c.id)
                    THEN COALESCE((SELECT SUM(l.amount) FROM affiliate_financial_ledger l WHERE l.commission_id = c.id), 0)
                    ELSE c.commission_amount END AS net_amount,
                CASE WHEN EXISTS (SELECT 1 FROM affiliate_financial_ledger l WHERE l.commission_id = c.id AND l.entry_type = 'payout')
                    THEN -COALESCE((SELECT SUM(l.amount) FROM affiliate_financial_ledger l WHERE l.commission_id = c.id AND l.entry_type = 'payout'), 0)
                    ELSE c.commission_amount END AS paid_amount,
                COALESCE((SELECT SUM(l.amount) FROM affiliate_financial_ledger l
                    WHERE l.commission_id = c.id AND l.entry_type = 'compensation' AND l.source_type IN ('compensation_debt', 'compensation_allocation')), 0) AS compensation_adjustment,
                COALESCE(t.paid_at, p.paid_at) AS payout_paid_at,
                COALESCE(t.pix_reference, p.pix_reference) AS pix_reference
            FROM affiliate_commissions c
            LEFT JOIN affiliate_payouts p ON p.id = c.payout_id
            LEFT JOIN affiliate_payout_items pi ON pi.id = (
                SELECT MAX(pi2.id) FROM affiliate_payout_items pi2 WHERE pi2.commission_id = c.id
            )
            LEFT JOIN affiliate_payout_transfers t ON t.id = pi.transfer_id
            WHERE c.affiliate_id = :id ORDER BY c.paid_at DESC, c.id DESC LIMIT 10");
        $recentCommissions->execute([':id' => $affiliate['id']]);
        ap_json(['ok' => true, 'affiliate' => $affiliate, 'metrics' => [
            'clicks' => (int)$clicks->fetchColumn(),
            'conversions' => (int)($totals['conversions'] ?? 0),
            'pendingCommission' => (float)($totals['pending_commission'] ?? 0),
            'blockedCommission' => (float)($totals['blocked_commission'] ?? 0),
            'reservedCommission' => (float)($totals['reserved_commission'] ?? 0),
            'compensationDebt' => (float)($totals['compensation_debt'] ?? 0),
            'paidCommission' => (float)($totals['paid_commission'] ?? 0),
            'negativePendingBalance' => (float)($totals['negative_pending_balance'] ?? 0),
            'reversedConversions' => (int)($totals['reversed_conversions'] ?? 0),
        ], 'recentClicks' => $recent->fetchAll(), 'recentCommissions' => $recentCommissions->fetchAll(),
        'notice' => 'Os valores disponíveis são calculados pelo ledger financeiro. Somente a parcela reservada por chargeback fica retida; o saldo incontroverso permanece elegível ao payout. Estornos e débitos confirmados reduzem o saldo. Saldos negativos de compensação são amortizados por créditos futuros, sem juros e sem expiração. O painel ainda não realiza solicitação ou processamento de saques.']);
    }

    ap_json(['ok' => false, 'error' => 'Ação não encontrada.'], 404);
} catch (Throwable $error) {
    error_log('AllLogic Partners API: ' . $error->getMessage());
    ap_json(['ok' => false, 'error' => 'Não foi possível concluir a operação. Tente novamente mais tarde.'], 500);
}
