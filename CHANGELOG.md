# Changelog

Portal de Control de Accesos, Asistencia y Videovigilancia · **Soporte Tecnológico Hhernandez**

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).

**Política de versiones:** el número de versión está en la constante `VERSION` al inicio de `index.php` y se muestra en el pie de página. Desde la 2.0 sube **0.1 con cada modificación** (2.0 → 2.1 → 2.2 …).

Etiquetas: **Añadido** · **Cambiado** · **Corregido** · **Seguridad** · **Eliminado**

---

## [3.0.5] — Proceso de sincronización limpio

### Corregido
- El proceso de sincronización se lanza con `nohup` y el shell se reaprovecha, evitando procesos zombis de PHP-FPM.
- Si ya hay una sincronización en curso, «Recuperar marcaciones» avisa y no confunde la recuperación manual con la sincronización automática.

### Documentación
- README: versión 3.0.5.

---

## [3.0.4] — Sincronización ligera y con progreso

### Cambiado
- La sincronización automática (`live`) mira solo las **últimas 24 horas** si no hay marcaciones, en vez de 30 días. El lector puede tener decenas de miles de eventos (18.250 en la prueba real) y la primera pasada tardaba demasiado.
- «Recuperar marcaciones» propone **ayer** por defecto; el usuario puede escribir una fecha anterior y el proceso continúa en segundo plano.
- El estado de sincronización muestra las **marcaciones nuevas** mientras avanza (y el título de la página indica «Sincronizando…»).

### Corregido
- Las peticiones POST a lectores Hikvision usan `CURLOPT_POST` en lugar de `CURLOPT_CUSTOMREQUEST`, evitando respuestas 404 en algunos equipos.
- La sincronización en segundo plano ya no compite con la automática: solo se ejecuta un proceso a la vez.

### Documentación
- README: versión 3.0.4.

---

## [3.0.3] — Sincronización en segundo plano

### Corregido
- **«Recuperar marcaciones» ya no bloquea el portal**: inicia un proceso CLI en segundo plano (`app/Jobs/sync_reader.php`), guarda el estado en `sync_job.json` y la interfaz consulta `?api=sync_status` sin esperar.
- Se libera el bloqueo de sesión (`session_write_close`) en `live`, `sync`, `sync_status`, video, descargas, velocidad y audio, por lo que las demás tarjetas y la recarga responden mientras se sincroniza.
- Solo puede ejecutarse una sincronización a la vez; `live` la lanza en segundo plano y no espera.
- El estado muestra si está en curso, terminó o falló, con las marcaciones nuevas y los errores.

### Documentación
- README: organización explícita en tres niveles (entrada/presentación, lógica por tarjeta y datos/infraestructura), con `app/Jobs`.

---

## [3.0.2] — Sesiones de 4 horas

### Corregido
- El cron `sessionclean` de Debian/Ubuntu borraba las sesiones a los 24 minutos porque `session.gc_maxlifetime` estaba en 1440 s en `php.ini`, aunque el portal usa 14400 s. Ahora el instalador fija `session.gc_maxlifetime = 14400` en las configuraciones de PHP-FPM y CLI, y reinicia PHP-FPM.
- Esto evita que al recargar la página después de ~24 minutos el portal vuelva a la pantalla de inicio de sesión.

### Documentación
- README: versión 3.0.2.

---

## [3.0.1] — Ajuste de la prueba RTSP

### Corregido
- La prueba de DVR en modo RTSP usa ahora el flujo configurado (`rtsp_flujo`: principal o secundario) en vez de forzar siempre el subflujo. En equipos que solo publican el canal principal (por ejemplo el lector DS-K1T321MFWX), la prueba ya devuelve video.

### Documentación
- README: versión 3.0.1.

---

## [3.0] — Arquitectura modular y soporte multiprotocolo

### Cambiado
- **`index.php` ya no contiene todo el portal**: es un front controller pequeño. El código se dividió en `app/`:
  - `app/Support/` (configuración, base de datos, permisos, seguridad, copias, reportes e importación),
  - `app/Devices/` (registro de marcas y drivers),
  - `app/Modules/` (autenticación, tiempo real, personal, turnos, multimedia, configuración y copias),
  - `app/Http/` (rutas públicas, API, PUSH de ZKTeco y despacho),
  - `app/Views/` (interfaz).
