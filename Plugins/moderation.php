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
    if (!$userId) return false;
    if (is_numeric($sudoID) && (string)$userId === (string)$sudoID) return true;
    if (function_exists('botarIsAssistant') && botarIsAssistant($userId)) return true;
    if (function_exists('botarGroupRole') && in_array(botarGroupRole($chatId, $userId), ['manager','admin'], true)) return true;
    if (!botarIsGroupChat($chatId)) return false;
    $member = getChatMember($chatId, $userId);
    return is_array($member) && in_array(($member['status'] ?? ''), ['creator','administrator'], true);
}
function botarCommandArgs() {
    global $messageText;
    if (!is_string($messageText)) return [];
    $parts = preg_split('/\\s+/', trim($messageText));
    $skip = max(1, (int)($GLOBALS['botarCommandArgOffset'] ?? 1));
    for ($i = 0; $i < $skip; $i++) {
        if ($parts) array_shift($parts);
    }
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
    $allowed = function_exists('botarCanManageGroup') ? botarCanManageGroup($chatId,$from_id) : botarCanModerate($chatId,$from_id);
    if (!$allowed) {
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

/** Premium entitlement check: subscription records use expires_at Unix timestamps per chat. */
function botarGroupIsVip($chatId) {
    $path=__DIR__.'/../Logs/subscriptions.json';
    if(!is_file($path))return false;
    $data=json_decode(file_get_contents($path)?:'{}',true);
    if(!is_array($data))return false;
    $record=$data[(string)$chatId]??null;
    return is_array($record)&&!empty($record['vip'])&&((int)($record['expires_at']??0)>time());
}
function botarRequireVip($chatId) {
    if(botarGroupIsVip($chatId))return true;
    sendMessage("هذه الميزة للمجموعات المدفوعة فقط. لم يتم تنفيذ الإجراء.");
    return false;
}
function command_tban() {
    global $chatId,$messageData;
    if(!botarModerationGate()||!botarRequireVip($chatId))return;
    $args=botarCommandArgs();$target=botarTargetOrReply($args);if(!$target)return;
    $durationIndex=isset($messageData['reply_to_message']['from']['id'])?0:1;
    $duration=botarDurationSeconds($args[$durationIndex]??'');
    if($duration===null){sendMessage("حدد مدة مثل 30m أو 2h أو 7d (من 30 ثانية إلى 366 يومًا).");return;}
    $until=time()+$duration;
    $result=sendCommand('banChatMember',['chat_id'=>$chatId,'user_id'=>$target,'until_date'=>$until]);
    if($result!==false)botarLedgerUpdate($chatId,$target,'ban',$until);
    sendMessage($result!==false?"تم حظر العضو مؤقتًا • ID: ".$target:"تعذر الحظر المؤقت؛ تحقق من صلاحيات البوت.");
}
function command_tmute() {
    global $chatId,$messageData;
    if(!botarModerationGate()||!botarRequireVip($chatId))return;
    $args=botarCommandArgs();$target=botarTargetOrReply($args);if(!$target)return;
    $durationIndex=isset($messageData['reply_to_message']['from']['id'])?0:1;
    $duration=botarDurationSeconds($args[$durationIndex]??'');
    if($duration===null){sendMessage("حدد مدة مثل 30m أو 2h أو 7d (من 30 ثانية إلى 366 يومًا).");return;}
    $permissions=['can_send_messages'=>false,'can_send_audios'=>false,'can_send_documents'=>false,'can_send_photos'=>false,'can_send_videos'=>false,'can_send_video_notes'=>false,'can_send_voice_notes'=>false,'can_send_polls'=>false,'can_send_other_messages'=>false,'can_add_web_page_previews'=>false];
    $until=time()+$duration;
    $result=sendCommand('restrictChatMember',['chat_id'=>$chatId,'user_id'=>$target,'permissions'=>$permissions,'until_date'=>$until]);
    if($result!==false)botarLedgerUpdate($chatId,$target,'mute',$until);
    sendMessage($result!==false?"تم كتم العضو مؤقتًا • ID: ".$target:"تعذر الكتم المؤقت؛ تحقق من صلاحيات البوت.");
}


/** Bot-maintained moderation ledger (not Telegram's authoritative full member lists). */
function botarModerationLedgerPath(){return __DIR__.'/../Logs/moderation_ledger.json';}
function botarLedgerUpdate($chatId,$userId,$kind,$expiresAt=null){
 $path=botarModerationLedgerPath();$dir=dirname($path);if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))return false;
 $fp=fopen($path,'c+');if(!$fp)return false;if(!flock($fp,LOCK_EX)){fclose($fp);return false;}
 rewind($fp);$d=json_decode(stream_get_contents($fp)?:'{}',true);if(!is_array($d))$d=[];
 $chat=(string)$chatId;$uid=(string)$userId;if(!isset($d[$chat])||!is_array($d[$chat]))$d[$chat]=[];
 if(!isset($d[$chat][$uid])||!is_array($d[$chat][$uid]))$d[$chat][$uid]=[];
 if($kind==='remove'){unset($d[$chat][$uid]['ban'],$d[$chat][$uid]['mute']);}
elseif($kind==='remove_ban'){unset($d[$chat][$uid]['ban']);}
elseif($kind==='remove_mute'){unset($d[$chat][$uid]['mute']);}
 else{$d[$chat][$uid][$kind]=['updated_at'=>time(),'expires_at'=>$expiresAt?(int)$expiresAt:null];}
 if(empty($d[$chat][$uid]))unset($d[$chat][$uid]);
 $json=json_encode($d,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);rewind($fp);$ok=$json!==false&&ftruncate($fp,0)&&fwrite($fp,$json)!==false&&fflush($fp);
 flock($fp,LOCK_UN);fclose($fp);return $ok;
}
function botarLedgerList($chatId,$kind){
 $path=botarModerationLedgerPath();if(!is_file($path))return [];
 $d=json_decode(file_get_contents($path)?:'{}',true);$users=$d[(string)$chatId]??[];if(!is_array($users))return [];
 $now=time();$out=[];foreach($users as $uid=>$entry){$record=is_array($entry)?($entry[$kind]??null):null;if(!is_array($record))continue;
  if(!empty($record['expires_at'])&&(int)$record['expires_at']<=$now)continue;$out[$uid]=$record;
 }return $out;
}
function command_banlist(){
 global $chatId;if(!botarModerationGate())return;
 $items=botarLedgerList($chatId,'ban');if(!$items){sendMessage("لا توجد حالات حظر مسجلة بواسطة البوت في سجله.");return;}
 $lines=[];foreach(array_slice($items,0,40,true) as $uid=>$e)$lines[]="• ID ".$uid.(!empty($e['expires_at'])?" — ينتهي ".date('Y-m-d H:i',(int)$e['expires_at']):" — دائم");
 sendMessage("سجل الحظر الذي نفذه البوت (حتى 40):
".implode("
",$lines));
}
function command_mutelist(){
 global $chatId;if(!botarModerationGate())return;
 $items=botarLedgerList($chatId,'mute');if(!$items){sendMessage("لا توجد حالات كتم مسجلة بواسطة البوت في سجله.");return;}
 $lines=[];foreach(array_slice($items,0,40,true) as $uid=>$e)$lines[]="• ID ".$uid.(!empty($e['expires_at'])?" — ينتهي ".date('Y-m-d H:i',(int)$e['expires_at']):" — غير محدد");
 sendMessage("سجل الكتم الذي نفذه البوت (حتى 40):
".implode("
",$lines));
}

function command_ban() {
    global $chatId;
    if(!botarModerationGate())return;
    $args=botarCommandArgs();$target=botarTargetOrReply($args);if(!$target)return;
    $result=sendCommand('banChatMember',['chat_id'=>$chatId,'user_id'=>$target]);
    if($result!==false)botarLedgerUpdate($chatId,$target,'ban');
    sendMessage($result!==false?"تم حظر العضو • ID: ".$target:"تعذر الحظر؛ تحقق من صلاحيات البوت.");
}
function command_unban() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    $result=unbanChatMember($chatId,$target);
    if($result!==false)botarLedgerUpdate($chatId,$target,'remove_ban');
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
    global $chatId,$messageData;
    if(!botarModerationGate())return;
    $args=botarCommandArgs();$target=botarTargetOrReply($args);if(!$target)return;
    $permissions=['can_send_messages'=>false,'can_send_audios'=>false,'can_send_documents'=>false,'can_send_photos'=>false,'can_send_videos'=>false,'can_send_video_notes'=>false,'can_send_voice_notes'=>false,'can_send_polls'=>false,'can_send_other_messages'=>false,'can_add_web_page_previews'=>false];
    $durationIndex=isset($messageData['reply_to_message']['from']['id'])?0:1;
    $duration=botarDurationSeconds($args[$durationIndex]??'');
    $payload=['chat_id'=>$chatId,'user_id'=>$target,'permissions'=>$permissions];
    if($duration!==null)$payload['until_date']=time()+$duration;
    $result=sendCommand('restrictChatMember',$payload);
    if($result!==false)botarLedgerUpdate($chatId,$target,'mute',$duration!==null?time()+$duration:null);
    sendMessage($result!==false?"تم كتم العضو • ID: ".$target:"تعذر الكتم؛ تحقق من صلاحيات البوت.");
}
function command_unmute() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    $chat=getChat($chatId);$permissions=$chat['permissions']??null;
    if(!is_array($permissions)){sendMessage("لم أتمكن من قراءة صلاحيات المجموعة الافتراضية؛ أوقفت فك الكتم لتجنب منح صلاحيات إضافية.");return;}
    $result=sendCommand('restrictChatMember',['chat_id'=>$chatId,'user_id'=>$target,'permissions'=>$permissions]);
    if($result!==false)botarLedgerUpdate($chatId,$target,'remove');
    sendMessage($result!==false?"تم فك كتم العضو وإرجاع صلاحيات المجموعة • ID: ".$target:"تعذر فك الكتم.");
}
function botarWarningStorePath() {
    return dirname(__DIR__) . '/Logs/warnings.json';
}

