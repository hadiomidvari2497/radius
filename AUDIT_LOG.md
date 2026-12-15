# Audit Log Security Layer

## Scope
- Keeps existing `activity_log` and `api_access_log` tables intact.
- Adds append-only `audit_events` with actor, role, action, target, result, source, request metadata, optional before/after snapshots, and SHA-256 hash chaining.
- `audit_chain_state` serializes writers with `SELECT ... FOR UPDATE` so concurrent requests cannot fork the chain.
- Database triggers reject UPDATE and DELETE against audit events.
- Sensitive keys such as passwords, tokens, secrets, API keys, RouterOS community strings, authorization headers and cookies are redacted before JSON serialization.
- The Audit page is protected by the existing `activity_log.view` permission and exposes filters for search, action, result, source, IP and date range.

## Important limits
- Hash chaining and triggers provide tamper evidence and application-level immutability, not protection against a database administrator who can drop triggers and rewrite the chain.
- Existing legacy rows are preserved and counted; new event capture is progressively bridged from the legacy activity logger.
- Before/after snapshots are captured at the instrumented account, plan, reseller, and MikroTik API settings mutation points. They use explicit allowlists; do not capture whole database rows by default.
- Never store passwords, bot tokens, API tokens, credential keys, SNMP communities, session cookies, or raw authentication request bodies.

## Deployment
Run the migration only after backup and successful CI. Then deploy code. No service restart is required for PHP source changes.


## Integrity verification
A read-only CLI verifier recomputes every event hash in ascending ID order, checks each previous-hash link, compares the computed head with `audit_chain_state.last_hash`, and confirms both append-only triggers are installed.

Run from the application root:

```bash
php cron/verify_audit_chain.php
```

Exit codes:
- `0`: chain and both triggers verified.
- `2`: integrity mismatch or one/both append-only triggers missing.
- `3`: verification could not complete (for example, database access or schema failure).

The verifier is read-only and processes rows in bounded batches. It does not repair or rewrite audit data. A mismatch must be investigated; never reset the chain head or delete events to make verification pass.

## Event coverage in this release
- Panel login success, failed login, and lockout are bridged from the existing activity logger.
- Permission denials through `requirePermission()` are recorded with the permission key and request path.
- API access records are written to the audit chain even if the legacy `api_access_log` insert fails.
- Account create/update/status/delete and renew operations in the panel/API record allowlisted before/after fields.
- Plan create/update/status/delete, reseller create/update/status/delete, and MikroTik API connection-setting changes record allowlisted snapshots.
- Passwords, password hashes, RouterOS API credentials, SNMP communities, tokens, cookies, and authorization values must never be included in snapshots. A password change is represented only by a boolean marker.

## Operational note
Audit writes remain best-effort so an audit database error does not silently convert an otherwise successful customer operation into a failed operation. Such failures are sent to the PHP error log and should be monitored. This design does not claim database-administrator-proof immutability.
