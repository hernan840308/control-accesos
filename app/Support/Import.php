<?php
// Módulo generado a partir del núcleo del portal.
function nrm($s){return preg_replace('/[^a-z0-9]/','',strtr(mb_strtolower(trim((string)$s),'UTF-8'),['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']));}
function xl_col($ref){preg_match('/^([A-Z]+)/',$ref,$m);$n=0;foreach(str_split($m[1]) as $ch)$n=$n*26+ord($ch)-64;return $n-1;}
function xlsx_rows($path){ // lee la hoja «Turnos» (o la primera) -> [nº de fila => [col => texto]]
 if(!class_exists('ZipArchive'))throw new Exception('Falta la extensión PHP «zip» para leer archivos .xlsx. Actívala, o guarda la plantilla como .csv y súbela.');
 $z=new ZipArchive;if($z->open($path)!==true)throw new Exception('No se pudo abrir el archivo: ¿es un .xlsx válido?');
 $ss=[];$x=$z->getFromName('xl/sharedStrings.xml');
 if($x!==false){$sx=@simplexml_load_string($x);if($sx)foreach($sx->si as $si){if(isset($si->t))$ss[]=(string)$si->t;else{$t='';foreach($si->r as $r)$t.=(string)$r->t;$ss[]=$t;}}}
 $target='xl/worksheets/sheet1.xml';
 $wb=@simplexml_load_string((string)$z->getFromName('xl/workbook.xml'));$rl=@simplexml_load_string((string)$z->getFromName('xl/_rels/workbook.xml.rels'));
 if($wb&&$rl){$map=[];foreach($rl->Relationship as $r)$map[(string)$r['Id']]=(string)$r['Target'];$first=true;
  foreach($wb->sheets->sheet as $sh){$rid=(string)$sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];$tg=$map[$rid]??null;if(!$tg)continue;
   $tg=ltrim($tg,'/');if(strpos($tg,'xl/')!==0)$tg='xl/'.$tg;
   if($first){$target=$tg;$first=false;}
   if(strcasecmp((string)$sh['name'],'Turnos')==0){$target=$tg;break;}}}
 $st0=$z->statName($target);if($st0&&$st0['size']>30000000)throw new Exception('La hoja de Excel es demasiado grande');
 $sd=$z->getFromName($target);if($sd===false)throw new Exception('No se encontró la hoja «Turnos» en el archivo');
 $sx=@simplexml_load_string($sd);if(!$sx)throw new Exception('La hoja de Excel no se pudo leer');
 $rows=[];$n=0;
 foreach($sx->sheetData->row as $r){$n++;$rn=(int)((string)$r['r']?:$n);$row=[];
  foreach($r->c as $c){$ci=isset($c['r'])?xl_col((string)$c['r']):count($row);$t=(string)$c['t'];$v=(string)$c->v;
   if($t=='s')$v=$ss[(int)$v]??'';
   elseif($t=='inlineStr'){$v='';if(isset($c->is->t))$v=(string)$c->is->t;else foreach($c->is->r as $rr)$v.=(string)$rr->t;}
   $row[$ci]=trim($v);}
  if($row)$rows[$rn]=$row;}
 $z->close();return $rows;}
function csv_rows($path){
 $c=(string)file_get_contents($path);$c=preg_replace('/^\xEF\xBB\xBF/','',$c);
 if(!mb_check_encoding($c,'UTF-8'))$c=mb_convert_encoding($c,'UTF-8','Windows-1252');
 $l=(string)strtok($c,"\n");$d=';';$best=-1;foreach([';',',',"\t"] as $x){$k=substr_count($l,$x);if($k>$best){$best=$k;$d=$x;}}
 $f=fopen('php://memory','r+');fwrite($f,$c);rewind($f);$rows=[];$n=0;
 while(($r=fgetcsv($f,0,$d,'"','\\'))!==false){$n++;if($r===[null])continue;$rows[$n]=array_map(fn($v)=>trim((string)$v),$r);}
 fclose($f);return $rows;}
function xl_fecha($v){$v=trim((string)$v);if($v==='')return null;
 if(preg_match('/^\d+(\.\d+)?$/',$v)){$f=(float)$v;
  if($f>=1&&$f<100000)return gmdate('Y-m-d',(int)(($f-25569)*86400)); // número de serie de Excel
  if(preg_match('/^\d{8}$/',$v)&&checkdate((int)substr($v,4,2),(int)substr($v,6,2),(int)substr($v,0,4)))return substr($v,0,4).'-'.substr($v,4,2).'-'.substr($v,6,2);
  return null;}
 if(preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/',$v,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]))return sprintf('%04d-%02d-%02d',$m[1],$m[2],$m[3]);
 if(preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})/',$v,$m)&&checkdate((int)$m[2],(int)$m[1],(int)$m[3]))return sprintf('%04d-%02d-%02d',$m[3],$m[2],$m[1]); // DD/MM/AAAA
 return null;}
