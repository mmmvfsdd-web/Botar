# Initial deployment (PHP webhook)

## Required environment variables

Set these in your host's secret/environment settings:

- `BOT_TOKEN`: token from BotFather. Never commit it.
- `BOT_USERNAME`: username without `@`.
- `SUDO_ID`: numeric Telegram user ID of the owner.

## Hosting requirements

- PHP 8.2 or newer (recommended for this branch).
- PHP extensions: cURL and JSON.
- HTTPS public endpoint; Telegram webhooks require HTTPS.
- Web server configured to route the webhook URL to `index.php`.
- Writable `Logs/` directory only if file logging is enabled.

## Webhook

Configure Telegram's webhook to your deployed HTTPS endpoint using Bot API `setWebhook`. If BOT_WEBHOOK_SECRET is set, the endpoint validates Telegram's X-Telegram-Bot-Api-Secret-Token header using a constant-time comparison. Configure the same secret in Telegram setWebhook. Keep the secret unset only for local development; production should set it.

## Important

The current plugin is a skeleton. Only the existing ping/start handlers are present. Do not deploy to a live community expecting the protection features described in README until those commands and group permissions have been implemented and tested in a staging group.
