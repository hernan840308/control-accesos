<?php
// Control de acceso Hikvision DS-K1T321MFWX · PHP 8+ · MySQL/MariaDB · ext: pdo_mysql, curl, openssl
// Vídeo optimizado: relay compartido, subflujo por defecto, 3-8 fps, 960x540/1280x720 y sin reconexiones periódicas.
// Audio integrado: directo y grabaciones salen como UN solo flujo MP4 fragmentado (H.264 + AAC) para la etiqueta <video>. Requiere ffmpeg y el DVR en modo RTSP.
date_default_timezone_set('America/Bogota');
@ini_set('display_errors','0');@ini_set('log_errors','1'); // los errores de PHP van al registro del servidor, nunca al navegador
if(!defined('CLI_JOB')){
// HTTPS real: directo o detrás de un proxy/túnel (Cloudflare envía X-Forwarded-Proto y CF-Visitor)
$https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https'||stripos($_SERVER['HTTP_CF_VISITOR']??'','"https"')!==false;
@ini_set('session.gc_maxlifetime','14400');
@ini_set('session.use_strict_mode','1'); // rechaza identificadores de sesión que el servidor no haya emitido
session_set_cookie_params(['lifetime'=>0,'httponly'=>true,'samesite'=>'Strict','secure'=>$https]);
session_start();
if($https)header('Strict-Transport-Security: max-age=31536000');
header('X-Frame-Options: DENY');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');
header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; connect-src 'self'; manifest-src 'self'; worker-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
}
const VERSION='3.0.4'; // versión del release: sube +0.1 en cada modificación (2.0, 2.1, 2.2…)
const PERMISOS=['live'=>'Tiempo real (marcaciones)','rep'=>'Reportes de asistencia','cal'=>'Calendario','cam'=>'Cámaras en vivo','rec'=>'Grabaciones (reproducir)','rec_dl'=>'Grabaciones (descargar)','turnos'=>'Turnos (ver)','turnos_edit'=>'Turnos (asignar, quitar e importar)','personal'=>'Personal (personas, tarjetas, huellas y rostros)'];
const PERM_DEF=['live','rep','cal','cam','rec','rec_dl','turnos']; // permisos de los usuarios «consulta» anteriores a la 2.7
const IDLE=14400; // cierre de sesión por inactividad (segundos)
// ---- Carpeta privada de datos: aquí se guardan config.json (credenciales cifradas), secret.key y logo.png ----
// La ruta se elige en el primer inicio y se recuerda en ruta_datos.php (solo contiene la ruta, ningún secreto).
// También puede fijarse con la variable de entorno CONTROL_DATA_DIR.
define('APP_ROOT', dirname(__DIR__));
require __DIR__.'/Support/Http.php';
require __DIR__.'/Support/Config.php';
require __DIR__.'/Support/Database.php';
require __DIR__.'/Support/Permissions.php';
require __DIR__.'/Support/Security.php';
require __DIR__.'/Support/SyncJob.php';
require __DIR__.'/Support/Backup.php';
require __DIR__.'/Support/Calendar.php';
require __DIR__.'/Support/Reports.php';
require __DIR__.'/Support/Import.php';
require __DIR__.'/Devices/Hikvision.php';
require __DIR__.'/Services/Speedtest.php';
require __DIR__.'/Devices/Registry.php';
require __DIR__.'/Devices/Drivers.php';
require __DIR__.'/Http/Router.php';
require __DIR__.'/Modules/Auth.php';
require __DIR__.'/Modules/Live.php';
require __DIR__.'/Modules/People.php';
require __DIR__.'/Modules/Shifts.php';
require __DIR__.'/Modules/Media.php';
require __DIR__.'/Modules/Settings.php';
require __DIR__.'/Modules/Backup.php';