- La API (`?api=...`), la base de datos, `config.json`, `secret.key` y las URLs actuales se mantienen compatibles.
- `install.sh` copia también `app/`, bloquea `/app/` en nginx y añade reglas de Apache para `/iclock`.

### Añadido
- **Selector de marca** al crear o editar un lector o DVR, con formulario dinámico según la marca y campos específicos (por ejemplo serial y COMM key en ZKTeco, o ruta de eventos en Dahua).
- **Registro de marcas** en `app/Devices/Registry.php` y capa de drivers en `app/Devices/Drivers.php`.
- **Lectores**: Hikvision (ISAPI completo), Dahua (HTTP/CGI; test, sincronización configurable y altas por URL), ZKTeco/eSSL (PUSH/ADMS con recepción de marcaciones en `/iclock/cdata`).
- **DVR/NVR**: Hikvision, Hilook, Dahua (snapshot, RTSP, reproducción por rango), Uniview y genérico ONVIF (snapshot, RTSP y perfiles).
- Columnas `marca`, `modelo`, `protocolo`, `serial` y `perfil_json` en `dispositivos` y `dvrs`; esquema **10** con migración automática.
- Endpoints públicos de ZKTeco: `/iclock/cdata`, `/iclock/getrequest`, `/iclock/devicecmd` y `/iclock/ping` (también `?iclock=...` para Apache).
- Reglas `.htaccess` para Apache: `/iclock` y bloqueo del código interno.

### Notas
- Hikvision conserva el comportamiento y se validó con el equipo real.
- Dahua, ZKTeco, Uniview y ONVIF se implementaron por protocolos de red, pero **no se probaron con hardware de esas marcas** en esta entrega; quedan marcados como «validar en equipo» en la ayuda de Configuración.
- La búsqueda de grabaciones de Dahua/ONVIF y el envío de altas a ZKTeco quedan pendientes de la API concreta de cada modelo; el directo, snapshots, reproducción por rango (Dahua) y la recepción PUSH de ZKTeco sí están implementados.

---

## [2.11] — Instalador automático

### Añadido
- **`install.sh`**: instalación automática en Debian/Ubuntu, Fedora, RHEL/Alma/Rocky/CentOS, openSUSE/SLES, Arch/Manjaro y Alpine.
- Instala **nginx, PHP-FPM 8+, MariaDB/MySQL, ffmpeg** y las extensiones PHP necesarias; crea la base de datos, el usuario de MySQL y el administrador con contraseña aleatoria.
- Monta el portal en `/var/www/control-accesos` y los datos privados en `/var/lib/control-accesos` (rutas configurables), con permisos, `ruta_datos.php`, `config.json`, `secret.key` y `.htaccess`.
- Configura nginx (subidas de 512 MB, video sin búfer, timeouts), PHP-FPM, SELinux y el cortafuegos; opcionalmente Let's Encrypt con `--domain` y `--email`.
- Opciones `--app-dir`, `--data-dir`, `--admin-user`, `--admin-pass`, `--empresa`, `--db-name`, `--db-user`, `--db-pass`, `--reset-admin`, `--no-firewall`, `--no-tls` y `--creds-file`.
- Se puede volver a ejecutar: conserva la configuración existente. En instalaciones nuevas, el portal obliga a cambiar la contraseña inicial al entrar.

### Documentación
- README: sección 4.0 con instalación automática, distribuciones, opciones y ejemplos.

---

## [2.10] — Copias de seguridad y restauración

### Añadido
- **Copia de seguridad integrada** (Configuración → Copia de seguridad): descarga un archivo `.accbk` con `config.json`, `secret.key`, el logotipo y **todas las tablas** (sedes, lectores, DVR, personas, tarjetas, huellas, turnos, marcaciones, auditoría, etc.).
- **Restauración** desde ese mismo archivo: valida la cabecera, la configuración, la clave de cifrado y cada fila; guarda una **copia automática previa** en la carpeta de datos (`backups/`, conserva las 5 últimas); reemplaza la configuración y las tablas y recarga la sesión.
- La descarga y la restauración piden la **contraseña del administrador**, tienen límite de intentos y quedan en el registro de auditoría.
- El archivo se genera por bloques (200 filas; 25 en personas y 50 en huellas) para no cargar toda la base en memoria ni superar `max_allowed_packet`.

