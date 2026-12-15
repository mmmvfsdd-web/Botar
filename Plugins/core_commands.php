<?php

function command_ping(){
    sendMessage("pong!");
}

function command_start(){
    global $chatId;

    $text = "*أهلاً بك في ماستر* ⬡

أقدم لك بوت حماية وإدارة متكامل للمجموعات، يوفر أدوات متقدمة للإشراف، ويحمي قروبك من التخريب والسبام والوسائط المخالفة، مع إدارة الصلاحيات وتنظيم الأعضاء بسهولة.

⚙️ إدارة الصلاحيات والمطورين
🛡️ حماية المجموعة والأعضاء
⌘ أدوات الإدارة والتنظيف
# سجل الأوامر والصلاحيات
⛨ مكافحة التخريب والمحتوى المخالف

↝ أضفني لقروبك وارفعني مشرفًا

اختر من القائمة للبدء";

    $keyboard = [
        'keyboard' => [
            [
                ['text' => 'إضافة ماستر ➕'],
                ['text' => 'مركز الأوامر 📚'],
            ],
            [
                ['text' => 'الدعم 💬'],
            ],
        ],
        'resize_keyboard' => true,
        'is_persistent' => true,
    ];

    // Decode the committed avatar into a temporary file for Telegram multipart upload.
    $avatarEncoded = @file_get_contents(__DIR__ . '/../assets/master.jpg.b64');
    $avatar = is_string($avatarEncoded) ? base64_decode(trim($avatarEncoded), true) : false;
    $temporaryPhoto = $avatar !== false ? tempnam(sys_get_temp_dir(), 'master-avatar-') : false;

    if (!empty($chatId) && $temporaryPhoto !== false && file_put_contents($temporaryPhoto, $avatar) !== false && class_exists('CURLFile')) {
        try {
            sendCommand('sendPhoto', [
                'chat_id' => $chatId,
                'photo' => new CURLFile($temporaryPhoto, 'image/jpeg', 'master.jpg'),
                'caption' => $text,
                'parse_mode' => 'Markdown',
                'reply_markup' => json_encode($keyboard, JSON_UNESCAPED_UNICODE),
            ]);
        } finally {
            if (is_file($temporaryPhoto)) {
                unlink($temporaryPhoto);
            }
        }
        return;
    }

    if ($temporaryPhoto !== false && is_file($temporaryPhoto)) {
        unlink($temporaryPhoto);
    }

    // Keep the welcome message usable if the avatar cannot be loaded.
    sendMessage($text, false, $keyboard);
}

function command_master_add(){
    global $botUsername;
    $username = ltrim((string)($botUsername ?? ''), '@');
    if ($username === '' || strpos($username, 'يوزر_') === 0) {
        sendMessage("رابط إضافة ماستر غير مضبوط حاليًا. حدّد BOT_USERNAME في إعدادات الاستضافة.");
        return;
    }

    $url = 'https://t.me/' . rawurlencode($username) . '?startgroup=true';
    sendMessage("لإضافة ماستر إلى مجموعتك، افتح الرابط التالي ثم اختر المجموعة:\n" . $url, false);
}

function command_master_commands(){
    $text = "*📚 مركز أوامر ماستر*

*أوامر التفعيل*
تفعيل / add
شحن / charge
فحص / check
ترقية / vip
عادية / nvip

*أوامر الإدارة*
رفع مدير / setmanager
ازالة مدير / remmanager
المدراء / managers
رفع مشرف / setadmin
ازالة مشرف / remadmin
المشرفين / admins

*أوامر الحماية*
طرد / kick
حظر / ban
الغاء حظر / unban
المحظورين / banlist
كتم / mute
كتم مؤقت / tmute
الغاء كتم / unmute
المكتومين / mutelist
تحذير / warn
الغاء التحذير / unwarn
الحالة / status

*الإعدادات*
اعدادات / settings";

    sendMessage($text, false);
}

function command_master_support(){
    global $sudoID;
    $ownerId = (string)($sudoID ?? '');
    if ($ownerId === '' || !ctype_digit($ownerId)) {
        sendMessage("التواصل مع الدعم غير مضبوط حاليًا. سيتم تفعيل رابط الدعم بعد تحديد SUDO_ID في إعدادات الاستضافة.");
        return;
    }

    $keyboard = [
        'inline_keyboard' => [[
            ['text' => 'التواصل مع الدعم 💬', 'url' => 'tg://user?id=' . $ownerId],
        ]],
    ];
    sendMessage("للتواصل مع دعم ماستر، اضغط الزر التالي:", false, $keyboard);
}
