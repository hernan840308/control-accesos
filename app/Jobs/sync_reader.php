<?php
// Proceso CLI de sincronización. Lo lanza SyncJob.php en segundo plano.
// Uso: php sync_reader.php [lector_id] [desde ISO]
define('CLI_JOB',1);
define('SYNC_JOB',1);
require dirname(__DIR__).'/bootstrap.php';
set_time_limit(0);
ignore_user_abort(true);
$lector=(int)($argv[1]??0);
$desde=trim((string)($argv[2]??''));
if($desde==='')$desde=null;
$f=sync_job_file();
$j=is_file($f)?json_decode((string)@file_get_contents($f),true):[];
if(!is_array($j))$j=[];
$j['estado']='corriendo';
$j['pid']=getmypid();
$j['inicio']=$j['inicio']??date('c');
$j['nuevas']=0;
$j['errores']=[];
@file_put_contents($f,json_encode($j,JSON_UNESCAPED_UNICODE),LOCK_EX);
@chmod($f,0600);
try{
  $r=sync($desde,$lector);
  $j['estado']='ok';
  $j['nuevas']=(int)($r['nuevas']??0);
  $j['errores']=is_array($r['errores']??null)?$r['errores']:[];
  if(!empty($r['ocupado'])){$j['estado']='error';$j['errores'][]='Ya había una sincronización en curso.';}
}catch(Throwable $e){
  $j['estado']='error';
  $j['errores']=[$e->getMessage()];
}
$j['fin']=date('c');
@file_put_contents($f,json_encode($j,JSON_UNESCAPED_UNICODE),LOCK_EX);
