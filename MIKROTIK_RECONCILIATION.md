# MikroTik OVPN/L2TP session reconciliation

## 1. Database
Run database/migrations/202611020001_mikrotik_api.sql once against the radius_panel database.

## 2. Encryption key
Generate a 32-byte key:
```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```
Put it in the server's private .env as MIKROTIK_CREDENTIAL_KEY=... . Do not commit the real key. Keep it unchanged and backed up; losing it makes stored router passwords undecryptable.

## 3. MikroTik
Create a dedicated API user with read-only permissions sufficient to read PPP active sessions and system identity. Enable API-SSL (normally TCP 8729), install a certificate trusted by the PHP server, and restrict the router firewall to the panel server IP. The PHP client verifies TLS certificates; self-signed/untrusted certificates are rejected. The API host must match the certificate name.

## 4. Panel
Open NAS devices and use the MikroTik API settings link for the relevant router. Save credentials, test the connection, and only then enable automatic reconciliation. Automatic sync is off by default.

## 5. Cron
Add to the server crontab (adjust the path if needed):
```cron
*/2 * * * * /usr/bin/php /var/www/html/radius/cron/reconcile_mikrotik_sessions.php >> /var/log/radius-mikrotik-reconcile.log 2>&1
```

## Safety
- Cron is CLI-only and uses a process lock.
- TLS, API, authentication, or RouterOS errors never close RADIUS sessions.
- Only OVPN/L2TP entries from /ppp/active/print are considered.
- An open radacct row is closed only if its username has no active OVPN/L2TP session on that same NAS.
- If that username is active, ambiguous rows are preserved instead of guessed. This avoids false disconnects, but a stale row can remain if the same username has another live connection.
- History is retained; only acctstoptime, acctupdatetime, acctsessiontime and acctterminatecause=Lost-Carrier are updated.
- This is a recovery mechanism, not a replacement for checking RouterOS RADIUS accounting Start/Stop and Interim-Update.
