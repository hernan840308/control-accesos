<?php
// Módulo generado a partir del núcleo del portal.
function perm_de($u){
 if(($u['rol']??'')=='admin')return ['p'=>array_keys(PERMISOS),'cam'=>null,'sed'=>null,'adm'=>true];
 return ['p'=>(isset($u['permisos'])&&is_array($u['permisos']))?array_values(array_intersect($u['permisos'],array_keys(PERMISOS))):PERM_DEF,
  'cam'=>(isset($u['camaras'])&&is_array($u['camaras']))?array_map('intval',$u['camaras']):null, // null = todas
  'sed'=>(isset($u['sedes'])&&is_array($u['sedes']))?array_map('intval',$u['sedes']):null,'adm'=>false];}
function puede($k){return in_array($k,$GLOBALS['PERM']['p']??[],true);}
function cam_ok($id){$c=$GLOBALS['PERM']['cam']??null;return $c===null||in_array((int)$id,$c,true);}
function sede_ok($id){$s=$GLOBALS['PERM']['sed']??null;return $s===null||in_array((int)$id,$s,true);}
function sede_ids(){$s=$GLOBALS['PERM']['sed']??null;return $s===null?null:($s?implode(',',array_map('intval',$s)):'0');}
function sede_w($col,$pre=' WHERE '){$l=sede_ids();return $l===null?'':"$pre$col IN ($l)";} // filtro SQL por sedes permitidas
function pers_w($pre=' WHERE '){$l=sede_ids();return $l===null?'':"$pre(EXISTS(SELECT 1 FROM persona_sede x WHERE x.persona_id=personas.id AND x.sede_id IN ($l)) OR EXISTS(SELECT 1 FROM turnos t0 WHERE t0.persona_id=personas.id AND t0.sede_id IN ($l)))";} // personas visibles según las sedes permitidas
function pers_gestion_w($pre=' WHERE ',$al='personas'){ // personas que puede gestionar un usuario con sedes limitadas (incluye las de acceso global)
 $l=sede_ids();return $l===null?'':"$pre($al.todas=1 OR EXISTS(SELECT 1 FROM persona_sede x WHERE x.persona_id=$al.id AND x.sede_id IN ($l)) OR EXISTS(SELECT 1 FROM turnos t0 WHERE t0.persona_id=$al.id AND t0.sede_id IN ($l)))";}
function pers_ok($pid){$l=sede_ids();if($l===null)return true;return (bool)q("SELECT 1 FROM personas".pers_gestion_w(' WHERE ','personas')." AND personas.todas=0 AND id=?",[(int)$pid])->fetchColumn();} // las personas con acceso global solo las modifica un administrador
function pers_id_codigo($cod){$l=sede_ids();return q("SELECT id FROM personas WHERE codigo=?".pers_gestion_w(' AND ','personas').($l===null?'':' AND personas.todas=0'),[(string)$cod])->fetchColumn();}
