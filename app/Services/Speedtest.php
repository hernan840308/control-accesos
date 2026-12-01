<?php
// Módulo generado a partir del núcleo del portal.
function speed_cli(){ // detecta el CLI de Ookla (preferido) o speedtest-cli
 static $r=null;if($r!==null)return $r;$r=['tipo'=>null,'bin'=>''];if(!function_exists('shell_exec'))return $r;
 $b=trim((string)@shell_exec('command -v speedtest 2>/dev/null'));
 if($b!==''){$v=(string)@shell_exec('env HOME=/tmp '.escapeshellarg($b).' --version 2>&1');if(stripos($v,'ookla')!==false)return $r=['tipo'=>'ookla','bin'=>$b];}
 $b2=trim((string)@shell_exec('command -v speedtest-cli 2>/dev/null'));if($b2!=='')return $r=['tipo'=>'sivel','bin'=>$b2];
 if($b!=='')return $r=['tipo'=>'sivel','bin'=>$b];
 return $r;}
function speed_ookla($bin){
 $o=(string)@shell_exec('env HOME=/tmp timeout 70 '.escapeshellarg($bin).' --accept-license --accept-gdpr --format=json 2>&1');
 foreach(array_reverse(explode("\n",$o)) as $ln){$j=json_decode(trim($ln),true);if(!is_array($j)||!isset($j['download']['bandwidth']))continue;
  return ['metodo'=>'Ookla Speedtest CLI','descarga'=>round($j['download']['bandwidth']*8/1e6,2),'subida'=>round(($j['upload']['bandwidth']??0)*8/1e6,2),'latencia'=>round((float)($j['ping']['latency']??0),1),'jitter'=>isset($j['ping']['jitter'])?round((float)$j['ping']['jitter'],1):null,
   'servidor'=>trim(($j['server']['name']??'').' · '.($j['server']['location']??'').' '.($j['server']['country']??''),' ·'),'isp'=>(string)($j['isp']??''),'ip'=>(string)($j['interface']['externalIp']??''),'url'=>(string)($j['result']['url']??''),'perdida'=>$j['packetLoss']??null];}
 return null;}
function speed_sivel($bin){
 $o=(string)@shell_exec('env HOME=/tmp timeout 70 '.escapeshellarg($bin).' --json 2>&1');$a=strpos($o,'{');$z=strrpos($o,'}');if($a===false||$z===false)return null;
 $j=json_decode(substr($o,$a,$z-$a+1),true);if(!is_array($j)||!isset($j['download']))return null;
 return ['metodo'=>'speedtest-cli','descarga'=>round($j['download']/1e6,2),'subida'=>round(($j['upload']??0)/1e6,2),'latencia'=>round((float)($j['ping']??0),1),'jitter'=>null,
  'servidor'=>trim(($j['server']['sponsor']??'').' · '.($j['server']['name']??'').' '.($j['server']['country']??''),' ·'),'isp'=>(string)($j['client']['isp']??''),'ip'=>(string)($j['client']['ip']??''),'url'=>'','perdida'=>null];}