### Seguridad
- Solo administradores; las acciones son POST con CSRF y la respuesta de descarga no se guarda en caché.
- La restauración solo acepta tablas y columnas conocidas y valores escalares; no ejecuta SQL arbitrario del archivo.
- El archivo contiene credenciales y datos personales: se recomienda guardarlo cifrado.

### Documentación
- README: copias integradas, restauración, copia previa y requisitos de `upload_max_filesize`/`post_max_size`.

---

## [2.9] — Correcciones de seguridad y robustez

### Corregido
- La opción **«Cualquiera»** de autenticación HTTP ahora se aplica también a la sincronización de marcaciones, a las pruebas de DVR y a las altas/capturas contra lectores (antes varias llamadas seguían forzando Digest).
- `config.json` se guarda de forma **atómica** y con bloqueo de lectura-modificación-escritura, para que dos cambios simultáneos no se pisen.
- Los cambios de usuarios, permisos, restablecimientos y contraseña propia **comprueban que la configuración se guardó**; si falla, responden error en vez de «ok».
- Los turnos validan fechas reales, días, horas y listas antes de escribir, y la asignación se hace en una **transacción**.
- Las altas, bajas y cambios de persona se guardan en una **transacción**; al borrar una persona se eliminan también sus tarjetas.
- Se eliminó la espera de 0,7 s tras un intento fallido (el límite de intentos sigue activo): ya no ocupa procesos de PHP.
- El escape de las plantillas también cubre el apóstrofo.
- La subida del logotipo comprueba que el archivo se haya guardado.

### Seguridad
- **«Personal» respeta las sedes permitidas:** lista solo las personas vinculadas a esas sedes (las de acceso global aparecen en solo lectura) y los lectores de esas sedes; no permite asignar personas a otras sedes ni capturar huellas, rostros o tarjetas desde lectores de otras; solo puede eliminar personas cuyas sedes estén todas entre las suyas, y no puede modificar ni eliminar a las que tienen acceso global (esas solo las gestiona un administrador). Al importar desde un lector, las personas nuevas quedan con acceso solo a la sede de ese lector.
- **«Sincronizar con lectores» y «Reintentar todo» pasan a ser solo para administradores**; el resto de Personal sigue disponible según los permisos del usuario.
- `session.use_strict_mode` activado: se rechazan identificadores de sesión que el servidor no haya emitido.
- Si una instalación antigua conserva `config.json` en la carpeta pública, se crea un `.htaccess` de protección y el administrador ve un **aviso permanente** en todas las pantallas. En nginx hay que bloquear la carpeta en la configuración del servidor.

### Documentación
- README: versión 2.9 y aclaración del alcance de «Personal» con sedes permitidas.

---

## [2.8] — Aviso cuando no se puede crear el código de instalación

### Corregido
- Si PHP no podía escribir `instalacion.php`, el fallo era silencioso: la pantalla de primer inicio pedía un código que no existía y el error solo aparecía al enviarlo. Ahora:
  - las pantallas de **carpeta de datos** y de **creación del administrador** muestran un **aviso en rojo** con las tres salidas posibles (dar permiso temporal, crear el archivo a mano o definir `CONTROL_SETUP_KEY`);
  - el motivo exacto queda en el **registro de errores de PHP** (`[accesos] No se pudo crear …`).

### Documentación
- README: aclarado cuándo se crea `instalacion.php` y cómo resolverlo, con los comandos exactos.

---

## [2.7] — Permisos por usuario

### Añadido
- **Permisos por usuario** (Configuración → Usuarios → «Permisos»): el administrador elige a qué secciones tiene acceso cada usuario que no es administrador: Tiempo real, Reportes, Calendario, Cámaras en vivo, Grabaciones (reproducir), Grabaciones (descargar), Turnos (ver), Turnos (asignar, quitar e importar) y Personal.
- **Cámaras permitidas:** cada usuario puede ver solo las cámaras que se le asignen (en directo, grabaciones y descargas).
- **Sedes permitidas:** limita Tiempo real, Reportes y Turnos a las sedes asignadas.
- El menú lateral muestra **solo las secciones permitidas**; el usuario entra directamente a la primera disponible, o ve un aviso si no tiene ninguna.
- Roles renombrados en pantalla: «Administrador» y «Usuario con permisos».

