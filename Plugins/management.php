<?php
/**
 * Botar group lifecycle, subscriptions and in-bot roles.
 * Persistence follows the original README's JSON storage design.
 */
function botarManageStorePath($name) { return __DIR__ . '/../Logs/' . $name . '.json'; }

function botarManageStore($name, $callback) {
    $path = botarManageStorePath($name);
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) return false;
    $fp = fopen($path, 'c+');
    if (!$fp || !flock($fp, LOCK_EX)) { if ($fp) fclose($fp); return false; }
    try {
        rewind($fp);
        $data = json_decode(stream_get_contents($fp) ?: '{}', true);
        if (!is_array($data)) $data = [];
        $result = $callback($data);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $ok = $json !== false && rewind($fp) !== false && ftruncate($fp, 0) && fwrite($fp, $json) !== false && fflush($fp);
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
    return $ok ? $result : false;
}

function botarManageRead($name) {
    $path = botarManageStorePath($name);
    if (!is_file($path)) return [];
    $data = json_decode(file_get_contents($path) ?: '{}', true);
    return is_array($data) ? $data : [];
}

function botarIsOwner($userId = null) {
    global $sudoID, $from_id;
    $userId = $userId ?? $from_id ?? null;
    return $userId !== null && is_numeric($sudoID ?? null) && (string)$userId === (string)$sudoID;
}

function botarIsAssistant($userId = null) {
    global $from_id;
    $userId = $userId ?? $from_id ?? null;
    if (!$userId) return false;
    $assistants = botarManageRead('assistants');
    return !empty($assistants[(string)$userId]);
}

function botarIsOwnerOrAssistant() { return botarIsOwner() || botarIsAssistant(); }

function botarGroupRole($chatId, $userId) {
    $roles = botarManageRead('group_roles');
    return $roles[(string)$chatId][(string)$userId] ?? '';
}

function botarCanManageGroup($chatId, $userId) {
    if (botarIsOwner($userId) || botarIsAssistant($userId)) return true;
    $role = botarGroupRole($chatId, $userId);
    if (in_array($role, ['manager','admin'], true)) return true;
    return function_exists('botarCanModerate') && botarCanModerate($chatId, $userId);
}
function botarCanAssignGroupRoles($chatId, $userId) {
    if (botarIsOwner($userId) || botarIsAssistant($userId)) return true;
    if (!function_exists('botarIsGroupChat') || !botarIsGroupChat($chatId)) return false;
    $member = getChatMember($chatId, $userId);
    return is_array($member) && in_array(($member['status'] ?? ''), ['creator','administrator'], true);
}

function botarManagementTarget($args) {
    global $messageData;
    $reply = $messageData['reply_to_message']['from']['id'] ?? null;
    if ($reply && empty($messageData['reply_to_message']['from']['is_bot'])) return (string)$reply;
    if (!empty($args[0]) && preg_match('/^\d{4,}$/', (string)$args[0])) return (string)$args[0];
    return false;
}

function botarNotifyOwner($text) {
    global $sudoID;
    if (!is_numeric($sudoID ?? null)) return false;
    return sendMessage($text, false, false, (int)$sudoID);
}

function command_assistantadd() {
    if (!botarIsOwner()) { sendMessage("هذا الأمر للمطور الأساسي فقط."); return; }
    $args = botarCommandArgs(); $id = botarManagementTarget($args);
    if (!$id) { sendMessage("الاستخدام: /assistantadd ID أو بالرد على المستخدم."); return; }
    $ok = botarManageStore('assistants', function (&$d) use ($id) { $d[$id] = ['added_at'=>time(),'added_by'=>(string)($GLOBALS['from_id']??'')]; return true; });
    sendMessage($ok ? "تمت إضافة مساعد المطور • ID: ".$id : "تعذر حفظ مساعد المطور.");
}
function command_assistantremove() {
    if (!botarIsOwner()) { sendMessage("هذا الأمر للمطور الأساسي فقط."); return; }
    $args = botarCommandArgs(); $id = botarManagementTarget($args);
    if (!$id) { sendMessage("الاستخدام: /assistantremove ID أو بالرد."); return; }
    $ok = botarManageStore('assistants', function (&$d) use ($id) { unset($d[$id]); return true; });
    sendMessage($ok ? "تمت إزالة مساعد المطور • ID: ".$id : "تعذر تحديث القائمة.");
}
function command_assistants() {
    if (!botarIsOwner()) { sendMessage("هذا الأمر للمطور الأساسي فقط."); return; }
    $items = botarManageRead('assistants');
    if (!$items) { sendMessage("لا يوجد مساعدين للمطور حاليًا."); return; }
    $lines = [];
    foreach ($items as $id => $entry) $lines[] = "• " . $id;
    sendMessage("مساعدو المطور:\n" . implode("\n", $lines));
}

