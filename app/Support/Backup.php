<?php
// Módulo generado a partir del núcleo del portal.
function file_put_seguro($f,$data,$mode=0600){$t=$f.'.'.bin2hex(random_bytes(4)).'.tmp';if(@file_put_contents($t,$data,LOCK_EX)===false)return false;@chmod($t,$mode);
 if(@rename($t,$f))return true;@unlink($t);$r=@file_put_contents($f,$data,LOCK_EX);@chmod($f,$mode);return $r!==false;}
function backup_tablas(){return ['sedes','dispositivos','dvrs','camaras','personas','huellas','cola','turnos','persona_sede','marcaciones','speedtests','auditoria','tarjetas'];}
function backup_generar($file,$allowNoDb=false){
 $c=cfg();if(!is_array($c))throw new Aviso('La configuración no está disponible.');
 $hasDb=!empty($c['db']);if(!$hasDb&&!$allowNoDb)throw new Aviso('Configura la base de datos antes de descargar una copia completa.');
 $incluidas=[];
 if($hasDb){try{$ex=[];foreach(db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $x)$ex[$x]=1;foreach(backup_tablas() as $t)if(isset($ex[$t]))$incluidas[]=$t;}catch(Throwable $e){if(!$allowNoDb)throw $e;$hasDb=false;$incluidas=[];}}
 $d=dd();$sec=is_file("$d/secret.key")?base64_encode((string)file_get_contents("$d/secret.key")):null;
 $logo=is_file("$d/logo.png")?base64_encode((string)file_get_contents("$d/logo.png")):null;
 $h=@fopen($file,'wb');if(!$h)throw new Aviso('No se pudo crear el archivo de copia.');
 $tx=false;
 try{
  $line=json_encode(['app'=>'control-accesos','formato'=>1,'version'=>VERSION,'fecha'=>date('c'),'con_db'=>$hasDb,'tablas'=>$incluidas,'config'=>$c,'secret'=>$sec,'logo'=>$logo],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
  if($line===false||fwrite($h,$line."\n")===false)throw new Aviso('No se pudo escribir la cabecera de la copia.');
  if($hasDb){
   try{db()->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');$tx=true;}catch(Throwable $e){} // foto consistente si el motor lo permite
   foreach($incluidas as $t){
    try{$cols=db()->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);}catch(Throwable $e){continue;}
    if(!$cols)continue;
    $pk=[];try{foreach(db()->query("SHOW KEYS FROM `$t` WHERE Key_name='PRIMARY'")->fetchAll(PDO::FETCH_ASSOC) as $kk)$pk[(int)$kk['Seq_in_index']]=$kk['Column_name'];}catch(Throwable $e){}
    ksort($pk);$order=$pk?' ORDER BY `'.implode('`,`',$pk).'`':'';
    $n=$t==='personas'?25:($t==='huellas'?50:200); // filas con fotos/huellas: bloques más pequeños
    $first=true;
    for($off=0;;$off+=$n){
     $rows=q("SELECT * FROM `$t`$order LIMIT $n OFFSET $off")->fetchAll(PDO::FETCH_NUM);
     if(!$rows){if($first){$line=json_encode(['tabla'=>$t,'columnas'=>$cols,'filas'=>[]],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);if($line===false||fwrite($h,$line."\n")===false)throw new Aviso('No se pudo escribir la tabla '.$t.'.');}break;}
     $line=json_encode(['tabla'=>$t,'columnas'=>$cols,'filas'=>$rows],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
     if($line===false||fwrite($h,$line."\n")===false)throw new Aviso('No se pudo escribir la tabla '.$t.'.');
     $first=false;
     if(count($rows)<$n)break;
    }
   }
   if($tx){db()->exec('COMMIT');$tx=false;}
  }
  if(fwrite($h,json_encode(['fin'=>true])."\n")===false)throw new Aviso('No se pudo cerrar la copia.');
 }finally{if($tx)try{db()->exec('ROLLBACK');}catch(Throwable $e){}fclose($h);}
 if(!is_file($file)||filesize($file)<20){@unlink($file);throw new Aviso('La copia quedó vacía.');}
 @chmod($file,0600);
}
function backup_validar($path,&$head,&$stats){
 $h=@fopen($path,'rb');if(!$h)throw new Aviso('No se pudo abrir la copia.');
 $primera=true;$fin=false;$ln=0;$vistas=[];
 try{
  while(($line=fgets($h,67108864))!==false){$ln++;$line=trim($line);if($line==='')continue;
   $j=json_decode($line,true);if(!is_array($j))throw new Aviso('La copia no es válida (línea '.$ln.').');
   if($primera){$primera=false;
    if(($j['app']??'')!=='control-accesos'||(int)($j['formato']??0)!==1)throw new Aviso('El archivo no es una copia de este portal.');
    $conDb=!empty($j['con_db']);$tabs=is_array($j['tablas']??null)?$j['tablas']:[];
    foreach($tabs as $tt)if(!in_array($tt,backup_tablas(),true))throw new Aviso('La copia contiene una tabla no permitida: '.$tt.'.');
    if($conDb&&!$tabs)throw new Aviso('La copia no contiene la lista de tablas.');
    $j['_con_db']=$conDb;$j['_tablas']=$tabs;
    $c=$j['config']??null;
    if(!is_array($c)||empty($c['usuarios']))throw new Aviso('La copia no contiene una configuración válida.');
    if($conDb&&(!is_array($c['db']??null)||!isset($c['db']['host'],$c['db']['name'],$c['db']['user'])))throw new Aviso('La copia no contiene una configuración de base de datos válida.');
    if(isset($c['db'])){
     foreach(['host','name','user'] as $k)if(!is_string($c['db'][$k]??null)||$c['db'][$k]==='')throw new Aviso('La copia no contiene una configuración de base de datos válida.');
     if(!isset($c['db']['pass'])||!is_string($c['db']['pass']))throw new Aviso('La copia contiene una clave de base de datos no válida.');
    }
    foreach($c['usuarios'] as $u)if(!is_array($u)||!is_string($u['usuario']??null)||$u['usuario']===''||!is_string($u['hash']??null)||$u['hash']==='')throw new Aviso('La copia contiene un usuario no válido.');
    if(!array_filter($c['usuarios'],fn($u)=>($u['rol']??'')==='admin'))throw new Aviso('La copia no contiene ningún administrador.');
    if(!empty($j['secret'])){$sk=base64_decode((string)$j['secret'],true);if($sk===false||strlen($sk)!==32)throw new Aviso('La clave de cifrado de la copia no es válida.');}
    if(!empty($j['logo'])){$lg=base64_decode((string)$j['logo'],true);if($lg===false||substr($lg,0,8)!=="\x89PNG\r\n\x1a\n")throw new Aviso('El logotipo de la copia no es un PNG válido.');}
    $head=$j;continue;}
   if(!empty($j['fin'])){$fin=true;break;}
   $t=(string)($j['tabla']??'');if(!in_array($t,backup_tablas(),true))throw new Aviso('La copia contiene una tabla no permitida: '.$t.'.');
   if(empty($head['_con_db']))throw new Aviso('La copia es solo de configuración y no debería contener tablas.');
   if(!in_array($t,$head['_tablas'],true))throw new Aviso('La copia contiene una tabla que no figura en su lista: '.$t.'.');
   $vistas[$t]=1;
   $cols=$j['columnas']??null;$filas=$j['filas']??null;
   if(!is_array($cols)||!$cols||!is_array($filas))throw new Aviso('La copia está dañada en la tabla '.$t.'.');
   foreach($cols as $col)if(!is_string($col)||!preg_match('/^[a-z0-9_]+$/',$col))throw new Aviso('La copia contiene una columna no válida en '.$t.'.');
   foreach($filas as $fila){if(!is_array($fila)||count($fila)!==count($cols))throw new Aviso('La copia contiene una fila no válida en '.$t.'.');
    foreach($fila as $v)if(is_array($v)||is_object($v))throw new Aviso('La copia contiene un valor no válido en '.$t.'.');}
   $stats['filas']+=count($filas);$stats['tablas'][$t]=($stats['tablas'][$t]??0)+count($filas);
  }
  if($primera)throw new Aviso('El archivo está vacío.');
  if(!$fin)throw new Aviso('La copia está incompleta (falta el cierre).');
  if(!empty($head['_con_db']))foreach($head['_tablas'] as $tt)if(!isset($vistas[$tt]))throw new Aviso('La copia está incompleta: falta la tabla '.$tt.'.');
  while(($line=fgets($h))!==false)if(trim($line)!=='')throw new Aviso('La copia tiene contenido después del cierre.');
 }finally{fclose($h);}
}
function backup_aplicar($path,$head){
 $dir=dd();$oldCfg=cfg();$oldSec=is_file("$dir/secret.key")?(string)file_get_contents("$dir/secret.key"):null;$oldLogo=is_file("$dir/logo.png")?(string)file_get_contents("$dir/logo.png"):null;
 $rollback=function()use($dir,$oldCfg,$oldSec,$oldLogo){
  if(is_array($oldCfg))csave($oldCfg);
  if($oldSec!==null)file_put_seguro("$dir/secret.key",$oldSec,0600);else @unlink("$dir/secret.key");
  if($oldLogo!==null)file_put_seguro("$dir/logo.png",$oldLogo,0644);else @unlink("$dir/logo.png");
  db(true);
 };
 $h=null;$pdo=null;
 try{
  $cfg=$head['config'];$cfg['aj']=is_array($cfg['aj']??null)?$cfg['aj']:[];$cfg['aj']['schema']='10';
  if(!csave($cfg))throw new Aviso('No se pudo guardar config.json.');
  if(!empty($head['secret'])){if(!file_put_seguro("$dir/secret.key",base64_decode((string)$head['secret']),0600))throw new Aviso('No se pudo guardar secret.key.');}
  if(array_key_exists('logo',$head)){if($head['logo']===null||$head['logo']===''){@unlink("$dir/logo.png");}elseif(!file_put_seguro("$dir/logo.png",base64_decode((string)$head['logo']),0644))throw new Aviso('No se pudo guardar el logotipo.');}
  if(empty($head['_con_db'])){db(true);return 0;} // copia solo de configuración: no toca la base
  db(true);db()->query('SELECT 1');
  foreach(array_reverse(backup_tablas()) as $t)db()->exec("DROP TABLE IF EXISTS `$t`");
  tablas(false);
  $pdo=db();$pdo->beginTransaction();
  $h=@fopen($path,'rb');if(!$h)throw new Aviso('No se pudo leer la copia.');
  $primera=true;$total=0;$cacheCols=[];
  while(($line=fgets($h,67108864))!==false){$line=trim($line);if($line==='')continue;$j=json_decode($line,true);if(!is_array($j))continue;
   if($primera){$primera=false;continue;}
   if(!empty($j['fin']))break;
   $t=$j['tabla'];$cols=$j['columnas'];$rows=$j['filas'];
   if(!isset($cacheCols[$t])){$cacheCols[$t]=[];foreach($pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_ASSOC) as $rr)$cacheCols[$t][]=$rr['Field'];}
   $real=$cacheCols[$t];
   $use=[];foreach($cols as $i=>$col)if(in_array($col,$real,true))$use[$i]=$col;
   if(!$use||!$rows)continue;
   $ph=implode(',',array_fill(0,count($use),'?'));
   $sql="INSERT INTO `$t` (`".implode('`,`',$use)."`) VALUES ".implode(',',array_fill(0,count($rows),'('.$ph.')'));
   $vals=[];foreach($rows as $row)foreach(array_keys($use) as $i)$vals[]=$row[$i];
   $pdo->prepare($sql)->execute($vals);$total+=count($rows);
  }
  fclose($h);$h=null;$pdo->commit();$pdo=null;
  return $total;
 }catch(Throwable $e){
  if(is_resource($h))fclose($h);
  try{if($pdo&&$pdo->inTransaction())$pdo->rollBack();}catch(Throwable $x){}
  try{$rollback();}catch(Throwable $x){}
  throw $e;
 }
}
function backup_seguridad(){
 $dir=dd().'/backups';if(!is_dir($dir)&&!@mkdir($dir,0700,true))throw new Aviso('No se pudo crear la carpeta de copias de seguridad.');
 $f=$dir.'/backup-'.date('Ymd-His').'.accbk';try{backup_generar($f,true);}catch(Throwable $e){@unlink($f);throw $e;}
 $fs=glob($dir.'/backup-*.accbk')?:[];sort($fs);while(count($fs)>5)@unlink(array_shift($fs));
 return $f;
}
function clave_propia_ok($clave,$scope){
 $u=(string)($_SESSION['u']??'');$k=$scope.':'.strtolower($u);
 if(count(lim_get($k))>=5)return 'lim';
 $c=cfg();$x=null;foreach(($c['usuarios']??[]) as $z)if(strcasecmp((string)($z['usuario']??''),$u)==0)$x=$z;
 if(!$x||!password_verify((string)$clave,(string)($x['hash']??''))){lim_add($k);return false;}
 lim_clr($k);return true;
}

// ---- Festivos Colombia (Ley Emiliani + Semana Santa) ----
