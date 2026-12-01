<?php
// Módulo de endpoints: Auth
function api_auth($a,$in,$adm){ switch($a){
 case 'me':out(['permisos'=>$GLOBALS['PERM']['p'],'cambiar'=>!empty($_SESSION['cambiar']),'u'=>$_SESSION['u'],'rol'=>$_SESSION['rol'],'csrf'=>$_SESSION['csrf'],'empresa'=>aj('empresa','Mi Empresa'),'logo'=>is_file(dd().'/logo.png'),'ruta'=>$adm?dd():null,'ruta_riesgo'=>$adm&&ruta_en_web(dd())]);
 case 'usuario': // el administrador crea o actualiza un usuario: la contraseña que pone es TEMPORAL y el usuario debe cambiarla al entrar
  $un=trim((string)($in['usuario']??''));if(strlen((string)($in['clave']??''))<10||$un==='')out(['error'=>'Usuario requerido y clave de 10+ caracteres'],400);
  $yo=strcasecmp($un,(string)$_SESSION['u'])==0;$sv=0;
  $res=cfg_mut(function($c)use($un,$in,$yo,&$sv){
   $uc=[];$ant=[];foreach($c['usuarios'] as $x){if(strcasecmp($x['usuario'],$un)==0){$sv=(int)($x['sv']??0)+1;$ant=array_intersect_key($x,['permisos'=>1,'camaras'=>1,'sedes'=>1]);continue;}$uc[]=$x;}
   $nu=['usuario'=>$un,'hash'=>password_hash($in['clave'],PASSWORD_DEFAULT),'rol'=>($in['rol']??'')=='admin'?'admin':'consulta','sv'=>$sv]+$ant; // se conservan los permisos que ya tenía
   if(!$yo)$nu['cambiar']=true;
   $uc[]=$nu;$c['usuarios']=$uc;
   if(!array_filter($c['usuarios'],fn($u)=>$u['rol']=='admin'))throw new Aviso('Debe existir al menos un administrador');
   return $c;});
  if($res===false)out(['error'=>'No se pudo guardar la configuración: revisa los permisos de la carpeta de datos'],500);
  if($yo)$_SESSION['sv']=$sv;
  lim_clr('u:'.strtolower($un));out(['ok'=>1,'temporal'=>!$yo]);
 case 'usuario_permisos': // el administrador define a qué secciones, cámaras y sedes tiene acceso un usuario
  $un=trim((string)($in['usuario']??''));
  $res=cfg_mut(function($c)use($un,$in){
   $ix=null;foreach($c['usuarios'] as $k=>$x)if(strcasecmp($x['usuario'],$un)==0)$ix=$k;
   if($ix===null)throw new Aviso('Usuario no encontrado');
   if($c['usuarios'][$ix]['rol']=='admin')throw new Aviso('Los administradores siempre tienen todos los permisos');
   $c['usuarios'][$ix]['permisos']=array_values(array_intersect(array_map('strval',(array)($in['permisos']??[])),array_keys(PERMISOS)));
   $idc=array_map('intval',q("SELECT id FROM camaras")->fetchAll(PDO::FETCH_COLUMN));$ids=array_map('intval',q("SELECT id FROM sedes")->fetchAll(PDO::FETCH_COLUMN));
   if(isset($in['camaras'])&&is_array($in['camaras']))$c['usuarios'][$ix]['camaras']=array_values(array_intersect(array_map('intval',$in['camaras']),$idc));else unset($c['usuarios'][$ix]['camaras']);
   if(isset($in['sedes'])&&is_array($in['sedes']))$c['usuarios'][$ix]['sedes']=array_values(array_intersect(array_map('intval',$in['sedes']),$ids));else unset($c['usuarios'][$ix]['sedes']);
   return $c;});
  if($res===false)out(['error'=>'No se pudo guardar la configuración'],500);
  $x=null;foreach($res['usuarios'] as $u)if(strcasecmp($u['usuario'],$un)==0)$x=$u;
  audit('usuario_permisos','usuario='.$x['usuario'].' secciones='.implode(',',$x['permisos']).' camaras='.(isset($x['camaras'])?count($x['camaras']):'todas').' sedes='.(isset($x['sedes'])?count($x['sedes']):'todas'));
  out(['ok'=>1]);
 case 'usuario_reset': // el administrador genera una contraseña temporal para otro usuario
  $un=trim((string)($in['usuario']??''));if(strcasecmp($un,(string)$_SESSION['u'])==0)out(['error'=>'Para tu propia contraseña usa «Cambiar mi contraseña»'],400);
  $al='ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';$t='';for($i=0;$i<12;$i++)$t.=$al[random_int(0,strlen($al)-1)];$t=implode('-',str_split($t,4));
  $res=cfg_mut(function($c)use($un,$t){
   $ix=null;foreach($c['usuarios'] as $k=>$x)if(strcasecmp($x['usuario'],$un)==0)$ix=$k;
   if($ix===null)throw new Aviso('Usuario no encontrado');
   $c['usuarios'][$ix]['hash']=password_hash($t,PASSWORD_DEFAULT);$c['usuarios'][$ix]['cambiar']=true;$c['usuarios'][$ix]['sv']=(int)($c['usuarios'][$ix]['sv']??0)+1; // sv: cierra las sesiones abiertas de ese usuario
   return $c;});
  if($res===false)out(['error'=>'No se pudo guardar la configuración'],500);
  lim_clr('u:'.strtolower($un));audit('usuario_reset','usuario='.$un);
  out(['ok'=>1,'usuario'=>$un,'temporal'=>$t]);
 case 'clave_cambiar': // cada usuario cambia su propia contraseña (también es el paso obligatorio con una contraseña temporal)
  $ck='c:'.strtolower((string)$_SESSION['u']);if(count(lim_get($ck))>=5)out(['error'=>'Demasiados intentos con la contraseña actual. Espera unos minutos.'],429);
  $act=(string)($in['actual']??'');$nue=(string)($in['nueva']??'');
  $res=cfg_mut(function($c)use($ck,$act,$nue){
   $ix=null;foreach($c['usuarios'] as $k=>$x)if(strcasecmp($x['usuario'],(string)$_SESSION['u'])==0)$ix=$k;
   if($ix===null)throw new Aviso('Usuario no encontrado');
   if(!password_verify($act,$c['usuarios'][$ix]['hash'])){lim_add($ck);audit('clave_cambio_fallido');throw new Aviso('La contraseña actual no es correcta');}
   if(strlen($nue)<10)throw new Aviso('La nueva contraseña debe tener 10 caracteres o más');
   if($nue===$act)throw new Aviso('La nueva contraseña debe ser distinta de la actual');
   if(strcasecmp($nue,(string)$_SESSION['u'])==0)throw new Aviso('La contraseña no puede ser igual al nombre de usuario');
   $c['usuarios'][$ix]['hash']=password_hash($nue,PASSWORD_DEFAULT);unset($c['usuarios'][$ix]['cambiar']);$c['usuarios'][$ix]['sv']=(int)($c['usuarios'][$ix]['sv']??0)+1;
   return $c;});
  if($res===false)out(['error'=>'No se pudo guardar la configuración'],500);
  $sv=0;foreach($res['usuarios'] as $x)if(strcasecmp($x['usuario'],(string)$_SESSION['u'])==0)$sv=(int)($x['sv']??0);
  lim_clr($ck);audit('clave_cambiada');$_SESSION['sv']=$sv;unset($_SESSION['cambiar']);session_regenerate_id(true);out(['ok'=>1]);
 }}
