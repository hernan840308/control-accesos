<?php
// Capa de drivers de dispositivos por red.
// Hikvision conserva el comportamiento histórico; Dahua y ONVIF se implementan
// por HTTP/RTSP y ZKTeco por PUSH/ADMS. Los fabricantes sin equipo de prueba
// quedan marcados en la ayuda de Configuración.

function device_marca($row,$def='hikvision'){
  $m=strtolower(trim((string)($row['marca']??'')));
  return $m?:$def;
}

function device_driver($tipo,$row){
  $b=device_brand($tipo,device_marca($row));
  return $b['driver']??'hikvision';
}

function driver_pass($d){ return (string)dec((string)($d['clave']??'')); }

function driver_req($d,$path,$method='GET',$body=null,$ct='application/json',$to=10){
  $host=(string)($d['ip']??($d['host']??''));
  $port=(int)($d['puerto']??80);if($port<=0)$port=80;
  return req($host,$port,(string)($d['usuario']??'admin'),driver_pass($d),$method,$path,$body,$ct,$to,$d);
}

// ---------------------------------------------------------------------------
// Lectores
// ---------------------------------------------------------------------------
function driver_reader_test($d){
  $drv=device_driver('lectores',$d);
  if($drv==='dahua')return dahua_test($d);
  if($drv==='zkteco')return zkteco_test($d);
  return isapi($d,'/ISAPI/System/deviceInfo');
}

function driver_reader_sync($d,$desde=null){
  $drv=device_driver('lectores',$d);
  if($drv==='dahua')return dahua_reader_sync($d,$desde);
  if($drv==='zkteco')return ['nuevas'=>0,'errores'=>[]]; // PUSH/ADMS: el equipo envía los eventos
  throw new Aviso('Este modelo no admite sincronización por polling; revisa su configuración.');
}

function driver_reader_push($d,$p){
  $drv=device_driver('lectores',$d);
  if($drv==='dahua')return dahua_reader_push($d,$p,'push');
  if($drv==='zkteco')throw new Aviso('ZKTeco: las altas se envían por PUSH/ADMS; configura el equipo o usa su software.');
  return r_push($d,$p);
}

function driver_reader_del($d,$cod){
  $drv=device_driver('lectores',$d);
  if($drv==='dahua')return dahua_reader_push($d,['codigo'=>$cod],'del');
  if($drv==='zkteco')throw new Aviso('ZKTeco: las bajas se envían por PUSH/ADMS; configura el equipo o usa su software.');
  return r_del($d,$cod);
}

function driver_reader_delcard($d,$no){
  $drv=device_driver('lectores',$d);
  if($drv==='dahua')return dahua_reader_push($d,['tarjeta'=>$no],'delcard');
  if($drv==='zkteco')throw new Aviso('ZKTeco: las tarjetas se gestionan por PUSH/ADMS.');
  return r_delcard($d,$no);
}

function driver_reader_capability($d,$cap){
  $drv=device_driver('lectores',$d);
  if($drv==='hikvision')return true;
  if($drv==='dahua')return in_array($cap,['test','sync','push','del'],true);
  if($drv==='zkteco')return in_array($cap,['test','sync'],true);
  return false;
}

// ---------------------------------------------------------------------------
// Dahua (HTTP/CGI + RTSP)
// ---------------------------------------------------------------------------
function dahua_test($d){
  [$c,$b]=driver_req($d,'/cgi-bin/magicBox.cgi?action=getDeviceType');
  if($c==200)return [$c,$b];
  return driver_req($d,'/cgi-bin/magicBox.cgi?action=getSoftwareVersion');
}

function dahua_snapshot($d,$n){
  return driver_req($d,'/cgi-bin/snapshot.cgi?channel='.(int)$n,'GET',null,'application/json',10);
}

function dahua_rtsp_url($d,$n,$hd){
  $u=rawurlencode((string)($d['usuario']??'admin'));$p=rawurlencode(driver_pass($d));
  $port=(int)($d['puerto_rtsp']??554);if($port<=0)$port=554;
  return 'rtsp://'.$u.':'.$p.'@'.($d['host']??$d['ip']).':'.$port.'/cam/realmonitor?channel='.(int)$n.'&subtype='.($hd?0:1);
}

