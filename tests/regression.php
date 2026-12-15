<?php
// Offline-only persistence tests. The injected transport is an in-memory Supabase RPC double.
require_once __DIR__.'/../Plugins/storage.php';
require_once __DIR__.'/../Plugins/anti_spam.php';
require_once __DIR__.'/../Plugins/group_settings.php';
require_once __DIR__.'/../Plugins/management.php';
require_once __DIR__.'/../Plugins/moderation.php';
$documents=[];
$GLOBALS['botarSupabaseTestTransport']=function($rpc,$args)use(&$documents){
 $key=$args['p_key']??'';
 if($rpc==='botar_json_get')return $documents[$key]??null;
 if($rpc==='botar_json_cas'){
  $current=$documents[$key]??null;$expected=(int)$args['p_expected_version'];
  if($expected===0){if($current!==null)return null;$documents[$key]=['version'=>1,'data'=>(array)$args['p_data']];return true;}
  if($current===null||(int)$current['version']!==$expected)return null;
  $documents[$key]=['version'=>$expected+1,'data'=>(array)$args['p_data']];return true;
 }
 return false;
};
function botarTestCheck($ok,$message){if(!$ok){fwrite(STDERR,"FAIL: ".$message."\n");exit(1);}}
$legacy=tempnam(sys_get_temp_dir(),'botar-legacy-');file_put_contents($legacy,'{"imported":true,"count":2}');
botarTestCheck(botarJsonRead('legacy_test',$legacy)===['imported'=>true,'count'=>2],'legacy import');
botarTestCheck(file_exists($legacy),'legacy file retained');
botarTestCheck(botarJsonMutate('legacy_test',function(&$d){$d['count']++;return true;},$legacy)===true,'atomic mutation');
botarTestCheck((botarJsonRead('legacy_test',$legacy)['count']??0)===3,'mutation persisted');unlink($legacy);
botarTestCheck(botarManageStore('offline_test',function(&$d){$d['ok']=true;return true;})===true,'management write');
botarTestCheck(!empty(botarManageRead('offline_test')['ok']),'management read');
botarTestCheck(botarSetGroupSetting('-1001234567890','welcome',false),'settings write');
botarTestCheck((botarGroupSettings('-1001234567890')['welcome']??null)===false,'settings read');
botarTestCheck(botarWarningChange('-1001234567890','123456',1)===1,'warning increment');
botarTestCheck(botarWarningCount('-1001234567890','123456')===1,'warning read');
botarTestCheck(botarSetWarningLimit('-1001234567890',5),'warning threshold write');
botarTestCheck(botarWarningLimit('-1001234567890')===5,'warning threshold read');
botarTestCheck(botarSpamWithStore(function(&$d){$d['settings']['-1001234567890']['enabled']=true;return true;})===true,'anti-spam write');
botarTestCheck(botarSpamEnabled('-1001234567890'),'anti-spam read');
botarTestCheck(botarDurationSeconds('30s')===30&&botarDurationSeconds('2h')===7200&&botarDurationSeconds('10s')===null,'duration validation');
unset($GLOBALS['botarSupabaseTestTransport']);
echo "Botar offline Supabase storage regression checks passed.\n";
