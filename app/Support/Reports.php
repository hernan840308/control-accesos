<?php
// Módulo generado a partir del núcleo del portal.
function hm($s){return sprintf('%02d:%02d',intdiv($s,3600),intdiv($s%3600,60));}
function fecha_ok($d){return is_string($d)&&preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$d,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]);}
function informe($d,$h,$sede){
 if(!fecha_ok((string)$d)||!fecha_ok((string)$h))throw new Aviso('Fechas inválidas');
 if(strtotime($h)<strtotime($d))throw new Aviso('La fecha final es anterior a la inicial');
 if(strtotime($h)-strtotime($d)>366*86400)throw new Aviso('El rango máximo del reporte es de 366 días');
 if($sede&&!sede_ok($sede))throw new Aviso('No tienes acceso a esa sede');
 $min=(int)aj('minimo_seg',120);$jor=(float)aj('jornada_horas',8)*3600;$fe=[];
 for($y=(int)substr($d,0,4);$y<=(int)substr($h,0,4);$y++)$fe+=festivos($y);
 $sql="SELECT m.persona_codigo c,COALESCE(p.nombre,m.nombre) n,m.ts FROM marcaciones m JOIN dispositivos v ON v.id=m.dispositivo_id LEFT JOIN personas p ON p.codigo=m.persona_codigo WHERE m.ts BETWEEN ? AND ?".($sede?" AND v.sede_id=".(int)$sede:"").sede_w('v.sede_id',' AND ')." ORDER BY c,m.ts";
 $g=[];$nom=[];foreach(q($sql,["$d 00:00:00","$h 23:59:59"])->fetchAll() as $r){$nom[$r['c']]=$r['n'];$g[$r['c']][substr($r['ts'],0,10)][]=strtotime($r['ts']);}
 foreach(q("SELECT codigo,nombre FROM personas".pers_w())->fetchAll() as $p)$nom[$p['codigo']]=$p['nombre']?:($nom[$p['codigo']]??'');
 $rows=[];$res=[];$T=[];foreach(q("SELECT p.codigo c,t.fecha,t.inicio,t.fin FROM turnos t JOIN personas p ON p.id=t.persona_id WHERE t.fecha BETWEEN ? AND ?",[$d,$h])->fetchAll() as $z)$T[$z['c']][$z['fecha']]=[$z['inicio'],$z['fin']];
 for($t=strtotime($d);$t<=strtotime($h)&&$t<=time();$t=strtotime('+1 day',$t)){$f=date('Y-m-d',$t);$lab=date('w',$t)!=0&&!isset($fe[$f]);
  $i0=strtotime("$f ".aj('turno_inicio','07:00'));$i1=strtotime("$f ".aj('turno_fin','17:00'));$mg=(int)aj('margen_min',120)*60;$G=[$i0,$i1,$lab,$jor];
  foreach($nom as $c=>$n){[$i0,$i1,$lab,$jor]=$G;if(isset($T[$c])){$as=$T[$c][$f]??null;$lab=(bool)$as;if($as){$i0=strtotime("$f $as[0]");$i1=strtotime("$f $as[1]");if($i1<=$i0)$i1+=86400;$jor=$i1-$i0;}}$m=[];foreach($g[$c][$f]??[] as $x)if($x>=$i0-$mg&&$x<=$i1+$mg&&(!$m||$x-end($m)>=$min))$m[]=$x;
   if(!$m&&!$lab)continue;$ev=[];$k=count($m);$w=$k>1?end($m)-$m[0]:0;$lost=$lab&&$k>1?max(0,$m[0]-$i0)+max(0,$i1-end($m)):0;
   for($i=0;$i<$k;$i++)$ev[]=date('H:i',$m[$i]).' '.($i==$k-1&&$k>1?'Salida del turno':'Ingreso');
   $inc=$k==1;$aus=$lab?max(0,$jor-$w):0;
   $est=!$k?'Ausente':($inc?'Marcación incompleta':(!$lab?'Trabajó día no laboral':($aus>0?'Jornada incompleta':'Completo')));
   $rows[]=['fecha'=>$f,'dia'=>['Dom','Lun','Mar','Mié','Jue','Vie','Sáb'][date('w',$t)],'codigo'=>$c,'nombre'=>$n,'entrada'=>$k?date('H:i',$m[0]):'','salida'=>$k>1&&!$inc?date('H:i',end($m)):'','marcaciones'=>$k,'detalle'=>implode(' → ',$ev),'trabajadas'=>hm($w),'perdido'=>hm($lost),'ausente'=>hm($aus),'estado'=>$est,'festivo'=>$fe[$f]??''];
   $R=&$res[$c];$R=$R??['codigo'=>$c,'nombre'=>$n,'dias_asistidos'=>0,'dias_ausente'=>0,'_w'=>0,'_l'=>0,'_a'=>0];
   if($k)$R['dias_asistidos']++;elseif($lab)$R['dias_ausente']++;$R['_w']+=$w;$R['_l']+=$lost;$R['_a']+=$aus;unset($R);}}
 foreach($res as &$R){$R['trabajadas']=hm($R['_w']);$R['perdido']=hm($R['_l']);$R['ausente']=hm($R['_a']);unset($R['_w'],$R['_l'],$R['_a']);}
 return ['desde'=>$d,'hasta'=>$h,'empresa'=>aj('empresa','Mi Empresa'),'resumen'=>array_values($res),'detalle'=>$rows];}
function xls($hojas,$name){header('Content-Type: application/vnd.ms-excel; charset=utf-8');header("Content-Disposition: attachment; filename=$name.xls");
 echo '<?xml version="1.0" encoding="UTF-8"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Styles><Style ss:ID="h"><Font ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#0B5CAD" ss:Pattern="Solid"/></Style></Styles>';
 foreach($hojas as $nm=>$rs){echo '<Worksheet ss:Name="'.$nm.'"><Table>';if($rs){echo '<Row>';foreach(array_keys($rs[0]) as $k)echo '<Cell ss:StyleID="h"><Data ss:Type="String">'.strtoupper($k).'</Data></Cell>';echo '</Row>';
  foreach($rs as $r){echo '<Row>';foreach($r as $v)echo '<Cell><Data ss:Type="String">'.htmlspecialchars($v).'</Data></Cell>';echo '</Row>';}}echo '</Table></Worksheet>';}
 echo '</Workbook>';exit;}

// ---- Importar turnos y personal desde plantilla (Excel .xlsx o .csv) ----
