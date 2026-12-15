# Phase 5 — Daily per-user message quota

Implements the README's paid `susermsg` feature.

- `/susermsg 1..1000`: set the daily text/caption quota for each non-moderator member in this group.
- `/susermsg off`: disable the group quota.
- The command is VIP-gated and requires a moderator/developer according to the current moderation gate.
- Group moderators and the configured owner are exempt; command messages remain available after a quota is reached.
- Exceeded ordinary text/caption messages are deleted. A single notice is sent when the user first exceeds the limit that day.
- Settings are stored in `Logs/message_limits.json`; daily counts in `Logs/message_counts.json`, with stale dates pruned on the next write for that group.
- No Telegram API was called or live-tested during implementation. Runtime enforcement uses the bot's existing Telegram helpers when deployed.

Limitations: this is a daily quota for text/caption updates, not a total across media-only messages or edited messages. VIP subscription provisioning remains a separate unfinished system.