### Seguridad
- Los permisos se comprueban **en el servidor** en cada petición (no solo en el menú). Una sección sin permiso responde 403.
- Los cambios de permisos se aplican de inmediato y quedan en el registro de auditoría.
- Configuración, lectores, DVR, usuarios, auditoría y test de velocidad siguen siendo exclusivos de administradores.
- Un usuario con permiso de Personal pero no de administrador no ve las IP de los lectores ni en la cola de sincronización.
- Con permiso de turnos pero sin Personal, la importación de la plantilla no crea personas ni otorga acceso a sedes.

### Compatibilidad
- Los usuarios «de consulta» existentes conservan los permisos que tenían (Tiempo real, Reportes, Calendario, Cámaras, Grabaciones con descarga y Turnos solo lectura).
- Al volver a guardar un usuario desde «Crear/actualizar» se conservan sus permisos.

---

## [2.6] — Cambio de contraseña y contraseñas temporales

### Añadido
- **Cambiar mi contraseña:** cada usuario (administrador o consulta) puede cambiar su contraseña desde el menú lateral, indicando la contraseña actual. La nueva debe tener 10 o más caracteres, ser distinta de la actual y de su nombre de usuario.
- **Restablecer contraseña** (solo administrador): junto a cada usuario en Configuración. Genera una **contraseña temporal aleatoria**, la muestra una sola vez y marca al usuario como «Debe cambiar la contraseña».
- **Cambio obligatorio al primer inicio:** al entrar con una contraseña temporal, el usuario ve de inmediato la pantalla de cambio y el servidor bloquea cualquier otra acción hasta que la cambie. También se aplica a la contraseña que el administrador escribe al crear o actualizar un usuario.
- Indicador «Debe cambiar la contraseña» en la lista de usuarios.
- Auditoría de los cambios de contraseña, los restablecimientos y los intentos fallidos con la contraseña actual.

### Seguridad
- Al cambiar o restablecer una contraseña se **cierran las demás sesiones abiertas** de ese usuario.
- Límite de 5 intentos fallidos de «contraseña actual» en 15 minutos al cambiarla.
- El rol de cada sesión se lee en cada petición, así que un cambio de rol se aplica de inmediato.
- Restablecer la contraseña desbloquea al usuario si estaba bloqueado por intentos fallidos.

### Cambios de base de datos / configuración
- Los usuarios (en `config.json`) guardan los campos `cambiar` y `sv` (versión de sesión); los usuarios existentes siguen funcionando sin cambios.

---

## [2.5] — Corrección del test de velocidad

### Corregido
- El test de velocidad con el método de respaldo (Cloudflare) podía mostrar solo la **subida** y dejar la **descarga** en 0. La descarga pedía archivos de 200 MB, que el servicio puede rechazar; ahora usa archivos de 25 MB que se renuevan durante los 8 segundos de la prueba.
- Si la descarga no recibe datos, el portal lo dice con el código HTTP recibido (en vez de mostrar 0).

### Añadido
- La pantalla muestra el detalle de la medición (MB transferidos, tiempo, peticiones y códigos HTTP) y avisa si alguna medición dio 0.

---

## [2.4] — Test de velocidad del servidor

### Añadido
- **Menú «⚡ Velocidad»**, visible y accesible **solo para administradores**, que mide la conexión a internet **del servidor** (no la del navegador de quien la pide): descarga, subida, latencia y jitter.
- **Método preferido:** CLI de **Speedtest de Ookla** (también reconoce `speedtest-cli`), con servidor de prueba, proveedor, IP pública, pérdida de paquetes y enlace al resultado cuando están disponibles.
- **Método de respaldo sin instalar nada:** medición contra `speed.cloudflare.com` desde el servidor (4 conexiones de descarga y 3 de subida en paralelo, con latencia y jitter), con un aviso cuando el CLI no responde.
- **Historial** de las últimas pruebas, guardado en la base de datos (se conserva 365 días).
- Una sola prueba a la vez, y cada ejecución queda en el **registro de auditoría**.

