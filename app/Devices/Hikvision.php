<?php
// Módulo generado a partir del núcleo del portal.
function url_base($d){$h=$d['ip']??($d['host']??'');$https=!empty($d['https']);$pt=(int)($d['puerto']??0);if($https&&($pt==0||$pt==80))$pt=443;if(!$https&&!$pt)$pt=80;return ($https?'https':'http')."://$h:$pt";}
function tls_o($d){ // opciones cURL: equipos con certificado autofirmado, pero solo se aceptan si presentan EXACTAMENTE el certificado que se aprobó
 if(empty($d['https']))return [];
 if(empty($d['cert_pin']))throw new Aviso('HTTPS activado pero falta «Confiar en el certificado» de este equipo (Configuración).');
 return [CURLOPT_SSL_VERIFYPEER=>false,CURLOPT_SSL_VERIFYHOST=>0,CURLOPT_PINNEDPUBLICKEY=>'sha256//'.$d['cert_pin']];}
function cert_leer($host,$port){ // lee el certificado que presenta el equipo y calcula su pin (sha256 de la clave pública)
 $ctx=stream_context_create(['ssl'=>['capture_peer_cert'=>true,'verify_peer'=>false,'verify_peer_name'=>false,'allow_self_signed'=>true]]);
 $sk=@stream_socket_client("ssl://$host:$port",$en,$es,6,STREAM_CLIENT_CONNECT,$ctx);
 if(!$sk)throw new Aviso("No se pudo abrir una conexión HTTPS con $host:$port ($es). Revisa que el equipo tenga HTTPS activado y el puerto (443 por defecto).");
 $pr=stream_context_get_params($sk);fclose($sk);$cert=$pr['options']['ssl']['peer_certificate']??null;if(!$cert)throw new Aviso('El equipo no presentó ningún certificado');
 $pk=openssl_pkey_get_public($cert);$dt=$pk?openssl_pkey_get_details($pk):null;if(!$dt||empty($dt['key']))throw new Aviso('No se pudo leer la clave pública del certificado');
 $der=base64_decode(preg_replace('/-----[^-]+-----|\s+/','',$dt['key']));$inf=openssl_x509_parse($cert)?:[];
 return ['pin'=>base64_encode(hash('sha256',$der,true)),'huella'=>strtoupper(implode(':',str_split((string)openssl_x509_fingerprint($cert,'sha256'),2))),'asunto'=>$inf['name']??'','vence'=>isset($inf['validTo_time_t'])?date('Y-m-d',$inf['validTo_time_t']):''];}
function isapi($d,$path,$body=null){$h=curl_init(url_base($d).$path);curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>12,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_HTTPAUTH=>hauth(),CURLOPT_USERPWD=>$d['usuario'].':'.dec($d['clave'])]+tls_o($d));
 if($body!==null)curl_setopt_array($h,[CURLOPT_POST=>1,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>['Content-Type: application/xml']]);$b=curl_exec($h);$c=curl_getinfo($h,CURLINFO_HTTP_CODE);curl_close($h);return [$c,(string)$b];}
function dig($t){return str_pad(substr(preg_replace('/\D/','',(string)$t),0,14),14,'0');}
function iso($t){$d=dig($t);return substr($d,0,4).'-'.substr($d,4,2).'-'.substr($d,6,2).'T'.substr($d,8,2).':'.substr($d,10,2).':'.substr($d,12,2).'Z';}
function rts($t,$off=0){$d=dig($t);$ts=gmmktime((int)substr($d,8,2),(int)substr($d,10,2),(int)substr($d,12,2),(int)substr($d,4,2),(int)substr($d,6,2),(int)substr($d,0,4))+$off;return gmdate('Ymd\THis\Z',$ts);}
function hikvision_rtsp_play($d,$n,$a,$b){return 'rtsp://'.rawurlencode($d['usuario']).':'.rawurlencode((string)dec($d['clave'])).'@'.$d['host'].':'.($d['puerto_rtsp']?:554)."/Streaming/tracks/{$n}01?starttime=".rts($a,$o=(int)((float)aj('rtsp_offset_h',0)*3600)).'&endtime='.rts($b,$o);}
function hikvision_rtsp_url($d,$n,$hd){return 'rtsp://'.rawurlencode($d['usuario']).':'.rawurlencode((string)dec($d['clave'])).'@'.$d['host'].':'.($d['puerto_rtsp']?:554)."/Streaming/Channels/{$n}0".($hd?1:2);}
function vf_video($hd=false){
 $fps=(int)aj('rtsp_fps',6);
 $fps=max(3,min(8,$fps));
 $w=$hd?1280:960;$h=$hd?720:540;
 return 'fps='.$fps.',scale='.$w.':'.$h.',setsar=1';
}
function vf_playback(){
 $fps=(int)aj('rtsp_playback_fps',15);
 $fps=max(5,min(20,$fps));
 return 'fps='.$fps.',scale=1920:1080,setsar=1';
}

