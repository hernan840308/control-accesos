# Portal de Control de Accesos, Asistencia y Videovigilancia

**Soporte Tecnológico Hhernandez** · Versión actual: **3.0.5** (ver [CHANGELOG.md](CHANGELOG.md))

Portal web de un solo archivo (`index.php`) para administrar lectores biométricos Hikvision (probado con el modelo DS-K1T321MFWX), un DVR Hilook/Hikvision, el personal, los turnos, los reportes de asistencia y las cámaras en vivo y grabadas.

---

## 1. Qué incluye

| Módulo | Qué hace |
|---|---|
| **Tiempo real** | Últimas marcaciones, con sincronización automática de los lectores cada 20 s |
| **Reportes** | Asistencia por rango de fechas (resumen y detalle), exportación a Excel y a PDF |
| **Calendario** | Domingos y festivos de Colombia (Ley Emiliani y Semana Santa) |
| **Cámaras** | Video en vivo con audio, retransmisión compartida, pantalla completa 16:9 |
| **Grabaciones** | Reproducción por fecha y hora, descarga por rango de fechas en MP4 |
| **Turnos** | Asignación manual y carga masiva desde plantilla de Excel (por mes) |
| **Personal** | Personas, tarjetas y tags (varias por persona), huellas, rostros, código numérico, sedes |
| **Marcas** | Lectores Hikvision, Dahua y ZKTeco/eSSL; DVR Hikvision, Hilook, Dahua, Uniview y ONVIF |
| **Velocidad** (solo administradores) | Test de velocidad de la conexión a internet **del servidor**, con historial |
| **Configuración** | Base de datos, empresa, sedes y lectores, DVR y cámaras, usuarios, auditoría, carpeta de datos y copias de seguridad (configuración + base de datos) |

---

## 2. Requisitos

**Servidor**

- Linux con Apache o nginx + PHP-FPM (también funciona en Windows/IIS)
- **PHP 8.0 o superior** con las extensiones: `pdo_mysql`, `curl`, `openssl`, `mbstring`, `simplexml`
- Extensión `zip` (para leer la plantilla `.xlsx`; si falta se puede usar `.csv`)
- Extensión `gd` (opcional; reduce las fotos de rostro capturadas por el lector si superan 200 KB)
- **MySQL o MariaDB**
- **ffmpeg** instalado y accesible en el `PATH` (necesario para video RTSP, audio, grabaciones y descargas)
- *Opcional:* el **CLI de Speedtest de Ookla** para el test de velocidad (ver 6.6). Sin él, el portal usa un método de respaldo que no necesita instalar nada

**Red**

- El servidor debe alcanzar los lectores y el DVR (misma red, VPN o puerto redirigido).
- Para que el navegador pueda instalar la web como aplicación se necesita **HTTPS** (Cloudflare Tunnel lo da).

**Equipos**

- Lectores Hikvision con ISAPI por HTTP/HTTPS (puerto 80 u 443).
- DVR con RTSP (puerto 554) y, si se quiere audio, el canal configurado en «Video y Audio».

---

## 3. Archivos

| Archivo | Dónde | Para qué |
|---|---|---|
| `install.sh` | Repositorio | Instalador automático para Debian/Ubuntu, Fedora, RHEL, openSUSE, Arch y Alpine |
| `index.php` | Carpeta del sitio | Front controller: arranque, rutas públicas, API y vista |
| `app/` | Carpeta del sitio | Código modular: Support, Devices, Modules, Http y Views |
| `plantilla_turnos.xlsx` | Junto a `index.php` | Plantilla de carga de turnos (incluida en el repositorio; si falta se entrega un CSV vacío) |
| `ruta_datos.php` | Junto a `index.php` (lo crea el sistema) | Guarda solo la **ruta** de la carpeta privada de datos |
| `instalacion.php` | Junto a `index.php` (temporal) | Código de instalación de un solo uso; se borra al terminar |
| `config.json`, `secret.key`, `logo.png`, `.htaccess` | **Carpeta privada de datos** | Configuración, clave de cifrado, logotipo |
| `backups/` | **Carpeta privada de datos** | Copias automáticas previas a una restauración (conserva las 5 últimas) |
| `.htaccess` | Carpeta del sitio | Reglas de Apache para `/iclock` y bloqueo de archivos internos (nginx ya las tiene en su configuración) |

> **Importante:** `config.json` y `secret.key` deben estar **fuera** de la carpeta pública del sitio. Sin `secret.key` no se pueden descifrar las claves de los lectores, DVR ni los códigos numéricos guardados.

---

### 3.1 Código modular y tres niveles

`index.php` es un **front controller** de pocas líneas. La aplicación está separada en **tres niveles**:

1. **Entrada y presentación**
   - `index.php`: arranque y orden de carga.
   - `app/Http/`: rutas públicas, API, PUSH de ZKTeco, autenticación/CSRF y despachador.
   - `app/Views/`: interfaz HTML/JS.

