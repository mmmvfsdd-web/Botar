# Phase 2 — Text flood guard

- Opt-in per group; disabled until an authorized group moderator runs `/spam on`.
- Disable with `/spam off`.
- Detects six text messages from the same sender in an 8-second window, or three identical messages in 15 seconds; deletes the triggering message.
- Uses a locked JSON store in `Logs/antispam.json`; stores timestamps and SHA-256 fingerprints, not message contents.
- This is a conservative first flood rule, not a complete anti-spam suite. It does not inspect media, links, or joins.
- No Telegram API calls were made during development. Runtime enforcement necessarily calls Telegram only when webhook updates arrive and this setting is enabled.