function speed_cf(){ // método de respaldo: sin instalar nada, contra speed.cloudflare.com, con la conexión del servidor
 @ini_set('memory_limit','256M');$base='https://speed.cloudflare.com';$ua='AccesosSpeedTest/'.VERSION;
 // 1) latencia y jitter (9 peticiones sobre la misma conexión; la primera no cuenta)
 $ch=curl_init();curl_setopt_array($ch,[CURLOPT_URL=>"$base/__down?bytes=0",CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>8,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_USERAGENT=>$ua]);$lat=[];
 for($i=0;$i<9;$i++){curl_exec($ch);if(curl_errno($ch))throw new Aviso('El servidor no tiene salida a internet o no alcanza speed.cloudflare.com: '.curl_error($ch));
  if($i>0)$lat[]=(curl_getinfo($ch,CURLINFO_STARTTRANSFER_TIME)-curl_getinfo($ch,CURLINFO_PRETRANSFER_TIME))*1000;}
 curl_close($ch);$srt=$lat;sort($srt);$med=$srt[intdiv(count($srt),2)];$jit=0;for($i=1;$i<count($lat);$i++)$jit+=abs($lat[$i]-$lat[$i-1]);$jit/=max(1,count($lat)-1);
 // 2) descarga: 4 conexiones en paralelo durante 8 s con archivos de 25 MB que se renuevan (se descarta el primer 1,5 s de arranque)
 $dur=8;$warm=1.5;$tot=0;$mk=null;$t1=microtime(true);$mh=curl_multi_init();$codes=[];$nreq=0;
 $nuevo=function()use($base,$ua,$dur,$warm,&$tot,&$mk,$t1){$h=curl_init();curl_setopt_array($h,[CURLOPT_URL=>"$base/__down?bytes=25000000",CURLOPT_TIMEOUT=>$dur+8,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_USERAGENT=>$ua,
  CURLOPT_WRITEFUNCTION=>function($c,$d)use(&$tot,&$mk,$t1,$dur,$warm){$n=strlen($d);$tot+=$n;$el=microtime(true)-$t1;if($mk===null&&$el>=$warm)$mk=[$el,$tot];return $el>$dur?0:$n;}]);return $h;};
 $act=0;for($i=0;$i<4;$i++){curl_multi_add_handle($mh,$nuevo());$act++;$nreq++;}
 while($act>0){curl_multi_exec($mh,$run);if(curl_multi_select($mh,0.2)===-1)usleep(2000);
  while($inf=curl_multi_info_read($mh)){$h=$inf['handle'];$codes[]=(int)curl_getinfo($h,CURLINFO_HTTP_CODE);curl_multi_remove_handle($mh,$h);curl_close($h);$act--;
   if(microtime(true)-$t1<$dur){curl_multi_add_handle($mh,$nuevo());$act++;$nreq++;}}}
 $el=microtime(true)-$t1;curl_multi_close($mh);
 $down=($mk!==null&&$el-$mk[0]>1)?($tot-$mk[1])*8/($el-$mk[0])/1e6:$tot*8/max($el,0.1)/1e6;
 if($tot<100000)throw new Aviso('La descarga de prueba no recibió datos (respuestas HTTP: '.implode(',',array_unique($codes)).'). Revisa que el servidor pueda descargar de speed.cloudflare.com (firewall, proxy o DNS).');
 // 3) subida: 3 conexiones en paralelo, hasta 8 s
 $pl=str_repeat('0',10*1024*1024);$t2=microtime(true);$ulb=[0,0,0];$mh=curl_multi_init();$hs=[];
 for($i=0;$i<3;$i++){$h=curl_init();curl_setopt_array($h,[CURLOPT_URL=>"$base/__up",CURLOPT_POST=>1,CURLOPT_POSTFIELDS=>$pl,CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>$dur+8,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_USERAGENT=>$ua,CURLOPT_HTTPHEADER=>['Content-Type: application/octet-stream'],CURLOPT_NOPROGRESS=>false,
  CURLOPT_PROGRESSFUNCTION=>function($c,$dt,$dn,$ut,$un)use(&$ulb,$i,$t2,$dur){$ulb[$i]=$un;return microtime(true)-$t2>$dur?1:0;}]);
  curl_multi_add_handle($mh,$h);$hs[]=$h;}
 do{curl_multi_exec($mh,$run);if($run)curl_multi_select($mh,0.2);}while($run);
 $el2=microtime(true)-$t2;$sum=0;foreach($hs as $i=>$h){$sum+=max((int)$ulb[$i],(int)curl_getinfo($h,CURLINFO_SIZE_UPLOAD));curl_multi_remove_handle($mh,$h);curl_close($h);}curl_multi_close($mh);
 $up=$sum*8/max($el2,0.1)/1e6;
 // 4) datos de la conexión (IP pública y proveedor), si Cloudflare los entrega
 $info=['ip'=>'','isp'=>'','servidor'=>'Cloudflare (speed.cloudflare.com)'];
 $m=curl_init("$base/meta");curl_setopt_array($m,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>4,CURLOPT_USERAGENT=>$ua]);$j=json_decode((string)curl_exec($m),true);curl_close($m);
 if(is_array($j)){$info['ip']=(string)($j['clientIp']??'');$info['isp']=(string)($j['asOrganization']??'');$co=$j['colo']??'';if(is_array($co))$co=($co['iata']??'').(!empty($co['city'])?' · '.$co['city']:'');if($co!=='')$info['servidor']='Cloudflare '.$co;}
 return ['detalle'=>'Descarga: '.round($tot/1048576,1).' MB en '.round($el,1).' s ('.$nreq.' peticiones, HTTP '.implode('/',array_unique($codes)).') · Subida: '.round($sum/1048576,1).' MB en '.round($el2,1).' s','metodo'=>'Cloudflare (respaldo)','descarga'=>round($down,2),'subida'=>round($up,2),'latencia'=>round($med,1),'jitter'=>round($jit,1),'servidor'=>$info['servidor'],'isp'=>$info['isp'],'ip'=>$info['ip'],'url'=>'','perdida'=>null];}
function speed_run(){$c=speed_cli();$nota='';
 if($c['tipo']){$r=$c['tipo']=='ookla'?speed_ookla($c['bin']):speed_sivel($c['bin']);if($r)return $r;$nota='El CLI de Speedtest no respondió; se usó el método de respaldo (Cloudflare).';}
 $r=speed_cf();if($nota)$r['nota']=$nota;return $r;}

// ---- Informe: ingreso/salida automático por alternancia ----
