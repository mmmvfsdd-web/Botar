<?php
/** Group settings and message-type locks, stored per chat as documented by README. */
function botarGroupSettingsPath(){ return __DIR__.'/../Logs/group_settings.json'; }
function botarGroupSettings($chatId){
    $all=is_file(botarGroupSettingsPath())?json_decode(file_get_contents(botarGroupSettingsPath())?:'{}',true):[];
    return is_array($all)?($all[(string)$chatId]??[]):[];
}
function botarSetGroupSetting($chatId,$key,$value){
    $path=botarGroupSettingsPath();$dir=dirname($path);
    if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))return false;
    $fp=fopen($path,'c+');if(!$fp)return false;
    if(!flock($fp,LOCK_EX)){fclose($fp);return false;}
    rewind($fp);$all=json_decode(stream_get_contents($fp)?:'{}',true);if(!is_array($all))$all=[];
    if(!isset($all[(string)$chatId])||!is_array($all[(string)$chatId]))$all[(string)$chatId]=[];
    $all[(string)$chatId][$key]=$value;$json=json_encode($all,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    rewind($fp);$ok=$json!==false&&ftruncate($fp,0)&&fwrite($fp,$json)!==false&&fflush($fp);
    flock($fp,LOCK_UN);fclose($fp);return $ok;
}
function botarSettingsAuthorized($chatId){
    global $from_id;
    if(function_exists('botarCanManageGroup'))return botarCanManageGroup($chatId,$from_id);
    return function_exists('botarCanModerate')&&botarCanModerate($chatId,$from_id);
}
function command_settings(){
    global $chatId;
    if(!botarRequireGroupContext())return;
    $s=botarGroupSettings($chatId);
    $welcome=!array_key_exists('welcome',$s)||$s['welcome']?'مفعل':'معطل';
    $locks=is_array($s['locks']??null)?$s['locks']:[];
    $lines=["إعدادات ماستر للمجموعة","الترحيب: ".$welcome];
    foreach($locks as $k=>$v)$lines[]="قفل ".$k.": ".($v?'مفعل':'معطل');
    $lines[]="لتعديل الترحيب: /welcome on أو /welcome off";
    $lines[]="للقفل: /lock photo on أو /lock links off";
    sendMessage(implode("\n",$lines));
}
function command_welcome(){
    global $chatId;
    if(!botarRequireGroupContext())return;
    if(!botarSettingsAuthorized($chatId)){sendMessage("هذا الأمر للمدير أو المشرف المخول فقط.");return;}
    $mode=strtolower((string)(botarCommandArgs()[0]??''));
    if(!in_array($mode,['on','off','تشغيل','تعطيل'],true)){sendMessage("الاستخدام: /welcome on أو /welcome off");return;}
    $on=in_array($mode,['on','تشغيل'],true);
    sendMessage(botarSetGroupSetting($chatId,'welcome',$on)?($on?"تم تفعيل الترحيب.":"تم تعطيل الترحيب."):"تعذر حفظ الإعداد.");
}
function command_lock(){
    global $chatId;
    if(!botarRequireGroupContext())return;
    if(!botarSettingsAuthorized($chatId)){sendMessage("هذا الأمر للمدير أو المشرف المخول فقط.");return;}
    $a=botarCommandArgs();$type=strtolower((string)($a[0]??''));$mode=strtolower((string)($a[1]??''));
    $allowed=['photo','video','audio','voice','document','sticker','animation','location','contact','links','forwards'];
    if(!in_array($type,$allowed,true)||!in_array($mode,['on','off','تشغيل','تعطيل'],true)){
        sendMessage("الاستخدام: /lock photo on|off\nالأنواع: ".implode(', ',$allowed));return;
    }
    $s=botarGroupSettings($chatId);$locks=is_array($s['locks']??null)?$s['locks']:[];
    $locks[$type]=in_array($mode,['on','تشغيل'],true);
    sendMessage(botarSetGroupSetting($chatId,'locks',$locks)?"تم تحديث قفل ".$type.".":"تعذر حفظ الإعداد.");
}
function botarProcessGroupFilters(){
    global $chatId,$messageId,$messageData,$from_id,$chat;
    if(!in_array(($chat['type']??''),['group','supergroup'],true)||empty($messageId)||empty($messageData)||!empty($messageData['from']['is_bot']))return;
    $s=botarGroupSettings($chatId);$locks=$s['locks']??[];if(!is_array($locks)||!in_array(true,$locks,true))return;
    if(function_exists('botarCanManageGroup')&&botarCanManageGroup($chatId,$from_id))return;
    $m=$messageData;$type=null;
    if(!empty($m['photo']))$type='photo';
    elseif(!empty($m['video']))$type='video';
    elseif(!empty($m['audio']))$type='audio';
    elseif(!empty($m['voice'])||!empty($m['video_note']))$type='voice';
    elseif(!empty($m['document']))$type='document';
    elseif(!empty($m['sticker']))$type='sticker';
    elseif(!empty($m['animation']))$type='animation';
    elseif(!empty($m['location'])||!empty($m['venue']))$type='location';
    elseif(!empty($m['contact']))$type='contact';
    elseif(!empty($m['forward_origin'])||!empty($m['forward_from'])||!empty($m['forward_from_chat']))$type='forwards';
    elseif(preg_match('~(?:https?://|www\\.)\\S+~iu',(string)($m['text']??$m['caption']??'')))$type='links';
    if($type!==null&&!empty($locks[$type]))deleteMessage($chatId,$messageId);
}
function botarProcessNewMembers(){
    global $chatId,$chat,$messageData;
    if(!in_array(($chat['type']??''),['group','supergroup'],true))return;
    $s=botarGroupSettings($chatId);if(array_key_exists('welcome',$s)&&!$s['welcome'])return;
    $members=$messageData['new_chat_members']??[];if(!is_array($members)||!$members)return;
    foreach($members as $member){
        if(!is_array($member))continue;
        $name=trim((string)($member['first_name']??'عضو جديد'));
        sendMessage("أهلًا ".$name." في المجموعة!\nنتمنى لك وقتًا ممتعًا، يرجى الالتزام بالقوانين.");
    }
}