### Seguridad
- Los endpoints del test exigen rol de administrador y la ejecución solo acepta POST. El servidor solo contacta con los destinos fijos de la prueba (sin datos del usuario en las peticiones).

### Cambios de base de datos
- Tabla `speedtests` (se crea sola).

---

## [2.3] — Aplicación instalable (PWA)

### Añadido
- **Instalación como aplicación** desde Chrome, Edge y otros navegadores, en PC y en teléfonos (Android: Chrome, Edge, Samsung Internet; iPhone/iPad: Safari con «Añadir a pantalla de inicio»).
- **Iconos propios** generados con el monograma «SH» del logo: 192 px, 512 px, versión adaptable para Android, icono para iPhone/iPad y favicon. Van incluidos en `index.php`.
- **Manifiesto completo:** identificador, nombre, descripción, idioma, ámbito, modo `standalone`, colores e iconos. La ruta de inicio se toma de la del propio archivo.
- **Botón «⬇ Instalar aplicación»** en el pie de página, también en la pantalla de inicio de sesión. Solo aparece si el navegador permite instalar y la app aún no está instalada; en iPhone muestra los pasos.
- **Página «Sin conexión»** con botón para reintentar cuando no hay red.
- Etiquetas para iPhone/iPad y Android (`apple-touch-icon`, `mobile-web-app-capable`, título de la app).

### Cambiado
- El **service worker** ahora habilita la instalación y atiende solo las navegaciones. **No guarda datos de la API, video ni páginas con sesión.** Se renueva solo en cada versión.
- El manifiesto se pide con las credenciales de la sesión, para que funcione detrás de Cloudflare Access.

---

## [2.2] — HTTPS con lectores y DVR

### Añadido
- **Casilla «HTTPS»** en cada lector y cada DVR (Configuración). Cifra la comunicación: altas de personas, PIN, tarjetas, rostros, huellas, marcaciones y consultas HTTP del DVR.
- **«🔒 Confiar en el certificado»:** muestra el asunto, el vencimiento y la huella SHA-256 del certificado del equipo y, tras confirmar, fija su clave pública (pin).
- Insignia **«Certificado fijado» / «Falta confiar»** junto a cada equipo.
- Cambio automático del puerto 80 ↔ 443 al activar o desactivar HTTPS.

### Seguridad
- Los equipos con certificado autofirmado solo se aceptan si presentan **exactamente** el certificado aprobado. Si cambia, el portal avisa y pide volver a confiar.
- Al cambiar la IP o el modo HTTPS de un equipo se borra el certificado guardado.
- Las llamadas HTTPS sin certificado fijado se rechazan con un aviso claro.
- El video RTSP no se cifra (se recomienda VLAN o VPN).

### Cambios de base de datos
- Columnas `https` y `cert_pin` en `dispositivos` y `dvrs` (se crean solas).

---

## [2.1] — Endurecimiento de seguridad

### Seguridad
- **Límite de intentos de inicio de sesión:** bloqueo tras 10 fallos por IP u 8 por usuario en 15 minutos, con aviso de cuántos minutos esperar. Se retiró el `sleep(2)`, que dejaba ocupados los procesos de PHP.
- **Código de instalación de un solo uso** para el primer inicio (archivo `instalacion.php` o variable `CONTROL_SETUP_KEY`), para que nadie tome el control de una instalación nueva.
- **Cookie `Secure` y HSTS detrás de Cloudflare:** el HTTPS se detecta por `X-Forwarded-Proto` y `CF-Visitor`.
- **Nuevas cabeceras:** `Content-Security-Policy`, `Referrer-Policy` y `Permissions-Policy`.
- **Respuestas JSON** con `Content-Type: application/json`, `no-store` y etiquetas HTML escapadas.
- **Errores internos:** `display_errors` apagado en todo el sistema. El administrador ve el mensaje real (los de base de datos, resumidos); los demás usuarios ven «Error interno».
- **Solo POST** para toda acción que cambia datos (antes se exigía el token CSRF solo en POST).
- **Tope de 366 días** en el reporte de asistencia.
- **Límites de concurrencia:** 2 descargas y 6 reproducciones de grabaciones a la vez.
- **Autenticación HTTP hacia el DVR** en Digest por defecto, con un selector en Configuración («Cualquiera» para compatibilidad).
- **Subidas:** el logo se valida por su contenido (PNG real) y la plantilla de Excel tiene tope de 5 MB.
- **Cierre de sesión por inactividad** a las 4 horas (la sesión se mantiene viva mientras se ven cámaras).

