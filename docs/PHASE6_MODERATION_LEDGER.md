# Phase 6 — moderation action ledger

Adds /banlist and /mutelist backed by the bot's own persisted action ledger.

- Successful permanent/temporary ban commands write a group/member ban record.
- Successful mute commands write a separate mute record.
- /unban removes only the ban record; /unmute removes only the mute record.
- Records are group-scoped in Logs/moderation_ledger.json; expiry dates are shown and expired timed entries are omitted.
- Lists show up to 40 member IDs per command.

Important: these are bot-tracked actions, not authoritative Telegram-wide ban/restriction lists. Actions performed manually by other admins are not visible here. No Telegram API calls or live tests were performed by the implementation agent.
