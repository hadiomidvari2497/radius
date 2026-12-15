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
- Before/after snapshots must be added at individual mutation points; do not capture whole database rows by default.
- Never store passwords, bot tokens, API tokens, credential keys, SNMP communities, session cookies, or raw authentication request bodies.

## Deployment
Run the migration only after backup and successful CI. Then deploy code. No service restart is required for PHP source changes.