function xl_hora($v){$v=trim((string)$v);if($v==='')return null;
 if(strpos($v,':')===false&&preg_match('/^\d*\.?\d+$/',$v)){$f=(float)$v;if($f>=0&&$f<=1){$m=(int)round($f*1440)%1440;return sprintf('%02d:%02d',intdiv($m,60),$m%60);}return null;} // fracción de día de Excel
 if(preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?\s*([ap]\.?\s?m\.?)?$/i',$v,$m)){$h=(int)$m[1];$mi=(int)$m[2];
  if(!empty($m[3])){$pm=stripos($m[3],'p')===0;if($h==12)$h=0;if($pm)$h+=12;}
  if($h<24&&$mi<60)return sprintf('%02d:%02d',$h,$mi);}
 return null;}
function xl_mes($v){ // devuelve [mes, año|null]: «Octubre», «oct», 10, «2026-10», «Octubre 2026» o una fecha de Excel
 $v=trim((string)$v);if($v==='')return null;
 if(preg_match('/^\d+(\.\d+)?$/',$v)&&(float)$v>=100){$f=xl_fecha($v);return $f?[(int)substr($f,5,2),(int)substr($f,0,4)]:null;}
 if(preg_match('/^(\d{4})-(\d{1,2})(-\d{1,2})?$/',$v,$m)&&(int)$m[2]>=1&&(int)$m[2]<=12)return [(int)$m[2],(int)$m[1]];
 $k=nrm($v);$y=preg_match('/(20\d{2})/',$v,$ym)?(int)$ym[1]:null;
 if(preg_match('/^\d{1,2}$/',$k)&&(int)$k>=1&&(int)$k<=12)return [(int)$k,null];
 $kk=preg_replace('/\d/','',$k);
 if(strlen($kk)>=3)foreach(['enero'=>1,'febrero'=>2,'marzo'=>3,'abril'=>4,'mayo'=>5,'junio'=>6,'julio'=>7,'agosto'=>8,'septiembre'=>9,'setiembre'=>9,'octubre'=>10,'noviembre'=>11,'diciembre'=>12] as $n=>$i)if(strpos($n,$kk)===0)return [$i,$y];
 return null;}
