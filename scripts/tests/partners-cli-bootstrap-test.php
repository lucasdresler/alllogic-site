<?php
declare(strict_types=1);
require_once __DIR__ . '/../partners-cli-bootstrap.php';

function cliBootstrapAssert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$expectedLocal = realpath(dirname(__DIR__) . '/../public/api');
$resolvedLocal = alllogic_partners_cli_api_directory();
cliBootstrapAssert($expectedLocal !== false && $resolvedLocal === $expectedLocal, 'resolução automática no checkout local');

$temp = sys_get_temp_dir() . '/alllogic-partners-cli-' . bin2hex(random_bytes(6));
$homologApi = $temp . '/partners-homologacao/public/api';
if (!mkdir($homologApi, 0700, true)) throw new RuntimeException('não foi possível criar fixture temporária');
file_put_contents($homologApi . '/partners-common.php', "<?php // fixture\n");
putenv('ALLLOGIC_PARTNERS_API_DIR=' . $homologApi);
$resolvedHomolog = alllogic_partners_cli_api_directory();
cliBootstrapAssert($resolvedHomolog === realpath($homologApi), 'override aponta para API pública da homologação');

putenv('ALLLOGIC_PARTNERS_API_DIR=' . $temp . '/missing-api');
$failedClosed = false;
try {
    alllogic_partners_cli_api_directory();
} catch (RuntimeException $error) {
    $failedClosed = true;
}
cliBootstrapAssert($failedClosed, 'override inválido falha fechado sem fallback para outro ambiente');

putenv('ALLLOGIC_PARTNERS_API_DIR');
unlink($homologApi . '/partners-common.php');
rmdir($homologApi);
rmdir(dirname($homologApi));
rmdir(dirname(dirname($homologApi)));
rmdir($temp);
echo json_encode([
    'local_repository_resolution' => 'PASS',
    'homologation_absolute_override' => 'PASS',
    'invalid_override_fails_closed' => 'PASS',
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