2. **Lógica por tarjeta o módulo**
   - `app/Modules/Auth.php`, `Live.php`, `People.php`, `Shifts.php`, `Media.php`, `Settings.php`, `Backup.php`.
   - Cada archivo atiende solo los endpoints de su tarjeta. La API conserva las rutas `?api=...`.
   - `app/Services/` (test de velocidad) y `app/Devices/` (registro y drivers de marcas).

3. **Datos e infraestructura**
   - `app/Support/Database.php`: conexión PDO y creación/migración de tablas.
   - `app/Support/Config.php`: `config.json`, `secret.key`, cifrado y carpeta de datos.
   - `app/Support/Security.php`, `Permissions.php`, `Backup.php`, `Reports.php`, `Import.php`, `SyncJob.php`.
   - `app/Jobs/sync_reader.php`: proceso CLI de sincronización en segundo plano.

```text
app/
  bootstrap.php
  Http/          API, rutas públicas, PUSH ZKTeco, router
  Modules/       una lógica por tarjeta
  Devices/       marcas, campos y drivers de red
  Services/      servicios de apoyo (velocidad)
  Support/       configuración, base de datos, seguridad, copias, sincronización
  Jobs/          procesos CLI (sincronización)
  Views/         interfaz
```

Para añadir una marca se declara en `app/Devices/Registry.php` y su driver en `app/Devices/Drivers.php`; el formulario de Configuración se genera solo. Para añadir una tarjeta se crea un archivo en `app/Modules/` y se registra su función en `app/Http/Router.php`.

## 4. Instalación (primera vez)

### 4.0 Instalación automática (recomendada)

El repositorio incluye `install.sh`, que instala y configura todo en un servidor Linux limpio. Ejecútalo como root desde la carpeta del proyecto:

```bash
sudo bash install.sh
```

Detecta la distribución e instala **nginx, PHP-FPM 8+, MariaDB/MySQL, ffmpeg** y las extensiones PHP necesarias (`pdo_mysql`, `curl`, `openssl`, `mbstring`, `simplexml`, `zip`, `gd`). Después:

1. Crea la carpeta web en `/var/www/control-accesos` y la carpeta privada en `/var/lib/control-accesos`.
2. Copia `index.php`, la carpeta `app/` y `plantilla_turnos.xlsx`, y genera `ruta_datos.php`, `config.json`, `secret.key` y el administrador.
3. Crea la base de datos y un usuario de MySQL con permisos mínimos.
4. Configura PHP-FPM, nginx (límites de subida, video sin búfer, timeouts), SELinux y el cortafuegos.
5. Muestra la URL, el usuario y una **contraseña inicial aleatoria**; el portal pedirá cambiarla al entrar.

Distribuciones soportadas: **Debian/Ubuntu**, **Fedora**, **RHEL/Alma/Rocky/CentOS**, **openSUSE/SLES**, **Arch/Manjaro** y **Alpine**. En otras muestra los pasos manuales.

> La instalación automática se probó de punta a punta en Debian/Ubuntu (PHP 8.3 + MariaDB + nginx). En Fedora/RHEL, openSUSE/SLES, Arch y Alpine usa los paquetes equivalentes de cada distribución; puede necesitar repositorios adicionales para `ffmpeg` (RPM Fusion o Packman) y avisa si no lo consigue.

Opciones principales:

| Opción | Para qué |
|---|---|
| `--domain DOMINIO` | Nombre del servidor en nginx; con `--email` intenta Let's Encrypt |
| `--email CORREO` | Correo para Let's Encrypt |
| `--admin-user`, `--admin-pass` | Usuario y contraseña inicial (si no se indica, se generan) |
| `--empresa NOMBRE` | Nombre de la empresa en la configuración |
| `--app-dir`, `--data-dir` | Cambiar las rutas por defecto |
| `--db-name`, `--db-user`, `--db-pass` | Cambiar los datos de MySQL |
| `--reset-admin` | Restablecer la contraseña del administrador existente |
| `--no-firewall`, `--no-tls` | No abrir puertos / no intentar HTTPS |
| `--creds-file RUTA` | Guardar las credenciales iniciales en un archivo `0600` |

Ejemplos:

```bash
# Instalación normal, con HTTPS para un dominio que ya apunta al servidor
sudo bash install.sh --domain accesos.example.com --email admin@example.com

# Instalación en rutas y base de datos propias
sudo bash install.sh --app-dir /srv/accesos --data-dir /srv/accesos-datos \
  --db-name accesos --db-user accesos --empresa "Mi Empresa"

# Recuperar el acceso si se perdió la contraseña del administrador
sudo bash install.sh --reset-admin
```

Se puede volver a ejecutar sin perder nada: si existe `config.json`, conserva la configuración y la base de datos. La instalación manual de las secciones 4.1 a 4.4 sigue disponible para quien prefiera hacerlo paso a paso.

> El instalador necesita conexión a internet para descargar paquetes. En Fedora/RHEL intenta instalar `ffmpeg` desde RPM Fusion; en openSUSE puede requerir el repositorio Packman. Si no lo consigue, avisa y el resto del portal funciona, pero el video RTSP no estará disponible hasta instalar `ffmpeg`.

