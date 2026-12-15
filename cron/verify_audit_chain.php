<?php
/**
 * Read-only integrity check for the append-only audit event hash chain.
 * Run from CLI: php cron/verify_audit_chain.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once __DIR__ . '/../includes/audit_log.php';

try {
    $result = verifyAuditChain();
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit($result['valid'] ? 0 : 2);
} catch (Throwable $e) {
    error_log('Audit chain verification failed: ' . $e->getMessage());
    fwrite(STDERR, "Audit chain verification could not complete. Check the server error log.\n");
    exit(3);
}