// ---- Audio + video en un solo flujo (MP4 fragmentado: H.264 + AAC) ----
// $vf=null  -> el video se copia tal cual (casi 0 % de CPU; requiere que el DVR emita H.264)
// $vf='...' -> el video se recodifica a H.264 aplicando ese filtro (usa CPU, funciona aunque el DVR emita H.265)
// El audio del DVR (G.711/AAC...) siempre se pasa a AAC mono 16 kHz, que todos los navegadores reproducen. Si el canal no trae audio, sale solo video.
function av_cmd($url,$vf=null,$g=25,$aud=true){
 $v=$vf===null?'-c:v copy':'-c:v libx264 -preset ultrafast -tune zerolatency -profile:v main -pix_fmt yuv420p -g '.(int)$g.' -keyint_min '.(int)$g.' -sc_threshold 0 -threads 1 -vf '.escapeshellarg($vf);
 return 'exec ffmpeg -loglevel quiet -rtsp_transport tcp -fflags +genpts+nobuffer -probesize 1000000 -analyzeduration 1500000 -i '.escapeshellarg($url).' -map 0:v:0 '.($aud?'-map "0:a:0?" ':'').$v.($aud?' -c:a aac -b:a 48k -ar 16000 -ac 1 -af aresample=async=1:first_pts=0':' -an').' -f mp4 -movflags frag_keyframe+empty_moov+default_base_moof pipe:1';}
function av_start($x,$hd,$copy,&$pp,$aud=true){$fps=max(3,min(8,(int)aj('rtsp_fps',6)));
 return proc_open(av_cmd(rtsp_url($x,$x['canal'],$hd),$copy?null:vf_video($hd),$fps*2,$aud),[1=>['pipe','w'],2=>['file','/dev/null','w']],$pp);}
function av_headers(){@ini_set('zlib.output_compression','0');if(function_exists('apache_setenv'))@apache_setenv('no-gzip','1');header('Content-Type: video/mp4');header('Cache-Control: no-store');header('X-Accel-Buffering: no');while(ob_get_level())ob_end_flush();}
function av_boxes(&$buf,$pipe){ // lee lo que haya en la salida de ffmpeg y devuelve las cajas MP4 completas [[tipo,bytes],...]; false = ffmpeg terminó
 $r=[$pipe];$w=null;$ex=null;$o=[];
 if(!stream_select($r,$w,$ex,1))return $o;
 $d=fread($pipe,262144);
 if($d===''||$d===false)return feof($pipe)?false:$o;
 $buf.=$d;
 while(strlen($buf)>=8){$n=unpack('N',$buf)[1];if($n<8||$n>67108864){$buf='';break;}if(strlen($buf)<$n)break;$o[]=[substr($buf,4,4),substr($buf,0,$n)];$buf=substr($buf,$n);}
 return $o;}
function av_feed(&$st,$bx){ // agrupa: ftyp+moov = cabecera ('i'); moof+mdat = fragmento ('f')
 $ev=[];
 foreach($bx as [$t,$b]){
  if($t==='ftyp'||$t==='moov'){$st['i'].=$b;if($t==='moov'){$ev[]=['i',$st['i']];$st['i']='';}}
  elseif($t==='moof'){$st['f']=$b;}
  elseif($t==='mdat'&&$st['f']!==''){$ev[]=['f',$st['f'].$b];$st['f']='';}}
 return $ev;}
