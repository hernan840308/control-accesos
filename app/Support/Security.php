<?php
// Módulo generado a partir del núcleo del portal.
function ip_cliente(){$ip=$_SERVER['HTTP_CF_CONNECTING_IP']??($_SERVER['REMOTE_ADDR']??'');return filter_var($ip,FILTER_VALIDATE_IP)?$ip:'?';}
function audit($acc,$det='',$usr=null){ // registro de auditoría (quién hizo qué, desde qué IP)
 try{if(empty(cfg()['db']))return;if(random_int(1,200)==1)q("DELETE FROM auditoria WHERE ts<DATE_SUB(NOW(),INTERVAL 365 DAY)");
  q("INSERT INTO auditoria(ts,usuario,ip,accion,detalle) VALUES(NOW(),?,?,?,?)",[substr((string)($usr??($_SESSION['u']??'')),0,60),ip_cliente(),substr($acc,0,40),substr((string)$det,0,255)]);}catch(Throwable $e){}}
// límite de intentos (inicio de sesión y código de instalación): se guarda en memoria compartida/temporal
function lim_file($k){return (@is_writable('/dev/shm')?'/dev/shm':sys_get_temp_dir()).'/acc_lim_'.sha1($k.APP_ROOT).'.json';}
function lim_get($k){$d=json_decode((string)@file_get_contents(lim_file($k)),true);return is_array($d)?array_values(array_filter($d,fn($t)=>$t>time()-900)):[];}
function lim_add($k){$d=lim_get($k);$d[]=time();@file_put_contents(lim_file($k),json_encode($d),LOCK_EX);}
function lim_clr($k){@unlink(lim_file($k));}
function cupo($t,$max){ // límite de procesos pesados simultáneos (descargas, grabaciones); devuelve el candado o false
 $d=@is_writable('/dev/shm')?'/dev/shm':sys_get_temp_dir();
 for($i=0;$i<$max;$i++){$f=@fopen("$d/acc_cupo_{$t}_$i",'c');if($f&&flock($f,LOCK_EX|LOCK_NB))return $f;if($f)fclose($f);}
 return false;}
function hauth(){return aj('http_auth','digest')=='any'?CURLAUTH_ANY:CURLAUTH_DIGEST;} // autenticación HTTP hacia DVR/lectores
// código de instalación de un solo uso: protege el primer inicio (elegir carpeta de datos y crear el administrador)
function inst_token(){$e=getenv('CONTROL_SETUP_KEY');if($e)return (string)$e;$f=APP_ROOT.'/instalacion.php';
 if(is_file($f)){$r=@include $f;return is_string($r)?$r:null;}
 $t=bin2hex(random_bytes(8));if(@file_put_contents($f,"<?php\n// Código de instalación de un solo uso: se borra al terminar la instalación.\nreturn '$t';\n",LOCK_EX)===false){error_log('[accesos] No se pudo crear '.$f.': PHP no tiene permiso de escritura en esa carpeta (o open_basedir/SELinux lo impide). Dale permiso temporal, crea el archivo a mano o define CONTROL_SETUP_KEY.');return null;}@chmod($f,0600);return $t;}
function inst_exigir($c){$k='n:'.ip_cliente();if(count(lim_get($k))>=10)out(['error'=>'Demasiados intentos. Espera 15 minutos.'],429);
 $t=inst_token();if($t===null)out(['error'=>'No se pudo crear el código de instalación: da permisos de escritura a la carpeta del sitio o define la variable de entorno CONTROL_SETUP_KEY.'],500);
 if(!hash_equals($t,(string)$c)){lim_add($k);out(['error'=>'Código de instalación incorrecto. Léelo en el archivo instalacion.php de la carpeta del sitio (o en la variable CONTROL_SETUP_KEY).'],403);}}