### 4.1 Preparar el servidor

1. Crea la base de datos y un usuario de **permisos mínimos**, solo local:

   ```sql
   CREATE DATABASE accesos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'accesos'@'localhost' IDENTIFIED BY 'una-clave-larga-y-unica';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP ON accesos.* TO 'accesos'@'localhost';
   ```

   Los permisos `CREATE`, `ALTER`, `INDEX` y `DROP` los necesita el portal para crear y actualizar sus tablas al cambiar de versión. No des `GRANT OPTION`, `FILE` ni acceso a otras bases.

2. Crea la **carpeta privada de datos**, fuera de la carpeta pública del sitio, y dale permisos al usuario de PHP (ver 4.3):

   ```bash
   sudo mkdir -p /var/lib/control_accesos
   sudo chown -R www-data:www-data /var/lib/control_accesos
   sudo chmod 700 /var/lib/control_accesos
   ```

3. Sube `index.php`, la carpeta `app/` y `plantilla_turnos.xlsx` a la carpeta del sitio.

### 4.2 Primer inicio en el navegador

Haz estos pasos **antes de compartir la dirección** con nadie.

1. Abre el sitio. El portal crea el archivo `instalacion.php` junto a `index.php` (lo hace al cargar la página, no al descargar el archivo) y te pide un **código de instalación**. Si PHP no puede escribir en esa carpeta, la pantalla lo avisa en rojo (ver «Solución de problemas»). Léelo en el servidor:

   ```bash
   cat /ruta/del/sitio/instalacion.php
   ```

   Otra opción es definir la variable de entorno `CONTROL_SETUP_KEY` con el código que prefieras.

2. **Paso 1 · Carpeta privada de datos.** Escribe el código de instalación y la ruta absoluta de la carpeta (por ejemplo `/var/lib/control_accesos`).
   - Si la ruta está dentro de la carpeta pública, el portal avisa del riesgo y pide confirmación.
   - El portal guarda la ruta en `ruta_datos.php`. También puedes fijarla con la variable de entorno `CONTROL_DATA_DIR`.

3. **Paso 2 · Administrador.** Crea el usuario administrador (contraseña de **10 caracteres o más**). Al terminar, `instalacion.php` se borra solo.

4. Inicia sesión.

### 4.3 Permisos del usuario de PHP

Averigua con qué usuario corre PHP (`www-data` en Apache/Ubuntu, `apache` en CentOS, `nginx` o el usuario del sitio en paneles como aaPanel):

```bash
ps aux | grep -E 'apache2|httpd|nginx|php-fpm' | head
```

- La **carpeta de datos** debe ser propiedad de ese usuario (`chmod 700`).
- La carpeta del sitio necesita permiso de escritura **solo durante el primer inicio**, para crear `ruta_datos.php` e `instalacion.php`. Si prefieres no dárselo, crea tú el archivo:

  ```bash
  echo "<?php return '/var/lib/control_accesos';" | sudo tee /ruta/del/sitio/ruta_datos.php
  sudo chown www-data:www-data /ruta/del/sitio/ruta_datos.php && sudo chmod 600 /ruta/del/sitio/ruta_datos.php
  ```

- **SELinux:** `sudo chcon -R -t httpd_sys_rw_content_t /var/lib/control_accesos`
- **open_basedir:** añade la carpeta de datos a la lista permitida.
- **PHP-FPM con systemd (`ProtectSystem=strict`):** añade `ReadWritePaths=/var/lib/control_accesos`.
- Comprobación: `sudo -u www-data touch /var/lib/control_accesos/prueba && echo OK`

### 4.4 Servidor web

**nginx + PHP-FPM** (las transmisiones de video necesitan que no haya búfer):

```nginx
location ~ \.php$ {
    include fastcgi_params;
    fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_buffering off;
    fastcgi_read_timeout 3600;
}
```

**Apache:** funciona con la configuración normal de PHP. El portal desactiva la compresión en las transmisiones. Si PHP-FPM tiene pocos procesos, aumenta `pm.max_children`: cada cámara en directo ocupa un proceso de PHP.

**Cloudflare Tunnel:** apunta el túnel al servidor web local. El portal reconoce HTTPS por `X-Forwarded-Proto` y `CF-Visitor` (cookie `Secure` y HSTS) y toma la IP real de `CF-Connecting-IP`.

---

## 5. Configuración inicial (menú Configuración)

Hazlo en este orden.

### 5.1 Base de datos

Servidor (normalmente `localhost`), nombre de la base, usuario y clave → **Guardar y crear tablas**. El portal crea las sedes de ejemplo y todas las tablas. Las versiones nuevas actualizan las tablas solas.

### 5.2 Empresa y reglas de asistencia

