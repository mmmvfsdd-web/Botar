# Botar rebuild status

This document is additive. Existing project files and README content are preserved.

## Repository facts verified during foundation review

- Legacy PHP webhook bot; current root contains `index.php`, `config.php`, `util.php`, `Plugins/core_commands.php`, `Lang/ar.php`, `Logs/README.md`, and `README.md`.
- The existing command plugin currently implements only `/ping` and a placeholder `/start`.
- README describes many features that are not implemented in the checked-in source yet. Treat README feature tables as intended scope, not proof of functionality.
- The legacy code had direct array-index access to Telegram updates, POST transport returning raw JSON strings, and old Bot API method naming. The foundation branch adds defensive update parsing and normalized API responses while retaining legacy helper names.

## Foundation changes

- Preserve old tracked files; no deletions.
- Parse webhook JSON defensively and support message/caption and callback-query context.
- Load PHP plugins only and in deterministic order.
- Route slash, exclamation, and hash command prefixes; ignore `@botname` suffixes.
- Normalize Telegram API transport to decoded result / false and add timeouts and error logging.
- Read token, bot username, and owner ID from environment variables.
- Update old kick helper to Telegram's current `banChatMember` endpoint alias.
- Add a callback answer helper to prevent stuck callback spinners.

## Known limitations — not yet a production-ready bot

- Callback buttons do not yet have a callback action router.
- A first basic moderation subset is now implemented: ban/unban, kick, mute/unmute, warn/unwarn, warnings. Settings, lock filters, anti-spam/flood, role/assistant management, subscription/VIP, broadcast, and developer panel remain unimplemented.
- Persistence is not implemented. README mentions JSON while util.php has a legacy PDO helper; neither is wired into a working bot database layer.
- Webhook secret-token validation is conditional: set BOT_WEBHOOK_SECRET in hosting and pass the same value to Telegram setWebhook; empty configuration disables this check.
- No integration test against Telegram was run. PHP lint could not be run in this execution environment because the Git clone/network lookup was unavailable.
- API permissions and all Telegram permission edge cases still need automated tests.

## Planned stages

1. Add webhook secret validation, structured logging, and a minimal health/diagnostic path.
2. Implement authorization helpers (owner, developer assistant, group creator, administrator) with explicit deny-by-default behavior.
3. Build moderation command primitives (ban/unban, mute/unmute, kick, warn) and test API permission payloads.
4. Add group-scoped persistence and migrations/backup strategy before implementing settings and warns.
5. Implement locks, welcome/rules, anti-spam/flood, raid safeguards, and per-group settings.
6. Add developer controls, assistant management, broadcast safeguards, and subscription controls only after access checks and persistence are tested.
7. Add CI and deploy verification; never label the bot 100% ready without passing tests and a live staging group check.
