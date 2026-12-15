# Phase 3 — Warning controls

Implements README warning-related command increments:
- `/unwarns` (reply to user or numeric Telegram ID): clears that member's warnings in this group.
- `/status` (reply or numeric ID): displays warning count and configured limit.
- `/setwarns N`: group-specific warning threshold, N from 2 to 20; default 3.
- `/warn` now reports count against threshold. Reaching the threshold **does not automatically ban/kick/mute**; README's selectable action setting is not yet implemented, so no automatic punitive action is taken.
- Stores threshold in `Logs/warning_limits.json`; existing warning JSON format remains unchanged.