| Ajuste | Valor por defecto | Para qué sirve |
|---|---|---|
| empresa, nit, dirección, teléfono | — | Datos del encabezado y de los reportes |
| jornada horas | 8 | Horas esperadas por día laborable |
| minimo seg | 120 | Marcaciones más juntas que esto se tratan como una sola |
| turno inicio / fin | 07:00 / 17:00 | Horario general para quien no tiene turno asignado |
| margen min | 120 | Ventana alrededor del turno en la que se aceptan marcaciones |
| rtsp offset h | 0 | Diferencia de horas entre el DVR y el servidor para las grabaciones |
| rtsp flujo | `secundario` | `principal` o `secundario` para el video RTSP |
| rtsp fps | 6 | Fotogramas por segundo en el modo de imágenes (entre 3 y 8) |
| video con audio | Copiar | **Copiar** reenvía el video sin recodificar (casi sin CPU, requiere H.264). **Transcodificar** convierte a H.264 (usa CPU) |
| autenticación HTTP DVR | Digest | Usa «Cualquiera» solo si el DVR no acepta Digest |

También puedes subir el **logotipo** (PNG de menos de 1 MB).

### 5.3 Sedes y lectores

1. Renombra o crea las **sedes**.
2. En cada sede pulsa **＋ Lector** y elige la **marca** en la lista desplegable. El formulario cambia según la marca:
   - **Hikvision:** IP/host, puerto HTTP/ISAPI (80 por defecto), HTTPS, usuario, clave, puerto SDK de referencia (8000) y «Abre puerta». Driver completo: marcaciones, altas/bajas, tarjetas, huellas, rostros, lectura de tag y apertura.
   - **Dahua:** IP/host, puerto HTTP, HTTPS, usuario, clave. En **⚙ Configurar** puedes indicar la ruta de eventos y las rutas HTTP de altas/bajas (`eventos`, `push_url`, `del_url`, `delcard_url`) si tu modelo las expone. Sin esas rutas, el portal puede probar el equipo pero no sincronizar/altas.
   - **ZKTeco / eSSL:** el equipo funciona por **PUSH/ADMS**, no por polling. Indica el **número de serie** y la **clave de comunicación**; el portal recibe las marcaciones en `http://IP-DEL-PORTAL/iclock/cdata`. En el equipo configura el servidor ADMS con esa URL y el mismo serial. No se usa IP/puerto del equipo para consultar.
   - **Abre puerta** y **HTTPS** se aplican a los drivers que los soportan.
3. El estado muestra **Conectado**, **Sin conexión** o **Sin sincronizar**, y cuántas altas están pendientes. En ZKTeco, «Conectado» significa que el portal recibió marcaciones; «Probar» muestra la última recibida.
4. **Recuperar marcaciones** vuelve a traer eventos desde una fecha en los lectores que permiten polling (Hikvision y Dahua con ruta de eventos). En ZKTeco los eventos llegan solos por PUSH.
5. Las operaciones de **importar desde el lector**, **capturar huella**, **capturar rostro** y **leer tarjeta** son propias de Hikvision por ISAPI; en otras marcas el servidor responde que no están disponibles.

> La hora de cada lector debe coincidir con la del servidor: la sincronización y la lectura de tags dependen de ello.

### 5.4 DVR y cámaras

1. Pulsa **＋ Nuevo DVR**, elige la **marca** y completa los campos que aparecen:
   - **Hikvision / Hilook:** HTTP/ISAPI + RTSP. Driver completo: directo, snapshots, búsqueda de grabaciones, reproducción y descarga.
   - **Dahua:** CGI/HTTP + RTSP. Directo, snapshots y reproducción/descarga por rango; la búsqueda de archivos depende del modelo.
   - **Uniview / ONVIF genérico:** ONVIF Profile S/T + RTSP. Activa ONVIF en el equipo, crea un usuario ONVIF y usa ese usuario/clave. Directo y snapshots; la búsqueda de grabaciones queda pendiente de la API del equipo.
2. **Modo RTSP** (recomendado): video con audio, requiere ffmpeg. **Modo HTTP**: solo imágenes, sin audio.
3. **Probar** comprueba la conexión con el driver de la marca. **Probar audio** analiza el flujo RTSP del canal.
4. Ponle nombre a cada canal.

> Matriz de validación de esta entrega: **Hikvision** está probado con equipo real; **Dahua, ZKTeco, Uniview y ONVIF** están implementados por sus protocolos de red, pero no se probaron con hardware de esas marcas. La interfaz lo indica en la ayuda de cada marca.

### 5.5 Usuarios

- **Administrador:** acceso completo, incluida la Configuración, los usuarios, la auditoría y el test de velocidad.
- **Usuario con permisos:** solo ve y usa lo que el administrador le asigne (ver abajo). Los usuarios «de consulta» anteriores a la 2.7 conservan sus permisos de antes: Tiempo real, Reportes, Calendario, Cámaras, Grabaciones (con descarga) y Turnos (solo ver).

**Permisos por usuario** (Configuración → Usuarios → botón **Permisos**, para usuarios que no son administradores). Los cambios se aplican de inmediato, sin que el usuario tenga que volver a entrar.

