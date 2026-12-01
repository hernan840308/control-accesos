<?php
// Módulo de endpoints: People
function api_people($a,$in,$adm){ switch($a){
 case 'personal':out(['nfc_orden'=>aj('nfc_orden','le'),'personas'=>q("SELECT p.id,p.codigo,p.nombre,p.tarjeta,(SELECT GROUP_CONCAT(CONCAT(t.tecnologia,':',t.numero) ORDER BY t.id SEPARATOR ',') FROM tarjetas t WHERE t.persona_id=p.id) tarjetas,p.todas,p.activo,(p.foto IS NOT NULL AND p.foto<>'') rostro,(p.pin IS NOT NULL AND p.pin<>'') pin,(SELECT COUNT(*) FROM huellas h WHERE h.persona_id=p.id) huellas,(SELECT GROUP_CONCAT(sede_id) FROM persona_sede WHERE persona_id=p.id) sedes,(SELECT COUNT(*) FROM cola c WHERE c.persona_id=p.id) pend FROM personas p".pers_gestion_w(' WHERE ','p')." ORDER BY p.nombre")->fetchAll(),
  'sedes'=>q("SELECT id,nombre FROM sedes".sede_w('id')." ORDER BY id")->fetchAll(),'lectores'=>array_map(fn($z)=>$adm?$z:array_diff_key($z,['ip'=>1]),q("SELECT id,sede_id,nombre,ip,marca,modelo,serial FROM dispositivos WHERE ip<>''".sede_w('sede_id',' AND ')." ORDER BY id")->fetchAll()),
  'cola'=>array_map(fn($z)=>$adm?$z:array_merge($z,['error'=>preg_replace('/\b\d{1,3}(?:\.\d{1,3}){3}\b/','***',(string)$z['error'])]),q("SELECT c.id,c.codigo,c.accion,c.intentos,c.error,d.nombre lector FROM cola c JOIN dispositivos d ON d.id=c.dispositivo_id".sede_w('d.sede_id')." ORDER BY c.id LIMIT 100")->fetchAll())]);
 case 'persona_guardar':$cod=trim((string)($in['codigo']??''));$nm=trim((string)($in['nombre']??''));if($cod===''||$nm==='')out(['error'=>'Código y nombre son obligatorios'],400);
  $sc=sede_ids();$permitidas=$sc===null?null:array_map('intval',explode(',',$sc));
  $sedesIn=array_values(array_unique(array_filter(array_map('intval',(array)($in['sedes']??[])),fn($x)=>$x>0)));
  if($permitidas!==null)foreach($sedesIn as $sx)if(!in_array($sx,$permitidas,true))out(['error'=>'No tienes acceso a esa sede'],403);
  if($permitidas!==null&&!$sedesIn)out(['error'=>'Selecciona al menos una de tus sedes permitidas'],400);
  $ex=q("SELECT id,todas FROM personas WHERE codigo=?",[$cod])->fetch();
  if($ex&&!pers_ok((int)$ex['id']))out(['error'=>'No tienes acceso a esa persona'],403);
  $pin=trim((string)($in['pin']??''));if($pin!==''&&!preg_match('/^\d{4,8}$/',$pin))out(['error'=>'El código numérico debe tener de 4 a 8 dígitos'],400);
  $todas=$permitidas===null?(int)!empty($in['todas']):($ex?(int)$ex['todas']:0); // con sedes limitadas no se cambia el alcance global
  $pdo=db();$pdo->beginTransaction();
  try{
   if($ex){$id=(int)$ex['id'];q("UPDATE personas SET nombre=?,tarjeta=?,todas=? WHERE id=?",[$nm,trim((string)($in['tarjeta']??'')),$todas,$id]);}
   else{q("INSERT INTO personas(codigo,nombre,tarjeta,todas) VALUES(?,?,?,?)",[$cod,$nm,trim((string)($in['tarjeta']??'')),$todas]);$id=(int)$pdo->lastInsertId();}
   if(!empty($in['foto']))q("UPDATE personas SET foto=? WHERE id=?",[$in['foto'],$id]);
   if($permitidas===null)q("DELETE FROM persona_sede WHERE persona_id=?",[$id]);
   else q("DELETE FROM persona_sede WHERE persona_id=? AND sede_id IN ($sc)",[$id]); // conserva las sedes fuera del alcance
   foreach($sedesIn as $sx)q("INSERT IGNORE INTO persona_sede VALUES(?,?)",[$id,$sx]);
   if($pin!=='')q("UPDATE personas SET pin=? WHERE id=?",[enc($pin),$id]);
   elseif(!empty($in['pin_quitar']))q("UPDATE personas SET pin='' WHERE id=?",[$id]);
   $rm=tarjetas_guardar($id,$in['tarjetas']??(!empty($in['tarjeta'])?[['numero'=>$in['tarjeta'],'tecnologia'=>'mifare']]:[]));
   $qdv="SELECT id FROM dispositivos WHERE ip<>''".($sc===null?'':" AND sede_id IN ($sc)");
   foreach($rm as $nq)foreach(q($qdv)->fetchAll(PDO::FETCH_COLUMN) as $dv)q("INSERT INTO cola(dispositivo_id,persona_id,codigo,accion) VALUES(?,0,?,'delcard') ON DUPLICATE KEY UPDATE intentos=0,error=NULL",[$dv,(string)$nq]); // quita del lector las tarjetas eliminadas
   encolar($id);$pdo->commit();
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
  out(['ok'=>1,'cola'=>procesar_cola()]);
 case 'persona_borrar':$p=q("SELECT * FROM personas WHERE id=?",[(int)($in['id']??0)])->fetch();
  if($p){$sc=sede_ids();
   if($sc!==null){
    if((int)$p['todas']===1)out(['error'=>'Solo un administrador puede eliminar a una persona con acceso a todas las sedes'],403);
    if(q("SELECT 1 FROM persona_sede WHERE persona_id=? AND sede_id NOT IN ($sc) UNION SELECT 1 FROM turnos WHERE persona_id=? AND sede_id NOT IN ($sc) LIMIT 1",[$p['id'],$p['id']])->fetchColumn())out(['error'=>'Esta persona pertenece a otras sedes: pide a un administrador que la elimine'],403);
   }
   $pdo=db();$pdo->beginTransaction();
   try{$qdv="SELECT id FROM dispositivos WHERE ip<>''".($sc===null?'':" AND sede_id IN ($sc)");
    foreach(q($qdv)->fetchAll(PDO::FETCH_COLUMN) as $dv){q("DELETE FROM cola WHERE dispositivo_id=? AND codigo=?",[$dv,$p['codigo']]);q("INSERT INTO cola(dispositivo_id,persona_id,codigo,accion) VALUES(?,?,?,'del')",[$dv,$p['id'],$p['codigo']]);}
    foreach(['tarjetas','huellas','persona_sede','turnos'] as $tb)q("DELETE FROM $tb WHERE persona_id=?",[$p['id']]);q("DELETE FROM personas WHERE id=?",[$p['id']]);
    $pdo->commit();
   }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
  }
  out(['ok'=>1,'cola'=>procesar_cola()]);
 case 'huella_capturar':$p=q("SELECT * FROM personas WHERE id=?",[(int)$in['persona']])->fetch();$l=q("SELECT * FROM dispositivos WHERE id=?",[(int)$in['lector']])->fetch();if(!$p||!$l)out(['error'=>'no existe'],404);
  if(!sede_ok((int)$l['sede_id'])||!pers_ok((int)$p['id']))out(['error'=>'No tienes acceso a ese lector o persona'],403);
  if(device_driver('lectores',$l)!=='hikvision')out(['error'=>'Este lector no permite capturar la huella desde el portal'],400);
  [$c,$b]=rd($l,'POST','/ISAPI/AccessControl/CaptureFingerPrint','<CaptureFingerPrintCond><fingerNo>'.(int)$in['dedo'].'</fingerNo></CaptureFingerPrintCond>','application/xml',45);
  if($c!=200||!preg_match('/<fingerData>([^<]+)<\/fingerData>/',$b,$mm))out(['error'=>"No se capturó la huella (HTTP $c). Coloca el dedo en el lector cuando se indique."],502);
  q("REPLACE INTO huellas(persona_id,dedo,datos) VALUES(?,?,?)",[$p['id'],(int)$in['dedo'],$mm[1]]);encolar((int)$p['id']);out(['ok'=>1,'cola'=>procesar_cola()]);
 case 'lector_importar':$l=q("SELECT * FROM dispositivos WHERE id=?",[(int)$in['id']])->fetch();if(!$l)out(['error'=>'Lector no encontrado'],404);if(!sede_ok((int)$l['sede_id']))out(['error'=>'No tienes acceso a ese lector'],403);if(device_driver('lectores',$l)!=='hikvision')out(['error'=>'Este lector no permite importar por ISAPI desde el portal'],400);$n=0;$pos=0;
  do{[$c,$b]=rd($l,'POST','/ISAPI/AccessControl/UserInfo/Search?format=json',json_encode(['UserInfoSearchCond'=>['searchID'=>'i','searchResultPosition'=>$pos,'maxResults'=>30]]));if($c!=200)out(['error'=>"El lector respondió HTTP $c"],502);
   $j=json_decode($b,true)['UserInfoSearch']??[];$ls=$j['UserInfo']??[];foreach($ls as $u){$n+=q("INSERT IGNORE INTO personas(codigo,nombre,todas) VALUES(?,?,?)",[$u['employeeNo'],$u['name']??'',$adm?1:0])->rowCount();if(!$adm){$np=q("SELECT id FROM personas WHERE codigo=?",[$u['employeeNo']])->fetchColumn();if($np)q("INSERT IGNORE INTO persona_sede VALUES(?,?)",[(int)$np,(int)$l['sede_id']]);}}$pos+=count($ls);}while(count($ls)==30&&($j['responseStatusStrg']??'')=='MORE');
  $pos=0;do{[$c,$b]=rd($l,'POST','/ISAPI/AccessControl/CardInfo/Search?format=json',json_encode(['CardInfoSearchCond'=>['searchID'=>'c','searchResultPosition'=>$pos,'maxResults'=>30]]));if($c!=200)break;
   $j=json_decode($b,true)['CardInfoSearch']??[];$ls=$j['CardInfo']??[];foreach($ls as $kk){$p2=q("SELECT id FROM personas WHERE codigo=?",[$kk['employeeNo']])->fetchColumn();if(!$p2||(!$adm&&!pers_ok((int)$p2)))continue;q("UPDATE personas SET tarjeta=? WHERE codigo=? AND (tarjeta IS NULL OR tarjeta='')",[$kk['cardNo'],$kk['employeeNo']]);q("INSERT IGNORE INTO tarjetas(persona_id,numero,tecnologia) VALUES(?,?,'mifare')",[$p2,(string)$kk['cardNo']]);}$pos+=count($ls);}while(count($ls)==30&&($j['responseStatusStrg']??'')=='MORE');
  out(['ok'=>1,'nuevas'=>$n]);
 case 'lectores_sync':foreach(q("SELECT id FROM personas")->fetchAll(PDO::FETCH_COLUMN) as $pid)encolar((int)$pid);out(['cola'=>procesar_cola()]);
 case 'cola_reintentar':q("UPDATE cola SET intentos=0,error=NULL");out(['cola'=>procesar_cola()]);
 case 'tarjeta_capturar': // lee el número del tag NFC / tarjeta que el usuario pasa por el lector (a partir de sus eventos de acceso)
  session_write_close();set_time_limit(60);
  $l=q("SELECT * FROM dispositivos WHERE id=? AND ip<>''",[(int)($in['lector']??0)])->fetch();if(!$l)out(['error'=>'Lector no encontrado o sin IP configurada'],404);
  if(!sede_ok((int)$l['sede_id']))out(['error'=>'No tienes acceso a ese lector'],403);
  if(device_driver('lectores',$l)!=='hikvision')out(['error'=>'Este lector no permite leer tarjetas desde el portal'],400);
  $t0=time();$lim=$t0+25;
  while(time()<$lim){
   [$c,$b]=rd($l,'POST','/ISAPI/AccessControl/AcsEvent?format=json',json_encode(['AcsEventCond'=>['searchID'=>'t'.$t0,'searchResultPosition'=>0,'maxResults'=>30,'major'=>5,'minor'=>0,'startTime'=>date('c',$t0-1),'endTime'=>date('c',$t0+3600)]]),'application/json',8);
   if($c!=200)out(['error'=>"El lector respondió HTTP $c"],502);
   $best=null;
   foreach((json_decode($b,true)['AcsEvent']['InfoList']??[]) as $e){if(empty($e['cardNo']))continue;$tm=(int)strtotime((string)($e['time']??''));
    if($tm>=$t0-2&&(!$best||$tm>=$best['tm']))$best=['tm'=>$tm,'card'=>(string)$e['cardNo'],'emp'=>(string)($e['employeeNoString']??'')];}
   if($best){$du=q("SELECT p.codigo,p.nombre FROM tarjetas t JOIN personas p ON p.id=t.persona_id WHERE t.numero=?",[$best['card']])->fetch();
    if(!$du&&$best['emp']!=='')$du=q("SELECT codigo,nombre FROM personas WHERE codigo=?",[$best['emp']])->fetch();
    out(['tarjeta'=>$best['card'],'codigo'=>$du['codigo']??null,'nombre'=>$du['nombre']??null]);}
   usleep(1200000);}
  out(['error'=>'No se detectó ningún tag en 25 segundos. Acércalo al lector e inténtalo de nuevo (la hora del lector debe coincidir con la del servidor).'],404);
 case 'rostros_lote': // guarda varias fotos de rostro (código + JPEG en base64) y las envía a los lectores
  set_time_limit(300);$ok=0;$err=[];
  foreach(($in['items']??[]) as $it){$cod=trim((string)($it['codigo']??''));$b64=(string)($it['foto']??'');$bin=base64_decode($b64,true);
   if($cod===''||$bin===false||strlen($bin)<2000||substr($bin,0,2)!=="\xFF\xD8"){$err[]="$cod: imagen inválida (se necesita un JPG)";continue;}
   if(strlen($bin)>204800){$err[]="$cod: la imagen supera 200 KB";continue;}
   $id=pers_id_codigo($cod);if(!$id){$err[]="$cod: la persona no existe o no tienes acceso";continue;}
   q("UPDATE personas SET foto=? WHERE id=?",[$b64,$id]);encolar((int)$id);$ok++;}
  out(['guardados'=>$ok,'errores'=>$err,'cola'=>$ok?procesar_cola():null]);
 case 'rostro_capturar': // captura el rostro con la cámara del propio lector (ISAPI CaptureFaceData) y devuelve un JPEG
  session_write_close();set_time_limit(120);
  $l=q("SELECT * FROM dispositivos WHERE id=? AND ip<>''",[(int)($in['lector']??0)])->fetch();if(!$l)out(['error'=>'Lector no encontrado o sin IP configurada'],404);
  if(!sede_ok((int)$l['sede_id']))out(['error'=>'No tienes acceso a ese lector'],403);
  if(device_driver('lectores',$l)!=='hikvision')out(['error'=>'Este lector no permite capturar rostros desde el portal'],400);
  $xml='<?xml version="1.0" encoding="UTF-8"?><CaptureFaceDataCond version="2.0" xmlns="http://www.isapi.org/ver20/XMLSchema"><captureInfrared>false</captureInfrared><dataType>binary</dataType></CaptureFaceDataCond>';
  [$c,$b]=rd($l,'POST','/ISAPI/AccessControl/CaptureFaceData',$xml,'application/xml',70);
  $jpg=null;$a0=strpos($b,"\xFF\xD8\xFF");$z0=strrpos($b,"\xFF\xD9");
  if($a0!==false&&$z0!==false&&$z0>$a0)$jpg=substr($b,$a0,$z0+2-$a0);
  elseif(preg_match('/<faceDataUrl>([^<]+)<\/faceDataUrl>/',$b,$mu)){$pu=parse_url(html_entity_decode($mu[1]));
   [$c2,$b2]=rd($l,'GET',($pu['path']??'/').(isset($pu['query'])?'?'.$pu['query']:''),null,'application/json',20);if($c2==200&&substr($b2,0,2)==="\xFF\xD8")$jpg=$b2;}
  if(!$jpg||strlen($jpg)<2000){$mo=preg_match('/<(?:subStatusCode|statusString)>([^<]+)</',$b,$ms)?' ('.$ms[1].')':'';
   out(['error'=>$c!=200?"El lector respondió HTTP $c$mo":'El lector no devolvió una imagen'.$mo.'. Mira de frente al lector, a unos 50 cm y con buena luz, e inténtalo de nuevo.'],502);}
  if(strlen($jpg)>204800&&function_exists('imagecreatefromstring')){$im=@imagecreatefromstring($jpg); // el lector acepta fotos de hasta 200 KB
   if($im){$w=imagesx($im);$h=imagesy($im);$k=min(1,640/max($w,$h));$nn=imagescale($im,max(1,(int)round($w*$k)));ob_start();imagejpeg($nn,null,80);$j2=ob_get_clean();if(strlen($j2)>1000)$jpg=$j2;}}
  if(strlen($jpg)>204800)out(['error'=>'La imagen capturada supera 200 KB y no se pudo reducir (activa la extensión GD de PHP)'],422);
  $b64=base64_encode($jpg);
  if(!empty($in['persona'])){$id=q("SELECT id FROM personas WHERE id=?",[(int)$in['persona']])->fetchColumn();if(!$id||!pers_ok((int)$id))out(['error'=>'No tienes acceso a esa persona'],403);
   q("UPDATE personas SET foto=? WHERE id=?",[$b64,$id]);encolar((int)$id);out(['ok'=>1,'cola'=>procesar_cola()]);}
  out(['ok'=>1,'foto'=>$b64]);
 case 'persona':$id=q("SELECT id FROM personas WHERE codigo=?",[$in['codigo']])->fetchColumn();q("UPDATE personas SET todas=? WHERE id=?",[(int)$in['todas'],$id]);q("DELETE FROM persona_sede WHERE persona_id=?",[$id]);
  foreach($in['sedes'] as $s)q("INSERT INTO persona_sede VALUES(?,?)",[$id,(int)$s]);try{encolar((int)$id);procesar_cola();}catch(Throwable $e){}out(['ok'=>1]);
 }}