function dahua_time($t){
  $d=dig($t);
  return substr($d,0,4).'-'.substr($d,4,2).'-'.substr($d,6,2).'T'.substr($d,8,2).':'.substr($d,10,2).':'.substr($d,12,2);
}

function dahua_playback_url($d,$n,$a,$b){
  $u=rawurlencode((string)($d['usuario']??'admin'));$p=rawurlencode(driver_pass($d));
  $port=(int)($d['puerto_rtsp']??554);if($port<=0)$port=554;
  return 'rtsp://'.$u.':'.$p.'@'.($d['host']??$d['ip']).':'.$port.'/cam/playback?channel='.(int)$n
    .'&starttime='.rawurlencode(dahua_time($a)).'&endtime='.rawurlencode(dahua_time($b));
}

function dahua_reader_sync($d,$desde=null){
  $prof=device_profile($d);
  $path=(string)($prof['eventos']??'/cgi-bin/eventManager.cgi?action=getEventList');
  if($desde!==null&&$desde!==''){
    $path.=(strpos($path,'?')===false?'?':'&').'startTime='.rawurlencode((string)$desde);
  }
  [$c,$b]=driver_req($d,$path);
  if($c!=200)throw new Exception('Dahua respondió HTTP '.$c.' en '.$path);
  $items=[];
  $j=json_decode($b,true);
  if(is_array($j)){
    foreach(['events','Event','records','data','Items'] as $k)if(isset($j[$k])&&is_array($j[$k])){$items=$j[$k];break;}
    if(!$items&&array_keys($j)===range(0,count($j)-1))$items=$j;
  }else{
    $x=@simplexml_load_string($b);
    if($x){foreach($x->xpath('//*[local-name()="Event" or local-name()="event" or local-name()="Record" or local-name()="record"]') as $ev){$a=[];foreach($ev->children() as $ch)$a[$ch->getName()]=(string)$ch;if($a)$items[]=$a;}}
  }
  $n=0;
  foreach($items as $e){
    if(!is_array($e))continue;
    $cod=trim((string)($e['employeeNo']??$e['EmployeeNo']??$e['pin']??$e['PIN']??$e['userId']??$e['cardNo']??''));
    $ts=trim((string)($e['time']??$e['Time']??$e['createTime']??$e['date']??''));
    if($cod===''||$ts==='')continue;
    $tt=strtotime(str_replace('T',' ',$ts));if(!$tt)continue;
    $serial='dahua:'.sha1($d['id'].'|'.$cod.'|'.$tt);
    $n+=q("INSERT IGNORE INTO marcaciones(dispositivo_id,serial,persona_codigo,nombre,ts) VALUES(?,?,?,?,?)",[$d['id'],$serial,$cod,(string)($e['name']??$e['Name']??''),date('Y-m-d H:i:s',$tt)])->rowCount();
    q("INSERT IGNORE INTO personas(codigo,nombre) VALUES(?,?)",[$cod,(string)($e['name']??$e['Name']??'')]);
  }
  q("UPDATE dispositivos SET ultimo_ok=NOW(),ultimo_error=NULL WHERE id=?",[$d['id']]);
  return ['nuevas'=>$n,'errores'=>[]];
}

function dahua_reader_push($d,$p,$accion='push'){
  $prof=device_profile($d);
  $path=(string)($prof[$accion.'_url']??$prof['push_url']??'');
  if($path==='')throw new Aviso('Dahua: configura la ruta HTTP de altas/bajas en el perfil del lector (push_url, del_url o delcard_url).');
  $payload=['action'=>$accion,'employeeNo'=>(string)($p['codigo']??''),'name'=>(string)($p['nombre']??''),'cardNo'=>(string)($p['tarjeta']??'')];
  if($accion==='delcard')$payload=['action'=>'delcard','cardNo'=>(string)($p['tarjeta']??($p['codigo']??''))];
  [$c,$b]=driver_req($d,$path,'POST',json_encode($payload,JSON_UNESCAPED_UNICODE),'application/json',12);
  if($c<200||$c>=300)throw new Exception('Dahua '.$accion.' HTTP '.$c);
  return true;
}

