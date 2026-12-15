<?php
// Backwards-compatible Telegram Bot API helpers; legacy names are retained.
function apiUrl($command){ global $TOKEN; return "https://api.telegram.org/bot".(string)$TOKEN."/".ltrim((string)$command,"/"); }

function sendCommand($command,$data=false,$fullReturn=false){
    if(empty($GLOBALS['TOKEN'])){ error_log("Botar: BOT_TOKEN is missing"); return false; }
    $ch=curl_init(apiUrl($command));
    if(!$ch)return false;
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_HTTPHEADER=>['Accept: application/json']]);
    if($data!==false && $data!==null){
        // Telegram expects nested Bot API objects (such as ChatPermissions) as JSON strings.
        // PHP cURL form encoding otherwise turns nested arrays into invalid form fields.
        if(is_array($data)){
            foreach($data as $key=>$value){
                if(is_array($value)){
                    $encoded=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                    if($encoded===false){
                        error_log("Botar: failed to JSON-encode Telegram parameter: ".$key);
                        return false;
                    }
                    $data[$key]=$encoded;
                }
            }
        }
        curl_setopt($ch,CURLOPT_POST,true);
        curl_setopt($ch,CURLOPT_POSTFIELDS,$data);
    }
    $raw=curl_exec($ch); $err=curl_error($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if($raw===false){ error_log("Botar cURL error: ".$err); return false; }
    $json=json_decode($raw,true);
    if(!is_array($json)){ error_log("Botar: invalid Telegram JSON (HTTP ".$code.")"); return false; }
    if($fullReturn)return $json;
    if(($json['ok']??false)!==true){ error_log("Botar Telegram API error: ".($json['description']??'unknown')); return false; }
    return $json['result']??true;
}
function sendMessage($text,$replyMessage=true,$replyMarkup=false,$toChat=false){
    global $messageId,$chatId;
    if($text===null||$text==='')return false;
    $target=$toChat?:($chatId??null); if(!$target)return false;
    $data=['chat_id'=>$target,'text'=>(string)$text,'parse_mode'=>'Markdown','disable_web_page_preview'=>true];
    if(is_int($replyMessage))$data['reply_to_message_id']=$replyMessage;
    elseif($replyMessage&&!empty($messageId))$data['reply_to_message_id']=$messageId;
    if($replyMarkup)$data['reply_markup']=is_string($replyMarkup)?$replyMarkup:json_encode($replyMarkup,JSON_UNESCAPED_UNICODE);
    return sendCommand('sendMessage',$data);
}
function sendMedia($chatId,$type,$file){ if(is_file($file))$file=new CURLFile($file); return sendCommand('send'.ucfirst($type),['chat_id'=>$chatId,$type=>$file]); }
function deleteMessage($chatId,$messageId){ return (!$chatId||!$messageId)?false:sendCommand('deleteMessage',['chat_id'=>$chatId,'message_id'=>$messageId]); }
function kickChatMember($chatId,$userId,$untilDate=null){ $d=['chat_id'=>$chatId,'user_id'=>$userId]; if($untilDate!==null)$d['until_date']=$untilDate; return sendCommand('banChatMember',$d); }
function promoteChatMember($chatId,$userId,$can_change_info=null,$can_post_messages=null,$can_edit_messages=null,$can_delete_messages=null,$can_invite_users=null,$can_restrict_members=null,$can_pin_messages=null,$can_promote_members=null){
 $d=['chat_id'=>$chatId,'user_id'=>$userId]; foreach(['can_change_info'=>$can_change_info,'can_post_messages'=>$can_post_messages,'can_edit_messages'=>$can_edit_messages,'can_delete_messages'=>$can_delete_messages,'can_invite_users'=>$can_invite_users,'can_restrict_members'=>$can_restrict_members,'can_pin_messages'=>$can_pin_messages,'can_promote_members'=>$can_promote_members] as $k=>$v)if($v!==null)$d[$k]=$v; return sendCommand('promoteChatMember',$d);
}
function restrictChatMember($chatId,$userId,$untilDate=null,$can_send_messages=null,$can_send_media_messages=null,$can_send_other_messages=null,$can_add_web_page_previews=null,$response=false){
 $d=['chat_id'=>$chatId,'user_id'=>$userId]; if($untilDate!==null)$d['until_date']=$untilDate;
 $p=[]; foreach(['can_send_messages'=>$can_send_messages,'can_send_media_messages'=>$can_send_media_messages,'can_send_other_messages'=>$can_send_other_messages,'can_add_web_page_previews'=>$can_add_web_page_previews] as $k=>$v)if($v!==null)$p[$k]=(bool)$v;
 if($p)$d['permissions']=$p; return sendCommand('restrictChatMember',$d);
}
function unbanChatMember($chatId,$userId){return sendCommand('unbanChatMember',['chat_id'=>$chatId,'user_id'=>$userId,'only_if_banned'=>true]);}
function pinChatMessage($chatId,$messageId,$notification=null){$d=['chat_id'=>$chatId,'message_id'=>$messageId];if($notification!==null)$d['disable_notification']=(bool)$notification;return sendCommand('pinChatMessage',$d);}
function unpinChatMessage($chatId){return sendCommand('unpinChatMessage',['chat_id'=>$chatId]);}
function setChatTitle($chatId,$title){return sendCommand('setChatTitle',['chat_id'=>$chatId,'title'=>$title]);}
function setChatDescription($chatId,$desc=null){$d=['chat_id'=>$chatId];if($desc!==null)$d['description']=$desc;return sendCommand('setChatDescription',$d);}
function setChatPhoto($chatId,$photo){if(is_file($photo))$photo=new CURLFile($photo);return sendCommand('setChatPhoto',['chat_id'=>$chatId,'photo'=>$photo]);}
function deleteChatPhoto($chatId){return sendCommand('deleteChatPhoto',['chat_id'=>$chatId]);}
function getChatMembersCount($chatId){return sendCommand('getChatMemberCount',['chat_id'=>$chatId]);}
function getChatAdministrators($chatId){return sendCommand('getChatAdministrators',['chat_id'=>$chatId]);}
function getChatMember($chatId,$userId){return sendCommand('getChatMember',['chat_id'=>$chatId,'user_id'=>$userId]);}
function databaseConnect(){global $databaseHost,$databaseName,$databaseUsername,$databasePassword;return new PDO("mysql:host=$databaseHost;dbname=$databaseName;charset=utf8mb4",$databaseUsername,$databasePassword,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
function putLog($text){$dir=__DIR__.'/Logs';if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))return false;$line=is_string($text)?$text:json_encode($text,JSON_UNESCAPED_UNICODE);return file_put_contents($dir.'/bot.log',date('c').' => '.$line.PHP_EOL,FILE_APPEND|LOCK_EX);}
function sendDebug($data){if(is_array($data))$data=print_r($data,true);$ticks=str_repeat(chr(96),3);return sendMessage($ticks.(string)$data.$ticks);}
function sendChatAction($arg){global $chatId;return sendCommand('sendChatAction',['chat_id'=>$chatId,'action'=>$arg]);}
function forwardMessage($fromChat,$fromMessage,$toChat=false){global $chatId;if(empty($fromChat)||empty($fromMessage))return false;return sendCommand('forwardMessage',['from_chat_id'=>$fromChat,'message_id'=>$fromMessage,'chat_id'=>$toChat?:$chatId]);}
function editMessage($text,$chat=false,$message=false,$replyMarkup=false){global $chatId,$messageId;if($text===null||$text==='')return false;$d=['text'=>(string)$text,'parse_mode'=>'Markdown','chat_id'=>$chat?:$chatId,'message_id'=>$message?:$messageId];if($replyMarkup)$d['reply_markup']=is_string($replyMarkup)?$replyMarkup:json_encode($replyMarkup,JSON_UNESCAPED_UNICODE);return sendCommand('editMessageText',$d);}
function getChat($chatId){return sendCommand('getChat',['chat_id'=>$chatId]);}
function getUserProfilePhotos($userId,$offset=false,$limit=false){$d=['user_id'=>$userId];if($offset!==false)$d['offset']=$offset;if($limit!==false)$d['limit']=$limit;return sendCommand('getUserProfilePhotos',$d);}
function answerCallbackQuery($callbackQueryId,$text='',$showAlert=false){if(!$callbackQueryId)return false;$d=['callback_query_id'=>$callbackQueryId,'show_alert'=>(bool)$showAlert];if($text!=='')$d['text']=$text;return sendCommand('answerCallbackQuery',$d);}
?>