### Añadido
- **Registro de auditoría** (Configuración): inicios y cierres de sesión, intentos fallidos o bloqueados, y cambios importantes con usuario e IP. Nunca registra claves, códigos ni fotos. Conserva 365 días.

### Cambios de base de datos
- Tabla `auditoria` (se crea sola).

---

## [2.0] — Identidad de la empresa y versionado

### Añadido
- **Pie de página** en todas las pantallas (panel y pantallas de inicio) con el **logo**, el nombre **Soporte Tecnológico Hhernandez** y la **versión**.
- Logo incluido dentro de `index.php` (no requiere archivos aparte), optimizado y con caché.
- Constante `VERSION` como única fuente de la versión.

### Eliminado
- La etiqueta de versión provisional del menú lateral.

> La 2.0 incluye todas las funcionalidades de la sección «Base» (más abajo).

---

## Base — funcionalidades anteriores a la 2.0

Estas funcionalidades se desarrollaron antes de que existiera el versionado numerado. Se agrupan por módulo.

### Acceso, usuarios y datos
- Inicio de sesión con roles **administrador** y **solo consulta**; usuarios con contraseña de 10 o más caracteres.
- Primer inicio guiado: **carpeta privada de datos** elegida por el usuario (fuera de la carpeta pública) y creación del administrador. En instalaciones anteriores, «Mover datos aquí» traslada `config.json`, `secret.key` y `logo.png` y avisa si la carpeta es pública.
- Claves de lectores y DVR cifradas con AES-256-GCM; contraseñas con `password_hash`; CSRF con `SameSite=Strict`.
- Configuración de base de datos, datos de la empresa (nombre, NIT, dirección, teléfono, logotipo) y reglas de jornada (horas, mínimo entre marcaciones, turno general, margen).

### Sedes y lectores
- Sedes y lectores biométricos Hikvision (DS-K1T321MFWX) por sede, con IP, puertos HTTP/ISAPI y SDK, usuario y clave.
- Estado de conexión por lector y **recuperación de marcaciones** desde una fecha.
- **Casilla «Abre puerta»** por lector: sin marcar, el lector identifica y registra la marcación pero no libera la cerradura; al cambiarla se reenvían las personas de esa sede.
- Sincronización automática de marcaciones cada 20 s desde Tiempo real.

### Tiempo real
- Últimas 40 marcaciones con indicadores (marcaciones, personas, autorizadas, sin permiso). «Autorizado» depende de las **sedes** de la persona.

### Personal
- Alta, edición y baja de personas con sedes (o todas); se envían a los lectores de sus sedes.
- **Cola de sincronización** con reintentos automáticos (hasta 10), visible y con «Reintentar todo».
- **Importar personas y tarjetas desde un lector.**
- **Tarjetas y tags:** varias por persona y por tecnología (Mifare/NFC 13,56 MHz, EM4100 125 kHz, HID Prox, Wiegand 26 y 34), con conversión automática del número, **lectura del tag desde el lector** (📡), **lectura con el celular por NFC** (📱, Chrome en Android) y **calibración del orden de bytes del UID** contra el lector. Las tarjetas quitadas se borran también del lector.
- **Huellas:** captura desde el lector y envío a todos los lectores de las sedes.
- **Rostros:** foto subida en el formulario con vista previa, **carga masiva desde archivos de imagen** (el nombre del archivo es el código), y **captura con la cámara del lector**. Las fotos se ajustan a JPG de hasta ~190 KB; si un lector rechaza una foto, el motivo aparece en la cola.
- **Código numérico de acceso (PIN)** de 4 a 8 dígitos, con generador; se guarda cifrado y se envía al lector.

### Turnos
- Asignación manual por personas, sede, rango de fechas, horario y días de la semana.
- **Carga masiva desde plantilla de Excel (`plantilla_turnos.xlsx`):** una fila por persona, sede y mes, con el mes elegible de una lista, el año opcional y las columnas **1 a 31** para marcar con X. Crea las personas que no existan y puede darles acceso a la sede del turno. (Una primera versión de la plantilla usaba un rango Desde/Hasta; se reemplazó por mes + días.)

