<?php
// Módulo de endpoints: Media
function api_media($a,$in,$adm){ switch($a){
 case 'rec_search':session_write_close();$x=q("SELECT d.*,c.canal FROM camaras c JOIN dvrs d ON d.id=c.dvr_id WHERE c.id=?",[(int)$in['id']])->fetch();if(!$x||!cam_ok($in['id']??0))out(['error'=>'no existe'],404);
  if(device_driver('dvrs',$x)!=='hikvision')out([]); // búsqueda no implementada para este driver; el rango directo sí funciona
  if(!clave_ok($x))out(['error'=>'Este DVR no tiene clave guardada'],400);
  $xml='<?xml version="1.0" encoding="UTF-8"?><CMSearchDescription><searchID>'.bin2hex(random_bytes(8)).'</searchID><trackIDList><trackID>'.$x['canal'].'01</trackID></trackIDList><timeSpanList><timeSpan><startTime>'.iso($in['ini']).'</startTime><endTime>'.iso($in['fin']).'</endTime></timeSpan></timeSpanList><maxResults>100</maxResults><searchResultPostion>0</searchResultPostion><metadataList><metadataDescriptor>//recordType.meta.std-cgi.com</metadataDescriptor></metadataList></CMSearchDescription>';
  [$c,$b]=isapi($x,'/ISAPI/ContentMgmt/search',$xml);if($c!=200)out(['error'=>$c==401?'El DVR rechazó el usuario o la clave (HTTP 401)':($c==0?'No hay conexión HTTP con el DVR (puerto '.($x['puerto']?:80).'): la búsqueda usa ese puerto. Puedes reproducir un rango directamente con "Reproducir rango".':"El DVR respondió HTTP $c")],502);
  preg_match_all('/<startTime>([^<]+)<\/startTime>\s*<endTime>([^<]+)<\/endTime>/',$b,$m,PREG_SET_ORDER);out(array_map(fn($z)=>['ini'=>$z[1],'fin'=>$z[2]],$m));
 case 'av_live': // DIRECTO con audio: un solo flujo MP4 (video+audio sincronizados). Una sola conexión al DVR por cámara (la "líder"); las demás pestañas leen sus fragmentos.
  session_write_close();set_time_limit(0);ignore_user_abort(false);@ini_set('display_errors','0');
  $x=q("SELECT d.*,c.canal FROM camaras c JOIN dvrs d ON d.id=c.dvr_id WHERE c.id=?",[(int)($_GET['id']??0)])->fetch();if(!$x||!cam_ok($_GET['id']??0)){http_response_code(404);exit;}
  if(!clave_ok($x)){http_response_code(400);echo 'Este DVR no tiene clave guardada: escríbela en Configuración y pulsa Guardar.';exit;}
  if(($x['modo']??'rtsp')!='rtsp'){http_response_code(409);echo 'El audio solo está disponible con el DVR en modo RTSP.';exit;}
  if(!trim((string)@shell_exec('command -v ffmpeg'))){http_response_code(501);echo 'ffmpeg no está instalado en el servidor (necesario para audio y video).';exit;}
  $hd=aj('rtsp_flujo','secundario')=='principal';$copy=aj('av_video','copy')!='h264';
  $key=(@is_writable('/dev/shm')?'/dev/shm':sys_get_temp_dir())."/avrelay_{$x['id']}_{$x['canal']}".($hd?'_hd':'_sd').($copy?'_c':'_t');
  $lk=fopen("$key.lock",'c');$lead=false;$t0=time();$pr=null;$pp=[];$buf='';$st=['i'=>'','f'=>''];$N=0;
  while(true){clearstatcache(); // ser la líder o engancharse al relay que ya está emitiendo
   if(flock($lk,LOCK_EX|LOCK_NB)){$lead=true;break;}
   if(is_file("$key.seq")&&is_file("$key.init")&&time()-filemtime("$key.seq")<6)break;
   if(time()-$t0>20){http_response_code(504);echo 'Aún no hay video: la conexión principal de esta cámara no responde.';exit;}
   usleep(150000);}
  $pub=function($f)use($key,&$N){$N++;$s=$key.'.'.($N%8).'.m4s';file_put_contents("$s.t",$f);rename("$s.t",$s);file_put_contents("$key.sq",(string)$N);rename("$key.sq","$key.seq");};
  if($lead){foreach(['seq','init'] as $e)@unlink("$key.$e");
   $pr=av_start($x,$hd,$copy,$pp);$w=is_resource($pr)?av_wait($pp,$buf,$st,8):null;
   if(!$w){if(is_resource($pr)){@proc_terminate($pr);@proc_close($pr);}$buf='';$st=['i'=>'','f'=>''];$pr=av_start($x,$hd,$copy,$pp,false);$w=is_resource($pr)?av_wait($pp,$buf,$st,14):null;} // AUTOMÁTICO: cámara sin audio -> solo video
   if(!$w){if(is_resource($pr))@proc_terminate($pr);http_response_code(502);echo 'No se recibió video por RTSP: revisa IP, puerto RTSP, usuario y clave del DVR.';exit;}
   file_put_contents("$key.init.t",$w[0]);rename("$key.init.t","$key.init");
   av_headers();echo $w[0];foreach($w[1] as $f){$pub($f);echo $f;}flush();}
  else{$ini=@file_get_contents("$key.init");if($ini===false||$ini===''){http_response_code(503);echo 'El relay de esta cámara se está reiniciando: reintenta.';exit;}
   av_headers();echo $ini;flush();}
  $last=-1;$tl=time();
  while(!connection_aborted()){
   if($lead){
    $bx=av_boxes($buf,$pp[1]);if($bx===false)break;
    foreach(av_feed($st,$bx) as [$k,$b])if($k==='f'){$pub($b);echo $b;flush();$tl=time();}
   }else{
    if(flock($lk,LOCK_EX|LOCK_NB)){flock($lk,LOCK_UN);break;} // la líder terminó: se cierra para que el navegador reconecte y alguien tome su lugar
    $cur=(int)@file_get_contents("$key.seq");
    if($cur>0&&$cur!==$last){$nx=($last<0||$cur<$last||$cur-$last>=7)?$cur:$last+1;$d=@file_get_contents($key.'.'.($nx%8).'.m4s');
     if($d!==false&&$d!==''){echo $d;flush();$last=$nx;$tl=time();continue;}}
    usleep(40000);}
   if(time()-$tl>15)break;}
  if($pr){@proc_terminate($pr);@proc_close($pr);}
  if($lead){foreach(['seq','init'] as $e)@unlink("$key.$e");for($i=0;$i<8;$i++)@unlink("$key.$i.m4s");}
  @flock($lk,LOCK_UN);@fclose($lk);exit;
 case 'av_play': // GRABACIONES con audio: una conexión RTSP propia por espectador, video+audio en un solo flujo
  session_write_close();set_time_limit(0);ignore_user_abort(false);@ini_set('display_errors','0');
  $x=q("SELECT d.*,c.canal FROM camaras c JOIN dvrs d ON d.id=c.dvr_id WHERE c.id=?",[(int)($_GET['id']??0)])->fetch();if(!$x||!cam_ok($_GET['id']??0)){http_response_code(404);exit;}
  if(!clave_ok($x)){http_response_code(400);echo 'Este DVR no tiene clave guardada: escríbela en Configuración y pulsa Guardar.';exit;}
  if(!trim((string)@shell_exec('command -v ffmpeg'))){http_response_code(501);echo 'ffmpeg no está instalado en el servidor (necesario para reproducir grabaciones).';exit;}
  $cp=cupo('pb',6);if(!$cp){http_response_code(429);echo 'Hay demasiadas reproducciones de grabaciones en curso (máximo 6). Cierra alguna e inténtalo de nuevo.';exit;}
  $copy=aj('av_video','copy')!='h264';$buf='';$st=['i'=>'','f'=>''];$pp=[];
  $pr=proc_open(av_cmd(rtsp_play($x,$x['canal'],$_GET['ini']??'',$_GET['fin']??'99991231235959'),$copy?null:vf_playback(),30),[1=>['pipe','w'],2=>['file','/dev/null','w']],$pp);
  if(!is_resource($pr)){http_response_code(500);exit;}
  $w=av_wait($pp,$buf,$st,10);
  if(!$w){@proc_terminate($pr);@proc_close($pr);$buf='';$st=['i'=>'','f'=>''];$pr=proc_open(av_cmd(rtsp_play($x,$x['canal'],$_GET['ini']??'',$_GET['fin']??'99991231235959'),$copy?null:vf_playback(),30,false),[1=>['pipe','w'],2=>['file','/dev/null','w']],$pp); // AUTOMÁTICO: grabación sin audio -> solo video
   if(!is_resource($pr)){http_response_code(500);exit;}$w=av_wait($pp,$buf,$st,15);}
  if(!$w){@proc_terminate($pr);@proc_close($pr);http_response_code(502);echo 'No se recibió video de la grabación: revisa que haya grabación en ese momento, el puerto RTSP y la clave.';exit;}
  av_headers();echo $w[0];foreach($w[1] as $f)echo $f;flush();$tl=time();
  while(!connection_aborted()){$bx=av_boxes($buf,$pp[1]);if($bx===false)break;
   foreach(av_feed($st,$bx) as [$k,$b])if($k==='f'){echo $b;flush();$tl=time();}
   if(time()-$tl>20)break;}
  @proc_terminate($pr);@proc_close($pr);exit;
 case 'rec_descargar': // DESCARGA de grabaciones (rango de fecha y hora) como archivo MP4; el DVR la entrega a velocidad de reproducción
  session_write_close();set_time_limit(0);ignore_user_abort(false);@ini_set('display_errors','0');
  $x=q("SELECT d.*,c.canal,c.nombre cam FROM camaras c JOIN dvrs d ON d.id=c.dvr_id WHERE c.id=?",[(int)($_GET['id']??0)])->fetch();if(!$x||!cam_ok($_GET['id']??0)){http_response_code(404);exit;}
  if(!clave_ok($x)){http_response_code(400);echo 'Este DVR no tiene clave guardada: escríbela en Configuración y pulsa Guardar.';exit;}
  if(!trim((string)@shell_exec('command -v ffmpeg'))){http_response_code(501);echo 'ffmpeg no está instalado en el servidor (necesario para descargar grabaciones).';exit;}
  $ri=(string)($_GET['ini']??'');$rf=(string)($_GET['fin']??'');$rx='/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/';
  if(!preg_match($rx,$ri)||!preg_match($rx,$rf)){http_response_code(400);echo 'Rango de fechas inválido';exit;}
  $pt=function($t){$d=dig($t);return gmmktime((int)substr($d,8,2),(int)substr($d,10,2),(int)substr($d,12,2),(int)substr($d,4,2),(int)substr($d,6,2),(int)substr($d,0,4));};
  $dur=$pt($rf)-$pt($ri);
  if($dur<=0){http_response_code(400);echo 'La fecha final debe ser posterior a la inicial';exit;}
  if($dur>43260){http_response_code(400);echo 'Máximo 12 horas por archivo: divide el rango en partes.';exit;}
  $vf=empty($_GET['comp'])?null:'scale=trunc(iw/2)*2:trunc(ih/2)*2'; // comp=1: recodifica a H.264 (compatible con cualquier reproductor, usa CPU)
  $cp=cupo('dl',2);if(!$cp){http_response_code(429);echo 'Ya hay 2 descargas en curso (el máximo). Espera a que termine una e inténtalo de nuevo.';exit;}
  $url=rtsp_play($x,$x['canal'],$ri,$rf);$buf='';$st=['i'=>'','f'=>''];$pp=[];
  $pr=proc_open(av_cmd($url,$vf,50),[1=>['pipe','w'],2=>['file','/dev/null','w']],$pp);
  if(!is_resource($pr)){http_response_code(500);exit;}
  $w=av_wait($pp,$buf,$st,10);
  if(!$w){@proc_terminate($pr);@proc_close($pr);$buf='';$st=['i'=>'','f'=>''];$pr=proc_open(av_cmd($url,$vf,50,false),[1=>['pipe','w'],2=>['file','/dev/null','w']],$pp); // grabación sin audio -> solo video
   if(!is_resource($pr)){http_response_code(500);exit;}$w=av_wait($pp,$buf,$st,15);}
  if(!$w){@proc_terminate($pr);@proc_close($pr);http_response_code(502);echo 'No se recibió video de la grabación: revisa que haya grabación en ese rango, el puerto RTSP y la clave.';exit;}
  $fn=trim(preg_replace('/[^A-Za-z0-9_-]+/','_',strtr((string)$x['cam'],['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ñ'=>'N'])),'_')?:'camara';
  header('Content-Disposition: attachment; filename="'.$fn.'_'.preg_replace('/\D/','',$ri).'_'.preg_replace('/\D/','',$rf).'.mp4"');
  av_headers();echo $w[0];foreach($w[1] as $f)echo $f;flush();$tl=time();
  while(!connection_aborted()){$bx=av_boxes($buf,$pp[1]);if($bx===false)break;
   foreach(av_feed($st,$bx) as [$k,$b])if($k==='f'){echo $b;flush();$tl=time();}
   if(time()-$tl>45)break;}
  @proc_terminate($pr);@proc_close($pr);exit;
 case 'stream':session_write_close();set_time_limit(0);ignore_user_abort(false);
  $x=q("SELECT d.*,c.canal FROM camaras c JOIN dvrs d ON d.id=c.dvr_id WHERE c.id=?",[(int)($_GET['id']??0)])->fetch();if(!$x||!cam_ok($_GET['id']??0)){http_response_code(404);exit;}
  if(!clave_ok($x)){http_response_code(400);echo 'Este DVR no tiene clave guardada: escríbela en Configuración y pulsa Guardar.';exit;}
  if(!empty($_GET['ini'])){ // reproducción de grabaciones del disco del DVR (una conexión propia por espectador)
   $cp=cupo('pb',6);if(!$cp){http_response_code(429);echo 'Hay demasiadas reproducciones de grabaciones en curso (máximo 6).';exit;}
   if(!trim((string)@shell_exec('command -v ffmpeg'))){http_response_code(501);echo 'ffmpeg no está instalado en el servidor (necesario para reproducir grabaciones).';exit;}
   $pr=proc_open('exec ffmpeg -loglevel quiet -rtsp_transport tcp -threads 2 -i '.escapeshellarg(rtsp_play($x,$x['canal'],$_GET['ini'],$_GET['fin']??'99991231235959')).' -an -vf '.escapeshellarg(vf_playback()).' -pix_fmt yuvj420p -q:v 7 -f image2pipe -c:v mjpeg -',[1=>['pipe','w'],2=>['file','/dev/null','w']],$pq);
   if(!is_resource($pr)){http_response_code(500);exit;}$buf='';
   $pull=function()use(&$buf,$pq){$r=[$pq[1]];$w=null;$ex=null;$o=[];if(!stream_select($r,$w,$ex,1))return $o;$d=fread($pq[1],262144);if($d===''||$d===false)return feof($pq[1])?false:$o;$buf.=$d;
    while(($s=strpos($buf,"\xFF\xD8"))!==false&&($e=strpos($buf,"\xFF\xD9",$s+2))!==false){$o[]=substr($buf,$s,$e+2-$s);$buf=substr($buf,$e+2);}return $o;};
   $fr=[];$e0=time()+12;while(!$fr&&time()<$e0){$g=$pull();if($g===false)break;$fr=$g;}
   if(!$fr){proc_terminate($pr);http_response_code(502);echo 'No se recibió video de la grabación: revisa que haya grabación en ese momento, el puerto RTSP y la clave.';exit;}
   @ini_set('zlib.output_compression','0');if(function_exists('apache_setenv'))@apache_setenv('no-gzip','1');
   header('Content-Type: multipart/x-mixed-replace;boundary=frame');header('Cache-Control: no-store');header('X-Accel-Buffering: no');while(ob_get_level())ob_end_flush();
   while(true){foreach($fr as $j){echo "--frame\r\nContent-Type: image/jpeg\r\nContent-Length: ".strlen($j)."\r\n\r\n".$j."\r\n";flush();}
    if(connection_aborted())break;$fr=$pull();if($fr===false)break;}
   @proc_terminate($pr);@proc_close($pr);exit;}
  $rtsp=($x['modo']??'rtsp')=='rtsp';
  if($rtsp&&!trim((string)@shell_exec('command -v ffmpeg'))){http_response_code(501);echo 'ffmpeg no está instalado en el servidor (necesario para RTSP). Instálalo o cambia el DVR a modo HTTP en Configuración.';exit;}
  // Retransmisión: una sola conexión al DVR por cámara (la "líder"); las demás conexiones leen su último fotograma. La líder permanece mientras el navegador siga conectado.
  $hd=aj('rtsp_flujo','secundario')=='principal';$key=(@is_writable('/dev/shm')?'/dev/shm':sys_get_temp_dir())."/relay_{$x['id']}_{$x['canal']}".($hd?'_hd':'_sd');
  $lk=fopen("$key.lock",'c');$lead=false;$h=null;$suf=$hd?1:2;$per=1/6;$pr=null;$pp=[];$buf='';$so=2;
  $opts=[CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>8,CURLOPT_TCP_NODELAY=>1,CURLOPT_HTTPAUTH=>hauth(),CURLOPT_USERPWD=>$x['usuario'].':'.dec($x['clave'])]+tls_o($x);
  $get=function($sf)use(&$h,$x){curl_setopt($h,CURLOPT_URL,url_base($x)."/ISAPI/Streaming/channels/$x[canal]0$sf/picture");
   for($k=0;$k<3;$k++){$b=(string)curl_exec($h);$c=curl_getinfo($h,CURLINFO_HTTP_CODE);if($c!=500&&$c!=503)break;usleep(400000);}return [$c,$b];};
  $rd=function()use(&$buf,&$pp,&$so){while(true){$s=strpos($buf,"\xFF\xD8");
   if($s!==false){if($s>0){$buf=(string)substr($buf,$s);$so=2;}$e=strpos($buf,"\xFF\xD9",max(2,$so));
    if($e!==false){$j=substr($buf,0,$e+2);$buf=(string)substr($buf,$e+2);$so=2;return $j;}$so=max(2,strlen($buf)-1);}
   elseif(strlen($buf)>1000000)$buf='';
   $r=[$pp[1]];$w=null;$ex=null;if(!stream_select($r,$w,$ex,1))return null;$d=fread($pp[1],262144);if($d===''||$d===false){if(feof($pp[1]))return false;return null;}$buf.=$d;}};
  $first=function()use(&$h,&$suf,$opts,$get,$rtsp,$x,$hd,&$pr,&$pp,&$buf,&$so,$rd){
   if($rtsp){if($pr)proc_terminate($pr);$buf='';$so=2;
    $pr=proc_open('exec ffmpeg -loglevel quiet -rtsp_transport tcp -fflags nobuffer -probesize 500000 -analyzeduration 1000000 -threads 1 -i '.escapeshellarg(rtsp_url($x,$x['canal'],$hd)).' -an -vf '.escapeshellarg(vf_video($hd)).' -pix_fmt yuvj420p -q:v 8 -f image2pipe -c:v mjpeg -',[1=>['pipe','w'],2=>['file','/dev/null','w']],$pp);
    if(!is_resource($pr))return [0,''];$e=time()+12;while(time()<$e){$j=$rd();if($j===false)break;if($j!==null)return [200,$j];}proc_terminate($pr);return [0,''];}
   $h=curl_init();curl_setopt_array($h,$opts);[$c,$b]=$get($suf);if($c!=200&&$c!=401&&$c!=0&&$suf==2){$suf=1;[$c,$b]=$get(1);}return [$c,$b];};
  $send=function($b){echo "--frame\r\nContent-Type: image/jpeg\r\nContent-Length: ".strlen($b)."\r\n\r\n".$b."\r\n";flush();};
  $t0=time();$c=0;$b='';
  while(true){
   if(!$lead&&flock($lk,LOCK_EX|LOCK_NB)){$lead=true;[$c,$b]=$first();
    if($c!=200||strlen($b)<100){http_response_code(502);echo $rtsp?'No se recibió video por RTSP: revisa IP, puerto RTSP, usuario y clave del DVR.':($c==401?'El DVR rechazó el usuario o la clave (HTTP 401).':(($c==500||$c==503)?"El DVR está saturado (HTTP $c). Cierra alguna cámara y espera unos segundos.":"El DVR no entregó imagen (HTTP $c) ".curl_error($h)));exit;}
    break;}
   if(!$lead){$fr="$key.seq";if(is_file($fr)&&time()-filemtime($fr)<5)break;if(time()-$t0>14){http_response_code(504);echo 'Aún no hay imagen: la conexión principal de esta cámara no responde.';exit;}usleep(100000);}
  }
  @ini_set('zlib.output_compression','0');if(function_exists('apache_setenv'))@apache_setenv('no-gzip','1');
  header('Content-Type: multipart/x-mixed-replace;boundary=frame');header('Cache-Control: no-store');header('X-Accel-Buffering: no');while(ob_get_level())ob_end_flush();
  $fail=0;$last=0;$t=microtime(true);
  while(!connection_aborted()){
   if(!$lead&&flock($lk,LOCK_EX|LOCK_NB)){$lead=true;[$c,$b]=$first();$t=microtime(true);}   // la líder terminó: esta conexión toma su lugar
   if($lead){
    if($c==200&&strlen($b)>100){$tmp="$key.".getmypid().'.tmp';file_put_contents($tmp,$b);rename($tmp,"$key.jpg");file_put_contents("$key.seq",sprintf('%.3f',microtime(true)));$send($b);$fail=0;}
    elseif($c==-1){}elseif($c==401||++$fail>12)break;else usleep(600000);
    if($rtsp){$j=$rd();if($j===false){[$c,$b]=$first();}elseif($j===null){$c=-1;$b='';}else{$c=200;$b=$j;}}
    else{$w=$per-(microtime(true)-$t);if($w>0)usleep((int)($w*1e6));$t=microtime(true);[$c,$b]=$get($suf);}
   }else{
    $sq=@file_get_contents("$key.seq");
    if($sq!==false&&$sq!==$last){$d=@file_get_contents("$key.jpg");if($d!==false&&strlen($d)>100){$last=$sq;$send($d);}}
    usleep(30000);
   }}
  if($pr){@proc_terminate($pr);@proc_close($pr);$pr=null;}if($h)@curl_close($h);if(is_resource($lk))@flock($lk,LOCK_UN);if(is_resource($lk))@fclose($lk);exit;
 case 'cams':out(array_values(array_filter(q("SELECT c.id,c.canal,c.nombre,d.nombre dvr,d.modo FROM camaras c JOIN dvrs d ON d.id=c.dvr_id ORDER BY d.id,c.canal")->fetchAll(),fn($z)=>cam_ok($z['id']))));
 case 'snap':session_write_close();$x=q("SELECT d.*,c.canal FROM camaras c JOIN dvrs d ON d.id=c.dvr_id WHERE c.id=?",[(int)($_GET['id']??0)])->fetch();if(!$x||!cam_ok($_GET['id']??0)){http_response_code(404);exit;}
  [$c,$b]=snap($x,$x['canal']);if($c!=200){http_response_code(502);exit;}header('Content-Type: image/jpeg');header('Cache-Control: no-store');echo $b;exit;
 }}
