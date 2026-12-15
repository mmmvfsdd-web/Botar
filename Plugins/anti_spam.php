<?php
/**
 * Opt-in, per-group text flood guard. Stores timestamps and message fingerprints
 * only (never message bodies). Disabled by default to preserve legacy behavior.
 */
function botarSpamStorePath() { return __DIR__ . '/../Logs/antispam.json'; }
function botarSpamReadStore($fp) {
    rewind($fp); $raw = stream_get_contents($fp);
    $data = json_decode($raw ?: '{}', true);
    return is_array($data) ? $data : [];
}
function botarSpamWriteStore($fp, $data) {
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) return false;
    rewind($fp); if (!ftruncate($fp, 0)) return false;
    return fwrite($fp, $json) !== false && fflush($fp);
}
function botarSpamWithStore($callback) {
    $path = botarSpamStorePath(); $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) return false;
    $fp = fopen($path, 'c+'); if (!$fp) return false;
    if (!flock($fp, LOCK_EX)) { fclose($fp); return false; }
    try { $store = botarSpamReadStore($fp); $result = $callback($store); $writeOk = botarSpamWriteStore($fp, $store); }
    finally { flock($fp, LOCK_UN); fclose($fp); }
    return $writeOk ? $result : false;
}
function botarSpamEnabled($chatId) {
    $path = botarSpamStorePath(); if (!is_file($path)) return false;
    $store = json_decode(file_get_contents($path) ?: '{}', true);
    return is_array($store) && !empty($store['settings'][(string)$chatId]['enabled']);
}
/** Returns true when this update crosses the flood threshold (6 messages/8s or 3 identical/15s). */
function botarSpamObserve($chatId, $userId, $messageId, $text, $timestamp) {
    $fingerprint = hash('sha256', strtolower(trim((string)$text)));
    return botarSpamWithStore(function (&$store) use ($chatId,$userId,$messageId,$fingerprint,$timestamp) {
        $key = (string)$chatId . ':' . (string)$userId;
        $events = $store['events'][$key] ?? [];
        if (!is_array($events)) $events = [];
        $events = array_values(array_filter($events, function($e) use ($timestamp) {
            return is_array($e) && isset($e['t']) && (int)$e['t'] >= $timestamp - 15;
        }));
        $events[] = ['t'=>(int)$timestamp,'h'=>$fingerprint];
        $recent8 = array_values(array_filter($events, fn($e)=>(int)$e['t'] >= $timestamp-8));
        $same15 = array_values(array_filter($events, fn($e)=>$e['h']===$fingerprint));
        $store['events'][$key] = array_slice($events, -20);
        return count($recent8) >= 6 || count($same15) >= 3;
    });
}
function botarProcessSpamUpdate() {
    global $chatId,$from_id,$messageId,$messageText,$messageTime,$chat,$sender;
    if (!in_array(($chat['type'] ?? ''), ['group','supergroup'], true) ||
        !$chatId || !$from_id || !$messageId || !is_string($messageText) ||
        trim($messageText)==='' || !empty($sender['is_bot'])) return;
    if (preg_match('/^[\\/!#][A-Za-z0-9_]+(?:@[A-Za-z0-9_]+)?(?:\\s|$)/u', $messageText)) return;
    if (!botarSpamEnabled($chatId)) return;
    // Keep group owners/admins and the configured bot owner out of enforcement.
    global $sudoID;
    if (isset($sudoID) && is_numeric($sudoID) && (string)$from_id === (string)$sudoID) return;
    $member = getChatMember($chatId, $from_id);
    if (is_array($member) && in_array(($member['status'] ?? ''), ['creator','administrator'], true)) return;
    $triggered = botarSpamObserve($chatId,$from_id,$messageId,$messageText,(int)$messageTime);
    if ($triggered) {
        deleteMessage($chatId,$messageId);
        // Do not emit a reply for every hit; deletion is the enforcement action.
    }
}
function command_spam() {
    global $chatId,$from_id;
    if (!function_exists('botarModerationGate') || !botarModerationGate()) return;
    $args = function_exists('botarCommandArgs') ? botarCommandArgs() : [];
    $mode = strtolower($args[0] ?? '');
    if (!in_array($mode,['on','off','تشغيل','تعطيل'],true)) {
        sendMessage("الاستخدام: /spam on أو /spam off");
        return;
    }
    $enabled = in_array($mode,['on','تشغيل'],true);
    $saved = botarSpamWithStore(function (&$store) use ($chatId,$enabled) {
        if (!isset($store['settings']) || !is_array($store['settings'])) $store['settings']=[];
        $store['settings'][(string)$chatId]['enabled']=$enabled;
        $store['settings'][(string)$chatId]['updated_at']=time();
        return true;
    });
    sendMessage($saved ? ($enabled ? "تم تفعيل مانع التكرار النصي. الحد: 6 رسائل/8 ثوانٍ أو 3 رسائل متطابقة/15 ثانية." : "تم تعطيل مانع التكرار النصي.") : "تعذر حفظ الإعداد.");
}