// ---------------------------------------------------------------------------
// ZKTeco / eSSL por PUSH/ADMS
// ---------------------------------------------------------------------------
function zkteco_test($d){
  $serial=trim((string)($d['serial']??''));
  if($serial==='')return [0,'Falta el número de serie del equipo ZKTeco.'];
  $last=q("SELECT MAX(ts) FROM marcaciones WHERE dispositivo_id=?",[(int)$d['id']])->fetchColumn();
  return [200,'PUSH/ADMS configurado. Serial '.$serial.'. Última marcación: '.($last?:'ninguna').'. Configure en el equipo el servidor http://IP-DEL-PORTAL/iclock'];
}

function zkteco_lookup($serial){
  return q("SELECT * FROM dispositivos WHERE marca='zkteco' AND serial=? LIMIT 1",[(string)$serial])->fetch();
}

function zkteco_store($serial,$pin,$fecha,$status='',$verify='',$card=''){
  $d=zkteco_lookup($serial);if(!$d)return false;
  $tt=strtotime((string)$fecha);if(!$tt)return false;
  $pin=trim((string)$pin);if($pin==='')return false;
  $uniq='zk:'.sha1($serial.'|'.$pin.'|'.$tt.'|'.$status.'|'.$card);
  q("INSERT IGNORE INTO marcaciones(dispositivo_id,serial,persona_codigo,nombre,ts) VALUES(?,?,?,?,?)",[(int)$d['id'],$uniq,$pin,'',date('Y-m-d H:i:s',$tt)]);
  q("INSERT IGNORE INTO personas(codigo,nombre) VALUES(?,?)",[$pin,'']);
  q("UPDATE dispositivos SET ultimo_ok=NOW(),ultimo_error=NULL WHERE id=?",[(int)$d['id']]);
  return true;
}

// ---------------------------------------------------------------------------
// ONVIF (DVR/NVR)
// ---------------------------------------------------------------------------
function onvif_envelope($body,$user,$pass){
  $nonce=random_bytes(16);$created=gmdate('Y-m-d\TH:i:s\Z');
  $digest=base64_encode(sha1($nonce.$created.(string)$pass,true));
  $u=htmlspecialchars((string)$user,ENT_XML1|ENT_QUOTES,'UTF-8');
  return '<?xml version="1.0" encoding="UTF-8"?>'
    .'<s:Envelope xmlns:s="http://www.w3.org/2003/05/soap-envelope"'
    .' xmlns:tds="http://www.onvif.org/ver10/device/wsdl"'
    .' xmlns:trt="http://www.onvif.org/ver10/media/wsdl"'
    .' xmlns:tt="http://www.onvif.org/ver10/schema"'
    .' xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd"'
    .' xmlns:wsu="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-utility-1.0.xsd">'
    .'<s:Header><wsse:Security s:mustUnderstand="1"><wsse:UsernameToken>'
    .'<wsse:Username>'.$u.'</wsse:Username>'
    .'<wsse:Password Type="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-username-token-profile-1.0#PasswordDigest">'.$digest.'</wsse:Password>'
    .'<wsse:Nonce EncodingType="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-soap-message-security-1.0#Base64Binary">'.base64_encode($nonce).'</wsse:Nonce>'
    .'<wsu:Created>'.$created.'</wsu:Created>'
    .'</wsse:UsernameToken></wsse:Security></s:Header>'
    .'<s:Body>'.$body.'</s:Body></s:Envelope>';
}

function onvif_request($d,$body){
  return req((string)($d['host']??$d['ip']), (int)($d['puerto']??80), (string)($d['usuario']??'admin'), driver_pass($d),
    'POST','/onvif/device_service',onvif_envelope($body,(string)($d['usuario']??'admin'),driver_pass($d)),
    'application/soap+xml; charset=utf-8',10,$d);
}

