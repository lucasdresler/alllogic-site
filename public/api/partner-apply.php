<?php
declare(strict_types=1);
require_once __DIR__ . '/partners-common.php';

function partner_webhook_secret(): string {
    $secret = getenv('ALLLOGIC_PARTNERS_WEBHOOK_SECRET') ?: '';
    if ($secret !== '') return $secret;
    $privateConfig = dirname(__DIR__, 2) . '/partners-config.php';
    if (is_file($privateConfig)) {
        $config = require $privateConfig;
        if (is_array($config) && !empty($config['webhook_secret'])) {
            return (string)$config['webhook_secret'];
        }
    }
    return '';
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ap_json(['ok' => false, 'error' => 'Método não permitido.'], 405);
    }

    $raw = ap_read_json_body(65536);
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        ap_json(['ok' => false, 'error' => 'Payload JSON inválido.'], 400);
    }

    $companyName = trim((string)($body['companyName'] ?? ''));
    $tradeName = trim((string)($body['tradeName'] ?? ''));
    $cnpj = preg_replace('/\D+/', '', (string)($body['cnpj'] ?? ''));
    $taxRegime = trim((string)($body['taxRegime'] ?? ''));
    $municipalRegistration = trim((string)($body['municipalRegistration'] ?? ''));
    $legalRepName = trim((string)($body['legalRepName'] ?? ''));
    $legalRepCpf = preg_replace('/\D+/', '', (string)($body['legalRepCpf'] ?? ''));
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $phone = trim((string)($body['phone'] ?? ''));
    $model = trim((string)($body['model'] ?? ''));
    $estimatedClients = trim((string)($body['estimatedClients'] ?? ''));
    $websiteUrl = trim((string)($body['websiteUrl'] ?? ''));
    $desiredDomain = strtolower(trim((string)($body['desiredDomain'] ?? '')));
    $postalCode = preg_replace('/\D+/', '', (string)($body['postalCode'] ?? ''));
    $address = trim((string)($body['address'] ?? ''));
    $addressNumber = trim((string)($body['addressNumber'] ?? ''));
    $complement = trim((string)($body['complement'] ?? ''));
    $neighborhood = trim((string)($body['neighborhood'] ?? ''));
    $city = trim((string)($body['city'] ?? ''));
    $state = strtoupper(trim((string)($body['state'] ?? '')));
    $termsAccepted = !empty($body['termsAccepted']);

    if (!$termsAccepted) {
        ap_json(['ok' => false, 'error' => 'É necessário aceitar os Termos e Condições do Programa de Parceiros para prosseguir.'], 400);
    }

    if ($companyName === '' || strlen($cnpj) !== 14 || $legalRepName === '' || strlen($legalRepCpf) !== 11 || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '') {
        ap_json(['ok' => false, 'error' => 'Preencha todos os campos obrigatórios (Razão Social, CNPJ válido, Responsável, CPF válido, E-mail e WhatsApp).'], 400);
    }

    $hubPayload = json_encode([
        'companyName' => $companyName,
        'tradeName' => $tradeName,
        'cnpj' => $cnpj,
        'taxRegime' => $taxRegime,
        'municipalRegistration' => $municipalRegistration,
        'legalRepName' => $legalRepName,
        'legalRepCpf' => $legalRepCpf,
        'email' => $email,
        'phone' => $phone,
        'model' => $model,
        'estimatedClients' => $estimatedClients,
        'websiteUrl' => $websiteUrl,
        'desiredDomain' => $desiredDomain,
        'postalCode' => $postalCode,
        'address' => $address,
        'addressNumber' => $addressNumber,
        'complement' => $complement,
        'neighborhood' => $neighborhood,
        'city' => $city,
        'state' => $state,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $accountCreated = false;
    $hubStatusMsg = 'Pendente';
    $loginUrl = 'https://hub.agillex.com.br/login';
    $tempPassword = '';
    $hubSlug = '';

    $secret = partner_webhook_secret();
    if ($secret !== '' && is_string($hubPayload)) {
        $ts = (string)time();
        $sig = hash_hmac('sha256', $ts . '.' . $hubPayload, $secret);
        $ch = curl_init('https://hub.agillex.com.br/api/partner/register');
        if ($ch !== false) {
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $hubPayload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'X-AllLogic-Timestamp: ' . $ts,
                    'X-AllLogic-Signature: ' . $sig,
                ],
            ]);
            $respRaw = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (is_string($respRaw)) {
                $respJson = json_decode($respRaw, true);
                if ($httpCode >= 200 && $httpCode < 300 && !empty($respJson['success'])) {
                    $accountCreated = true;
                    $tempPassword = (string)($respJson['temporaryPassword'] ?? '');
                    $hubSlug = (string)($respJson['slug'] ?? '');
                    $loginUrl = (string)($respJson['loginUrl'] ?? $loginUrl);
                    $hubStatusMsg = "Conta agency_admin criada automaticamente (workspace /{$hubSlug})";
                } elseif ($httpCode === 409) {
                    ap_json(['ok' => false, 'error' => (string)($respJson['error'] ?? 'Este e-mail já possui conta no Hub.')], 409);
                } else {
                    $hubStatusMsg = "Falha na criação automática (HTTP {$httpCode})";
                }
            }
        }
    }

    $headers = "From: AllLogic Online <contato@alllogiconline.com.br>\r\n" .
               "Reply-To: {$email}\r\n" .
               "Content-Type: text/plain; charset=UTF-8\r\n";

    $adminSubject = "Nova Adesão Parceiro White Label: {$companyName}";
    $adminBody = implode("\n", [
        "Nova solicitação de Parceiro White Label recebida pelo site:",
        "",
        "Status Hub: {$hubStatusMsg}",
        "Razão Social: {$companyName}",
        $tradeName !== '' ? "Nome Fantasia: {$tradeName}" : "",
        "CNPJ: {$cnpj}",
        "Regime Tributário: {$taxRegime}",
        $municipalRegistration !== '' ? "Inscrição Municipal: {$municipalRegistration}" : "",
        "Responsável: {$legalRepName} (CPF: {$legalRepCpf})",
        "E-mail: {$email}",
        "WhatsApp: {$phone}",
        "Modelo de Atuação: {$model}",
        "Carteira Estimada: {$estimatedClients}",
        $websiteUrl !== '' ? "Site: {$websiteUrl}" : "",
        $desiredDomain !== '' ? "Domínio Painel: {$desiredDomain}" : "",
        "Endereço: {$address}, {$addressNumber}" . ($complement !== '' ? " - {$complement}" : "") . " - {$neighborhood}, {$city}/{$state} (CEP {$postalCode})",
    ]);

    $adminMailSent = mail('contato@alllogiconline.com.br', $adminSubject, $adminBody, $headers);

    $partnerMailSent = false;
    if ($accountCreated && $tempPassword !== '') {
        $partnerHeaders = "From: AllLogic Online <contato@alllogiconline.com.br>\r\n" .
                          "Reply-To: contato@alllogiconline.com.br\r\n" .
                          "Content-Type: text/plain; charset=UTF-8\r\n";
        $partnerBody = implode("\n", [
            "Seu acesso ao Programa de Parceiros White Label — AllLogic Online",
            "",
            "Olá, {$legalRepName}! Sua conta de Parceiro White Label para {$companyName} foi habilitada.",
            "",
            "Painel SaaS & MRR: {$loginUrl}",
            "Login: {$email}",
            "Senha provisória: {$tempPassword}",
            "",
            "No primeiro acesso, será obrigatório cadastrar uma nova senha.",
            "Dentro do Painel SaaS & MRR você já pode personalizar sua marca (nome, logo, cor e domínio CNAME), cadastrar os clientes da sua carteira e gerar faturas com desconto progressivo (20% OFF para 1–9 clientes, 25% OFF para 10–19 clientes e 30% OFF para 20+ clientes).",
            "",
            "Dúvidas: contato@alllogiconline.com.br | (11) 96638-1915",
            "https://alllogiconline.com.br",
        ]);
        $partnerMailSent = mail($email, 'Seu acesso de Parceiro White Label — AllLogic Online', $partnerBody, $partnerHeaders);
    }

    ap_json([
        'ok' => true,
        'accountCreated' => $accountCreated,
        'adminMailSent' => $adminMailSent,
        'partnerMailSent' => $partnerMailSent,
        'loginUrl' => $loginUrl,
    ]);
} catch (Throwable $e) {
    error_log('[partner-apply.php] ' . $e->getMessage());
    ap_json(['ok' => false, 'error' => 'Erro interno ao processar solicitação.'], 500);
}
