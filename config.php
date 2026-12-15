<?php
// Never commit the real Telegram token. Configure it as BOT_TOKEN in hosting.
$TOKEN = getenv("BOT_TOKEN") ?: '';
$botUsername = getenv("BOT_USERNAME") ?: "يوزر_بوتك_بدون_@"; // without @
$sudoID = getenv("SUDO_ID") ?: "رقم_الايدي_حقك";
$WEBHOOK_SECRET = getenv("BOT_WEBHOOK_SECRET") ?: ''; // Set in hosting and in Telegram setWebhook.

date_default_timezone_set("Asia/Riyadh");

// Supabase credentials are read directly from the hosting environment by Plugins/storage.php.
// Never place database secrets in this file or commit them to source control.
?>