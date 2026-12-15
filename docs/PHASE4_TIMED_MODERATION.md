# Phase 4 — timed moderation commands

Adds README-listed `/tban` and `/tmute` command handlers.

- Target can be replied to, or supplied as a numeric user ID.
- Duration syntax: `30s`, `15m`, `2h`, `7d`; accepted range 30 seconds through 366 days.
- Both commands require the current group moderation gate and an unexpired premium record.
- Premium records are read from `Logs/subscriptions.json`, keyed by chat ID and containing `expires_at` (Unix timestamp). If no record exists, the premium action is denied by default.
- This phase does not implement the README's developer charge/VIP management UI or commands; no subscription can be provisioned through bot commands yet. This deliberately fails closed rather than making paid-only commands free.
- Telegram API calls were not made during development; no live group testing performed.
