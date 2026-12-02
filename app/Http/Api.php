<?php
// Front controller de la API: autenticación, permisos y despacho a módulos.
// ---- API autenticada ----
if($a=$_GET['api']??null){
 if(in_array($a,['stream','av_live','av_play']))@ini_set('display_errors','0'); // CORRECCIÓN: los errores de PHP no se mezclan con el flujo de video
 try{
 $in=json_decode(file_get_contents('php://input'),true)?:[];
 if(!dd()){$tk=inst_token();out(['error'=>'ruta','token_ok'=>$tk!==null,'sugerida'=>dirname(rtrim($_SERVER['DOCUMENT_ROOT']??APP_ROOT,'/\\')).DIRECTORY_SEPARATOR.'control_accesos_datos','web'=>$_SERVER['DOCUMENT_ROOT']??APP_ROOT],401);}
 if(empty(cfg()['usuarios'])){$tk=inst_token();out(['error'=>'setup','token_ok'=>$tk!==null],401);}
 if($a=='login'){$ik='i:'.ip_cliente();$uk='u:'.strtolower(trim((string)($in['usuario']??'')));$un=trim((string)($in['usuario']??''));
  foreach([[$ik,10],[$uk,8]] as [$k,$mx]){$g=lim_get($k);if(count($g)>=$mx){audit('login_bloqueado','',$un);out(['error'=>'Demasiados intentos fallidos. Intenta de nuevo en '.max(1,(int)ceil((min($g)+900-time())/60)).' min.'],429);}}
  $u=null;foreach(cfg()['usuarios'] as $x)if(strcasecmp($x['usuario'],$un)==0)$u=$x;
  if(!$u||!password_verify($in['clave']??'',$u['hash'])){lim_add($ik);lim_add($uk);audit('login_fallido','',$un);out(['error'=>'Credenciales inválidas'],401);}
  lim_clr($uk);session_regenerate_id(true);$_SESSION['u']=$u['usuario'];$_SESSION['rol']=$u['rol'];$_SESSION['csrf']=bin2hex(random_bytes(16));$_SESSION['t']=time();$_SESSION['sv']=(int)($u['sv']??0);if(!empty($u['cambiar']))$_SESSION['cambiar']=1;else unset($_SESSION['cambiar']);audit('login','',$u['usuario']);out(['ok'=>1]);}
 if($a=='logout'){audit('logout');session_destroy();out(['ok'=>1]);}
 if(empty($_SESSION['u']))out(['error'=>'auth'],401);
 if(time()-(int)($_SESSION['t']??time())>IDLE){session_destroy();out(['error'=>'auth'],401);} // sesión caducada por inactividad
 $_SESSION['t']=time();
 $uu=null;foreach((cfg()['usuarios']??[]) as $x)if(strcasecmp($x['usuario'],(string)$_SESSION['u'])==0)$uu=$x;
 if(!$uu||(int)($uu['sv']??0)!==(int)($_SESSION['sv']??0)){session_destroy();out(['error'=>'auth'],401);} // la contraseña cambió o el usuario ya no existe: se cierran las demás sesiones
 $_SESSION['rol']=$uu['rol']; // el rol siempre es el vigente
 if(!empty($_SESSION['cambiar'])&&!in_array($a,['me','logout','clave_cambiar']))out(['error'=>'cambiar'],403); // con contraseña temporal solo se puede cambiar la contraseña
 $GLOBALS['PERM']=perm_de($uu);
 $nec=[ // endpoint => permisos que lo habilitan (basta uno); lo que no está aquí es solo para administradores o para cualquier usuario
  'live'=>['live'],'informe'=>['rep'],'festivos'=>['cal'],'cams'=>['cam','rec','rec_dl'],'snap'=>['cam'],'av_live'=>['cam'],'av_play'=>['rec'],'rec_search'=>['rec','rec_dl'],'rec_descargar'=>['rec_dl'],
  'turnos'=>['turnos','turnos_edit'],'turno_asignar'=>['turnos_edit'],'turno_borrar'=>['turnos_edit'],'turnos_importar'=>['turnos_edit'],'turnos_plantilla'=>['turnos_edit'],
  'personal'=>['personal'],'persona_guardar'=>['personal'],'persona_borrar'=>['personal'],'huella_capturar'=>['personal'],'rostro_capturar'=>['personal'],'rostros_lote'=>['personal'],'tarjeta_capturar'=>['personal'],'lector_importar'=>['personal']]; // sincronizar todo y reintentar la cola son solo para administradores
 if($a=='stream')$nec['stream']=!empty($_GET['ini'])?['rec','rec_dl']:['cam'];
 if(isset($nec[$a])&&!$GLOBALS['PERM']['adm']&&!array_intersect($nec[$a],$GLOBALS['PERM']['p']))out(['error'=>'No tienes permiso para esta sección'],403);
 $GETOK=['me','live','festivos','informe','cfg','turnos','cams','snap','stream','av_live','av_play','rec_descargar','logoimg','turnos_plantilla','diag','personal','auditoria','speedtest_hist','sync_status'];
 if($_SERVER['REQUEST_METHOD']!='POST'&&!in_array($a,$GETOK))out(['error'=>'Método no permitido: esta acción solo acepta POST'],405); // las acciones que cambian datos nunca se ejecutan por GET
 if($_SERVER['REQUEST_METHOD']=='POST'&&!hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF']??''))out(['error'=>'csrf'],403);
 $adm=$_SESSION['rol']=='admin';
 if(!empty(cfg()['db'])&&aj('schema')!='10'){try{tablas();setaj('schema','10');}catch(Throwable $e){}} // actualiza las tablas tras una nueva versión
 if(in_array($a,['sync','personal','persona_guardar','persona_borrar','huella_capturar','diag','lector_importar','lectores_sync','cola_reintentar','turno_asignar','turno_borrar','turnos_importar','turnos_plantilla','ruta_mover','tarjeta_capturar','rostros_lote','rostro_capturar','auditoria','cert_confiar','speedtest','speedtest_hist','usuario_reset','usuario_permisos','cfg','db','ajustes','sede_save','sede_del','lector_save','lector_del','dvr_save','dvr_del','dvr_test','dvr_audio','cam_save','persona','usuario','logo','backup_descargar','backup_restaurar'])&&!$adm&&!isset($nec[$a]))out(['error'=>'Solo administradores'],403);
 if(in_array($a,['persona_guardar','persona_borrar','huella_capturar','rostro_capturar','rostros_lote','tarjeta_capturar','turno_asignar','turno_borrar','turnos_importar','ruta_mover','db','ajustes','sede_save','sede_del','lector_save','lector_del','lector_importar','lectores_sync','cola_reintentar','dvr_save','dvr_del','cam_save','persona','usuario','logo','rec_descargar','speedtest'])){
  $det=[];foreach(['codigo','id','usuario','rol','nombre','lector','persona','sede','dedo','canal'] as $k)if(isset($in[$k])&&is_scalar($in[$k]))$det[]=$k.'='.substr((string)$in[$k],0,40);
  if($a=='rec_descargar')$det=['cam='.(int)($_GET['id']??0),'ini='.substr((string)($_GET['ini']??''),0,19),'fin='.substr((string)($_GET['fin']??''),0,19)];
  audit($a,implode(' ',$det));}
  if(in_array($a,['sync','live','sync_status','stream','av_live','av_play','rec_descargar','speedtest','dvr_audio'],true))@session_write_close(); // no retener el bloqueo de sesión en operaciones largas
  api_dispatch($a,$in,$adm);
}catch(Throwable $e){error_log('[accesos] '.($a??'').': '.$e->getMessage());
 if($e instanceof Aviso)out(['error'=>$e->getMessage()],400);
 $esAdm=(($_SESSION['rol']??'')=='admin');
 out(['error'=>$esAdm?(($e instanceof PDOException&&$a!='db')?'Error de base de datos: revisa el registro de errores del servidor':$e->getMessage()):'Error interno del servidor'],500);}
 out(['error'=>'no existe'],404);}
