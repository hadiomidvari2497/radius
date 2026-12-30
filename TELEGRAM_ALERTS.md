# Telegram Alerts

## Setup
1. Create a Telegram bot with BotFather and copy its token.
2. Start a private chat with the bot (send /start), then obtain the chat ID.
3. Open **System → Telegram Alerts** in HD Radius, enter the token and chat ID, configure thresholds, and use the test-message button.
4. Run the migration once against the `radius_panel` database:
   `database/migrations/202612150001_telegram_alerts.sql`.

## Alerts
The existing MikroTik monitoring cron sends alerts for RouterOS API connectivity loss/recovery, CPU and RAM threshold crossings, and SNMP polling errors. Alert state is persisted in `telegram_alert_state`; active threshold alerts are rate-limited by the configured cooldown.

## Security
The bot token is encrypted using the existing `MIKROTIK_CREDENTIAL_KEY` AES-256-GCM helper and is never displayed after saving. Telegram API calls use HTTPS with certificate verification and a short timeout. No Telegram token is written to logs.

## Subscription alerts, credential delivery and OVPN profiles
1. Run `database/migrations/202612280001_telegram_delivery.sql` on the `radius_panel` database.
2. Add the cron entry (adjust the path):
   `* * * * * /usr/bin/php /var/www/html/radius-panel/cron/telegram_bot_tasks.php >> /var/log/hd-radius-telegram.log 2>&1`
3. Upload the OpenVPN template and set thresholds in **System → Telegram Alerts**.

Passwords are sent only while the cron is running, and the message is deleted after the configured TTL.
Copies that were already forwarded are not deleted.
