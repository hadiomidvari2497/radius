# Security Hardening — Session and API Authentication

## Scope
This release hardens authentication boundaries without changing the RADIUS authentication path, database schema, MikroTik configuration, or production secrets.

## Controls
- Every protected panel request revalidates the session user against `panel_users` and requires `is_active = 1`.
- The current database role and account identity replace stale session values, so role changes take effect on the next protected request.
- Admin/reseller role helpers use the current database-backed user rather than trusting a potentially stale session role.
- Login rotates both the session identifier and CSRF token.
- Logout destroys the server-side session and expires the browser's session cookie.
- API tokens belonging to disabled panel users are rejected; token last-used timestamps are updated only after the owner is confirmed active.
- Panel, login, and REST API responses receive baseline anti-framing, MIME-sniffing, referrer, permissions, and no-store headers.
- Full-system backup export/import is restricted server-side to Super Admin because the archive contains NAS shared secrets and cleartext subscriber passwords; ordinary `backup.export`/`backup.import` permissions do not grant full-system access.

## Compatibility and operational safety
- No SQL migration or data rewrite is required.
- Existing API token format and accepted transport locations are unchanged in this release.
- Existing RADIUS, CoA, MikroTik API, monitoring, Telegram, and Audit Log behavior is not intentionally changed.
- No service restart is required for PHP source changes.
- A Content Security Policy is intentionally deferred because the current UI uses inline scripts and styles; applying a restrictive policy before migrating those assets could break the panel.

## Remaining hardening work
- Move database credentials fully to environment configuration and remove tracked fallback credentials. This is intentionally a separate change because production currently has local, uncommitted changes to `config.php`; reconcile that file before deployment.
- Enable the Secure session-cookie attribute at the session bootstrap, after reviewing the actual TLS/proxy topology and merging the production-local `config.php` changes safely.
- Replace session-only login throttling with a shared, persistent rate limiter.
- Review backup export permissions, handling and retention because exports contain service credentials needed for restoration.
- Deprecate API tokens in query strings after integrations have migrated to Authorization headers.
- Add a nonce/hash-based Content Security Policy after inline assets are removed.

## Validation
Run:
```bash
php tests/security_hardening_test.php
php -l includes/auth.php
php -l includes/security_headers.php
php -l api/rest.php
php -l login.php
```