| Sección (tarjeta del menú) | Qué permite |
|---|---|
| Tiempo real | Ver las últimas marcaciones |
| Reportes | Reportes de asistencia y exportación |
| Calendario | Calendario y festivos |
| Cámaras en vivo | Ver las cámaras en directo |
| Grabaciones (reproducir) | Reproducir grabaciones |
| Grabaciones (descargar) | Descargar grabaciones por rango de fechas |
| Turnos (ver) | Ver los turnos |
| Turnos (asignar, quitar e importar) | Asignar y quitar turnos y cargar la plantilla de Excel |
| Personal | Personas, tarjetas, huellas, rostros y código numérico |

Además se puede limitar **a qué cámaras** y **a qué sedes** accede cada usuario (por defecto, a todas):

- **Cámaras permitidas:** solo ve esas cámaras en directo, en grabaciones y en descargas.
- **Sedes permitidas:** limita Tiempo real, Reportes, Turnos y Personal a esas sedes. En Personal solo aparecen las personas vinculadas a esas sedes (las de **acceso global** aparecen en solo lectura) y los lectores de esas sedes. Un usuario con sedes limitadas no puede asignar personas a otras sedes; solo puede eliminar personas cuyas sedes estén todas entre las suyas, y no puede modificar ni eliminar a las que tienen acceso global (solo el administrador). El administrador sigue viendo y gestionando todo.
- Configuración, lectores, DVR, usuarios, auditoría, test de velocidad, la sincronización global con todos los lectores y el reintento de toda la cola son **siempre solo para administradores**. Un usuario sin secciones asignadas ve un aviso para pedir permisos.
- Si un usuario con «Turnos (asignar…)» pero sin «Personal» importa la plantilla, no puede crear personas nuevas ni darles acceso a sedes.

Las contraseñas deben tener 10 caracteres o más, y siempre debe existir al menos un administrador.

**Contraseñas y cambio de clave**

- **Cada usuario** puede cambiar su propia contraseña con el botón **🔑 Cambiar mi contraseña** del menú lateral: pide la contraseña actual y la nueva (10+ caracteres, distinta de la actual). Al cambiarla se cierran sus otras sesiones abiertas.
- **El administrador** puede generar una contraseña nueva para otro usuario con **Restablecer contraseña** (junto a cada usuario en Configuración). El portal crea una **contraseña temporal** aleatoria, la muestra **una sola vez** para que se la entregues por un medio seguro, y cierra las sesiones abiertas de ese usuario.
- **Contraseña temporal:** también lo es la que el administrador escribe al crear o actualizar un usuario con «Crear/actualizar». Al iniciar sesión con ella, el usuario ve de inmediato la pantalla de cambio y **no puede usar nada más** hasta crear su contraseña personal. En la lista de usuarios aparece «Debe cambiar la contraseña» mientras no la cambie.
- Si la cambias para ti mismo desde «Crear/actualizar», no se te pide cambiarla de nuevo; para tu propia clave usa «Cambiar mi contraseña».
- Un usuario bloqueado por intentos fallidos queda desbloqueado al restablecerle la contraseña.

### 5.6 Carpeta privada de datos

Muestra la ruta actual y avisa si está dentro de la carpeta pública. **Mover datos aquí** copia `config.json`, `secret.key` y `logo.png` a otra ruta y borra los originales.

---

## 6. Operación diaria

### 6.1 Personal

- **＋ Nueva persona:** código (el ID en el lector), nombre, sedes con acceso (o «Todas»).
- **Importar desde lector:** trae personas y tarjetas ya cargadas en un lector.
- **Sincronizar con lectores:** reenvía todo; lo que falle queda en la **cola de sincronización** y se reintenta solo (hasta 10 veces; también puedes «Reintentar todo»).

**Credenciales por persona**

| Credencial | Cómo se carga |
|---|---|
| **Tarjetas / tags** (varias por persona) | Escribirlas, **📡 Lector** (pasas el tag por el lector y toma el número exacto) o **📱 NFC celular** (Chrome en Android con HTTPS) |
| **Rostro** | Subir una foto, **📷 Capturar rostro** con la cámara del lector, o **🖼 Rostros desde imágenes** para cargar muchas a la vez |
| **Huella** | Botón **Huella** (se captura en el lector) |
| **Código numérico** | Campo de 4 a 8 dígitos, con botón **🎲 Generar**. Se guarda cifrado |

**Tecnologías de tarjeta** (la lectura la define el hardware del lector; el portal convierte el número al formato del lector):

| Tecnología | Cómo se ingresa |
|---|---|
| Mifare / tag 13,56 MHz (UID) y NFC | UID en hexadecimal (`04:A1:B2:C3`) o número decimal |
| EM4100/EM4102 125 kHz | Número impreso, «sitio,tarjeta» o hexadecimal |
| HID Prox 125 kHz (Wiegand 26) y Wiegand 34 | «sitio,tarjeta» (por ejemplo `12,34567`) o número decimal |

El DS-K1T321MFWX lee **13,56 MHz (Mifare)**. Para 125 kHz se necesita otro modelo o un lector externo. Si no sabes cómo convierte el UID tu lector, usa **⚙ Calibrar con el lector** (lees el mismo tag con el celular y con el lector) o usa siempre «📡 Lector».

