<?php
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/util.php";

// A read-only health check for hosting diagnostics. It never contacts Telegram or exposes secrets.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && (($_GET['health'] ?? '') === '1')) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $checks = [
        'php' => PHP_VERSION,
        'curl_extension' => extension_loaded('curl'),
        'json_extension' => extension_loaded('json'),
        'logs_directory_writable' => is_dir(__DIR__ . '/Logs') && is_writable(__DIR__ . '/Logs'),
    ];
    $healthy = $checks['curl_extension'] && $checks['json_extension'];
    http_response_code($healthy ? 200 : 503);
    echo json_encode([
        'service' => 'Botar',
        'status' => $healthy ? 'ok' : 'degraded',
        'checks' => $checks,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Load only PHP plugin files; keep the legacy Plugins directory intact.
$pluginFiles = glob(__DIR__ . "/Plugins/*.php") ?: [];
sort($pluginFiles, SORT_STRING);
foreach ($pluginFiles as $plugin) {
    if (is_file($plugin) && strtolower(pathinfo($plugin, PATHINFO_EXTENSION)) === 'php') {
        require_once $plugin;
    }
}

$rawUpdate = file_get_contents("php://input");
if ($rawUpdate === false || trim($rawUpdate) === '') {
    http_response_code(200);
    exit("Botar webhook endpoint");
}
// If configured, verify Telegram's webhook secret header before processing updates.
$expectedSecret = $WEBHOOK_SECRET ?? '';
$providedSecret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if ($expectedSecret !== '' && !hash_equals($expectedSecret, $providedSecret)) {
    http_response_code(403);
    exit('Forbidden');
}

$updateData = json_decode($rawUpdate, true);
if (!is_array($updateData)) {
    http_response_code(400);
    exit("Invalid JSON update");
}

$callbackQuery = $updateData['callback_query'] ?? null;
$messageData = $callbackQuery['message'] ?? ($updateData['message'] ?? ($updateData['edited_message'] ?? null));
if (!is_array($messageData) || !isset($messageData['chat']['id'])) {
    // Acknowledge unsupported update types safely rather than throwing PHP notices.
    if (is_array($callbackQuery) && !empty($callbackQuery['id'])) {
        answerCallbackQuery($callbackQuery['id']);
    }
    http_response_code(200);
    exit("Update ignored");
}

$callbackFrom = is_array($callbackQuery) ? ($callbackQuery['from'] ?? []) : [];
$messageFrom = $messageData['from'] ?? [];
$sender = $callbackFrom ?: $messageFrom;
$chat = $messageData['chat'] ?? [];

$messageTime = $messageData['date'] ?? time();
$chatId = $chat['id'] ?? null;
$messageId = $messageData['message_id'] ?? null;
$messageText = $messageData['text'] ?? ($messageData['caption'] ?? null);
$data = $callbackQuery['data'] ?? null;
$callbackQueryId = $callbackQuery['id'] ?? null;
$from_id = $sender['id'] ?? null;
$from_name = trim(($sender['first_name'] ?? '') . ' ' . ($sender['last_name'] ?? ''));
$from_username = $sender['username'] ?? null;

// Legacy media globals retained for plugins that expect them.
$sticker = $messageData['sticker'] ?? null;
$sticker_id = $sticker['file_id'] ?? null;
$voice = $messageData['voice'] ?? null;
$voice_id = $voice['file_id'] ?? null;
$file = $messageData['document'] ?? null;
$file_id = $file['file_id'] ?? null;
$audio = $messageData['audio'] ?? null;
$audio_id = $audio['file_id'] ?? null;
$video = $messageData['video'] ?? null;
$video_id = $video['file_id'] ?? null;
$contact = $messageData['contact'] ?? null;
$contact_id = $contact['file_id'] ?? null;
$photo = $messageData['photo'] ?? null;
$photo_id = is_array($photo) && $photo ? ($photo[count($photo)-1]['file_id'] ?? null) : null;

// Enforce the paid daily per-user message quota before command routing.
if (function_exists('botarEnforceDailyMessageLimit') && !isset($updateData['edited_message'])) { botarEnforceDailyMessageLimit(); }

// Run group settings and safety filters before command routing.
if (function_exists('botarProcessNewMembers')) { botarProcessNewMembers(); }
if (function_exists('botarProcessGroupFilters')) { botarProcessGroupFilters(); }

// Run the opt-in anti-flood guard on ordinary group text before command routing.
if (function_exists('botarProcessSpamUpdate')) { botarProcessSpamUpdate(); }

// Route slash, exclamation, and hash command prefixes; ignore bot-address suffix.
if (is_string($messageText) && preg_match('/^[\\/!#]([A-Za-z0-9_ء-ي]+)(?:@[A-Za-z0-9_]+)?(?:\\s|$)/u', $messageText, $matches)) {
    $commandName = strtolower($matches[1]);
    $aliases = [
        'تفعيل'=>'add', 'شحن'=>'charge', 'فحص'=>'check', 'ترقية'=>'vip',
        'عادية'=>'nvip', 'المدراء'=>'managers', 'المشرفين'=>'admins',
        'طرد'=>'kick', 'حظر'=>'ban', 'كتم'=>'mute', 'تحذير'=>'warn',
        'الحالة'=>'status', 'اعدادات'=>'settings', 'إعدادات'=>'settings',
        'السبام'=>'spam', 'قفل'=>'lock', 'ترحيب'=>'welcome',
    ];
    $commandName = $aliases[$commandName] ?? $commandName;
    $function = 'command_' . $commandName;
    if (function_exists($function)) {
        $function();
    }
}

// Handle the three exact labels shown on the Master welcome keyboard.
$menuActions = [
    'إضافة ماستر ➕' => 'command_master_add',
    'مركز الأوامر 📚' => 'command_master_commands',
    'الدعم 💬' => 'command_master_support',
];
if (is_string($messageText) && isset($menuActions[$messageText])) {
    $function = $menuActions[$messageText];
    if (function_exists($function)) {
        $function();
    }
}

// No callback router exists in the legacy project yet; acknowledge callbacks to
// prevent Telegram's client spinner, while preserving callback globals for plugins.
if ($callbackQueryId) {
    answerCallbackQuery($callbackQueryId);
}
?>
