<?php
require_once __DIR__ . '/../includes/mfa.php';

function mfaTestAssert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$rfcSecret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
mfaTestAssert(mfaBase32Decode($rfcSecret) === '12345678901234567890', 'RFC Base32 decoding');
mfaTestAssert(mfaBase32Encode('12345678901234567890') === $rfcSecret, 'RFC Base32 encoding');
mfaTestAssert(mfaMatchTotpStep($rfcSecret, '287082', null, 59) === 1, 'RFC 6238 six-digit TOTP vector');
mfaTestAssert(mfaMatchTotpStep($rfcSecret, '287082', 1, 59) === null, 'TOTP replay is rejected');
mfaTestAssert(mfaMatchTotpStep($rfcSecret, '000000', null, 59) === null, 'Invalid TOTP is rejected');
mfaTestAssert(str_starts_with(mfaTotpProvisioningUri('test-user', $rfcSecret), 'otpauth://totp/'), 'Google Authenticator provisioning URI');

echo "MFA helper checks passed.\n";
