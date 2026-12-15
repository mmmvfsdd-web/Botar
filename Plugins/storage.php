<?php
/** Supabase-backed JSON documents with optimistic concurrency and legacy import. */
function botarSupabaseConfigured(){return (string)getenv('SUPABASE_URL')!==''&&(string)getenv('SUPABASE_SECRET_KEY')!=='';}
function botarSupabaseRequest($rpc,$payload){
 if(isset($GLOBALS['botarSupabaseTestTransport'])&&is_callable($GLOBALS['botarSupabaseTestTransport']))return ($GLOBALS['botarSupabaseTestTransport'])($rpc,$payload);
 $base=rtrim((string)getenv('SUPABASE_URL'),'/');$key=(string)getenv('SUPABASE_SECRET_KEY');
 if($base===''||$key===''||!function_exists('curl_init'))return false;
 $ch=curl_init($base.'/rest/v1/rpc/'.rawurlencode($rpc));if(!$ch)return false;
 curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json','apikey: '.$key,'Authorization: Bearer '.$key],CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12]);
 $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);
 if($raw===false||$status<200||$status>=300){error_log('Botar Supabase request failed (HTTP '.$status.'): '.$err);return false;}
 $data=json_decode($raw,true);if(json_last_error()!==JSON_ERROR_NONE)return false;
 return $rpc==='botar_json_cas'&&$data===false?null:$data;
}
function botarSupabaseLoad($name,$legacyPath=null){
 $row=botarSupabaseRequest('botar_json_get',['p_key'=>(string)$name]);if($row===false)return false;
 if(is_array($row)&&isset($row['version'])&&array_key_exists('data',$row))return $row;
 $legacy=[];if($legacyPath&&is_file($legacyPath)){$v=json_decode((string)file_get_contents($legacyPath),true);if(!is_array($v)){error_log('Invalid legacy JSON: '.$name);return false;}$legacy=$v;}
 $seed=botarSupabaseRequest('botar_json_cas',['p_key'=>(string)$name,'p_expected_version'=>0,'p_data'=>(object)$legacy]);if($seed===false)return false;
 $row=botarSupabaseRequest('botar_json_get',['p_key'=>(string)$name]);
 return is_array($row)&&isset($row['version'])&&array_key_exists('data',$row)?$row:false;
}
function botarJsonRead($name,$legacyPath=null){$r=botarSupabaseLoad($name,$legacyPath);return $r===false||!is_array($r['data'])?false:$r['data'];}
function botarJsonMutate($name,$callback,$legacyPath=null){
 if(!is_callable($callback))return false;
 for($i=0;$i<8;$i++){$r=botarSupabaseLoad($name,$legacyPath);if($r===false||!is_array($r['data']))return false;$d=$r['data'];$result=$callback($d);
 $saved=botarSupabaseRequest('botar_json_cas',['p_key'=>(string)$name,'p_expected_version'=>(int)$r['version'],'p_data'=>(object)$d]);
 if($saved===true)return $result;if($saved===false)return false;}
 error_log('Botar Supabase contention limit reached: '.$name);return false;
}
function botarJsonStoreNameFromPath($path){return preg_replace('/\.json$/','',basename((string)$path));}
