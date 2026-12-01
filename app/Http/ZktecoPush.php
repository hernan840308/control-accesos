<?php
// Endpoint PUSH/ADMS para ZKTeco/eSSL. El equipo envía las marcaciones a /iclock/cdata.
function zkteco_push_handle(){
  $path=(string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
  $fallback=(string)($_GET['iclock']??'');
  if(strpos($path,'/iclock/')===false&&$fallback==='')return false;
  if($fallback!=='')$path='/iclock/'.$fallback;
  header('Content-Type: text/plain; charset=utf-8');
  header('Cache-Control: no-store');
  $sn=trim((string)($_GET['SN']??$_GET['sn']??''));
  $table=trim((string)($_GET['table']??''));
  if($sn===''){http_response_code(400);echo 'ERROR SN';return true;}
  $d=zkteco_lookup($sn);
  if(!$d){error_log('[accesos] ZKTeco: serial no registrado '.$sn);echo 'OK';return true;}
  $key=(string)($_GET['key']??$_GET['comm_key']??'');
  $cfg=driver_pass($d);
  if($key!==''&&$cfg!==''&&!hash_equals($cfg,$key)){http_response_code(403);echo 'ERROR KEY';return true;}
  if(strpos($path,'/iclock/cdata')===0){
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){
      echo "GET OPTION FROM: ".$sn."\nATTLOGStamp=None\nOPERLOGStamp=None\nATTPHOTOStamp=None\nErrorDelay=30\nRequestDelay=5\nTransTimes=00:00;14:05\nTransInterval=1\nTransFlag=TransData AttLog OpLog AttPhoto\nTimeZone=5\nRealtime=1\nEncrypt=None\n";
      return true;
    }
    $body=(string)file_get_contents('php://input');
    $n=0;
    if($table===''||$table==='ATTLOG'){
      foreach(preg_split('/\r?\n/',$body) as $line){
        $line=trim($line);if($line==='')continue;
        $p=explode("\t",$line);
        if(count($p)>=2&&zkteco_store($sn,$p[0],$p[1],$p[2]??'',$p[3]??'',$p[4]??''))$n++;
      }
    }
    echo 'OK';
    return true;
  }
  if(strpos($path,'/iclock/getrequest')===0){echo 'OK';return true;}
  if(strpos($path,'/iclock/devicecmd')===0){echo 'OK';return true;}
  if(strpos($path,'/iclock/ping')===0){echo 'OK';return true;}
  http_response_code(404);echo 'NOT FOUND';return true;
}
if(zkteco_push_handle())exit;