function av_wait(&$pp,&$buf,&$st,$secs=14){ // espera la cabecera y el primer fragmento; null si no llega video
 $init='';$fr=[];$e=time()+$secs;
 while(time()<$e){$bx=av_boxes($buf,$pp[1]);if($bx===false)break;
  foreach(av_feed($st,$bx) as [$k,$b]){if($k==='i')$init=$b;else $fr[]=$b;}
  if($init!==''&&$fr)return [$init,$fr];}
 return null;}

function hikvision_snapshot($d,$n){$h=curl_init(url_base($d)."/ISAPI/Streaming/channels/{$n}01/picture");
 curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>8,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_HTTPAUTH=>hauth(),CURLOPT_USERPWD=>$d['usuario'].':'.dec($d['clave'])]+tls_o($d));
 $b=curl_exec($h);$c=curl_getinfo($h,CURLINFO_HTTP_CODE);curl_close($h);return [$c,(string)$b];}
function req($host,$port,$u,$p,$m,$path,$body=null,$ct='application/json',$to=15,$d=null){$h=curl_init($d?url_base($d).$path:"http://$host:$port$path");
 $o=[CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>$to,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_HTTPAUTH=>hauth(),CURLOPT_USERPWD=>"$u:$p"]+($d?tls_o($d):[]);
 if($m==='POST')$o[CURLOPT_POST]=1;else $o[CURLOPT_CUSTOMREQUEST]=$m; // Hikvision devuelve 404 si POST va como CUSTOMREQUEST
 if($body!==null){$o[CURLOPT_POSTFIELDS]=$body;$o[CURLOPT_HTTPHEADER]=["Content-Type: $ct"];}curl_setopt_array($h,$o);$b=(string)curl_exec($h);$c=curl_getinfo($h,CURLINFO_HTTP_CODE);$en=curl_errno($h);curl_close($h);
 if($en==90)throw new Aviso('El certificado HTTPS del equipo cambió (¿lo reemplazaron, o es otro equipo?). Revísalo y vuelve a pulsar «Confiar en el certificado».');
 return [$c,$b];}
function rd($d,$m,$path,$body=null,$ct='application/json',$to=15){[$c,$b]=req($d['ip'],$d['puerto']?:80,$d['usuario'],(string)dec($d['clave']),$m,$path,$body,$ct,$to,$d);if($c==0)throw new Exception('SIN_CONEXION con '.$d['ip'].(!empty($d['https'])?' (HTTPS: revisa el puerto 443 y el certificado)':''));return [$c,$b];}
function fd_err($c,$b){ // interpreta la respuesta del lector al enviar un rostro (puede ser HTTP 200 y aun así rechazarlo por calidad de imagen)
 $j=json_decode((string)$b,true);$sub=is_array($j)&&!empty($j['subStatusCode'])?' ('.$j['subStatusCode'].')':'';
 if($c!=200)return "HTTP $c$sub";
 if(is_array($j)&&isset($j['statusCode'])&&(int)$j['statusCode']!=1)return 'rechazado'.$sub.(!empty($j['statusString'])?': '.$j['statusString']:'');
 return null;}
