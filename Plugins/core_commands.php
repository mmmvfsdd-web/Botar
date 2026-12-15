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

    // Decode the bundled avatar and re-encode it as a clean JPEG before upload.
    $avatarEncoded = @file_get_contents(__DIR__ . '/../assets/master.jpg.b64');
    $avatar = is_string($avatarEncoded) ? base64_decode(trim($avatarEncoded), true) : false;
    $temporaryPhoto = false;

    if ($avatar !== false && function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
        $sourceImage = @imagecreatefromstring($avatar);
        if ($sourceImage !== false) {
            $sourceWidth = imagesx($sourceImage);
            $sourceHeight = imagesy($sourceImage);
            if ($sourceWidth > 0 && $sourceHeight > 0) {
                $maxDimension = 512;
                $scale = min(1, $maxDimension / max($sourceWidth, $sourceHeight));
                $targetWidth = max(1, (int) round($sourceWidth * $scale));
                $targetHeight = max(1, (int) round($sourceHeight * $scale));
                $cleanImage = imagecreatetruecolor($targetWidth, $targetHeight);
                if ($cleanImage !== false) {
                    imagecopyresampled($cleanImage, $sourceImage, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);
                    $temporaryPhoto = tempnam(sys_get_temp_dir(), 'master-avatar-');
                    if ($temporaryPhoto !== false) {
                        if (!imagejpeg($cleanImage, $temporaryPhoto, 88)) {
                            @unlink($temporaryPhoto);
                            $temporaryPhoto = false;
                        }
                    }
                    imagedestroy($cleanImage);
                }
            }
            imagedestroy($sourceImage);
        }
    }

    // If GD is unavailable or cannot decode the source, retain the original JPEG path.
    if ($temporaryPhoto === false && $avatar !== false) {
        $temporaryPhoto = tempnam(sys_get_temp_dir(), 'master-avatar-');
        if ($temporaryPhoto !== false && file_put_contents($temporaryPhoto, $avatar) === false) {
            @unlink($temporaryPhoto);
            $temporaryPhoto = false;
        }
    }

    if (!empty($chatId) && $temporaryPhoto !== false && is_file($temporaryPhoto) && class_exists('CURLFile')) {
        try {
            $photoResult = sendCommand('sendPhoto', [
                'chat_id' => $chatId,
                'photo' => new CURLFile($temporaryPhoto, 'image/jpeg', 'master.jpg'),
                'caption' => $text,
                'parse_mode' => 'Markdown',
                'reply_markup' => json_encode($keyboard, JSON_UNESCAPED_UNICODE),
            ]);

            if ($photoResult !== false) {
                return;
            }
        } finally {
            if (is_file($temporaryPhoto)) {
                @unlink($temporaryPhoto);
            }
        }
    } elseif ($temporaryPhoto !== false && is_file($temporaryPhoto)) {
        @unlink($temporaryPhoto);
    }

    // A failed photo upload must never prevent the welcome message and menu.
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