**Fotos de rostro:** JPG de frente, bien iluminadas y con un solo rostro. El portal las ajusta a 640 px y ~190 KB (el lector acepta hasta 200 KB). En la carga por lote el **nombre del archivo es el código de la persona** (`1001.jpg` o `1001_Ana.jpg`).

### 6.2 Turnos

**Manual:** elige personas, sede, rango de fechas, horario y días.

**Plantilla de Excel (carga masiva):**

1. En Turnos → «Cargar turnos y personal desde plantilla Excel» descarga la plantilla.
2. Una fila por persona, sede y mes: **Código, Nombre, Sede, Mes, Año, Entrada, Salida** y las columnas **1 a 31** (marca `X` en los días que trabaja).
   - El mes se elige de una lista. El año es opcional (si falta, usa el actual).
   - Si la salida es menor que la entrada, el turno cruza la medianoche.
   - Las personas que no existan se crean con el nombre indicado.
3. Sube el archivo (máximo 5 MB). Con la casilla **«Dar acceso a la sede del turno»** marcada, la persona recibe acceso en esa sede y se envía a sus lectores.
4. Los días con X reemplazan el turno existente; los días sin X no se tocan. Las filas con errores se omiten y se listan al terminar.

> Los turnos se usan para los **reportes**. No se envían al lector: quitar un turno no quita el acceso. Para quitar el acceso, retira a la persona de esa sede.

### 6.3 Reportes

Elige el rango (máximo 366 días). El detalle diario muestra el ingreso y la salida automáticos por alternancia de marcaciones y estos estados: **Completo**, **Ausente**, **Marcación incompleta**, **Jornada incompleta** y **Trabajó día no laboral**. También calcula horas trabajadas, tiempo perdido y horas ausente. Se exporta a **Excel** y a **PDF** (impresión).

### 6.4 Cámaras y grabaciones

- **Cámaras:** marca las que quieres ver. Pulsa 🔇/🔊 para escuchar (un solo canal con sonido a la vez). Doble clic para pantalla completa. La imagen siempre se muestra en 16:9.
- Si el modo con audio no responde, la pantalla pasa sola al modo de imágenes. Si una cámara no tiene audio, el servidor entrega solo video.
- **Grabaciones:** elige cámara, fecha, hora y duración; hay saltos de ±1 y ±10 minutos y una barra de tiempo. El audio se activa automáticamente al reproducir (si el navegador lo bloquea, se activa con el primer toque).
- **Descargar por rango de fechas:** elige cámara y rango, divide en archivos de 15 min a 12 h y descarga cada parte. El DVR entrega a velocidad de reproducción (1 hora de video ≈ 1 hora de descarga). La opción «Compatible» recodifica a H.264 (usa CPU).

Límites del servidor: 2 descargas y 6 reproducciones de grabaciones simultáneas.

### 6.5 Test de velocidad del servidor (solo administradores)

El menú **⚡ Velocidad** mide la conexión a internet **del servidor** donde corre el portal (descarga, subida, latencia y jitter), no la del dispositivo desde el que abres la página. Cada prueba tarda entre 20 y 60 segundos, usa el ancho de banda real del servidor y se guarda en un historial de las últimas pruebas con el servidor de prueba, el proveedor y la IP pública. Solo se puede ejecutar una prueba a la vez.

- **Método preferido:** el **CLI de Speedtest de Ookla**. Instálalo en el servidor:

  ```bash
  # Debian / Ubuntu
  curl -s https://packagecloud.io/install/repositories/ookla/speedtest-cli/script.deb.sh | sudo bash
  sudo apt install speedtest
  # CentOS / RHEL
  curl -s https://packagecloud.io/install/repositories/ookla/speedtest-cli/script.rpm.sh | sudo bash
  sudo yum install speedtest
  ```

  El portal acepta la licencia y usa `HOME=/tmp`, así que no necesitas ejecutarlo antes a mano. También reconoce el `speedtest-cli` de Python.
- **Método de respaldo:** si no hay CLI (o no responde), mide contra `speed.cloudflare.com` desde el servidor con varias conexiones en paralelo. Los valores pueden diferir un poco de los de Ookla.
- El servidor necesita **salida a internet** y que `shell_exec` esté habilitado en PHP para detectar el CLI.

### 6.6 Auditoría

En Configuración → **Registro de auditoría** se ven los últimos 300 eventos: inicios y cierres de sesión, intentos fallidos o bloqueados, y los cambios importantes con usuario e IP. Nunca registra claves, códigos ni fotos. Se conservan 365 días.

---

## 7. Instalar como aplicación

El portal es una PWA: se instala desde el botón **«⬇ Instalar aplicación»** del pie de página o desde el menú del navegador.

| Navegador | Cómo |
|---|---|
| Chrome o Edge en PC | Botón del pie o icono de instalar en la barra de direcciones |
| Chrome en Android | Botón del pie o menú ⋮ → «Instalar aplicación» |
| Edge en Android | Menú → «Añadir al teléfono» |
| Samsung Internet | Menú → «Añadir página a» → «Pantalla de inicio» |
| Safari en iPhone/iPad | Compartir → «Añadir a pantalla de inicio» |