function botarSubscription($chatId) {
    $all = botarManageRead('subscriptions');
    $r = $all[(string)$chatId] ?? [];
    return is_array($r) ? $r : [];
}
function botarSetSubscription($chatId, $days, $vip = null) {
    return botarManageStore('subscriptions', function (&$d) use ($chatId,$days,$vip) {
        $key = (string)$chatId;
        $current = max(time(), (int)($d[$key]['expires_at'] ?? 0));
        $d[$key] = ['expires_at'=>$current + ((int)$days * 86400),'vip'=>$vip === null ? !empty($d[$key]['vip']) : (bool)$vip,'updated_at'=>time(),'updated_by'=>(string)($GLOBALS['from_id']??'')];
        return $d[$key];
    });
}
function botarSubscriptionText($chatId) {
    $r = botarSubscription($chatId); $expires = (int)($r['expires_at'] ?? 0);
    if ($expires <= time()) return "اشتراك ماستر غير مفعل أو منتهي.";
    $days = (int)ceil(($expires-time())/86400);
    return "الاشتراك فعال.\nالأيام المتبقية: " . $days . "\nالنوع: " . (!empty($r['vip']) ? 'VIP' : 'Free');
}
function botarRequireGroupContext() {
    global $chat;
    if (in_array(($chat['type'] ?? ''), ['group','supergroup'], true)) return true;
    sendMessage('هذا الأمر يعمل داخل المجموعات فقط.');
    return false;
}
function botarSubscriptionCommand($vipOnly = false) {
    global $chatId;
    if (!botarRequireGroupContext()) return;
    if (!botarIsOwnerOrAssistant()) { sendMessage("هذا الأمر للمطور أو مساعد المطور فقط."); return; }
    $args = botarCommandArgs();
    $days = isset($args[0]) && preg_match('/^\d+$/',(string)$args[0]) ? (int)$args[0] : 30;
    if ($days < 1 || $days > 3650) { sendMessage("حدد عدد أيام من 1 إلى 3650."); return; }
    $result = botarSetSubscription($chatId, $days, $vipOnly);
    sendMessage($result ? "تم شحن المجموعة لمدة ".$days." يومًا.\n".botarSubscriptionText($chatId) : "تعذر حفظ الاشتراك.");
    botarNotifyOwner("تم شحن مجموعة ".$chatId." لمدة ".$days." يومًا بواسطة ".$GLOBALS['from_id'].".");
}
function command_add() {
    global $chatId,$chat;
    if (!in_array(($chat['type'] ?? ''), ['group','supergroup'], true)) { sendMessage("استخدم هذا الأمر داخل المجموعة."); return; }
    if (!botarIsOwnerOrAssistant()) { sendMessage("لا تملك صلاحية تفعيل ماستر في هذه المجموعة."); return; }
    $saved = botarManageStore('groups', function (&$d) use ($chatId,$chat) {
        $key=(string)$chatId;
        $d[$key]=['id'=>$key,'title'=>(string)($chat['title']??''),'type'=>(string)($chat['type']??''),'activated_at'=>(int)($d[$key]['activated_at']??time()),'activated_by'=>(string)($GLOBALS['from_id']??'')];
        return true;
    });
    if (!$saved) { sendMessage("تعذر حفظ بيانات المجموعة."); return; }
    botarSetSubscription($chatId, 30, false);
    sendMessage("تم تفعيل ماستر في المجموعة لمدة 30 يومًا.\nارفع البوت مشرفًا لمنحه صلاحيات الحماية.");
    botarNotifyOwner("تم تفعيل ماستر في مجموعة: ".($chat['title']??$chatId)." • ID: ".$chatId." بواسطة ".$GLOBALS['from_id'].".");
}
function command_charge() { botarSubscriptionCommand(false); }
function command_chargevip() { botarSubscriptionCommand(true); }
function command_check() { global $chatId; if (!botarRequireGroupContext()) return; sendMessage(botarSubscriptionText($chatId)); }
function command_checkvip() {
    global $chatId; if (!botarRequireGroupContext()) return; $r=botarSubscription($chatId);
    if (empty($r['vip']) || (int)($r['expires_at']??0)<=time()) { sendMessage("لا يوجد اشتراك VIP فعال لهذه المجموعة."); return; }
    sendMessage("اشتراك VIP فعال. الأيام المتبقية: ".(int)ceil(((int)$r['expires_at']-time())/86400));
}
function command_vip() {
    if (!botarIsOwner()) { sendMessage("ترقية المجموعات إلى VIP للمطور الأساسي فقط."); return; }
    global $chatId; if (!botarRequireGroupContext()) return; $r=botarSubscription($chatId); $remaining=max(30*86400,(int)($r['expires_at']??0)-time());
    $ok=botarManageStore('subscriptions',function(&$d)use($chatId,$remaining){$k=(string)$chatId;$d[$k]=['expires_at'=>time()+$remaining,'vip'=>true,'updated_at'=>time(),'updated_by'=>(string)$GLOBALS['from_id']];return true;});
    sendMessage($ok?"تمت ترقية المجموعة إلى VIP.":"تعذرت ترقية المجموعة.");
}
function command_nvip() {
    if (!botarIsOwner()) { sendMessage("إلغاء VIP للمطور الأساسي فقط."); return; }
    global $chatId; if (!botarRequireGroupContext()) return;
    $ok=botarManageStore('subscriptions',function(&$d)use($chatId){$k=(string)$chatId;if(isset($d[$k]))$d[$k]['vip']=false;return true;});
    sendMessage($ok?"تم إرجاع المجموعة إلى الخطة المجانية.":"تعذر تحديث الاشتراك.");
}