function onvif_test($d){
  return onvif_request($d,'<tds:GetDeviceInformation/>');
}

function onvif_profiles($d){
  [$c,$b]=onvif_request($d,'<trt:GetProfiles/>');
  if($c!=200)throw new Exception('ONVIF HTTP '.$c);
  preg_match_all('/<[^>]*Profiles[^>]*token="([^"]+)"/i',$b,$m);
  return array_values(array_unique($m[1]??[]));
}

function onvif_uri($d,$action){
  $profiles=onvif_profiles($d);
  $token=$profiles[0]??'Profile_1';
  $body='<trt:'.$action.'><trt:ProfileToken>'.htmlspecialchars($token,ENT_XML1).'</trt:ProfileToken>'
    .($action==='GetStreamUri'?'<trt:StreamSetup><tt:Stream>RTP-Unicast</tt:Stream><tt:Transport><tt:Protocol>RTSP</tt:Protocol></tt:Transport></trt:StreamSetup>':'')
    .'</trt:'.$action.'>';
  [$c,$b]=onvif_request($d,$body);
  if($c!=200)throw new Exception('ONVIF '.$action.' HTTP '.$c);
  if(preg_match('/<[^>]*Uri>([^<]+)</i',$b,$m))return html_entity_decode($m[1]);
  throw new Exception('ONVIF no devolvió una URI');
}

function onvif_snapshot($d,$n){
  $uri=onvif_uri($d,'GetSnapshotUri');
  $ch=curl_init($uri);
  $opts=[CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>10,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_HTTPAUTH=>CURLAUTH_ANY,
    CURLOPT_USERPWD=>(string)($d['usuario']??'admin').':'.driver_pass($d)]+tls_o($d);
  curl_setopt_array($ch,$opts);$b=(string)curl_exec($ch);$c=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
  return [$c,$b];
}

function onvif_rtsp_url($d,$n,$hd){
  $prof=device_profile($d);
  if(!empty($prof['rtsp_url']))return str_replace(['{canal}','{hd}'], [(string)$n,$hd?'1':'0'], (string)$prof['rtsp_url']);
  $uri=onvif_uri($d,'GetStreamUri');
  $pu=parse_url($uri);
  if(empty($pu['user'])){
    $uri=preg_replace('#^rtsp://#','rtsp://'.rawurlencode((string)($d['usuario']??'admin')).':'.rawurlencode(driver_pass($d)).'@',$uri,1);
  }
  return $uri;
}

// ---------------------------------------------------------------------------
// Wrappers usados por el resto del portal
// ---------------------------------------------------------------------------
function snap($d,$n){
  $drv=device_driver('dvrs',$d);
  if($drv==='dahua')return dahua_snapshot($d,$n);
  if($drv==='onvif')return onvif_snapshot($d,$n);
  return hikvision_snapshot($d,$n);
}

function rtsp_url($d,$n,$hd){
  $drv=device_driver('dvrs',$d);
  if($drv==='dahua')return dahua_rtsp_url($d,$n,$hd);
  if($drv==='onvif')return onvif_rtsp_url($d,$n,$hd);
  return hikvision_rtsp_url($d,$n,$hd);
}

function rtsp_play($d,$n,$a,$b){
  $drv=device_driver('dvrs',$d);
  if($drv==='dahua')return dahua_playback_url($d,$n,$a,$b);
  if($drv==='onvif'){
    $prof=device_profile($d);
    if(!empty($prof['rtsp_playback']))return str_replace(['{canal}','{ini}','{fin}'], [(string)$n,$a,$b], (string)$prof['rtsp_playback']);
    return rtsp_url($d,$n,true);
  }
  return hikvision_rtsp_play($d,$n,$a,$b);
}

function driver_dvr_test($d){
  $drv=device_driver('dvrs',$d);
  if($drv==='dahua')return dahua_test($d);
  if($drv==='onvif')return onvif_test($d);
  return isapi($d,'/ISAPI/System/deviceInfo');
}