La aplicación no guarda datos ni video sin conexión: sin red solo muestra un aviso con un botón para reintentar.

---

## 8. Seguridad

### 8.1 Qué hace el portal

- Consultas SQL preparadas, CSRF en todas las acciones que cambian datos (solo POST), cookie `HttpOnly`, `SameSite=Strict` y `Secure` tras proxy, y `session.use_strict_mode`.
- Contraseñas con `password_hash`; claves de lectores, DVR y códigos numéricos cifradas con AES-256-GCM.
- `config.json` se guarda de forma atómica y con bloqueo, para que dos cambios simultáneos no se pisen.
- Las copias de seguridad solo las descarga y restaura un administrador, con su contraseña; el archivo incluye `secret.key` y debe guardarse cifrado.
- Bloqueo tras 10 intentos fallidos por IP o 8 por usuario en 15 minutos.
- Cierre de sesión a las 4 horas sin actividad (se mantiene viva mientras ves cámaras).
- Cabeceras: CSP, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `nosniff`, HSTS.
- Los errores internos solo los ve el administrador.
- Código de instalación de un solo uso para el primer inicio.

### 8.2 HTTPS con los lectores y el DVR

1. Activa HTTPS en el equipo (Configuración → Red → Avanzado → HTTPS, puerto 443).
2. Marca **HTTPS** en la fila del equipo y pulsa **Guardar** (el puerto pasa a 443).
3. Pulsa **🔒 Confiar en el certificado**, revisa la huella SHA-256 y acepta.

El portal guarda la huella de la clave pública y solo habla con un equipo que presente **ese mismo certificado**. Si el certificado cambia (restablecimiento, otro equipo, firmware), aparece un aviso y debes volver a confiar. Esto cifra PIN, tarjetas, rostros y huellas en tránsito. El **video RTSP no se cifra**.

### 8.3 Recomendaciones

- Pon **Cloudflare Access** (con verificación en dos pasos) delante del dominio y una regla de **rate limiting** sobre `?api=login`.
- Aísla lectores y DVR en una **VLAN o VPN**; usa contraseñas largas y únicas por equipo; activa Digest (no Basic) en HTTP y RTSP.
- Comprueba que `https://tu-dominio/config.json` y `/secret.key` den 403 o 404. Si no, mueve los datos (5.6).
- Limita el acceso a la base de datos: contiene rostros y huellas (datos biométricos sensibles). Cifra las copias de seguridad y revisa la normativa de protección de datos personales que te aplique.
- Hoy la clave de la base de datos va en texto plano en `config.json` (carpeta privada, permisos `0600`). Un usuario de base de datos de mínimos permisos y solo local limita el riesgo.

---

## 9. Mantenimiento

### 9.1 Copias de seguridad

**Desde el portal** (Configuración → **Copia de seguridad**):

1. **Descargar copia**: pide la contraseña del administrador y descarga un archivo `.accbk` con `config.json`, `secret.key`, el logotipo y **toda la base de datos** (sedes, lectores, DVR, personas, tarjetas, huellas, turnos, marcaciones, auditoría, etc.).
2. **Restaurar copia**: selecciona el `.accbk`, escribe la contraseña y confirma. Antes de reemplazar nada, el portal guarda una **copia automática** en la carpeta privada de datos (`backups/`, conserva las 5 últimas). Después reemplaza la configuración y las tablas, y recarga la sesión.

> El archivo contiene **credenciales y datos personales** (incluida `secret.key`): guárdalo cifrado y no lo envíes por canales públicos. Solo lo pueden descargar o restaurar administradores, con su contraseña.
>
> La restauración necesita que el usuario de MySQL pueda `DROP`, `CREATE`, `ALTER` e `INSERT` sobre la base. Si la copia es grande, sube `upload_max_filesize` y `post_max_size` en PHP (y `client_max_body_size` en nginx).

**Manual** (si prefieres hacerlo por fuera del portal): respalda **juntos** y guarda las copias cifradas:

1. La **base de datos** (`mysqldump accesos > accesos.sql`).
2. La **carpeta privada de datos** (`config.json`, `secret.key`, `logo.png`).

Sin `secret.key` no se pueden recuperar las claves cifradas.

### 9.2 Actualizar a una versión nueva

1. Haz una copia de `index.php`, de la carpeta `app/` y de la carpeta de datos.
2. Reemplaza `index.php`, la carpeta `app/` y `plantilla_turnos.xlsx` si cambió.
3. Entra como administrador: las tablas se actualizan solas.
4. Recarga con **Ctrl+F5**. Si usas la aplicación instalada, ciérrala y ábrela de nuevo. En Cloudflare, si hay caché agresiva, usa «Purge Everything».
5. Comprueba la versión en el pie de página y revisa el [CHANGELOG](CHANGELOG.md).

> La versión está en la constante `VERSION` de `app/bootstrap.php` y sube 0.1 con cada modificación.

### 9.3 Cambiar de servidor