function botarSetGroupRole($role, $remove = false) {
    global $chatId,$from_id;
    if (!botarRequireGroupContext()) return;
    if (!botarCanAssignGroupRoles($chatId,$from_id)) { sendMessage("تعيين رتب ماستر متاح للمطور ومساعده ومنشئ المجموعة ومشرفيها فقط."); return; }
    $args=botarCommandArgs();$target=botarManagementTarget($args);
    if (!$target) { sendMessage("استخدم الأمر بالرد على العضو أو أرفق رقمه التعريفي."); return; }
    if ($target === (string)$from_id && !botarIsOwner()) { sendMessage("لا يمكنك تغيير رتبتك بنفسك."); return; }
    $ok=botarManageStore('group_roles',function(&$d)use($chatId,$target,$role,$remove){
        $key=(string)$chatId;if(!isset($d[$key])||!is_array($d[$key]))$d[$key]=[];
        if($remove)unset($d[$key][$target]);else$d[$key][$target]=$role;
        if(!$d[$key])unset($d[$key]);return true;
    });
    sendMessage($ok?($remove?"تمت إزالة رتبة العضو • ID: ":"تم تعيين رتبة العضو • ID: ").$target:"تعذر حفظ الرتبة.");
}
function command_setmanager(){botarSetGroupRole('manager');}
function command_remmanager(){botarSetGroupRole('manager',true);}
function command_setadmin(){botarSetGroupRole('admin');}
function command_remadmin(){botarSetGroupRole('admin',true);}
function command_managers(){botarListGroupRole('manager');}
function command_mangers(){botarListGroupRole('manager');}
function command_admins(){botarListGroupRole('admin');}
function botarListGroupRole($role) {
    global $chatId;
    if (!botarRequireGroupContext()) return;
    $d=botarManageRead('group_roles');$items=$d[(string)$chatId]??[];$out=[];
    foreach($items as $id=>$r)if($r===$role)$out[]=$id;
    sendMessage($out?"قائمة ".($role==='manager'?'المدراء':'المشرفين').":\n".implode("\n",array_map(fn($id)=>'• '.$id,$out)):"القائمة فارغة.");
}
