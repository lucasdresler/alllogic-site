<?php
declare(strict_types=1);

/**
 * Resolve the private/public API directory for CLI tools.
 * Set ALLLOGIC_PARTNERS_API_DIR explicitly for isolated cPanel environments.
 */
function alllogic_partners_cli_api_directory(): string {
    $configured = getenv('ALLLOGIC_PARTNERS_API_DIR');
    if ($configured !== false && trim($configured) !== '') {
        $configured = trim($configured);
        if ($configured[0] !== DIRECTORY_SEPARATOR) {
            throw new RuntimeException('ALLLOGIC_PARTNERS_API_DIR deve ser um caminho absoluto.');
        }
        $resolved = realpath($configured);
        if ($resolved === false || !is_dir($resolved) || !is_readable($resolved . '/partners-common.php')) {
            throw new RuntimeException('ALLLOGIC_PARTNERS_API_DIR não aponta para uma API Partners válida.');
        }
        return $resolved;
    }

    $candidates = [
        __DIR__ . '/../public/api',
        dirname(dirname(__DIR__)) . '/public_html/api',
        dirname(dirname(__DIR__)) . '/public/api',
        __DIR__ . '/../public_html/api',
    ];
    foreach ($candidates as $candidate) {
        $resolved = realpath($candidate);
        if ($resolved !== false && is_dir($resolved) && is_readable($resolved . '/partners-common.php')) {
            return $resolved;
        }
    }

    throw new RuntimeException('API Partners não encontrada. Configure ALLLOGIC_PARTNERS_API_DIR com o caminho absoluto da API.');
}
