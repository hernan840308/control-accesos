<?php
// Estado y arranque de la sincronización de marcaciones en segundo plano.
// El proceso hijo ejecuta app/Jobs/sync_reader.php y escribe el estado aquí.

function sync_job_file(){ return dd().'/sync_job.json'; }

function sync_job_state(){
  $f=sync_job_file();
  if(!is_file($f))return ['estado'=>'ninguno'];
  $j=json_decode((string)@file_get_contents($f),true);
  if(!is_array($j))return ['estado'=>'ninguno'];
  if(($j['estado']??'')==='corriendo'&&((!empty($j['pid'])&&!file_exists('/proc/'.(int)$j['pid']))||(empty($j['pid'])&&!empty($j['inicio'])&&time()-strtotime($j['inicio'])>60))){
    $j['estado']='error';
    $j['errores']=!empty($j['errores'])?$j['errores']:['El proceso de sincronización terminó sin estado final.'];
    $j['fin']=date('c');
    @file_put_contents($f,json_encode($j,JSON_UNESCAPED_UNICODE),LOCK_EX);
  }
  return $j;
}

function sync_job_progress($nuevas,$errores=[]){
  if(!defined('SYNC_JOB'))return;
  $f=sync_job_file();
  $j=json_decode((string)@file_get_contents($f),true);
  if(!is_array($j)||($j['estado']??'')!=='corriendo')return;
  $j['nuevas']=(int)$nuevas;
  $j['errores']=is_array($errores)?array_slice($errores,0,20):[];
  $j['actualizado']=date('c');
  @file_put_contents($f,json_encode($j,JSON_UNESCAPED_UNICODE),LOCK_EX);
}

function sync_job_start($desde=null,$lector=0){
  $lock=@fopen(dd().'/sync_job.lock','c');
  if($lock)@flock($lock,LOCK_EX);
  try{
    $cur=sync_job_state();
    if(($cur['estado']??'')==='corriendo'){
      return ['ok'=>1,'background'=>true,'ocupado'=>true,'estado'=>'corriendo','job'=>$cur];
    }
    $php=PHP_BINDIR.'/php';
    if(!is_executable($php))$php=trim((string)@shell_exec('command -v php'));
    $script=APP_ROOT.'/app/Jobs/sync_reader.php';
    if(!$php||!is_file($script))return ['error'=>'No se pudo iniciar la sincronización: falta el proceso o PHP CLI.'];
    $j=['estado'=>'corriendo','pid'=>0,'inicio'=>date('c'),'desde'=>$desde,'lector'=>(int)$lector,'nuevas'=>0,'errores'=>[]];
    @file_put_contents(sync_job_file(),json_encode($j,JSON_UNESCAPED_UNICODE),LOCK_EX);
    @chmod(sync_job_file(),0600);
    $log=dd().'/sync_job.log';
    $nohup=is_executable('/usr/bin/nohup')?'/usr/bin/nohup':'nohup';
    $cmd=$nohup.' '.escapeshellarg($php).' '.escapeshellarg($script).' '.escapeshellarg((string)(int)$lector).' '.escapeshellarg($desde===null?'':(string)$desde).' > '.escapeshellarg($log).' 2>&1 &';
    $proc=@proc_open(['/bin/sh','-c',$cmd],[],$pipes,null,null,['bypass_shell'=>true]);
    if(!is_resource($proc)){
      $j['estado']='error';$j['errores']=['No se pudo iniciar la sincronización en segundo plano.'];$j['fin']=date('c');
      @file_put_contents(sync_job_file(),json_encode($j,JSON_UNESCAPED_UNICODE),LOCK_EX);
      return ['error'=>'No se pudo iniciar la sincronización en segundo plano.'];
    }
    @proc_close($proc); // el shell solo lanza y termina; el hijo sigue en segundo plano
    // El hijo escribe su pid y el estado final; el padre no debe sobrescribirlo.
    return ['ok'=>1,'background'=>true,'estado'=>'corriendo','job'=>$j];
  }finally{
    if($lock){@flock($lock,LOCK_UN);@fclose($lock);}
  }
}