function botarWarningChange($chatId,$userId,$delta) {
    $path=botarWarningStorePath();$dir=dirname($path);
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
    $path=botarWarningStorePath();if(!is_file($path))return 0;
    $store=json_decode(file_get_contents($path)?:'{}',true);if(!is_array($store))return 0;
    return (int)($store[(string)$chatId.':'.(string)$userId]??0);
}

/** Group-scoped warning threshold persistence (default 3; configurable 2..20). */
function botarWarningLimitPath() {
    return dirname(__DIR__) . '/Logs/warning_limits.json';
}
function botarWarningLimit($chatId) {
    $path=botarWarningLimitPath();
    if(!is_file($path))return 3;
    $data=json_decode(file_get_contents($path)?:'{}',true);
    $value=is_array($data)?($data[(string)$chatId]??3):3;
    return max(2,min(20,(int)$value));
}
function botarSetWarningLimit($chatId,$limit) {
    $path=botarWarningLimitPath();$dir=dirname($path);
    if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))return false;
    $fp=fopen($path,'c+');if(!$fp)return false;
    if(!flock($fp,LOCK_EX)){fclose($fp);return false;}
    rewind($fp);$data=json_decode(stream_get_contents($fp)?:'{}',true);if(!is_array($data))$data=[];
    $data[(string)$chatId]=(int)$limit;$json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    rewind($fp);$ok=$json!==false&&ftruncate($fp,0)&&fwrite($fp,$json)!==false&&fflush($fp);
    flock($fp,LOCK_UN);fclose($fp);return $ok;
}
function command_unwarns() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    $path=botarWarningStorePath();$dir=dirname($path);
    if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir)){sendMessage("تعذر الوصول إلى سجل التحذيرات.");return;}
    $fp=fopen($path,'c+');if(!$fp){sendMessage("تعذر فتح سجل التحذيرات.");return;}
    if(!flock($fp,LOCK_EX)){fclose($fp);sendMessage("تعذر قفل سجل التحذيرات.");return;}
    rewind($fp);$store=json_decode(stream_get_contents($fp)?:'{}',true);if(!is_array($store))$store=[];
    unset($store[(string)$chatId.':'.(string)$target]);$json=json_encode($store,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    rewind($fp);$ok=$json!==false&&ftruncate($fp,0)&&fwrite($fp,$json)!==false&&fflush($fp);
    flock($fp,LOCK_UN);fclose($fp);
    sendMessage($ok?"تم مسح جميع تحذيرات العضو • ID: ".$target:"تعذر حفظ سجل التحذيرات.");
}
function command_setwarns() {
    global $chatId;
    if(!botarModerationGate())return;
    $args=botarCommandArgs();$limit=$args[0]??'';
    if(!preg_match('/^\\d+$/',(string)$limit)||(int)$limit<2||(int)$limit>20){
        sendMessage("الاستخدام: /setwarns 2 إلى 20 (الحد الافتراضي 3).");return;
    }
    sendMessage(botarSetWarningLimit($chatId,(int)$limit)?"تم ضبط حد التحذيرات في المجموعة على ".(int)$limit:"تعذر حفظ حد التحذيرات.");
}
function command_status() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    sendMessage("حالة العضو • ID: ".$target."\
التحذيرات: ".botarWarningCount($chatId,$target)." / ".botarWarningLimit($chatId));
}

