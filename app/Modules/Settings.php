<?php
// Módulo de endpoints: Settings
function api_settings($a,$in,$adm){ switch($a){
 case 'cfg':$c=cfg();$o=['ajustes'=>array_merge(['empresa'=>'Mi Empresa','jornada_horas'=>'8','minimo_seg'=>'120','turno_inicio'=>'07:00','turno_fin'=>'17:00','margen_min'=>'120','rtsp_flujo'=>'secundario','rtsp_fps'=>'6','av_video'=>'copy','http_auth'=>'digest'],$c['aj']??[]),
  'db'=>isset($c['db'])?['host'=>$c['db']['host'],'name'=>$c['db']['name'],'user'=>$c['db']['user']]:null,'usuarios'=>array_map(fn($u)=>['usuario'=>$u['usuario'],'rol'=>$u['rol'],'cambiar'=>!empty($u['cambiar']),'permisos'=>$u['permisos']??null,'camaras'=>$u['camaras']??null,'sedes'=>$u['sedes']??null],$c['usuarios']),'permisos_cat'=>PERMISOS,'permisos_def'=>PERM_DEF,'marcas'=>device_brands()];
  if($o['db']){try{if(aj('schema')!='10'){tablas();setaj('schema','10');}
   $o['sedes']=q("SELECT id,nombre FROM sedes ORDER BY id")->fetchAll();$o['lectores']=q("SELECT d.id,d.sede_id,d.nombre,d.ip,d.usuario,d.puerto,d.puerto_sdk,d.abre_puerta,d.https,(d.cert_pin IS NOT NULL AND d.cert_pin<>'') cert_ok,d.ultimo_ok,d.ultimo_error,d.marca,d.modelo,d.protocolo,d.serial,d.perfil_json,(SELECT COUNT(*) FROM cola c WHERE c.dispositivo_id=d.id) pend FROM dispositivos d ORDER BY d.id")->fetchAll();
   $o['dvrs']=q("SELECT id,nombre,host,puerto,puerto_rtsp,modo,usuario,canales,https,marca,modelo,protocolo,serial,perfil_json,(cert_pin IS NOT NULL AND cert_pin<>'') cert_ok FROM dvrs ORDER BY id")->fetchAll();$o['camaras']=q("SELECT id,dvr_id,canal,nombre FROM camaras ORDER BY dvr_id,canal")->fetchAll();
   $o['personas']=q("SELECT p.codigo,p.nombre,p.todas,(SELECT GROUP_CONCAT(sede_id) FROM persona_sede WHERE persona_id=p.id) sedes FROM personas p ORDER BY nombre")->fetchAll();}catch(Throwable $e){$o['dberr']=$e->getMessage();}}
  out($o);
 case 'db':$pw=(string)($in['pass']??'');$n=['host'=>trim((string)($in['host']??'')),'name'=>trim((string)($in['name']??'')),'user'=>trim((string)($in['user']??'')),'pass'=>$pw!==''?$pw:(cfg()['db']['pass']??'')];conn($n);
  $res=cfg_mut(function($c)use($n){$c['db']=$n;return $c;});if($res===false)out(['error'=>'No se pudo guardar la configuración de la base de datos'],500);
  tablas();setaj('schema','10');out(['ok'=>1]);
 case 'ajustes':$res=cfg_mut(function($c)use($in){foreach(['empresa','nit','direccion','telefono','jornada_horas','minimo_seg','turno_inicio','turno_fin','margen_min','rtsp_offset_h','rtsp_flujo','rtsp_fps','av_video','nfc_orden','http_auth'] as $k)if(isset($in[$k]))$c['aj'][$k]=$in[$k];return $c;});
  if($res===false)out(['error'=>'No se pudo guardar la configuración'],500);out(['ok'=>1]);
 case 'sede_save':$nm=trim($in['nombre']);if($nm==='')out(['error'=>'Nombre requerido'],400);
  if(!empty($in['id']))q("UPDATE sedes SET nombre=? WHERE id=?",[$nm,$in['id']]);else q("INSERT INTO sedes(nombre) VALUES(?)",[$nm]);out(['ok'=>1]);
 case 'sede_del':$id=(int)$in['id'];foreach(q("SELECT id FROM dispositivos WHERE sede_id=?",[$id])->fetchAll(PDO::FETCH_COLUMN) as $dv)q("DELETE FROM marcaciones WHERE dispositivo_id=?",[$dv]);
  q("DELETE FROM dispositivos WHERE sede_id=?",[$id]);q("DELETE FROM persona_sede WHERE sede_id=?",[$id]);q("DELETE FROM sedes WHERE id=?",[$id]);out(['ok'=>1]);
 case 'diag':$ld=function_exists('sys_getloadavg')?sys_getloadavg():[0,0,0];$ps=trim((string)@shell_exec('ps -C ffmpeg -o pcpu= 2>/dev/null'));$cp=$ps===''?[]:array_map('floatval',preg_split('/\s+/',$ps));
  out(['carga'=>array_map(fn($z)=>round($z,2),$ld),'ffmpeg'=>count($cp),'cpu_ffmpeg'=>round(array_sum($cp),1),'nucleos'=>max(1,(int)@shell_exec('nproc 2>/dev/null'))]);
 case 'ruta_mover':$v=ruta_validar($in['ruta']??'',!empty($in['forzar']));
  if($v['err'])out(['error'=>$v['err'],'dentro_web'=>$v['web']],$v['web']?409:400);
  $o=dd();$n=$v['dir'];if(realpath($o)===$n)out(['error'=>'Ya estás usando esa carpeta'],400);
  foreach(['config.json','secret.key','logo.png'] as $f)if(is_file("$o/$f")){if(!@copy("$o/$f","$n/$f"))out(['error'=>"No se pudo copiar $f a la nueva carpeta"],500);@chmod("$n/$f",0600);}
  if(!is_file("$n/config.json")||!is_file("$n/secret.key"))out(['error'=>'La copia no quedó completa; no se cambió nada'],500);
  if(!ruta_guardar($n))out(['error'=>'No se pudo escribir ruta_datos.php en la carpeta del sitio (los datos se copiaron, pero se sigue usando la carpeta anterior)'],500);
  dd(true);foreach(['config.json','secret.key','logo.png'] as $f)@unlink("$o/$f"); // se borran los originales para que no queden expuestos
  out(['ok'=>1,'ruta'=>$n,'riesgo'=>ruta_en_web($n)]);
 case 'cert_confiar': // fija el certificado HTTPS de un lector o DVR: primero se muestra, luego (confirmado) se guarda
  $tb=($in['tipo']??'')=='dvr'?'dvrs':'dispositivos';$cn=$tb=='dvrs'?'host':'ip';
  $r=q("SELECT * FROM $tb WHERE id=?",[(int)($in['id']??0)])->fetch();if(!$r||trim((string)$r[$cn])==='')out(['error'=>'Equipo no encontrado o sin IP (guarda primero sus datos)'],404);
  $pt=(int)$r['puerto'];if($pt==0||$pt==80)$pt=443;
  $c=cert_leer(trim((string)$r[$cn]),$pt);
  if(!empty($in['guardar'])){if(!hash_equals($c['pin'],(string)($in['pin']??'')))out(['error'=>'El certificado cambió mientras lo confirmabas: vuelve a intentarlo'],409);
   q("UPDATE $tb SET cert_pin=? WHERE id=?",[$c['pin'],$r['id']]);audit('cert_confiar',$tb.' id='.$r['id'].' '.$c['huella']);out(['ok'=>1]);}
  out($c);
 case 'speedtest': // mide la conexión del SERVIDOR; el navegador solo dispara la prueba y muestra el resultado
  session_write_close();set_time_limit(150);
  $cp=cupo('speed',1);if(!$cp)out(['error'=>'Ya hay una prueba de velocidad en curso. Espera a que termine.'],429);
  $r=speed_run();
  q("INSERT INTO speedtests(ts,metodo,descarga,subida,latencia,jitter,servidor,isp,ip) VALUES(NOW(),?,?,?,?,?,?,?,?)",[$r['metodo'],$r['descarga'],$r['subida'],$r['latencia'],$r['jitter']??null,substr((string)($r['servidor']??''),0,160),substr((string)($r['isp']??''),0,80),substr((string)($r['ip']??''),0,45)]);
  if(random_int(1,20)==1)q("DELETE FROM speedtests WHERE ts<DATE_SUB(NOW(),INTERVAL 365 DAY)");
  out($r);
 case 'speedtest_hist':$sc=speed_cli();out(['metodo'=>$sc['tipo']=='ookla'?'Ookla Speedtest CLI':($sc['tipo']?'speedtest-cli':'Cloudflare (respaldo: no hay CLI de Speedtest instalado)'),'historial'=>q("SELECT ts,metodo,descarga,subida,latencia,jitter,servidor,isp,ip FROM speedtests ORDER BY id DESC LIMIT 20")->fetchAll()]);
 case 'auditoria':out(q("SELECT ts,usuario,ip,accion,detalle FROM auditoria ORDER BY id DESC LIMIT 300")->fetchAll());
 case 'lector_save':
  set_time_limit(300);
  $id=(int)($in['id']??0);
  $old=$id?q("SELECT * FROM dispositivos WHERE id=?",[$id])->fetch():null;
  $marca=strtolower(trim((string)($in['marca']??($old['marca']??'hikvision'))));
  $bd=device_brand('lectores',$marca);
  if(!$bd)out(['error'=>'Marca de lector no válida'],400);
  $modelo=trim((string)($in['modelo']??($old['modelo']??'')));
  $protocolo=(string)($bd['protocolo']??'isapi');
  $serial=trim((string)($in['serial']??($old['serial']??'')));
  $perfil=device_profile_save($in);if($perfil===null&&$old&&$marca===device_marca($old))$perfil=$old['perfil_json']??null;
  $cl=($in['clave']??'')!==''?enc((string)$in['clave']):null;
  $ab=array_key_exists('abre',$in)?(int)!empty($in['abre']):(array_key_exists('abre_puerta',$in)?(int)!empty($in['abre_puerta']):(int)($old['abre_puerta']??1));
  $hs=array_key_exists('https',$in)?(int)!empty($in['https']):(int)($old['https']??0);
  $sede=(int)($in['sede_id']??0);$nombre=trim((string)($in['nombre']??''));$ip=trim((string)($in['ip']??''));$usuario=trim((string)($in['usuario']??''))?:'admin';
  $puerto=(int)($in['puerto']??0)?:80;$sdk=(int)($in['sdk']??$in['puerto_sdk']??0)?:((int)($old['puerto_sdk']??0)?:8000);$cq=null;
  if($old){
    q("UPDATE dispositivos SET sede_id=?,nombre=?,ip=?,usuario=?,puerto=?,puerto_sdk=?,abre_puerta=?,https=?,marca=?,modelo=?,protocolo=?,serial=?,perfil_json=?".($cl?",clave=?":"")." WHERE id=?",array_merge([$sede,$nombre,$ip,$usuario,$puerto,$sdk,$ab,$hs,$marca,$modelo,$protocolo,$serial,$perfil],$cl?[$cl]:[],[$id]));
    if(trim($ip)!==(string)$old['ip']||(int)$old['https']!==$hs||$marca!==device_marca($old))q("UPDATE dispositivos SET cert_pin=NULL WHERE id=?",[$id]);
    if((int)$old['abre_puerta']!==$ab&&$ip!==''){
      foreach(q("SELECT id,codigo FROM personas WHERE activo=1 AND (todas=1 OR EXISTS(SELECT 1 FROM persona_sede x WHERE x.persona_id=personas.id AND x.sede_id=?))",[$sede])->fetchAll() as $pp)q("INSERT INTO cola(dispositivo_id,persona_id,codigo,accion) VALUES(?,?,?,'push') ON DUPLICATE KEY UPDATE intentos=0,error=NULL",[$id,$pp['id'],$pp['codigo']]);
      $cq=procesar_cola();
    }
  }else{
    q("INSERT INTO dispositivos(sede_id,nombre,ip,usuario,clave,puerto,puerto_sdk,abre_puerta,https,marca,modelo,protocolo,serial,perfil_json) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)",[$sede,$nombre,$ip,$usuario,$cl??'',$puerto,$sdk,$ab,$hs,$marca,$modelo,$protocolo,$serial,$perfil]);
  }
  out(['ok'=>1,'cola'=>$cq]);
case 'lector_del':q("DELETE FROM marcaciones WHERE dispositivo_id=?",[$in['id']]);q("DELETE FROM dispositivos WHERE id=?",[$in['id']]);out(['ok'=>1]);
 case 'dvr_save':
  $id=(int)($in['id']??0);
  $old=$id?q("SELECT * FROM dvrs WHERE id=?",[$id])->fetch():null;
  $marca=strtolower(trim((string)($in['marca']??($old['marca']??'hikvision'))));
  $bd=device_brand('dvrs',$marca);
  if(!$bd)out(['error'=>'Marca de DVR no válida'],400);
  $modelo=trim((string)($in['modelo']??($old['modelo']??'')));
  $protocolo=(string)($bd['protocolo']??'isapi');
  $serial=trim((string)($in['serial']??($old['serial']??'')));
  $perfil=device_profile_save($in);if($perfil===null&&$old&&$marca===device_marca($old))$perfil=$old['perfil_json']??null;
  $cl=($in['clave']??'')!==''?enc((string)$in['clave']):null;
  $n=max(1,min(64,(int)($in['canales']??4)));$pt=(int)($in['puerto']??0)?:80;$pr=(int)($in['rtsp']??$in['puerto_rtsp']??0)?:554;
  $md=($in['modo']??'rtsp')=='http'?'http':'rtsp';$nombre=trim((string)($in['nombre']??''));$host=trim((string)($in['host']??''));$usuario=trim((string)($in['usuario']??''))?:'admin';
  $hs=array_key_exists('https',$in)?(int)!empty($in['https']):(int)($old['https']??0);
  if($old){
    q("UPDATE dvrs SET nombre=?,host=?,puerto=?,usuario=?,canales=?,puerto_rtsp=?,modo=?,marca=?,modelo=?,protocolo=?,serial=?,perfil_json=?,https=?".($cl?",clave=?":"")." WHERE id=?",array_merge([$nombre,$host,$pt,$usuario,$n,$pr,$md,$marca,$modelo,$protocolo,$serial,$perfil,$hs],$cl?[$cl]:[],[$id]));
    if(trim($host)!==(string)$old['host']||(int)$old['https']!==$hs||$marca!==device_marca($old))q("UPDATE dvrs SET cert_pin=NULL WHERE id=?",[$id]);
  }else{
    q("INSERT INTO dvrs(nombre,host,puerto,usuario,clave,canales,puerto_rtsp,modo,marca,modelo,protocolo,serial,perfil_json,https) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)",[$nombre,$host,$pt,$usuario,$cl??'',$n,$pr,$md,$marca,$modelo,$protocolo,$serial,$perfil,$hs]);
    $id=(int)db()->lastInsertId();
  }
  for($i=1;$i<=$n;$i++)q("INSERT IGNORE INTO camaras(dvr_id,canal,nombre) VALUES(?,?,?)",[$id,$i,"Cámara $i"]);q("DELETE FROM camaras WHERE dvr_id=? AND canal>?",[$id,$n]);out(['ok'=>1]);
case 'dvr_del':q("DELETE FROM camaras WHERE dvr_id=?",[$in['id']]);q("DELETE FROM dvrs WHERE id=?",[$in['id']]);out(['ok'=>1]);
 case 'cam_save':q("UPDATE camaras SET nombre=? WHERE id=?",[$in['nombre'],$in['id']]);out(['ok'=>1]);
 case 'dvr_test':$dv=q("SELECT * FROM dvrs WHERE id=?",[$in['id']])->fetch();if(!$dv)out(['ok'=>false,'http'=>0,'msg'=>'DVR no encontrado'],404);if(!clave_ok($dv))out(['ok'=>false,'http'=>0,'msg'=>'Este DVR no tiene clave guardada (o no se pudo descifrar). Escríbela en Configuración y pulsa Guardar.']);
  if(device_driver('dvrs',$dv)!=='hikvision'){[$c,$b]=driver_dvr_test($dv);out(['ok'=>$c==200,'http'=>$c,'msg'=>$c==200?'Conexión correcta':('El equipo respondió HTTP '.$c.'. Revisa IP, puerto, usuario y clave.')]);}
  if(($dv['modo']??'rtsp')=='rtsp'){if(!trim((string)@shell_exec('command -v ffmpeg')))out(['ok'=>false,'http'=>0,'msg'=>'ffmpeg no está instalado en el servidor: es necesario para el modo RTSP.']);
   $hd=aj('rtsp_flujo','secundario')=='principal';
   $o=(string)@shell_exec('timeout 15 ffmpeg -loglevel quiet -rtsp_transport tcp -i '.escapeshellarg(rtsp_url($dv,1,$hd)).' -frames:v 1 -f image2pipe -c:v mjpeg - 2>/dev/null');
   out(['ok'=>strlen($o)>1000,'http'=>0,'msg'=>strlen($o)>1000?null:'No se recibió video por RTSP: revisa IP, puerto RTSP (554), usuario y clave. Varios intentos fallidos bloquean la cuenta del DVR unos 30 minutos.']);}
  [$c,$b]=snap($dv,1);out(['ok'=>$c==200&&strlen($b)>100,'http'=>$c,'msg'=>$c==401?'El DVR rechazó el usuario o la clave (HTTP 401). Revisa los datos: varios intentos fallidos bloquean la cuenta del DVR unos 30 minutos.':($c==0?'No se pudo conectar con el DVR: revisa IP y puerto.':null)]);
 case 'dvr_audio':session_write_close(); // ¿el canal del DVR está enviando audio por RTSP? (si no lo envía, ningún código del servidor puede inventarlo)
  $dv=q("SELECT * FROM dvrs WHERE id=?",[(int)$in['id']])->fetch();if(!$dv||!clave_ok($dv))out(['ok'=>false,'msg'=>'Este DVR no tiene clave guardada: escríbela en Configuración y pulsa Guardar.']);
  if(!trim((string)@shell_exec('command -v ffmpeg')))out(['ok'=>false,'msg'=>'ffmpeg no está instalado en el servidor.']);
  $cn=max(1,min(64,(int)($in['canal']??1)));$hd=aj('rtsp_flujo','secundario')=='principal';
  $o=(string)@shell_exec('timeout 25 ffmpeg -hide_banner -rtsp_transport tcp -i '.escapeshellarg(rtsp_url($dv,$cn,$hd)).' -t 1 -f null - 2>&1');
  $vi=preg_match('/Stream #\d+:\d+(?:\([^)]*\))?: Video: ([^\n]+)/',$o,$mv)?$mv[1]:null;$au=preg_match('/Stream #\d+:\d+(?:\([^)]*\))?: Audio: ([^\n]+)/',$o,$ma)?$ma[1]:null;
  if(!$vi&&!$au)out(['ok'=>false,'msg'=>'No hubo respuesta RTSP del DVR en el canal '.$cn.': revisa IP, puerto RTSP, usuario y clave.']);
  $vt=$vi?(preg_match('/^(\w+)/',$vi,$m1)?$m1[1]:'?').(preg_match('/(\d{3,4}x\d{3,4})/',$vi,$m2)?' '.$m2[1]:''):'sin video';
  $hv=$vi&&preg_match('/^(hevc|h265)/i',$vi);
  out(['ok'=>(bool)$au,'msg'=>"Canal $cn (".($hd?'flujo principal':'subflujo')."):\nVideo: $vt".($hv?"\n⚠ El DVR emite H.265: en Configuración pon «Video con audio» en «Transcodificar a H.264»":'')."\nAudio: ".($au?substr(trim($au),0,70)." ✔":"NO LLEGA AUDIO.\nActívalo en el DVR (Configuración → Video/Audio del canal): pon el tipo de flujo en «Video y Audio» en flujo principal y subflujo, y comprueba que la cámara tenga micrófono.")]);
 case 'logo':$lf=$_FILES['f']??null;if(!$lf||($lf['error']??1)!==UPLOAD_ERR_OK||$lf['size']>=1e6)out(['error'=>'Sube un PNG de menos de 1 MB'],400);
  $gi=@getimagesize($lf['tmp_name']);if(!$gi||$gi[2]!==IMAGETYPE_PNG)out(['error'=>'El archivo no es un PNG válido'],400);
  if(!move_uploaded_file($lf['tmp_name'],dd().'/logo.png'))out(['error'=>'No se pudo guardar el logotipo: revisa los permisos de la carpeta de datos'],500);out(['ok'=>1]);
 case 'logoimg':header('Content-Type: image/png');readfile(dd().'/logo.png');exit; }}
