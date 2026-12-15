<?php
/**
 * Initial group moderation commands.
 * Targets are resolved by replied-to user or numeric Telegram ID (usernames cannot
 * be resolved to IDs through the Bot API unless the user is already known to bot).
 */
function botarIsGroupChat($chatId) {
    $chat = getChat($chatId);
    return is_array($chat) && in_array(($chat['type'] ?? ''), ['group','supergroup'], true);
}
function botarCanModerate($chatId, $userId) {
    global $sudoID;
    if (!$userId || !botarIsGroupChat($chatId)) return false;
    if (is_numeric($sudoID) && (string)$userId === (string)$sudoID) return true;
    $member = getChatMember($chatId, $userId);
    return is_array($member) && in_array(($member['status'] ?? ''), ['creator','administrator'], true);
}
function botarCommandArgs() {
    global $messageText;
    if (!is_string($messageText)) return [];
    $parts = preg_split('/\\s+/', trim($messageText));
    array_shift($parts);
    return $parts ?: [];
}
function botarResolveTarget($args) {
    global $messageData;
    $reply = $messageData['reply_to_message']['from']['id'] ?? null;
    if ($reply && !($messageData['reply_to_message']['from']['is_bot'] ?? false)) return (int)$reply;
    if (!empty($args[0]) && preg_match('/^\\d{4,}$/', (string)$args[0])) return (int)$args[0];
    return false;
}
function botarDurationSeconds($value) {
    if (!is_string($value) || !preg_match('/^(\\d+)([smhd])$/i', $value, $m)) return null;
    $n=(int)$m[1]; if($n<1)return null;
    $mult=['s'=>1,'m'=>60,'h'=>3600,'d'=>86400][strtolower($m[2])];
    $seconds=$n*$mult;
    return ($seconds>=30 && $seconds<=366*86400)?$seconds:null;
}
function botarModerationGate() {
    global $chatId,$from_id;
    if (!botarCanModerate($chatId,$from_id)) {
        sendMessage("⛔ هذا الأمر للمطور أو مشرفي المجموعة فقط.");
        return false;
    }
    return true;
}
function botarTargetOrReply($args) {
    $target=botarResolveTarget($args);
    if(!$target)sendMessage("استخدم الأمر بالرد على العضو أو أرفق رقمه التعريفي.");
    return $target;
}
function command_ban() {
    global $chatId;
    if(!botarModerationGate())return;
    $args=botarCommandArgs();$target=botarTargetOrReply($args);if(!$target)return;
    $result=sendCommand('banChatMember',['chat_id'=>$chatId,'user_id'=>$target]);
    sendMessage($result!==false?"تم حظر العضو • ID: ".$target:"تعذر الحظر؛ تحقق من صلاحيات البوت.");
}
function command_unban() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    $result=unbanChatMember($chatId,$target);
    sendMessage($result!==false?"تم فك الحظر • ID: ".$target:"تعذر فك الحظر.");
}
function command_kick() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    $banned=sendCommand('banChatMember',['chat_id'=>$chatId,'user_id'=>$target]);
    if($banned===false){sendMessage("تعذر طرد العضو؛ تحقق من صلاحيات البوت.");return;}
    $unbanned=sendCommand('unbanChatMember',['chat_id'=>$chatId,'user_id'=>$target,'only_if_banned'=>true]);
    sendMessage($unbanned!==false?"تم طرد العضو • ID: ".$target:"تم إخراج العضو لكن تعذر فك الحظر التلقائي؛ استخدم /unban.");
}
function command_mute() {
    global $chatId;
    if(!botarModerationGate())return;
    $args=botarCommandArgs();$target=botarTargetOrReply($args);if(!$target)return;
    $permissions=['can_send_messages'=>false,'can_send_audios'=>false,'can_send_documents'=>false,'can_send_photos'=>false,'can_send_videos'=>false,'can_send_video_notes'=>false,'can_send_voice_notes'=>false,'can_send_polls'=>false,'can_send_other_messages'=>false,'can_add_web_page_previews'=>false];
    $durationIndex=isset($messageData['reply_to_message']['from']['id'])?0:1;
    $duration=botarDurationSeconds($args[$durationIndex]??'');
    $payload=['chat_id'=>$chatId,'user_id'=>$target,'permissions'=>$permissions];
    if($duration!==null)$payload['until_date']=time()+$duration;
    $result=sendCommand('restrictChatMember',$payload);
    sendMessage($result!==false?"تم كتم العضو • ID: ".$target:"تعذر الكتم؛ تحقق من صلاحيات البوت.");
}
function command_unmute() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    $chat=getChat($chatId);$permissions=$chat['permissions']??null;
    if(!is_array($permissions)){sendMessage("لم أتمكن من قراءة صلاحيات المجموعة الافتراضية؛ أوقفت فك الكتم لتجنب منح صلاحيات إضافية.");return;}
    $result=sendCommand('restrictChatMember',['chat_id'=>$chatId,'user_id'=>$target,'permissions'=>$permissions]);
    sendMessage($result!==false?"تم فك كتم العضو وإرجاع صلاحيات المجموعة • ID: ".$target:"تعذر فك الكتم.");
}
function botarWarningChange($chatId,$userId,$delta) {
    $path=__DIR__.'/Logs/warnings.json';$dir=dirname($path);
    if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))return false;
    $fp=fopen($path,'c+');if(!$fp)return false;
    if(!flock($fp,LOCK_EX)){fclose($fp);return false;}
    $raw=stream_get_contents($fp);$store=json_decode($raw?:'{}',true);if(!is_array($store))$store=[];
    $key=(string)$chatId.':'.(string)$userId;
    $count=max(0,(int)($store[$key]??0)+$delta);if($count===0)unset($store[$key]);else$store[$key]=$count;
    ftruncate($fp,0);rewind($fp);$ok=fwrite($fp,json_encode($store,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT))!==false;fflush($fp);flock($fp,LOCK_UN);fclose($fp);
    return $ok?$count:false;
}
function botarWarningCount($chatId,$userId) {
    $path=__DIR__.'/Logs/warnings.json';if(!is_file($path))return 0;
    $store=json_decode(file_get_contents($path)?:'{}',true);if(!is_array($store))return 0;
    return (int)($store[(string)$chatId.':'.(string)$userId]??0);
}
function command_warn() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    $count=botarWarningChange($chatId,$target,1);
    sendMessage($count===false?"تعذر حفظ التحذير.":"تم تحذير العضو • ID: ".$target."\nعدد التحذيرات: ".$count);
}
function command_unwarn() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    $count=botarWarningChange($chatId,$target,-1);
    sendMessage($count===false?"تعذر تعديل التحذيرات.":"تم حذف تحذير واحد • ID: ".$target."\nالمتبقي: ".$count);
}
function command_warnings() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    sendMessage("تحذيرات العضو • ID: ".$target."\nالعدد: ".botarWarningCount($chatId,$target));
}
?>