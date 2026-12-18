<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once __DIR__ . '/partners-cli-bootstrap.php';
$apiDirectory = alllogic_partners_cli_api_directory();

require_once $apiDirectory . '/partners-common.php';
require_once $apiDirectory . '/partners-security-notifications.php';

try {
    $limit = isset($argv[1]) ? (int)$argv[1] : 20;
    $pdo = ap_bootstrap(false);
    $result = ap_security_notification_process($pdo, $limit);
    echo json_encode(['ok' => true] + $result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit(($result['failed'] ?? 0) > 0 ? 2 : 0);
} catch (Throwable $error) {
    error_log('AllLogic Partners security notification worker failed: ' . get_class($error));
    fwrite(STDERR, "Falha ao processar notificacoes de seguranca AllLogic Partners.\n");
    exit(1);
}
