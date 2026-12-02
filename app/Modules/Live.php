<?php
// Módulo de endpoints: Live
function api_live($a,$in,$adm){ switch($a){
 case 'live':if(time()-(int)aj('last_sync',0)>20){setaj('last_sync',time());try{sync_job_start(null,0);}catch(Throwable $e){}}
  out(q("SELECT m.ts,COALESCE(p.nombre,m.nombre) n,m.persona_codigo c,s.nombre sede,(p.id IS NULL OR p.todas=1 OR EXISTS(SELECT 1 FROM persona_sede x WHERE x.persona_id=p.id AND x.sede_id=s.id)) ok FROM marcaciones m JOIN dispositivos v ON v.id=m.dispositivo_id JOIN sedes s ON s.id=v.sede_id LEFT JOIN personas p ON p.codigo=m.persona_codigo".sede_w('v.sede_id')." ORDER BY m.ts DESC LIMIT 40")->fetchAll());
 case 'sync':out(sync_job_start($in['desde']??null,(int)($in['lector']??0)));
 case 'sync_status':out(sync_job_state());
 case 'festivos':out(festivos((int)($_GET['y']??date('Y'))));
 case 'informe':$r=informe($_GET['d'],$_GET['h'],$_GET['sede']??0);
  if(($_GET['fmt']??'')=='xls')xls(['Resumen'=>$r['resumen'],'Detalle'=>array_map(fn($x)=>array_diff_key($x,['festivo'=>1]),$r['detalle'])],"asistencia_$_GET[d]_$_GET[h]");out($r);
 }}