Instala `index.php`, la carpeta `app/` y `plantilla_turnos.xlsx` en el nuevo servidor, crea la carpeta de datos y `ruta_datos.php` (o define `CONTROL_DATA_DIR`), entra como administrador con la configuración actual y usa **Restaurar copia** con el `.accbk` del servidor anterior. La copia incluye la configuración de la base de datos, así que el nuevo servidor debe poder conectarse a ese MySQL; si cambias de base, ajusta los datos en Configuración antes o después de restaurar.

También puedes hacerlo manualmente: copia `index.php`, la carpeta `app/`, `plantilla_turnos.xlsx`, la carpeta de datos y la base de datos, y ajusta `ruta_datos.php` y los permisos.

---

## 10. Solución de problemas

| Síntoma | Causa probable y solución |
|---|---|
| Al iniciar pide un «código de instalación» | Léelo en `instalacion.php` (en el servidor) o en `CONTROL_SETUP_KEY` |
| No se creó `instalacion.php` (aviso en rojo en la pantalla de primer inicio) | PHP no tiene permiso de escritura en la carpeta de `index.php`. Opciones: **(1)** dar permiso temporal: `sudo chown www-data:www-data /ruta/del/sitio`, recargar y, al terminar, devolver el permiso; **(2)** crearlo a mano: `echo "<?php return '$(openssl rand -hex 8)';" \| sudo tee /ruta/del/sitio/instalacion.php`, luego `sudo chown www-data /ruta/del/sitio/instalacion.php && sudo chmod 600 /ruta/del/sitio/instalacion.php`, y leer el código con `sudo cat`; **(3)** definir `CONTROL_SETUP_KEY`. Revisa también SELinux y `open_basedir`. El motivo exacto sale en el log de errores de PHP (`[accesos] No se pudo crear …`). El siguiente paso (carpeta de datos) también escribe `ruta_datos.php` junto a `index.php`: crea ese archivo a mano (ver 4.3) o define `CONTROL_DATA_DIR` |
| «PHP no puede escribir en la carpeta» | Permisos del usuario de PHP, SELinux u `open_basedir` (ver 4.3) |
| «Demasiados intentos fallidos» | Espera el tiempo indicado (hasta 15 minutos) |
| Se cierra la sesión sola | Pasaron 4 horas sin actividad, o se cambió o restableció la contraseña de ese usuario (se cierran sus sesiones) |
| Olvidé la contraseña y soy el único administrador | Genera un hash en el servidor: `php -r "echo password_hash('NuevaClaveTemporal1', PASSWORD_DEFAULT);"`. En `config.json` (carpeta privada de datos) pega el resultado en el campo `hash` de tu usuario y añade `"cambiar": true` para que el portal te pida cambiarla al entrar |
| Error 502 de Cloudflare al ver una cámara | El servidor no sacó video por RTSP: revisa IP, puerto RTSP, usuario y clave; el portal reintenta sin audio y luego pasa al modo de imágenes |
| En el PC sale «no puede reproducir el códec (hvc1…)» | El DVR emite H.265 y el navegador no lo decodifica. En Configuración pon «Video con audio: Transcodificar a H.264» |
| No hay audio en una cámara | Usa «Probar audio». Activa «Video y Audio» en el canal del DVR |
| Se bloquea la cuenta del DVR | Varios intentos con clave errónea bloquean la cuenta unos 30 minutos |
| El lector aparece «Sin conexión» | IP, puerto, usuario, clave, red y hora del lector. Si usas HTTPS, revisa el puerto 443 y el certificado |
| «El certificado HTTPS del equipo cambió» | Pulsa «Confiar en el certificado» y revisa la huella |
| Altas pendientes en la cola | El lector no respondió o rechazó la foto: el motivo aparece en la columna «Último error» |
| «Leer tag» no detecta nada | El lector debe registrar el evento del tag y tener la hora sincronizada con el servidor |
| Descarga de grabación sin datos | No hay grabación en ese rango, o el puerto RTSP o la clave son incorrectos |
| El test de velocidad dice «sin salida a internet» | El servidor no alcanza `speed.cloudflare.com` o no hay CLI de Speedtest: revisa DNS, firewall y proxy de salida |
| Quito turnos y la persona sigue «Autorizado» | Esa etiqueta depende de las sedes, no de los turnos (ver 6.2) |
| No aparece «Instalar aplicación» | Falta HTTPS, el navegador no lo soporta (Firefox en PC) o la app ya está instalada |
| Quedó una versión vieja en pantalla | Ctrl+F5, cierra y abre la app instalada y purga la caché de Cloudflare |

Los errores de PHP se registran en el log del servidor (`error_log`).

---

## 11. Variables de entorno

| Variable | Uso |
|---|---|
| `CONTROL_DATA_DIR` | Ruta de la carpeta privada de datos (sustituye a `ruta_datos.php`) |
| `CONTROL_SETUP_KEY` | Código de instalación fijo para el primer inicio |

---

## 12. Soporte

**Soporte Tecnológico Hhernandez** · *Tu tecnología, en buenas manos* · Videovigilancia · Redes de datos · Equipos informáticos
