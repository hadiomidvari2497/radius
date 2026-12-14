# MikroTik monitoring

## Scope and safety
- Read-only polling. No RouterOS configuration, reboot, PPP disconnect, or write commands.
- RouterOS API supplies identity, resources, uptime, CPU and memory.
- SNMP v2c supplies interface counters. Community is encrypted with the existing AES-256-GCM credential key.
- Restrict API and SNMP to a private VPN/WireGuard management path or strict source ACLs.
- SNMP requires PHP SNMP extension (snmp2_real_walk). If absent, API monitoring continues and SNMP is marked unsupported.

## Database
Run database/migrations/202612140001_mikrotik_monitoring.sql once against radius_panel. Do not rerun after success.

## Router
Use a dedicated read-only API user. Enable SNMP v2c only on the private management interface and restrict its allowed source to the monitoring host. This first iteration supports v2c only; SNMPv3 is a future enhancement.

## Enablement
Configure API credentials for a NAS, then explicitly enable monitoring. Enable SNMP only after confirming the PHP SNMP extension and router ACL/community. Monitoring is disabled by default.

## Cron
Add a one-minute scheduler entry (adjust application path):
    * * * * * /usr/bin/php /var/www/radius-panel/cron/poll_mikrotik_monitoring.php >> /var/log/hd-radius-mikrotik-monitor.log 2>&1

The script uses a non-blocking process lock and per-NAS polling intervals. No service restart is needed.

## Retention
Samples are time-series data. Configure retention only after observing database growth; this migration intentionally deletes no history.