### Reportes y calendario
- Informe de asistencia con **ingreso y salida automáticos por alternancia** de marcaciones, estados (Completo, Ausente, Marcación incompleta, Jornada incompleta, Trabajó día no laboral), horas trabajadas, tiempo perdido y horas ausente; resumen y detalle.
- Exportación a **Excel** y a **PDF**, y botón para copiar el informe y analizarlo con un asistente de IA.
- **Calendario** con domingos y **festivos de Colombia** (Ley Emiliani y Semana Santa).

### Cámaras
- DVR Hilook/Hikvision con canales y nombres; modos **RTSP** (video con audio) y **HTTP** (imágenes).
- **Retransmisión compartida:** una sola conexión al DVR por cámara, subflujo por defecto, 3 a 8 fps.
- **Video y audio en un solo flujo** (MP4 fragmentado H.264 + AAC), con botón 🔇/🔊 (un solo canal con sonido a la vez) y reconexión automática.
- **Respaldo automático:** si la cámara no tiene audio, el servidor reintenta solo con video; si el modo con audio no responde, la pantalla pasa al modo de imágenes.
- Todas las cámaras se visualizan igual (se quitó el tratamiento especial de la cámara 2).
- **Relación 16:9** en directo y en grabaciones, también en pantalla completa.
- Pruebas de **conexión** y de **audio** por DVR; medición de la carga del servidor.

### Grabaciones
- Reproducción por fecha, hora y duración, con saltos de ±1 y ±10 minutos y barra de tiempo, con audio automático al reproducir (se activa con el primer toque si el navegador lo bloquea).
- Modo de **imágenes** como alternativa.
- **Descarga por rango de fechas** en MP4, dividida en archivos de 15 min a 12 h, con opción «Compatible» (H.264).

### Aplicación web
- Manifiesto y service worker básicos; la página no se guarda en caché y muestra la versión.

### Corregido
- Las grabaciones mostraban el HTML de la página de error en lugar del video; ahora se muestra un mensaje breve o se pasa al modo de imágenes.
- Se corrigió un comentario que anulaba variables en la reproducción de grabaciones con audio.
- Se retiró una conversión automática a H.264 por navegador (probada y revertida) para volver al comportamiento anterior.

---

## Pendientes conocidos

- **Clave de la base de datos** en texto plano en `config.json` (carpeta privada, permisos `0600`): se puede leer desde una variable de entorno.
- **Credenciales del DVR visibles en `ps`** y archivos temporales de video en `/dev/shm` con nombres predecibles (relevante solo en servidores compartidos).
- **Rol «consulta»:** puede ver y descargar grabaciones; podría separarse el permiso de descarga.
- **Turnos y acceso:** los turnos no se envían al lector, así que no restringen la puerta por horario.
- **Video RTSP** sin cifrar (VLAN o VPN recomendadas).

[3.0.5]: #305--proceso-de-sincronización-limpio
[3.0.4]: #304--sincronización-ligera-y-con-progreso
[3.0.3]: #303--sincronización-en-segundo-plano
[3.0.2]: #302--sesiones-de-4-horas
[3.0.1]: #301--ajuste-de-la-prueba-rtsp
[3.0]: #30--arquitectura-modular-y-soporte-multiprotocolo
[2.11]: #211--instalador-automático
[2.10]: #210--copias-de-seguridad-y-restauración
[2.9]: #29--correcciones-de-seguridad-y-robustez
[2.8]: #28--aviso-cuando-no-se-puede-crear-el-código-de-instalación
[2.7]: #27--permisos-por-usuario
[2.6]: #26--cambio-de-contraseña-y-contraseñas-temporales
[2.5]: #25--corrección-del-test-de-velocidad
[2.4]: #24--test-de-velocidad-del-servidor
[2.3]: #23--aplicación-instalable-pwa
[2.2]: #22--https-con-lectores-y-dvr
[2.1]: #21--endurecimiento-de-seguridad
[2.0]: #20--identidad-de-la-empresa-y-versionado
