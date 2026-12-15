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