function turnos_importar($rows,$acceso=true){
 $res=['filas'=>0,'turnos'=>0,'personas_nuevas'=>0,'accesos'=>0,'errores'=>[],'cola'=>null];
 $sedes=[];foreach(q("SELECT id,nombre FROM sedes")->fetchAll() as $s){if(!sede_ok($s['id']))continue;$sedes[nrm($s['nombre'])]=(int)$s['id'];$sedes['#'.$s['id']]=(int)$s['id'];}
 $alias=['codigo'=>'cod','cedula'=>'cod','id'=>'cod','nombre'=>'nom','sede'=>'sede','mes'=>'mes','ano'=>'ano','anio'=>'ano','entrada'=>'i','salida'=>'f'];
 $col=[];$hdr=0;
 foreach($rows as $rn=>$r){$tmp=[];foreach($r as $ci=>$val){$k=nrm($val);if($k==='')continue;
   if(isset($alias[$k]))$tmp[$alias[$k]]=$ci;elseif(preg_match('/^\d{1,2}$/',$k)&&(int)$k>=1&&(int)$k<=31)$tmp['d'.(int)$k]=$ci;}
  if(isset($tmp['cod'])&&isset($tmp['sede'])){$col=$tmp;$hdr=$rn;break;}}
 if(!$hdr)throw new Exception('No se encontró la fila de encabezados (Código, Nombre, Sede, Mes, Año, Entrada, Salida, 1 … 31). Usa la plantilla descargada desde esta pantalla.');
 foreach(['cod'=>'Código','sede'=>'Sede','mes'=>'Mes','i'=>'Entrada','f'=>'Salida'] as $k=>$nmk)if(!isset($col[$k]))throw new Exception("Falta la columna «$nmk» en el archivo. Usa la plantilla.");
 $dcols=[];foreach($col as $k=>$ci)if(is_string($k)&&preg_match('/^d(\d+)$/',$k,$m))$dcols[(int)$m[1]]=$ci;
 if(!$dcols)throw new Exception('Faltan las columnas de los días (1 a 31). Usa la plantilla.');
 ksort($dcols);
 $g=fn($r,$k)=>isset($col[$k])?trim((string)($r[$col[$k]]??'')):'';
 $db=db();$db->beginTransaction();$afect=[];
 $ins=$db->prepare("REPLACE INTO turnos(persona_id,fecha,sede_id,inicio,fin) VALUES(?,?,?,?,?)");
 try{
 foreach($rows as $rn=>$r){
  if($rn<=$hdr)continue;
  $cod=preg_replace('/\.0+$/','',$g($r,'cod'));$nom=$g($r,'nom');$sT=$g($r,'sede');$mT=$g($r,'mes');$aT=preg_replace('/\.0+$/','',$g($r,'ano'));$iT=$g($r,'i');$fT=$g($r,'f');
  $marc=[];foreach($dcols as $dn=>$ci){$raw=trim((string)($r[$ci]??''));if($raw!==''&&!in_array(nrm($raw),['0','no','n','false']))$marc[]=$dn;}
  if($cod===''&&$nom===''&&$sT===''&&$mT===''&&$iT===''&&$fT===''&&!$marc)continue; // fila vacía
  $res['filas']++;$err=null;
  $sid=$sedes[nrm($sT)]??($sedes['#'.$sT]??null);$ini=xl_hora($iT);$fin=xl_hora($fT);$mm=xl_mes($mT);
  $mes=$mm?$mm[0]:0;
  $anio=preg_match('/^20\d{2}$/',$aT)?(int)$aT:(($mm&&$mm[1])?$mm[1]:(int)date('Y')); // sin año: el del mes escrito o el año actual
  $dim=$mes?(int)date('t',mktime(0,0,0,$mes,1,$anio)):0;
  $dias=array_values(array_filter($marc,fn($x)=>$x<=$dim));
  if($cod==='')$err='falta el código';
  elseif(!$sid)$err='la sede «'.$sT.'» no existe o no tienes acceso (escríbela igual que en Configuración)';
  elseif(!$mes)$err='mes vacío o inválido (elígelo de la lista, por ejemplo Octubre)';
  elseif(!$ini)$err='hora de «Entrada» vacía o inválida';
  elseif(!$fin)$err='hora de «Salida» vacía o inválida';
  elseif($ini===$fin)$err='la entrada y la salida son iguales';
  elseif(!$dias)$err='no hay días marcados con X válidos para ese mes';
  if(!$err){
   $p=q("SELECT id,nombre,todas FROM personas WHERE codigo=?",[$cod])->fetch();$nueva=false;
   if(!$p){if(!puede('personal'))$err='la persona «'.$cod.'» no existe y no tienes permiso para crear personas';elseif($nom==='')$err='la persona «'.$cod.'» no existe y falta su nombre para crearla';
    else{q("INSERT INTO personas(codigo,nombre,tarjeta,todas) VALUES(?,?,'',?)",[$cod,$nom,$acceso?0:1]);$pid=(int)$db->lastInsertId();$p=['id'=>$pid,'nombre'=>$nom,'todas'=>$acceso?0:1];$nueva=true;$res['personas_nuevas']++;}}
   elseif($nom!==''&&trim((string)$p['nombre'])===''&&(($GLOBALS['PERM']['adm']??false)||(int)$p['todas']!==1))q("UPDATE personas SET nombre=? WHERE id=?",[$nom,$p['id']]);}
  if($err){$res['errores'][]="Fila $rn: $err (no se importó)";continue;}
  $pid=(int)$p['id'];
  if($acceso&&$p['todas']!=1){$n=q("INSERT IGNORE INTO persona_sede(persona_id,sede_id) VALUES(?,?)",[$pid,$sid])->rowCount();if($n){$res['accesos']+=$n;$afect[$pid]=1;}}
  if($nueva)$afect[$pid]=1;
  foreach($dias as $dn){$ins->execute([$pid,sprintf('%04d-%02d-%02d',$anio,$mes,$dn),$sid,$ini,$fin]);$res['turnos']++;}
 }
 $db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 foreach(array_keys($afect) as $pid)encolar((int)$pid);
 if($afect){try{$res['cola']=procesar_cola();}catch(Throwable $e){$res['cola']=['enviadas'=>0,'fallidas'=>count($afect)];}}
 return $res;}

