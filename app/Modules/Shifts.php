<?php
// Módulo de endpoints: Shifts
function api_shifts($a,$in,$adm){ switch($a){
 case 'turnos':$d1=(string)($_GET['d']??date('Y-m-01'));$h1=(string)($_GET['h']??date('Y-m-t'));
  if(!fecha_ok($d1)||!fecha_ok($h1)||$h1<$d1)out(['error'=>'Fechas inválidas'],400);
  out(['sedes'=>q("SELECT id,nombre FROM sedes".sede_w('id')." ORDER BY id")->fetchAll(),'personas'=>q("SELECT id,codigo,nombre FROM personas WHERE activo=1".pers_w(' AND ')." ORDER BY nombre")->fetchAll(),
   'turnos'=>q("SELECT t.id,t.fecha,t.inicio,t.fin,p.nombre,p.codigo,s.nombre sede FROM turnos t JOIN personas p ON p.id=t.persona_id JOIN sedes s ON s.id=t.sede_id WHERE t.fecha BETWEEN ? AND ?".sede_w('t.sede_id',' AND ')." ORDER BY t.fecha,p.nombre",[$d1,$h1])->fetchAll()]);
 case 'turno_asignar':$sede=(int)($in['sede']??0);if(!sede_ok($sede))out(['error'=>'No tienes acceso a esa sede'],403);
  $dias=array_values(array_unique(array_filter(array_map('intval',is_array($in['dias']??null)?$in['dias']:[]),fn($d)=>$d>=0&&$d<=6)));
  $pers=array_values(array_unique(array_filter(array_map('intval',is_array($in['personas']??null)?$in['personas']:[]),fn($p)=>$p>0)));
  $ini=strtotime((string)($in['desde']??''));$fin=strtotime((string)($in['hasta']??''));
  $hi=(string)($in['inicio']??'');$hf=(string)($in['fin']??'');
  if(!$dias||!$pers||$ini===false||$fin===false||$fin<$ini||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$hi)||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$hf))out(['error'=>'Datos del turno inválidos'],400);
  if($fin-$ini>400*86400)$fin=$ini+400*86400;
  $pdo=db();$pdo->beginTransaction();
  try{foreach($pers as $pid)if(q("SELECT id FROM personas WHERE id=?".pers_w(' AND '),[$pid])->fetchColumn())
    for($t=$ini;$t<=$fin;$t=strtotime('+1 day',$t))if(in_array((int)date('w',$t),$dias,true))
      q("REPLACE INTO turnos(persona_id,fecha,sede_id,inicio,fin) VALUES(?,?,?,?,?)",[$pid,date('Y-m-d',$t),$sede,$hi,$hf]);
   $pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
  out(['ok'=>1]);
 case 'turno_borrar':$ts=q("SELECT sede_id FROM turnos WHERE id=?",[(int)$in['id']])->fetchColumn();if($ts!==false&&!sede_ok($ts))out(['error'=>'No tienes acceso a esa sede'],403);q("DELETE FROM turnos WHERE id=?",[(int)$in['id']]);out(['ok'=>1]);
 case 'turnos_plantilla':$f=APP_ROOT.'/plantilla_turnos.xlsx'; // sube plantilla_turnos.xlsx junto a este archivo; si no existe se entrega un CSV con los encabezados
  if(is_file($f)){header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename=plantilla_turnos.xlsx');header('Content-Length: '.filesize($f));readfile($f);exit;}
  header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename=plantilla_turnos.csv');echo "\xEF\xBB\xBF"."Código;Nombre;Sede;Mes;Año;Entrada;Salida;".implode(';',range(1,31))."\r\n";exit;
 case 'turnos_importar':set_time_limit(300);
  if(empty($_FILES['f']['tmp_name'])||($_FILES['f']['error']??1)!==UPLOAD_ERR_OK)out(['error'=>'Selecciona el archivo de la plantilla (.xlsx o .csv)'],400);
  if($_FILES['f']['size']>5*1024*1024)out(['error'=>'El archivo supera 5 MB'],400);
  $ext=strtolower(pathinfo($_FILES['f']['name'],PATHINFO_EXTENSION));
  if(!in_array($ext,['xlsx','csv']))out(['error'=>'Formato no admitido: usa la plantilla .xlsx (o .csv)'],400);
  out(turnos_importar($ext=='csv'?csv_rows($_FILES['f']['tmp_name']):xlsx_rows($_FILES['f']['tmp_name']),($_POST['acceso']??'1')=='1'&&puede('personal')));
 }}
