<?php
// Registro de marcas y campos de configuración.
// Cada marca declara su driver de red y los campos que muestra Configuración.
// Los campos con "col" se guardan en su columna; el resto va a perfil_json.

function device_brands() {
  $comun_reader = [
    ['k'=>'ip','label'=>'IP / host','tipo'=>'text','req'=>1,'ph'=>'192.168.1.50'],
    ['k'=>'puerto','label'=>'Puerto HTTP / ISAPI','tipo'=>'number','def'=>80],
    ['k'=>'https','label'=>'HTTPS','tipo'=>'check','def'=>0],
    ['k'=>'usuario','label'=>'Usuario','tipo'=>'text','def'=>'admin'],
    ['k'=>'clave','label'=>'Clave','tipo'=>'password'],
    ['k'=>'serial','label'=>'N.º de serie (opcional)','tipo'=>'text'],
    ['k'=>'modelo','label'=>'Modelo (opcional)','tipo'=>'text'],
    ['k'=>'abre_puerta','label'=>'Abre puerta','tipo'=>'check','def'=>1],
  ];
  $comun_dvr = [
    ['k'=>'host','label'=>'IP / host / DDNS','tipo'=>'text','req'=>1,'ph'=>'192.168.1.60'],
    ['k'=>'puerto','label'=>'Puerto HTTP','tipo'=>'number','def'=>80],
    ['k'=>'puerto_rtsp','label'=>'Puerto RTSP','tipo'=>'number','def'=>554],
    ['k'=>'https','label'=>'HTTPS en HTTP','tipo'=>'check','def'=>0],
    ['k'=>'usuario','label'=>'Usuario','tipo'=>'text','def'=>'admin'],
    ['k'=>'clave','label'=>'Clave','tipo'=>'password'],
    ['k'=>'canales','label'=>'Canales','tipo'=>'number','def'=>4],
    ['k'=>'modo','label'=>'Modo de video','tipo'=>'select','def'=>'rtsp','opciones'=>['rtsp'=>'RTSP (recomendado)','http'=>'HTTP (solo imágenes)']],
    ['k'=>'serial','label'=>'N.º de serie (opcional)','tipo'=>'text'],
    ['k'=>'modelo','label'=>'Modelo (opcional)','tipo'=>'text'],
  ];

  return [
    'lectores' => [
      'hikvision' => [
        'nombre'=>'Hikvision', 'driver'=>'hikvision', 'protocolo'=>'isapi', 'modelo'=>'DS-K1T321MFWX',
        'ayuda'=>'Lectores Hikvision por ISAPI HTTP/HTTPS. Es el driver completo (marcaciones, altas, huellas, rostros, tarjetas y apertura).',
        'campos'=>array_merge($comun_reader, [
          ['k'=>'puerto_sdk','label'=>'Puerto SDK (solo referencia)','tipo'=>'number','def'=>8000],
        ]),
      ],
      'dahua' => [
        'nombre'=>'Dahua', 'driver'=>'dahua', 'protocolo'=>'dahua', 'modelo'=>'',
        'ayuda'=>'Lectores Dahua por HTTP/CGI. Configure el puerto HTTP del equipo; el SDK 37777 no se usa desde PHP.',
        'campos'=>array_merge($comun_reader, [
          ['k'=>'puerto_sdk','label'=>'Puerto SDK (solo referencia)','tipo'=>'number','def'=>37777],
          ['k'=>'eventos','label'=>'Ruta de eventos (opcional)','tipo'=>'text','def'=>'/cgi-bin/eventManager.cgi?action=getEventList'],
          ['k'=>'push_url','label'=>'Ruta HTTP de altas (opcional)','tipo'=>'text'],
          ['k'=>'del_url','label'=>'Ruta HTTP de bajas (opcional)','tipo'=>'text'],
          ['k'=>'delcard_url','label'=>'Ruta HTTP de quitar tarjeta (opcional)','tipo'=>'text'],
        ]),
      ],
      'zkteco' => [
        'nombre'=>'ZKTeco / eSSL', 'driver'=>'zkteco', 'protocolo'=>'zkpush', 'modelo'=>'',
        'ayuda'=>'Equipos ZKTeco/eSSL con PUSH/ADMS. El equipo envía las marcaciones al portal; no se consulta por polling. Configure en el equipo la URL http://IP-DEL-SERVIDOR/iclock y el número de serie.',
        'campos'=>[
          ['k'=>'serial','label'=>'N.º de serie del equipo','tipo'=>'text','req'=>1],
          ['k'=>'clave','label'=>'Clave de comunicación (COMM key)','tipo'=>'password'],
          ['k'=>'ip','label'=>'IP del equipo (opcional)','tipo'=>'text'],
          ['k'=>'puerto','label'=>'Puerto HTTP del equipo (opcional)','tipo'=>'number','def'=>80],
          ['k'=>'modelo','label'=>'Modelo (opcional)','tipo'=>'text'],
        ],
      ],
    ],
    'dvrs' => [
      'hikvision' => [
        'nombre'=>'Hikvision', 'driver'=>'hikvision', 'protocolo'=>'isapi', 'modelo'=>'',
        'ayuda'=>'DVR/NVR Hikvision por ISAPI HTTP y RTSP. Búsqueda de grabaciones, snapshots, directo y descargas.',
        'campos'=>$comun_dvr,
      ],
      'hilook' => [
        'nombre'=>'Hilook', 'driver'=>'hikvision', 'protocolo'=>'isapi', 'modelo'=>'DVR-201G',
        'ayuda'=>'Hilook usa el mismo protocolo ISAPI/RTSP que Hikvision.',
        'campos'=>$comun_dvr,
      ],
      'dahua' => [
        'nombre'=>'Dahua', 'driver'=>'dahua', 'protocolo'=>'dahua', 'modelo'=>'',
        'ayuda'=>'DVR/NVR Dahua por CGI/HTTP y RTSP. Directo, snapshots y reproducción por rango; la búsqueda de archivos puede variar por modelo.',
        'campos'=>$comun_dvr,
      ],
      'uniview' => [
        'nombre'=>'Uniview', 'driver'=>'onvif', 'protocolo'=>'onvif', 'modelo'=>'',
        'ayuda'=>'DVR/NVR Uniview por ONVIF y RTSP. Se recomienda activar ONVIF en el equipo y crear un usuario ONVIF.',
        'campos'=>array_merge($comun_dvr,[
          ['k'=>'rtsp_url','label'=>'URL RTSP manual (opcional)','tipo'=>'text','ph'=>'rtsp://usuario:clave@host:554/.../{canal}'],
          ['k'=>'rtsp_playback','label'=>'URL RTSP de reproducción (opcional)','tipo'=>'text'],
        ]),
      ],
      'onvif' => [
        'nombre'=>'Genérico ONVIF', 'driver'=>'onvif', 'protocolo'=>'onvif', 'modelo'=>'',
        'ayuda'=>'DVR/NVR compatible con ONVIF Profile S/T. Se usa el primer perfil disponible para snapshot y RTSP.',
        'campos'=>array_merge($comun_dvr,[
          ['k'=>'rtsp_url','label'=>'URL RTSP manual (opcional)','tipo'=>'text','ph'=>'rtsp://usuario:clave@host:554/.../{canal}'],
          ['k'=>'rtsp_playback','label'=>'URL RTSP de reproducción (opcional)','tipo'=>'text'],
        ]),
      ],
    ],
  ];
}

