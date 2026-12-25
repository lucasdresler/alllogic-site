<?php
declare(strict_types=1);
require_once __DIR__ . '/partners-common.php';
require_once __DIR__ . '/partners-leads.php';

try {
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if (in_array($origin, ['https://agillex.com.br', 'https://www.agillex.com.br'], true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 600');
        header('Vary: Origin');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(in_array($origin, ['https://agillex.com.br', 'https://www.agillex.com.br'], true) ? 204 : 403);
        exit;
    }
    $pdo = ap_bootstrap(false);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') ap_json(['ok' => false], 405);
    $body = ap_body();
    $code = strtoupper(trim((string)($body['code'] ?? '')));
    if (!preg_match('/^AL-(?:[A-F0-9]{8}|[0-9]{5})$/', $code)) ap_json(['ok' => false], 422);

    $stmt = $pdo->prepare("SELECT id FROM affiliates WHERE code = :code AND status = 'active' LIMIT 1");
    $stmt->execute([':code' => $code]);
    $affiliateId = $stmt->fetchColumn();
    if (!$affiliateId) ap_json(['ok' => false], 404);

    $path = (string)($body['path'] ?? '/');
    if ($path === '' || $path[0] !== '/' || strlen($path) > 500) $path = '/';
    $referrer = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
    $insert = $pdo->prepare('INSERT INTO referral_clicks (affiliate_id, landing_path, referrer_host, clicked_at) VALUES (:id, :path, :host, :clicked_at)');
    $insert->execute([':id' => $affiliateId, ':path' => $path, ':host' => is_string($referrer) ? substr($referrer, 0, 190) : null, ':clicked_at' => date('c')]);

    $clickedAt = date('c');
    $clickProof = ap_lead_click_proof($code, $clickedAt);
    $cookieOptions = [
        'expires' => time() + (60 * 86400),
        'path' => '/',
        'domain' => '.alllogiconline.com.br',
        'secure' => true,
        'samesite' => 'Lax',
    ];
    setcookie('alllogic_partner_ref', $code, $cookieOptions + ['httponly' => true]);
    setcookie('alllogic_partner_ref_clicked_at', $clickedAt, $cookieOptions + ['httponly' => true]);
    if ($clickProof) {
        setcookie('alllogic_partner_ref_click_proof', $clickProof, $cookieOptions + ['httponly' => true]);
    } else {
        setcookie('alllogic_partner_ref_click_proof', '', array_merge($cookieOptions, ['httponly' => true, 'expires' => time() - 3600]));
    }
    ap_json(['ok' => true, 'clickedAt' => $clickedAt, 'clickProof' => $clickProof]);
} catch (Throwable $error) {
    error_log('AllLogic Partners tracking: ' . $error->getMessage());
    ap_json(['ok' => false], 500);
}