function r_push($d,$p){ // persona + tarjeta + rostro + huellas en un lector
 $u=['UserInfo'=>['employeeNo'=>$p['codigo'],'name'=>$p['nombre'],'userType'=>'normal','Valid'=>['enable'=>true,'beginTime'=>'2020-01-01T00:00:00','endTime'=>'2037-12-31T23:59:59'],'doorRight'=>'1','RightPlan'=>[['doorNo'=>1,'planTemplateNo'=>'1']]]];
 if(array_key_exists('pin',$p)&&$p['pin']!==null)$u['UserInfo']['password']=$p['pin']===''?'':(string)dec($p['pin']); // código numérico de acceso (se guarda cifrado)
 $sinPuerta=($d['abre_puerta']??1)==0; // lector marcado como «no abre puerta»: identifica y registra la marcación, pero sin permiso de puerta
 if($sinPuerta){$u['UserInfo']['doorRight']='';unset($u['UserInfo']['RightPlan']);}
 $env=function($u)use($d){[$c]=rd($d,'POST','/ISAPI/AccessControl/UserInfo/Record?format=json',json_encode($u));if($c!=200)[$c]=rd($d,'PUT','/ISAPI/AccessControl/UserInfo/Modify?format=json',json_encode($u));return $c;};
 $c=$env($u);
 if($c!=200&&$sinPuerta){unset($u['UserInfo']['doorRight']);$c=$env($u);}
 if($c!=200)throw new Exception("persona HTTP $c");
 foreach(($p['tarjetas']??(!empty($p['tarjeta'])?[['numero'=>$p['tarjeta']]]:[])) as $tj){$k=['CardInfo'=>['employeeNo'=>$p['codigo'],'cardNo'=>(string)$tj['numero'],'cardType'=>'normalCard']];
  [$c]=rd($d,'POST','/ISAPI/AccessControl/CardInfo/Record?format=json',json_encode($k));if($c!=200){[$c]=rd($d,'PUT','/ISAPI/AccessControl/CardInfo/Modify?format=json',json_encode($k));if($c!=200)throw new Exception("tarjeta $tj[numero] HTTP $c");}}
 if(!empty($p['foto'])){$bd='b'.bin2hex(random_bytes(6));
  $mp="--$bd\r\nContent-Disposition: form-data; name=\"FaceDataRecord\"\r\nContent-Type: application/json\r\n\r\n".json_encode(['faceLibType'=>'blackFD','FDID'=>'1','FPID'=>$p['codigo']])."\r\n--$bd\r\nContent-Disposition: form-data; name=\"FaceImage\"; filename=\"f.jpg\"\r\nContent-Type: image/jpeg\r\n\r\n".base64_decode($p['foto'])."\r\n--$bd--\r\n";
  [$c,$bb]=rd($d,'POST','/ISAPI/Intelligent/FDLib/FaceDataRecord?format=json',$mp,"multipart/form-data; boundary=$bd",30);
  if(fd_err($c,$bb)){[$c,$bb]=rd($d,'PUT','/ISAPI/Intelligent/FDLib/FDSetUp?format=json',$mp,"multipart/form-data; boundary=$bd",30);if($e2=fd_err($c,$bb))throw new Exception("rostro $e2");}}
 foreach($p['huellas']??[] as $f){[$c]=rd($d,'POST','/ISAPI/AccessControl/FingerPrintDownload?format=json',json_encode(['FingerPrintCfg'=>['employeeNo'=>$p['codigo'],'enableCardReader'=>[1],'fingerPrintID'=>(int)$f['dedo'],'fingerType'=>'normalFP','fingerData'=>$f['datos']]]));if($c!=200)throw new Exception("huella HTTP $c");}}