function command_warn() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    $count=botarWarningChange($chatId,$target,1);
    sendMessage($count===false?"تعذر حفظ التحذير.":"تم تحذير العضو • ID: ".$target."
عدد التحذيرات: ".$count." / ".botarWarningLimit($chatId).($count>=botarWarningLimit($chatId)?"
بلغ الحد المحدد؛ لم ينفذ إجراء تلقائي.":""));
}
function command_unwarn() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    $count=botarWarningChange($chatId,$target,-1);
    sendMessage($count===false?"تعذر تعديل التحذيرات.":"تم حذف تحذير واحد • ID: ".$target."
المتبقي: ".$count);
}
function command_warnings() {
    global $chatId;
    if(!botarModerationGate())return;
    $target=botarTargetOrReply(botarCommandArgs());if(!$target)return;
    sendMessage("تحذيرات العضو • ID: ".$target."
العدد: ".botarWarningCount($chatId,$target));
}


/** Paid daily message quota: configuration is group-scoped; counters are user/day/group scoped. */
function botarMessageLimitPath(){return __DIR__.'/../Logs/message_limits.json';}
function botarMessageCountPath(){return __DIR__.'/../Logs/message_counts.json';}
function botarReadJsonLocked($path,$callback){
 $dir=dirname($path);if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))return false;
 $fp=fopen($path,'c+');if(!$fp)return false;if(!flock($fp,LOCK_EX)){fclose($fp);return false;}
 rewind($fp);$data=json_decode(stream_get_contents($fp)?:'{}',true);if(!is_array($data))$data=[];
 $result=$callback($data);$json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
 rewind($fp);$ok=$json!==false&&ftruncate($fp,0)&&fwrite($fp,$json)!==false&&fflush($fp);
 flock($fp,LOCK_UN);fclose($fp);return $ok?$result:false;
}
function botarMessageLimit($chatId){
 $p=botarMessageLimitPath();if(!is_file($p))return 0;$d=json_decode(file_get_contents($p)?:'{}',true);
 return is_array($d)?(int)($d[(string)$chatId]??0):0;
}
function command_susermsg(){
 global $chatId;
 if(!botarModerationGate()||!botarRequireVip($chatId))return;
 $args=botarCommandArgs();$value=strtolower((string)($args[0]??''));
 if(in_array($value,['off','0','تعطيل'],true)){
  $ok=botarReadJsonLocked(botarMessageLimitPath(),function(&$d)use($chatId){unset($d[(string)$chatId]);return true;});
  sendMessage($ok?"تم تعطيل حد الرسائل اليومي.":"تعذر حفظ الإعداد.");return;
 }
 if(!preg_match('/^\d+$/',$value)||(int)$value<1||(int)$value>1000){
  sendMessage("الاستخدام: /susermsg 1-1000 أو /susermsg off
يحدد عدد الرسائل النصية اليومية لكل عضو.");return;
 }
 $limit=(int)$value;$ok=botarReadJsonLocked(botarMessageLimitPath(),function(&$d)use($chatId,$limit){$d[(string)$chatId]=$limit;return true;});
 sendMessage($ok?"تم تحديد الحد اليومي لكل عضو بـ ".$limit." رسالة.":"تعذر حفظ الإعداد.");
}
function botarEnforceDailyMessageLimit(){
 global $chatId,$from_id,$messageData,$messageText,$messageId;
 if(!botarIsGroupChat($chatId)||empty($from_id)||empty($messageId))return;
 if(!empty($messageData['from']['is_bot']))return;
 // Commands remain usable even after a member reaches the quota.
 if(is_string($messageText)&&preg_match('/^[\/!#][A-Za-z0-9_]+(?:@[A-Za-z0-9_]+)?(?:\s|$)/u',$messageText))return;
 $limit=botarMessageLimit($chatId);if($limit<1)return;
 // Group moderators and the configured owner are not subject to member quotas.
 if(botarCanModerate($chatId,$from_id))return;
 $day=date('Y-m-d');$key=(string)$chatId.':'.$day.':'.(string)$from_id;
 $count=botarReadJsonLocked(botarMessageCountPath(),function(&$d)use($key,$day,$chatId,$from_id){
  // Prune stale day records for this group during its next write.
  foreach(array_keys($d) as $k){if(strpos($k,(string)$chatId.':')===0&&strpos($k,(string)$chatId.':'.$day.':')!==0)unset($d[$k]);}
  $d[$key]=(int)($d[$key]??0)+1;return $d[$key];
 });
 if($count===false)return;
 if($count>$limit){
  deleteMessage($chatId,$messageId);
  if($count===$limit+1)sendMessage("وصلت للحد اليومي (".$limit." رسالة). سيتم حذف رسائلك النصية الزائدة حتى يبدأ يوم جديد.");
 }
}

?>
