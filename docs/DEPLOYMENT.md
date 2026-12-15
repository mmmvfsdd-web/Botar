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
- Writable `Logs/` directory for one-time legacy JSON import and diagnostic logs. Operational state is stored in Supabase; a Railway Volume is not required for ongoing state.

## Read-only health check

Open `https://YOUR-DOMAIN/?health=1` in a browser. The endpoint returns JSON with the PHP version, required-extension checks, and whether Supabase environment variables are configured. It does not contact Telegram or Supabase, read or expose secrets, or change webhook settings. HTTP 200 means required extensions and Supabase configuration are present; HTTP 503 means one is missing. The Logs writable flag is informational.

## Webhook

Configure Telegram's webhook to your deployed HTTPS endpoint using Bot API `setWebhook`. If BOT_WEBHOOK_SECRET is set, the endpoint validates Telegram's X-Telegram-Bot-Api-Secret-Token header using a constant-time comparison. Configure the same secret in Telegram setWebhook. Keep the secret unset only for local development; production should set it.

## Important

The repository includes core moderation, subscription, assistant/role, welcome and message-lock commands, but the complete developer dashboard, broadcast workflow, channel notification linking and several advanced settings from README are still not implemented. Run offline regression tests and use a staging group before public deployment. Do not treat successful PHP lint as proof that Telegram permissions behave correctly.


## Supabase JSON storage

1. Run `supabase/migrations/202612150001_botar_json_store.sql` in the Supabase SQL Editor.
2. Set Railway variables `SUPABASE_URL` (project URL) and `SUPABASE_SECRET_KEY` (Supabase secret/service-role key). Keep the key only in Railway secrets.
3. Redeploy. Each existing `Logs/*.json` document is imported to Supabase on first access. Original files are retained and never deleted.
4. `/?health=1` reports whether required configuration exists; it does not contact Supabase or Telegram.

State mutations use versioned compare-and-swap RPC calls to avoid concurrent lost updates. Missing configuration or database failures stop state operations rather than silently writing to ephemeral storage. Keep `Logs/` writable for legacy import and diagnostic logs.
