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
    $requestHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $panelHost = $requestHost === 'partners-homologacao.alllogiconline.com.br' ? 'partners-homologacao.alllogiconline.com.br' : 'alllogiconline.com.br';
    $affiliatePanelUrl = 'https://' . $panelHost . '/painel-afiliado/';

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
        $terms = ($body['termsAccepted'] ?? false) === true;

        if ($name === '' || strlen($name) > 180 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 190 || strlen($phone) < 10 || strlen($phone) > 13 ||
            !in_array($personType, ['pf', 'pj'], true) || !$terms) {
            ap_json(['ok' => false, 'error' => 'Confira os dados obrigatórios e aceite os termos do programa.'], 422);
        }

        $registrationIp = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $registrationKey = hash('sha256', 'affiliate-register|' . $registrationIp);
        $registrationThrottle = $pdo->prepare('SELECT attempts, window_started_at, blocked_until FROM auth_throttle WHERE attempt_key = :key LIMIT 1');
        $registrationThrottle->execute([':key' => $registrationKey]);
        $registrationState = $registrationThrottle->fetch();
        $registrationNow = time();
        if ($registrationState && (int)$registrationState['blocked_until'] > $registrationNow) {
            ap_json(['ok' => false, 'error' => 'Muitos cadastros a partir desta conexão. Aguarde 15 minutos e tente novamente.'], 429);
        }
        $registrationAttempts = $registrationState && ($registrationNow - (int)$registrationState['window_started_at']) < 900
            ? (int)$registrationState['attempts'] + 1
            : 1;
        $registrationWindow = $registrationAttempts === 1 ? $registrationNow : (int)$registrationState['window_started_at'];
        $registrationBlockedUntil = $registrationAttempts >= 10 ? $registrationNow + 900 : 0;
        $saveRegistrationAttempt = $pdo->prepare('INSERT OR REPLACE INTO auth_throttle (attempt_key, attempts, window_started_at, blocked_until) VALUES (:key, :attempts, :started, :blocked)');
        $saveRegistrationAttempt->execute([
            ':key' => $registrationKey, ':attempts' => $registrationAttempts,
            ':started' => $registrationWindow, ':blocked' => $registrationBlockedUntil,
        ]);
        if ($registrationAttempts >= 10) {
            ap_json(['ok' => false, 'error' => 'Limite de cadastros atingido. Aguarde 15 minutos e tente novamente.'], 429);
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
        $temporaryPassword = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare("INSERT INTO affiliates
                (code, name, email, phone, person_type, pix_type, pix_key, password_hash, must_change_password, status, terms_accepted_at, registered_at, updated_at)
                VALUES (:code, :name, :email, :phone, :person_type, 'cpf', '', :password_hash, 1, 'active', :terms_at, :registered_at, :updated_at)");
            $insert->execute([
                ':code' => $code, ':name' => $name, ':email' => $email, ':phone' => $phone,
                ':person_type' => $personType, ':password_hash' => password_hash($temporaryPassword, PASSWORD_DEFAULT),
                ':terms_at' => $now, ':registered_at' => $now, ':updated_at' => $now,
            ]);
            $affiliateId = (int)$pdo->lastInsertId();
            $audit = $pdo->prepare('INSERT INTO affiliate_admin_audit (affiliate_id, action, previous_status, new_status, operator, note, created_at) VALUES (:id, :action, :previous, :new, :operator, :note, :created)');
            $audit->execute([
                ':id' => $affiliateId, ':action' => 'self_service_registration',
                ':previous' => 'new', ':new' => 'active', ':operator' => 'system-registration',
                ':note' => 'Cadastro autoaprovado; acesso condicionado à troca da senha provisória no primeiro login.',
                ':created' => $now,
            ]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }

        $welcomeBody = implode("\n", [
            'Olá, ' . $name . '!',
            '',
            'Seu cadastro no Programa de Afiliados AllLogic Partners foi concluído e sua conta está ativa.',
            'Acesse o Painel do Afiliado: ' . $affiliatePanelUrl,
            '',
            'Login: ' . $email,
            'Senha provisória: ' . $temporaryPassword,
            '',
            'No primeiro acesso, será obrigatório cadastrar uma nova senha. Até concluir essa etapa, o painel e seu código/link de divulgação permanecerão bloqueados.',
            'Depois de alterar a senha, seu código de afiliado e o link exclusivo estarão disponíveis no painel.',
            '',
            'Se não reconhece este cadastro, entre em contato com contato@alllogiconline.com.br.',
            '',
            'AllLogic Online — Programa de Afiliados',
        ]);
        $welcomeHeaders = "From: AllLogic Online <contato@alllogiconline.com.br>\r\n" .
            "Content-Type: text/plain; charset=UTF-8\r\n" .
            "X-Auto-Response-Suppress: All\r\n";
        $mailSent = false;
        try {
            $mailSent = mail($email, 'Seu acesso ao AllLogic Partners', $welcomeBody, $welcomeHeaders);
        } catch (Throwable $mailError) {
            $mailSent = false;
        }
        if (!$mailSent) {
            try {
                $pdo->beginTransaction();
                $revert = $pdo->prepare("UPDATE affiliates SET status = 'pending_approval', password_hash = NULL, must_change_password = 0, updated_at = :updated WHERE id = :id AND status = 'active' AND must_change_password = 1");
                $revert->execute([':updated' => date('c'), ':id' => $affiliateId]);
                if ($revert->rowCount() === 1) {
                    $failureAudit = $pdo->prepare('INSERT INTO affiliate_admin_audit (affiliate_id, action, previous_status, new_status, operator, note, created_at) VALUES (:id, :action, :previous, :new, :operator, :note, :created)');
                    $failureAudit->execute([
                        ':id' => $affiliateId, ':action' => 'registration_email_failed',
                        ':previous' => 'active', ':new' => 'pending_approval',
                        ':operator' => 'system-registration',
                        ':note' => 'E-mail de acesso não foi aceito pelo serviço de envio; ativação revertida para evitar conta sem credenciais.',
                        ':created' => date('c'),
                    ]);
                }
                $pdo->commit();
            } catch (Throwable $revertError) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('AllLogic Partners: falha ao reverter cadastro sem e-mail.');
            }
            ap_json(['ok' => false, 'error' => 'O cadastro foi recebido, mas não foi possível enviar o e-mail de acesso. Entre em contato com contato@alllogiconline.com.br para regularizar o envio.'], 503);
        }

        ap_json([
            'ok' => true,
            'status' => 'active',
            'message' => 'Cadastro concluído! Enviamos seu login e sua senha provisória por e-mail. No primeiro acesso, você deverá criar uma nova senha para liberar seu código e link de divulgação.'
        ], 201);
    }

    if ($action === 'resend-access') {
        ap_require_csrf();
        $email = strtolower(trim((string)($body['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            ap_json(['ok' => false, 'error' => 'Informe um endereço de e-mail válido.'], 422);
        }
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $throttleKey = hash('sha256', 'affiliate-resend|' . $ip . '|' . $email);
        $throttle = $pdo->prepare('SELECT attempts, window_started_at, blocked_until FROM auth_throttle WHERE attempt_key = :key LIMIT 1');
        $throttle->execute([':key' => $throttleKey]); $state = $throttle->fetch(); $nowTs = time();
        if ($state && (int)$state['blocked_until'] > $nowTs) {
            ap_json(['ok' => true, 'message' => 'Se houver um cadastro elegível para esse e-mail, as instruções serão enviadas.']);
        }
        $attempts = $state && ($nowTs - (int)$state['window_started_at']) < 3600 ? (int)$state['attempts'] + 1 : 1;
        $window = $attempts === 1 ? $nowTs : (int)$state['window_started_at'];
        $blocked = $attempts >= 4 ? $nowTs + 3600 : 0;
        $save = $pdo->prepare('INSERT OR REPLACE INTO auth_throttle (attempt_key, attempts, window_started_at, blocked_until) VALUES (:key, :attempts, :started, :blocked)');
        $save->execute([':key' => $throttleKey, ':attempts' => $attempts, ':started' => $window, ':blocked' => $blocked]);
        if ($attempts >= 4) {
            ap_json(['ok' => true, 'message' => 'Se houver um cadastro elegível para esse e-mail, as instruções serão enviadas.']);
        }

        $lookup = $pdo->prepare("SELECT id, name, status, COALESCE(must_change_password, 0) AS must_change_password, password_hash FROM affiliates WHERE email = :email LIMIT 1");
        $lookup->execute([':email' => $email]); $affiliate = $lookup->fetch();
        $eligible = $affiliate && in_array((string)$affiliate['status'], ['active', 'pending_approval'], true) &&
            ((int)$affiliate['must_change_password'] === 1 || empty($affiliate['password_hash']));
        if ($eligible) {
            $temporaryPassword = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
            $message = implode("\n", [
                'Olá, ' . (string)$affiliate['name'] . '!',
                '',
                'Conforme solicitado, seguem as instruções para acessar o Painel do Afiliado AllLogic Partners:',
                $affiliatePanelUrl,
                '',
                'Login: ' . $email, 'Senha provisória: ' . $temporaryPassword, '',
                'No primeiro acesso, será obrigatório cadastrar uma nova senha. Até concluir essa etapa, o painel e seu código/link de divulgação permanecerão bloqueados.',
                '', 'AllLogic Online — Programa de Afiliados',
            ]);
            $headers = "From: AllLogic Online <contato@alllogiconline.com.br>\r\n" .
                "Content-Type: text/plain; charset=UTF-8\r\n" . "X-Auto-Response-Suppress: All\r\n";
            $sent = false;
            try { $sent = mail($email, 'Reenvio das instruções de acesso — AllLogic Partners', $message, $headers); }
            catch (Throwable $mailError) { $sent = false; }
            if ($sent) {
                $update = $pdo->prepare("UPDATE affiliates SET password_hash = :hash, must_change_password = 1, status = 'active', updated_at = :updated WHERE id = :id AND (COALESCE(must_change_password, 0) = 1 OR password_hash IS NULL OR password_hash = '')");
                $update->execute([':hash' => password_hash($temporaryPassword, PASSWORD_DEFAULT), ':updated' => date('c'), ':id' => (int)$affiliate['id']]);
                if ($update->rowCount() === 1) {
                    $audit = $pdo->prepare('INSERT INTO affiliate_admin_audit (affiliate_id, action, previous_status, new_status, operator, note, created_at) VALUES (:id, :action, :previous, :new, :operator, :note, :created)');
                    $audit->execute([':id' => (int)$affiliate['id'], ':action' => 'access_instructions_resent',
                        ':previous' => (string)$affiliate['status'], ':new' => 'active', ':operator' => 'self-service-resend',
                        ':note' => 'Nova senha provisória enviada por solicitação do titular; troca obrigatória no primeiro acesso.', ':created' => date('c')]);
                }
            }
        }
        ap_json(['ok' => true, 'message' => 'Se houver um cadastro elegível para esse e-mail, as instruções serão enviadas.']);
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

        $stmt = $pdo->prepare('SELECT id, password_hash, status, COALESCE(must_change_password, 0) AS must_change_password FROM affiliates WHERE email = :email LIMIT 1');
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
        $_SESSION['affiliate_must_change_password'] = (int)$account['must_change_password'] === 1;
        unset($_SESSION['csrf']);
        ap_json(['ok' => true, 'mustChangePassword' => (bool)$_SESSION['affiliate_must_change_password'], 'csrf' => ap_csrf()]);
    }

    ap_require_csrf();

    if (!empty($_SESSION['affiliate_must_change_password']) && !in_array($action, ['change-password', 'logout'], true)) {
        ap_json(['ok' => false, 'error' => 'Por segurança, altere sua senha provisória antes de continuar.'], 403);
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

    if ($action === 'me') {
        $affiliate = ap_current($pdo);
        unset($affiliate['code']);
        ap_json(['ok' => true, 'csrf' => ap_csrf(), 'affiliate' => $affiliate]);
    }

    if ($action === 'generate-link') {
        $affiliate = ap_current($pdo);
        $code = trim((string)($affiliate['code'] ?? ''));
        if ($code === '') {
            ap_json(['ok' => false, 'error' => 'Seu código de afiliado ainda não está disponível. Entre em contato com a equipe AllLogic Online.'], 409);
        }
        $link = 'https://alllogiconline.com.br/?ref=' . rawurlencode($code);
        ap_json(['ok' => true, 'link' => $link, 'message' => 'Seu link exclusivo foi gerado.']);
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
            $update = $pdo->prepare('UPDATE affiliates SET password_hash = :hash, must_change_password = 0, updated_at = :updated WHERE id = :id');
            $update->execute([':hash' => password_hash($newPassword, PASSWORD_DEFAULT), ':updated' => $now, ':id' => $affiliate['id']]);
            $audit = $pdo->prepare('INSERT INTO affiliate_admin_audit (affiliate_id, action, previous_status, new_status, operator, note, created_at) VALUES (:id, :action, :previous, :new, :operator, :note, :created)');
            $audit->execute([':id' => $affiliate['id'], ':action' => 'affiliate_password_changed', ':previous' => $affiliate['status'], ':new' => $affiliate['status'], ':operator' => 'affiliate-self', ':note' => 'Senha alterada pelo próprio afiliado após autenticação.', ':created' => $now]);
            $pdo->commit();
            unset($_SESSION['affiliate_must_change_password']);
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
        $stmt = $pdo->prepare("SELECT protocol, company_name, person_type, company_cnpj, product_interest, status, submitted_at,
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
        unset($affiliate['code']);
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
