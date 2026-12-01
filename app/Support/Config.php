<?php
// Módulo generado a partir del núcleo del portal.
function dd($reset=false){static $d=false;if($reset)$d=false;if($d!==false)return $d;
 $e=getenv('CONTROL_DATA_DIR');if($e&&is_dir($e))return $d=rtrim($e,'/\\');
 $f=APP_ROOT.'/ruta_datos.php';if(is_file($f)){$r=@include $f;if(is_string($r)&&is_dir($r))return $d=$r;}
 if(is_file(APP_ROOT.'/config.json')){ // instalación anterior: sigue funcionando; en Configuración puedes moverla
  if(!is_file(APP_ROOT.'/.htaccess'))@file_put_contents(APP_ROOT.'/.htaccess',"<FilesMatch \"\\.(json|key|lock|tmp|accbk)$\">\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n</FilesMatch>\n"); // mitigación en Apache; en nginx hay que bloquearlo en el servidor
  return $d=APP_ROOT;}
 return $d=null;}
function ruta_en_web($rp){$rp=realpath($rp)?:$rp;foreach(array_filter([realpath($_SERVER['DOCUMENT_ROOT']??'')?:null,realpath(APP_ROOT)?:null]) as $w)if($rp===$w||strpos($rp.DIRECTORY_SEPARATOR,$w.DIRECTORY_SEPARATOR)===0)return true;return false;}
function ruta_validar($r,$forzar=false){ // -> ['dir'=>ruta real|null,'err'=>mensaje|null,'web'=>bool]
 $r=rtrim(trim((string)$r),'/\\');
 if($r==='')return ['dir'=>null,'err'=>'Escribe la ruta de la carpeta','web'=>false];
 if(!($r[0]==='/'||preg_match('/^[A-Za-z]:[\/\\\\]/',$r)))return ['dir'=>null,'err'=>'La ruta debe ser absoluta (por ejemplo /var/www/datos_accesos o C:\datos_accesos)','web'=>false];
 if(!is_dir($r)&&!@mkdir($r,0700,true))return ['dir'=>null,'err'=>'No se pudo crear la carpeta «'.$r.'»: revisa que exista la carpeta superior y que PHP tenga permisos de escritura.','web'=>false];
 $rp=realpath($r);$t=$rp?"$rp/.w".bin2hex(random_bytes(4)):false; // prueba real de escritura en esa carpeta
 if(!$rp||@file_put_contents($t,'x')===false)return ['dir'=>null,'err'=>'PHP no puede escribir en «'.$r.'»: dale permisos de escritura al usuario del servidor web.','web'=>false];
 @unlink($t);
 $web=ruta_en_web($rp);
 if($web&&!$forzar)return ['dir'=>null,'err'=>'La carpeta «'.$rp.'» está dentro de la carpeta pública del sitio: podría descargarse desde internet.','web'=>true];
 if(!is_file("$rp/.htaccess"))@file_put_contents("$rp/.htaccess","# Carpeta privada: acceso web bloqueado\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n");
 return ['dir'=>$rp,'err'=>null,'web'=>$web];}
function ruta_guardar($dir){$f=APP_ROOT.'/ruta_datos.php';
 if(@file_put_contents($f,"<?php\n// Carpeta privada de datos (solo la ruta; no contiene secretos). Generado automáticamente.\nreturn ".var_export($dir,true).";\n",LOCK_EX)===false)return false;
 @chmod($f,0600);if(function_exists('opcache_invalidate'))@opcache_invalidate($f,true);return true;}
function cfg(){$d=dd();if(!$d||!is_file("$d/config.json"))return null;for($i=0;$i<5;$i++){$j=json_decode((string)file_get_contents("$d/config.json"),true);if(is_array($j))return $j;usleep(50000);}return null;}
function csave($c){$d=dd();if(!$d)return false;$j=json_encode($c,JSON_UNESCAPED_UNICODE);if($j===false)return false;$f="$d/config.json";$t="$d/.config-".bin2hex(random_bytes(4)).".tmp";
 if(@file_put_contents($t,$j,LOCK_EX)===false)return false;@chmod($t,0600);
 if(@rename($t,$f))return true;@unlink($t);$r=@file_put_contents($f,$j,LOCK_EX);@chmod($f,0600);return $r!==false;}
function cfg_mut(callable $fn){ // leer-modificar-guardar config.json con bloqueo (evita que dos cambios simultáneos se pisen)
 $d=dd();if(!$d)return false;$lk=@fopen("$d/config.lock",'c');if($lk)@flock($lk,LOCK_EX);
 try{$c=cfg();if(!is_array($c))return false;$n=$fn($c);if(!is_array($n))return false;return csave($n)?$n:false;}
 finally{if($lk){@flock($lk,LOCK_UN);@fclose($lk);}}}
function aj($k,$d=''){return cfg()['aj'][$k]??$d;}
function setaj($k,$v){return cfg_mut(function($c)use($k,$v){$c['aj'][$k]=$v;return $c;})!==false;}
function key_(){$d=dd();if(!$d)throw new Exception('Carpeta de datos no configurada');$f="$d/secret.key";if(!is_file($f)){if(@file_put_contents($f,random_bytes(32))===false)throw new Exception('No se puede crear secret.key: da permisos de escritura a la carpeta de datos');@chmod($f,0600);}return file_get_contents($f);}
function enc($s){$iv=random_bytes(12);$c=openssl_encrypt($s,'aes-256-gcm',key_(),OPENSSL_RAW_DATA,$iv,$t);return base64_encode($iv.$t.$c);}
function dec($s){$b=base64_decode($s);return openssl_decrypt(substr($b,28),'aes-256-gcm',key_(),OPENSSL_RAW_DATA,substr($b,0,12),substr($b,12,16));}
function clave_ok($d){return !empty($d['clave'])&&(string)@dec($d['clave'])!=='';}
