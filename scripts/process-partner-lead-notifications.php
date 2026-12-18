<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once __DIR__ . '/partners-cli-bootstrap.php';
$apiDirectory = alllogic_partners_cli_api_directory();
require_once $apiDirectory . '/partners-common.php';
require_once $apiDirectory . '/partners-leads.php';

try {
    $pdo = ap_bootstrap(false);
    $expired = ap_lead_expire_due($pdo);
    $result = ap_lead_notification_process($pdo, 50);
    echo json_encode(['ok' => true, 'expired' => $expired] + $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    error_log('AllLogic Partners notification worker failed: ' . get_class($error));
    fwrite(STDERR, "Falha ao processar notificacoes AllLogic Partners.\n");
    exit(1);
}