function r_delcard($d,$no){[$c]=rd($d,'PUT','/ISAPI/AccessControl/CardInfo/Delete?format=json',json_encode(['CardInfoDelCond'=>['CardNoList'=>[['cardNo'=>(string)$no]]]]));if($c!=200&&$c!=400)throw new Exception("quitar tarjeta HTTP $c");}
function r_del($d,$cod){[$c]=rd($d,'PUT','/ISAPI/AccessControl/UserInfoDetail/Delete?format=json',json_encode(['UserInfoDetail'=>['mode'=>'byEmployeeNo','EmployeeNoList'=>[['employeeNo'=>(string)$cod]]]]));if($c!=200&&$c!=400)throw new Exception("borrar HTTP $c");}
function tarjetas_de($pid){return q("SELECT numero,tecnologia FROM tarjetas WHERE persona_id=? ORDER BY id",[$pid])->fetchAll();}
function tarjetas_guardar($pid,$lista){ // guarda las tarjetas/tags de una persona (cualquier tecnología: 13,56 MHz Mifare/NFC, 125 kHz EM/HID...) y devuelve las que se quitaron
 $nuevas=[];
 foreach($lista as $t){$n=preg_replace('/\s+/','',(string)($t['numero']??''));if($n==='')continue;
  if(!preg_match('/^\d{1,20}$/',$n))throw new Exception("Tarjeta «$n» inválida: debe ser un número de hasta 20 dígitos");
  $tec=preg_match('/^[a-z0-9]{2,12}$/',(string)($t['tecnologia']??''))?(string)$t['tecnologia']:'mifare';
  $o=q("SELECT p.nombre FROM tarjetas t JOIN personas p ON p.id=t.persona_id WHERE t.numero=? AND t.persona_id<>?",[$n,$pid])->fetch();
  if($o)throw new Exception("La tarjeta $n ya está asignada a ".$o['nombre']);
  $nuevas[$n]=$tec;}
 $viejas=array_map('strval',array_column(tarjetas_de($pid),'numero'));
 q("DELETE FROM tarjetas WHERE persona_id=?",[$pid]);
 foreach($nuevas as $n=>$tec){q("INSERT INTO tarjetas(persona_id,numero,tecnologia) VALUES(?,?,?)",[$pid,(string)$n,$tec]);q("DELETE FROM cola WHERE accion='delcard' AND codigo=?",[(string)$n]);}
 q("UPDATE personas SET tarjeta=? WHERE id=?",[(string)(array_key_first($nuevas)??''),$pid]);
 return array_values(array_diff($viejas,array_map('strval',array_keys($nuevas))));}
function encolar($pid){$p=q("SELECT * FROM personas WHERE id=?",[$pid])->fetch();if(!$p)return;
 $sedes=q("SELECT sede_id FROM persona_sede WHERE persona_id=?",[$pid])->fetchAll(PDO::FETCH_COLUMN);
 foreach(q("SELECT id,sede_id FROM dispositivos WHERE ip<>''")->fetchAll() as $d){
  $push=$p['activo']&&($p['todas']||in_array($d['sede_id'],$sedes));$a=$push?'push':'del';
  q("DELETE FROM cola WHERE dispositivo_id=? AND codigo=? AND accion=?",[$d['id'],$p['codigo'],$push?'del':'push']);
  q("INSERT INTO cola(dispositivo_id,persona_id,codigo,accion) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE intentos=0,error=NULL",[$d['id'],$pid,$p['codigo'],$a]);}}
function procesar_cola(){$ok=0;$er=0;$caido=[];
 foreach(q("SELECT c.id,c.accion,c.codigo,c.persona_id,c.dispositivo_id,d.ip,d.puerto,d.usuario,d.clave,d.abre_puerta,d.https,d.cert_pin,d.marca,d.modelo,d.protocolo,d.serial,d.perfil_json FROM cola c JOIN dispositivos d ON d.id=c.dispositivo_id WHERE c.intentos<10 ORDER BY c.id LIMIT 300")->fetchAll() as $c){
  if(isset($caido[$c['dispositivo_id']]))continue;
  try{
   if($c['accion']=='push'){
    $p=q("SELECT * FROM personas WHERE id=?",[$c['persona_id']])->fetch();
    if($p){$p['huellas']=q("SELECT dedo,datos FROM huellas WHERE persona_id=?",[$p['id']])->fetchAll();$p['tarjetas']=tarjetas_de($p['id']);driver_reader_push($c,$p);}
   }elseif($c['accion']=='delcard')driver_reader_delcard($c,$c['codigo']);
   else driver_reader_del($c,$c['codigo']);
   q("DELETE FROM cola WHERE id=?",[$c['id']]);$ok++;}
  catch(Throwable $e){$er++;$m=substr($e->getMessage(),0,190);
   if(strpos($m,'SIN_CONEXION')===0){$caido[$c['dispositivo_id']]=1;q("UPDATE cola SET error=? WHERE id=?",[$m,$c['id']]);}else q("UPDATE cola SET intentos=intentos+1,error=? WHERE id=?",[$m,$c['id']]);}}
 return ['enviadas'=>$ok,'fallidas'=>$er];}
