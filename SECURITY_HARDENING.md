# Security Hardening — Session, API Authentication, and Login Throttling

## Controls
- Every protected panel request revalidates the session user against `panel_users` and requires `is_active = 1`.
- The current database role and account identity replace stale session values, so role changes take effect on the next protected request.
- Login rotates both the session identifier and CSRF token; logout destroys the server-side session and expires the browser cookie.
- API tokens belonging to disabled panel users are rejected; token last-used timestamps are updated only after the owner is confirmed active.
- Panel, login, and REST API responses receive baseline anti-framing, MIME-sniffing, referrer, permissions, and no-store headers.
- Full-system backup export/import is restricted server-side to Super Admin.
- Login throttling is stored in the shared panel database, not in PHP sessions:
  - 5 failed attempts per normalized username + source-IP pair in 15 minutes.
  - 20 failed attempts per source IP in 15 minutes.
  - A successful login clears only the username/IP bucket; the broader IP bucket remains.
  - Bucket identifiers are SHA-256 hashes, so raw usernames and IPs are not stored in the limiter table.
  - Expired records are pruned opportunistically after two days.

## Operational safety
- This feature requires running `database/migrations/202612170001_login_rate_limits.sql` once against `radius_panel` before deploying the PHP changes.
- The limiter uses PHP `REMOTE_ADDR`. Because the panel is behind Cloudflare, verify Nginx restores the real client IP using `CF-Connecting-IP` only from trusted Cloudflare proxy ranges; never trust a forwarding header from arbitrary clients.
- Do not deploy the PHP change before the migration; the limiter intentionally fails closed if its table is unavailable.
- No RADIUS tables, subscriber credentials, MikroTik configuration, or service restarts are involved.
- GitHub Actions CI runs automatically on pushes to `main`/`master` and pull requests targeting those branches; manual dispatch remains available.
- Content Security Policy remains deferred until inline scripts and styles are migrated.

## Remaining hardening work
- Move database credentials fully to environment configuration after reconciling production-local `config.php` changes.
- Enable the Secure session-cookie attribute after reviewing TLS/proxy topology.
- Review backup export permissions, handling and retention.
- Deprecate API tokens in query strings after integrations migrate to Authorization headers.
- Add a nonce/hash-based Content Security Policy after inline assets are removed.

## Validation
Run:
```bash
php tests/security_hardening_test.php
php -l includes/auth.php
php -l includes/login_rate_limiter.php
php -l includes/security_headers.php
php -l api/rest.php
php -l login.php
```

## Mandatory multi-factor authentication
- All interactive panel accounts must complete a second factor after password verification; pending sessions are not treated as authenticated sessions.
- Users without an enrolled factor are routed to first-time enrollment before any protected panel page is accessible.
- Supported factors: per-user Telegram OTP (2-minute expiry, persistent challenge storage, send cooldown/limit), RFC 6238 TOTP (six digits, 30-second step, replay-step rejection), and 10 one-time 16-digit recovery codes.
- TOTP secrets are encrypted with AES-256-GCM using a domain-separated key derived from the existing application credential key.
- Recovery codes are stored as SHA-256 hashes, atomically consumed once, and only shown once at generation; regenerating invalidates the previous set.
- Failed MFA verification is rate-limited per user in the panel database; Telegram challenges have independent attempt limits.
- MFA enrollment, method changes, recovery-code regeneration, failed MFA attempts, and successful MFA logins are written to the audit/activity log.
- The migration `database/migrations/202612170002_mandatory_panel_mfa.sql` must be applied to `radius_panel` before deploying these PHP changes. Do not deploy the PHP changes before the migration, because MFA checks intentionally fail closed.
- The deployment forces existing sessions to reauthenticate and enroll a factor; schedule the migration and code deployment together to avoid leaving users temporarily unable to sign in.

## Continuous integration
- GitHub Actions CI runs automatically on pushes to `main`/`master` and pull requests targeting those branches; manual dispatch remains available.
