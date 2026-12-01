<?php
// Módulo de endpoints: Backup
function api_backup($a,$in,$adm){ switch($a){
 case 'backup_descargar':
  $ok=clave_propia_ok($in['clave']??'','b');
  if($ok==='lim')out(['error'=>'Demasiados intentos. Espera 15 minutos.'],429);
  if(!$ok){audit('backup_clave_fallida');out(['error'=>'Contraseña incorrecta'],403);}
  session_write_close();set_time_limit(0);ignore_user_abort(false);
  $tmp=tempnam(sys_get_temp_dir(),'accbk_');if($tmp===false)throw new Exception('No se pudo crear el archivo temporal de la copia.');
  register_shutdown_function(function()use($tmp){@unlink($tmp);});
  backup_generar($tmp);$sz=(int)filesize($tmp);audit('backup_descargar','bytes='.$sz);
  header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="control-accesos-'.date('Ymd-His').'.accbk"');header('Content-Length: '.$sz);header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
  while(ob_get_level())ob_end_clean();readfile($tmp);exit;
 case 'backup_restaurar':
  $ok=clave_propia_ok($_POST['clave']??'','r');
  if($ok==='lim')out(['error'=>'Demasiados intentos. Espera 15 minutos.'],429);
  if(!$ok){audit('backup_clave_fallida');out(['error'=>'Contraseña incorrecta'],403);}
  session_write_close();set_time_limit(0);ignore_user_abort(true);
  $f=$_FILES['f']??null;
  if(!$f||($f['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name']))out(['error'=>'Selecciona una copia válida. Revisa upload_max_filesize y post_max_size del servidor.'],400);
  if(($f['size']??0)>512*1024*1024)out(['error'=>'La copia supera 512 MB.'],400);
  $head=null;$stats=['filas'=>0,'tablas'=>[]];
  backup_validar($f['tmp_name'],$head,$stats);
  $previa=backup_seguridad(); // copia de seguridad antes de tocar nada
  try{$total=backup_aplicar($f['tmp_name'],$head);}catch(Throwable $e){throw new Aviso($e->getMessage().' Se guardó una copia previa en '.$previa);}
  audit('backup_restaurado','filas='.$total.' archivo='.substr((string)($f['name']??''),0,80).' previa='.basename($previa));
  out(['ok'=>1,'filas'=>$total,'tablas'=>count($stats['tablas']),'solo_config'=>empty($head['_con_db']),'previa'=>$previa]);
 }}