function sync($desde=null,$solo=0){
  $lk=cupo('sync',1);
  if(!$lk)return ['nuevas'=>0,'errores'=>['Ya hay una sincronización en curso.'],'ocupado'=>true];
  try{return sync_run($desde,$solo);}
  finally{@flock($lk,LOCK_UN);@fclose($lk);}
}
function sync_run($desde=null,$solo=0){$n=0;$err=[];
 foreach(q("SELECT * FROM dispositivos WHERE ip<>''".($solo?" AND id=".(int)$solo:""))->fetchAll() as $d){
  if(device_driver('lectores',$d)!=='hikvision'){
   try{$r=driver_reader_sync($d,$desde);$n+=(int)($r['nuevas']??0);foreach(($r['errores']??[]) as $e)$err[]=$e;q("UPDATE dispositivos SET ultimo_ok=NOW(),ultimo_error=NULL WHERE id=?",[$d['id']]);}
   catch(Throwable $e){$err[]="$d[nombre]: ".$e->getMessage();q("UPDATE dispositivos SET ultimo_error=? WHERE id=?",[substr($e->getMessage(),0,190),$d['id']]);}
   continue;
  }
  $t=q("SELECT MAX(ts) FROM marcaciones WHERE dispositivo_id=?",[$d['id']])->fetchColumn();
  $ini=date('c',$desde?strtotime($desde):($t?strtotime($t)-60:strtotime('-1 day')));$pos=0;$bad=0;
  try{$tlo=tls_o($d);}catch(Throwable $e){$err[]="$d[nombre]: ".$e->getMessage();q("UPDATE dispositivos SET ultimo_error=? WHERE id=?",[substr($e->getMessage(),0,190),$d['id']]);continue;}
  do{$ch=curl_init(url_base($d)."/ISAPI/AccessControl/AcsEvent?format=json");
   curl_setopt_array($ch,[CURLOPT_POST=>1,CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_HTTPAUTH=>hauth(),CURLOPT_USERPWD=>$d['usuario'].':'.dec($d['clave']),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
    CURLOPT_POSTFIELDS=>json_encode(['AcsEventCond'=>['searchID'=>'s','searchResultPosition'=>$pos,'maxResults'=>30,'major'=>5,'minor'=>0,'startTime'=>$ini,'endTime'=>date('c')]])]);curl_setopt_array($ch,$tlo);
   $r=json_decode(curl_exec($ch),true);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
   if($code!=200){$bad=1;$err[]="$d[nombre]: ".($code?"HTTP $code":'sin conexión');q("UPDATE dispositivos SET ultimo_error=? WHERE id=?",[$code?"HTTP $code":'Sin conexión',$d['id']]);break;}
   $l=$r['AcsEvent']['InfoList']??[];
   foreach($l as $e){if(empty($e['employeeNoString']))continue;$nm=$e['name']??'';
    $n+=q("INSERT IGNORE INTO marcaciones(dispositivo_id,serial,persona_codigo,nombre,ts) VALUES(?,?,?,?,?)",[$d['id'],$e['serialNo'],$e['employeeNoString'],$nm,date('Y-m-d H:i:s',strtotime($e['time']))])->rowCount();
    q("INSERT IGNORE INTO personas(codigo,nombre) VALUES(?,?)",[$e['employeeNoString'],$nm]);}
   $pos+=count($l);
   if(defined('SYNC_JOB'))sync_job_progress($n,$err);
  }while(count($l)==30&&($r['AcsEvent']['responseStatusStrg']??'')=='MORE');
  if(!$bad)q("UPDATE dispositivos SET ultimo_ok=NOW(),ultimo_error=NULL WHERE id=?",[$d['id']]);}
 setaj('last_sync',time());$cq=procesar_cola();return ['nuevas'=>$n,'errores'=>$err,'cola'=>$cq];}

// ---- Test de velocidad de la conexión a internet DEL SERVIDOR (no la del navegador de quien lo pide) ----
