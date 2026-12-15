<?php
/**
 * Baseline response headers for authenticated panel and API endpoints.
 * Intentionally avoids a Content-Security-Policy until inline scripts/styles
 * have been migrated to nonce- or hash-based policies.
 */
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('X-Permitted-Cross-Domain-Policies: none');
    header('Cache-Control: no-store, private');
    header('Pragma: no-cache');
}