function device_brand($tipo,$marca){
  $b=device_brands();
  return $b[$tipo][$marca]??null;
}

function device_brand_fields($tipo,$marca){
  $b=device_brand($tipo,$marca);
  return $b['campos']??[];
}

function device_brand_defaults($tipo,$marca){
  $out=[];
  foreach(device_brand_fields($tipo,$marca) as $f){
    if(array_key_exists('def',$f))$out[$f['k']]=$f['def'];
  }
  return $out;
}

function device_brand_name($tipo,$marca){
  $b=device_brand($tipo,$marca);
  return $b['nombre']??($marca?:'Hikvision');
}

// Devuelve el perfil_json decodificado de un lector o DVR.
function device_profile($row){
  $p=json_decode((string)($row['perfil_json']??''),true);
  return is_array($p)?$p:[];
}

function device_profile_save($in){
  $extra=[];
  $conocidas=['id','sede_id','nombre','ip','host','puerto','puerto_sdk','puerto_rtsp','usuario','clave','https','abre','abre_puerta','sdk','canales','modo','rtsp','marca','modelo','protocolo','serial'];
  foreach($in as $k=>$v)if(!in_array($k,$conocidas,true)&&is_scalar($v))$extra[$k]=$v;
  return $extra?json_encode($extra,JSON_UNESCAPED_UNICODE):null;
}
