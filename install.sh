#!/usr/bin/env bash
# ---------------------------------------------------------------------------
# Instalador automático · Portal de Control de Accesos, Asistencia y
# Videovigilancia · Soporte Tecnológico Hhernandez
#
# Instala y configura:
#   - nginx + PHP-FPM + MariaDB/MySQL + ffmpeg y extensiones PHP
#   - el portal en /var/www/control-accesos
#   - la carpeta privada de datos en /var/lib/control-accesos
#   - la base de datos, el usuario de MySQL y el administrador
#
# Distribuciones: Debian/Ubuntu, Fedora, RHEL/Alma/Rocky/CentOS,
# openSUSE/SLES, Arch/Manjaro y Alpine. En otras, muestra los pasos manuales.
#
# Uso:
#   sudo bash install.sh
#   sudo bash install.sh --domain accesos.example.com --email admin@example.com
#
# Opciones: --help
# ---------------------------------------------------------------------------
set -Eeuo pipefail
umask 022

DEFAULT_APP_DIR="/var/www/control-accesos"
DEFAULT_DATA_DIR="/var/lib/control-accesos"
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"

APP_DIR="$DEFAULT_APP_DIR"
DATA_DIR="$DEFAULT_DATA_DIR"
DATA_DIR_SET=0
DOMAIN=""
EMAIL=""
ADMIN_USER="admin"
ADMIN_PASS=""
EMPRESA="Mi Empresa"
DB_NAME="control_accesos"
DB_USER="accesos"
DB_PASS=""
FIREWALL=1
RESET_ADMIN=0
WANT_TLS=1
CREDS_FILE=""

if [ -t 1 ]; then
  C_RESET=$'\033[0m'; C_BLUE=$'\033[1;34m'; C_GREEN=$'\033[1;32m'
  C_YELLOW=$'\033[1;33m'; C_RED=$'\033[1;31m'; C_BOLD=$'\033[1m'
else
  C_RESET=""; C_BLUE=""; C_GREEN=""; C_YELLOW=""; C_RED=""; C_BOLD=""
fi

log()  { printf '%s[%s]%s %s\n' "$C_BLUE" "$(date +%H:%M:%S)" "$C_RESET" "$*"; }
ok()   { printf '%s[ OK ]%s %s\n' "$C_GREEN" "$C_RESET" "$*"; }
warn() { printf '%s[aviso]%s %s\n' "$C_YELLOW" "$C_RESET" "$*" >&2; }
die()  { printf '%s[error]%s %s\n' "$C_RED" "$C_RESET" "$*" >&2; exit 1; }
on_error() {
  local rc=$?
  trap - ERR
  printf "\n%s[error]%s Falló un comando en la línea %s (código %s).\n" "$C_RED" "$C_RESET" "$LINENO" "$rc" >&2
  exit "$rc"
}
trap on_error ERR

usage() {
  cat <<'EOF'
Instalador del Portal de Control de Accesos (Soporte Tecnológico Hhernandez)

Uso:
  sudo bash install.sh [opciones]

Opciones:
  --app-dir DIR          Carpeta web del portal (por defecto /var/www/control-accesos)
  --data-dir DIR         Carpeta privada de datos (por defecto /var/lib/control-accesos)
  --domain DOMINIO       Dominio para nginx y, opcionalmente, Let's Encrypt
  --email CORREO         Correo para Let's Encrypt (junto con --domain)
  --admin-user USUARIO   Usuario administrador inicial (por defecto admin)
  --admin-pass CLAVE     Contraseña inicial (10+ caracteres; si no, se genera)
  --empresa NOMBRE       Nombre de la empresa en la configuración
  --db-name NOMBRE       Base de datos (por defecto control_accesos)
  --db-user USUARIO      Usuario de MySQL (por defecto accesos)
  --db-pass CLAVE        Contraseña de MySQL (si no, se genera)
  --reset-admin          Cambia la contraseña del administrador existente
  --no-firewall          No abre los puertos 80/443 en el cortafuegos
  --no-tls               No intenta configurar Let's Encrypt
  --creds-file RUTA      Guarda las credenciales iniciales en un archivo 0600
  -h, --help             Muestra esta ayuda

Distribuciones soportadas:
  Debian/Ubuntu, Fedora, RHEL/Alma/Rocky/CentOS, openSUSE/SLES,
  Arch/Manjaro, Alpine. En otras distribuciones se muestran los pasos manuales.
EOF
}

while [ $# -gt 0 ]; do
  case "$1" in
    --app-dir)     APP_DIR="${2:?Falta la ruta}"; shift 2 ;;
    --data-dir)    DATA_DIR="${2:?Falta la ruta}"; DATA_DIR_SET=1; shift 2 ;;
    --domain)      DOMAIN="${2:?Falta el dominio}"; shift 2 ;;
    --email)       EMAIL="${2:?Falta el correo}"; shift 2 ;;
    --admin-user)  ADMIN_USER="${2:?Falta el usuario}"; shift 2 ;;
    --admin-pass)  ADMIN_PASS="${2:?Falta la contraseña}"; shift 2 ;;
    --empresa)     EMPRESA="${2:?Falta el nombre}"; shift 2 ;;
    --db-name)     DB_NAME="${2:?Falta el nombre}"; shift 2 ;;
    --db-user)     DB_USER="${2:?Falta el usuario}"; shift 2 ;;
    --db-pass)     DB_PASS="${2:?Falta la contraseña}"; shift 2 ;;
    --reset-admin) RESET_ADMIN=1; shift ;;
    --no-firewall) FIREWALL=0; shift ;;
    --no-tls)      WANT_TLS=0; shift ;;
    --creds-file)  CREDS_FILE="${2:?Falta la ruta}"; shift 2 ;;
    -h|--help)     usage; exit 0 ;;
    *)             die "Opción desconocida: $1 (usa --help)" ;;
  esac
done

[ "$(id -u)" -eq 0 ] || die "Ejecuta el instalador como root: sudo bash install.sh"

[[ "$APP_DIR" == /* ]] || die "La carpeta web debe ser una ruta absoluta."
[[ "$DATA_DIR" == /* ]] || die "La carpeta de datos debe ser una ruta absoluta."
[ "$APP_DIR" != "/" ] || die "La carpeta web no puede ser /."
[ "$DATA_DIR" != "/" ] || die "La carpeta de datos no puede ser /."
case "$DATA_DIR/" in
  "$APP_DIR/"*) die "La carpeta de datos no puede estar dentro de la carpeta web." ;;
esac
case "$APP_DIR/" in
  "$DATA_DIR/"*) die "La carpeta web no puede estar dentro de la carpeta de datos." ;;
esac
[[ "$DB_NAME" =~ ^[A-Za-z0-9_]+$ ]] || die "Nombre de base de datos no válido: usa letras, números y _."
[[ "$DB_USER" =~ ^[A-Za-z0-9_]+$ ]] || die "Usuario de MySQL no válido: usa letras, números y _."
[ "${#DB_NAME}" -le 64 ] || die "El nombre de la base de datos es demasiado largo (máximo 64)."
[ "${#DB_USER}" -le 32 ] || die "El usuario de MySQL es demasiado largo (máximo 32)."
if [ -n "$DB_PASS" ] && ! [[ "$DB_PASS" =~ ^[A-Za-z0-9._-]+$ ]]; then
  die "La contraseña de MySQL solo puede tener letras, números, punto, guion y _."
fi
if [ -n "$DOMAIN" ] && ! [[ "$DOMAIN" =~ ^[A-Za-z0-9.-]+$ ]]; then
  die "Dominio no válido: usa solo letras, números, puntos y guiones."
fi
if [ -n "$EMAIL" ] && ! [[ "$EMAIL" =~ ^[^[:space:]@]+@[^[:space:]@]+$ ]]; then
  die "Correo no válido para Let's Encrypt."
fi
[ -n "$ADMIN_USER" ] || die "El usuario administrador no puede estar vacío."
if [ -n "$ADMIN_PASS" ] && [ "${#ADMIN_PASS}" -lt 10 ]; then
  die "La contraseña del administrador debe tener 10 caracteres o más."
fi
[ -f "$SCRIPT_DIR/index.php" ] || die "No encuentro index.php junto a install.sh."
[ -f "$SCRIPT_DIR/app/bootstrap.php" ] || die "No encuentro la carpeta app/ junto a install.sh."

# ---------------------------------------------------------------------------
# Sistema operativo
# ---------------------------------------------------------------------------
detect_os() {
  [ -r /etc/os-release ] || die "No encuentro /etc/os-release: distribución no soportada."
  # shellcheck disable=SC1091
  . /etc/os-release
  OS_ID="${ID:-}"
  OS_LIKE="${ID_LIKE:-}"
  OS_NAME="${PRETTY_NAME:-$OS_ID}"
  case "$OS_ID" in
    debian|ubuntu|linuxmint|pop|raspbian|neon|kali|elementary|zorin) FAMILY=debian ;;
    fedora)                                                           FAMILY=fedora ;;
    rhel|centos|almalinux|rocky|ol|oracle)                            FAMILY=rhel ;;
    opensuse*|sles|sled|suse)                                         FAMILY=suse ;;
    arch|manjaro|endeavouros|garuda)                                  FAMILY=arch ;;
    alpine)                                                           FAMILY=alpine ;;
    *)
      case " $OS_LIKE " in
        *debian*|*ubuntu*) FAMILY=debian ;;
        *fedora*|*rhel*)   FAMILY=rhel ;;
        *suse*)            FAMILY=suse ;;
        *arch*)            FAMILY=arch ;;
        *)                 FAMILY=unknown ;;
      esac
      ;;
  esac
}

have_systemd() { [ -d /run/systemd/system ] && command -v systemctl >/dev/null 2>&1; }

start_service() {
  local s="$1"
  if have_systemd; then
    systemctl enable --now "$s" >/dev/null 2>&1 && return 0
    systemctl start "$s" >/dev/null 2>&1 && return 0
  fi
  if command -v service >/dev/null 2>&1; then
    service "$s" start >/dev/null 2>&1 && return 0
  fi
  if command -v rc-service >/dev/null 2>&1; then
    rc-update add "$s" default >/dev/null 2>&1 || true
    rc-service "$s" start >/dev/null 2>&1 && return 0
  fi
  return 1
}

restart_service() {
  local s="$1"
  if have_systemd; then systemctl restart "$s" >/dev/null 2>&1 && return 0; fi
  if command -v service >/dev/null 2>&1; then service "$s" restart >/dev/null 2>&1 && return 0; fi
  if command -v rc-service >/dev/null 2>&1; then rc-service "$s" restart >/dev/null 2>&1 && return 0; fi
  return 1
}

reload_nginx() {
  if have_systemd; then systemctl reload nginx >/dev/null 2>&1 && return 0; fi
  nginx -s reload >/dev/null 2>&1 && return 0
  restart_service nginx >/dev/null 2>&1
}

# ---------------------------------------------------------------------------
# Instalación de paquetes
# ---------------------------------------------------------------------------
install_ffmpeg_fedora() {
  command -v ffmpeg >/dev/null 2>&1 && return 0
  dnf -y install ffmpeg-free >/dev/null 2>&1 || true
  command -v ffmpeg >/dev/null 2>&1 && return 0
  local rel url=""
  if [ "$FAMILY" = "fedora" ]; then
    rel="$(rpm -E %fedora 2>/dev/null || true)"
    if [[ "$rel" =~ ^[0-9]+$ ]]; then
      url="https://mirrors.rpmfusion.org/free/fedora/rpmfusion-free-release-${rel}.noarch.rpm"
    fi
  else
    rel="$(rpm -E %rhel 2>/dev/null || true)"
    if [[ "$rel" =~ ^[0-9]+$ ]]; then
      url="https://mirrors.rpmfusion.org/free/el/rpmfusion-free-release-${rel}.noarch.rpm"
    fi
  fi
  if [ -n "$url" ]; then
    dnf -y install "$url" >/dev/null 2>&1 || true
    dnf -y install ffmpeg >/dev/null 2>&1 || true
  fi
  command -v ffmpeg >/dev/null 2>&1 || warn "ffmpeg no se pudo instalar; el video RTSP no funcionará hasta instalarlo."
}

install_debian() {
  export DEBIAN_FRONTEND=noninteractive
  log "Actualizando paquetes (apt)…"
  apt-get update -y
  log "Instalando nginx, MariaDB, PHP y utilidades…"
  apt-get install -y --no-install-recommends \
    nginx mariadb-server mariadb-client \
    php-fpm php-cli php-mysql php-curl php-mbstring php-xml php-zip php-gd \
    curl openssl ca-certificates
  log "Instalando ffmpeg…"
  apt-get install -y --no-install-recommends ffmpeg || \
    warn "ffmpeg no está disponible en los repositorios; instálalo para usar video."
}

install_fedora() {
  log "Instalando paquetes (dnf)…"
  dnf -y install nginx mariadb-server \
    php-fpm php-cli php-mysqlnd php-curl php-mbstring php-xml php-gd \
    curl openssl ca-certificates
  dnf -y install php-zip >/dev/null 2>&1 || dnf -y install php-pecl-zip >/dev/null 2>&1 || \
    warn "No se pudo instalar la extensión zip de PHP; la plantilla .xlsx no se podrá leer."
  dnf -y install policycoreutils-python-utils >/dev/null 2>&1 || true
  install_ffmpeg_fedora
}

install_rhel() {
  log "Instalando paquetes (dnf/RHEL)…"
  dnf -y install epel-release >/dev/null 2>&1 || true
  dnf -y install nginx mariadb-server \
    php-fpm php-cli php-mysqlnd php-curl php-mbstring php-xml php-gd \
    curl openssl ca-certificates
  dnf -y install php-zip >/dev/null 2>&1 || dnf -y install php-pecl-zip >/dev/null 2>&1 || \
    warn "No se pudo instalar la extensión zip de PHP; la plantilla .xlsx no se podrá leer."
  dnf -y install policycoreutils-python-utils >/dev/null 2>&1 || true
  install_ffmpeg_fedora
}

install_suse() {
  log "Actualizando repositorios (zypper)…"
  zypper --non-interactive refresh
  log "Instalando nginx, MariaDB, PHP y utilidades…"
  if ! zypper --non-interactive --auto-agree-with-licenses install \
      nginx mariadb mariadb-client \
      php8 php8-fpm php8-mysql php8-curl php8-mbstring php8-xmlreader php8-zip php8-gd \
      curl openssl ca-certificates; then
    warn "No se encontraron los paquetes php8; probando con php…"
    zypper --non-interactive --auto-agree-with-licenses install \
      nginx mariadb mariadb-client \
      php php-fpm php-mysql php-curl php-mbstring php-xmlreader php-zip php-gd \
      curl openssl ca-certificates
  fi
  zypper --non-interactive --auto-agree-with-licenses install ffmpeg >/dev/null 2>&1 || \
    warn "ffmpeg no está en los repositorios de openSUSE/SLES; añade Packman si necesitas video."
}

install_arch() {
  log "Instalando paquetes (pacman)…"
  pacman -Sy --needed --noconfirm nginx mariadb php php-fpm php-gd ffmpeg curl openssl ca-certificates
  log "Habilitando extensiones PHP…"
  local ini="/etc/php/php.ini"
  [ -f "$ini" ] || die "No encuentro $ini"
  local ext
  for ext in pdo_mysql curl mbstring xml zip gd; do
    sed -i -E "s/^;[[:space:]]*extension=${ext}(\.so)?[[:space:]]*$/extension=${ext}/" "$ini"
  done
  if [ ! -d /var/lib/mysql/mysql ]; then
    mariadb-install-db --user=mysql --basedir=/usr --datadir=/var/lib/mysql >/dev/null 2>&1 || true
  fi
}

install_alpine() {
  log "Instalando paquetes (apk)…"
  apk update
  local fpm_pkg php_num
  fpm_pkg="$(apk search -x -q 'php[0-9]*-fpm' | sort -V | tail -1)"
  [ -n "$fpm_pkg" ] || die "No encontré el paquete php*-fpm en Alpine."
  php_num="${fpm_pkg#php}"
  php_num="${php_num%-fpm}"
  apk add --no-cache nginx mariadb mariadb-client \
    "php${php_num}" "$fpm_pkg" \
    "php${php_num}-pdo_mysql" "php${php_num}-curl" "php${php_num}-mbstring" \
    "php${php_num}-xml" "php${php_num}-zip" "php${php_num}-gd" \
    ffmpeg curl openssl ca-certificates
  if [ ! -d /var/lib/mysql/mysql ]; then
    mariadb-install-db --user=mysql --datadir=/var/lib/mysql >/dev/null 2>&1 || true
  fi
}

# ---------------------------------------------------------------------------
# Detección e instalación
# ---------------------------------------------------------------------------
detect_os
log "Sistema detectado: ${OS_NAME} (familia: ${FAMILY})"

case "$FAMILY" in
  debian) install_debian ;;
  fedora) install_fedora ;;
  rhel)   install_rhel ;;
  suse)   install_suse ;;
  arch)   install_arch ;;
  alpine) install_alpine ;;
  *)
    cat >&2 <<EOF
Distribución no soportada automáticamente: ${OS_NAME}

Instala manualmente:
  - nginx, PHP 8+ con pdo_mysql, curl, openssl, mbstring, simplexml, zip y gd
  - MariaDB/MySQL y ffmpeg
  - Copia index.php y plantilla_turnos.xlsx a ${APP_DIR}
  - Crea ${DATA_DIR} con permisos para el usuario de PHP
  - Configura nginx/PHP-FPM y sigue el README (sección 4)
EOF
    exit 1
    ;;
esac

PHP_BIN="$(command -v php || true)"
[ -n "$PHP_BIN" ] || die "PHP no quedó instalado o no está en el PATH."
PHP_VER="$("$PHP_BIN" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
PHP_MAJOR="${PHP_VER%%.*}"
[ "$PHP_MAJOR" -ge 8 ] || die "PHP ${PHP_VER} es demasiado antiguo: el portal necesita PHP 8.0 o superior."
log "PHP ${PHP_VER}: ${PHP_BIN}"
# Sesiones de 4 horas, igual que IDLE del portal. Sin esto, el cron sessionclean
# de Debian/Ubuntu borra las sesiones a los 24 minutos y el usuario vuelve al login.
for d in "/etc/php/${PHP_VER}/fpm/conf.d" "/etc/php/${PHP_VER}/cli/conf.d" /etc/php.d /etc/php/conf.d /etc/php*/conf.d; do
  [ -d "$d" ] || continue
  printf '[Session]\nsession.gc_maxlifetime = 14400\n' > "$d/99-control-accesos.ini"
done

PHP_MODULES="$("$PHP_BIN" -m 2>/dev/null || true)"
MISSING_EXT=""
for ext in pdo_mysql curl openssl mbstring simplexml zip; do
  if ! grep -qi "^${ext}$" <<<"$PHP_MODULES"; then MISSING_EXT="${MISSING_EXT} ${ext}"; fi
done
[ -z "$MISSING_EXT" ] || warn "Faltan extensiones PHP:${MISSING_EXT}. Revisa la instalación."
grep -qi '^gd$' <<<"$PHP_MODULES" || warn "La extensión gd no está activa (opcional, para reducir fotos)."
command -v ffmpeg >/dev/null 2>&1 || warn "ffmpeg no está instalado: no habrá video RTSP ni grabaciones."

# ---------------------------------------------------------------------------
# Usuario de PHP-FPM y rutas
# ---------------------------------------------------------------------------
find_php_pool() {
  local f
  for f in \
    /etc/php-fpm.d/www.conf \
    /etc/php/*/fpm/pool.d/www.conf \
    /etc/php/*/fpm/php-fpm.d/www.conf \
    /etc/php/*/php-fpm.d/www.conf \
    /etc/php*/fpm/pool.d/www.conf \
    /etc/php*/fpm/php-fpm.d/www.conf \
    /etc/php*/php-fpm.d/www.conf \
    /etc/php-fpm.d/*.conf; do
    [ -f "$f" ] && { printf '%s\n' "$f"; return 0; }
  done
  return 1
}

detect_php_user() {
  local pool f u
  pool="$(find_php_pool || true)"
  if [ -n "$pool" ]; then
    u="$(grep -E '^[[:space:]]*user[[:space:]]*=' "$pool" | tail -1 | cut -d= -f2- | tr -d '[:space:]')"
    [ -n "$u" ] && { printf '%s\n' "$u"; return 0; }
  fi
  case "$FAMILY" in
    debian) printf 'www-data\n' ;;
    fedora|rhel) printf 'apache\n' ;;
    suse) printf 'wwwrun\n' ;;
    arch) printf 'http\n' ;;
    alpine) printf 'nginx\n' ;;
  esac
}

PHP_USER="$(detect_php_user)"
PHP_GROUP="$(id -gn "$PHP_USER" 2>/dev/null || true)"
[ -n "$PHP_GROUP" ] || die "No se pudo determinar el grupo de PHP-FPM (usuario ${PHP_USER})."

# Si ya hay una instalación, respetar la carpeta de datos existente.
if [ "$DATA_DIR_SET" -eq 0 ] && [ -f "$APP_DIR/ruta_datos.php" ]; then
  EXISTING_DATA="$("$PHP_BIN" -r '$r=@include $argv[1]; echo is_string($r)?$r:"";' "$APP_DIR/ruta_datos.php" 2>/dev/null || true)"
  if [ -n "$EXISTING_DATA" ] && [ -f "$EXISTING_DATA/config.json" ]; then
    DATA_DIR="$EXISTING_DATA"
    log "Instalación existente detectada; carpeta de datos: ${DATA_DIR}"
  fi
fi

CONFIG_EXISTS=0
[ -f "$DATA_DIR/config.json" ] && CONFIG_EXISTS=1
if [ "$CONFIG_EXISTS" -eq 1 ] && [ -n "$ADMIN_PASS" ] && [ "$RESET_ADMIN" -eq 0 ]; then
  warn "Ya existe una configuración; la contraseña indicada se ignora. Usa --reset-admin para cambiarla."
  ADMIN_PASS=""
fi

install -d -m 755 "$APP_DIR"
if [ "$CONFIG_EXISTS" -eq 0 ]; then
  install -d -m 700 "$DATA_DIR"
fi
chown "$PHP_USER:$PHP_GROUP" "$DATA_DIR"
chmod 700 "$DATA_DIR"

# Respaldar y copiar los archivos del portal.
if [ -f "$APP_DIR/index.php" ] && ! cmp -s "$SCRIPT_DIR/index.php" "$APP_DIR/index.php"; then
  cp -a "$APP_DIR/index.php" "$APP_DIR/index.php.bak-$(date +%Y%m%d-%H%M%S)"
fi
install -m 644 "$SCRIPT_DIR/index.php" "$APP_DIR/index.php"
if [ -d "$APP_DIR/app" ]; then
  cp -a "$APP_DIR/app" "$APP_DIR/app.bak-$(date +%Y%m%d-%H%M%S)"
fi
install -d -m 755 "$APP_DIR/app"
cp -a "$SCRIPT_DIR/app/." "$APP_DIR/app/"
if [ -f "$SCRIPT_DIR/plantilla_turnos.xlsx" ]; then
  install -m 644 "$SCRIPT_DIR/plantilla_turnos.xlsx" "$APP_DIR/plantilla_turnos.xlsx"
fi
if [ -f "$SCRIPT_DIR/.htaccess" ] && [ ! -f "$APP_DIR/.htaccess" ]; then
  install -m 644 "$SCRIPT_DIR/.htaccess" "$APP_DIR/.htaccess"
fi

# ruta_datos.php solo contiene la ruta, nunca secretos.
"$PHP_BIN" -r '$f=$argv[1];$d=$argv[2];$c="<?php\n// Carpeta privada de datos (solo la ruta; no contiene secretos). Generado por install.sh.\nreturn ".var_export($d,true).";\n";if(file_put_contents($f,$c)===false)exit(1);' \
  "$APP_DIR/ruta_datos.php" "$DATA_DIR"
chown "$PHP_USER:$PHP_GROUP" "$APP_DIR/ruta_datos.php"
chmod 600 "$APP_DIR/ruta_datos.php"

if [ ! -f "$DATA_DIR/.htaccess" ]; then
  cat > "$DATA_DIR/.htaccess" <<'HTACCESS'
# Carpeta privada: acceso web bloqueado
<IfModule mod_authz_core.c>
Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
Order allow,deny
Deny from all
</IfModule>
HTACCESS
fi
chown "$PHP_USER:$PHP_GROUP" "$DATA_DIR/.htaccess"
chmod 644 "$DATA_DIR/.htaccess"

# ---------------------------------------------------------------------------
# Base de datos
# ---------------------------------------------------------------------------
start_db() {
  local s
  for s in mariadb mysql; do
    if start_service "$s"; then DB_SERVICE="$s"; return 0; fi
  done
  return 1
}

start_db || die "No se pudo iniciar MariaDB/MySQL. Revisa: systemctl status mariadb"

for _ in $(seq 1 30); do
  if command -v mysql >/dev/null 2>&1 && mysql --protocol=socket -u root -e 'SELECT 1' >/dev/null 2>&1; then break; fi
  if command -v mariadb >/dev/null 2>&1 && mariadb --protocol=socket -u root -e 'SELECT 1' >/dev/null 2>&1; then break; fi
  if command -v mysqladmin >/dev/null 2>&1 && mysqladmin ping --silent >/dev/null 2>&1; then break; fi
  sleep 1
done

mysql_root() {
  if command -v mysql >/dev/null 2>&1 && mysql --protocol=socket -u root -e 'SELECT 1' >/dev/null 2>&1; then
    MYSQL_CMD=(mysql --protocol=socket -u root); return 0
  fi
  if command -v mariadb >/dev/null 2>&1 && mariadb --protocol=socket -u root -e 'SELECT 1' >/dev/null 2>&1; then
    MYSQL_CMD=(mariadb --protocol=socket -u root); return 0
  fi
  return 1
}

sql_escape() { local v="$1"; v="${v//\\/\\\\}"; v="${v//\'/\'\'}"; printf '%s' "$v"; }

rand_pass() {
  "$PHP_BIN" -r '$a="ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789";$s="";for($i=0;$i<(int)$argv[1];$i++)$s.=$a[random_int(0,strlen($a)-1)];echo $s;' "${1:-20}"
}

if [ "$CONFIG_EXISTS" -eq 0 ]; then
  mysql_root || die "No se pudo entrar a MySQL como root por socket. Revisa la autenticación de root."
  DB_PASS="${DB_PASS:-$(rand_pass 24)}"
  DB_PASS_SQL="$(sql_escape "$DB_PASS")"
  log "Creando base de datos y usuario de MySQL…"
  "${MYSQL_CMD[@]}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS_SQL}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS_SQL}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS_SQL}';
ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS_SQL}';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
  ok "Base de datos ${DB_NAME} y usuario ${DB_USER} listos."

  ADMIN_PASS="${ADMIN_PASS:-$(rand_pass 16)}"
  log "Generando config.json, secret.key y el administrador…"
  CA_DB_NAME="$DB_NAME" CA_DB_USER="$DB_USER" CA_DB_PASS="$DB_PASS" \
  CA_EMPRESA="$EMPRESA" CA_ADMIN_USER="$ADMIN_USER" CA_ADMIN_PASS="$ADMIN_PASS" \
  CA_CFG="$DATA_DIR/config.json" \
  "$PHP_BIN" -r '
    $c = [
      "db" => ["host" => "127.0.0.1", "name" => getenv("CA_DB_NAME"), "user" => getenv("CA_DB_USER"), "pass" => getenv("CA_DB_PASS")],
      "aj" => ["empresa" => getenv("CA_EMPRESA"), "schema" => "0"],
      "usuarios" => [[
        "usuario" => getenv("CA_ADMIN_USER"),
        "hash" => password_hash(getenv("CA_ADMIN_PASS"), PASSWORD_DEFAULT),
        "rol" => "admin", "sv" => 0, "cambiar" => true
      ]]
    ];
    $j = json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($j === false) { fwrite(STDERR, "No se pudo serializar config.json\n"); exit(1); }
    $f = getenv("CA_CFG"); $t = $f . ".tmp";
    if (file_put_contents($t, $j) === false) { fwrite(STDERR, "No se pudo escribir config.json\n"); exit(1); }
    chmod($t, 0600); rename($t, $f);
  '
  "$PHP_BIN" -r 'echo random_bytes(32);' > "$DATA_DIR/secret.key"
  chown "$PHP_USER:$PHP_GROUP" "$DATA_DIR/config.json" "$DATA_DIR/secret.key"
  chmod 600 "$DATA_DIR/config.json" "$DATA_DIR/secret.key"
  ok "Configuración y secreto creados."
else
  ok "Configuración existente conservada en ${DATA_DIR}/config.json."
  if [ ! -f "$DATA_DIR/secret.key" ]; then
    warn "Falta ${DATA_DIR}/secret.key: las claves cifradas existentes no se podrán descifrar. Restaura una copia."
  fi

  if [ "$RESET_ADMIN" -eq 1 ]; then
    ADMIN_PASS="${ADMIN_PASS:-$(rand_pass 16)}"
    CA_CFG="$DATA_DIR/config.json" CA_ADMIN_USER="$ADMIN_USER" CA_ADMIN_PASS="$ADMIN_PASS" \
    "$PHP_BIN" -r '
      $f = getenv("CA_CFG"); $c = json_decode(file_get_contents($f), true);
      if (!is_array($c)) { fwrite(STDERR, "config.json no es válido\n"); exit(1); }
      $u = getenv("CA_ADMIN_USER"); $p = getenv("CA_ADMIN_PASS"); $ok = false;
      foreach ($c["usuarios"] as &$x) {
        if (strcasecmp((string)($x["usuario"] ?? ""), $u) === 0) {
          $x["hash"] = password_hash($p, PASSWORD_DEFAULT);
          $x["rol"] = "admin"; $x["cambiar"] = true;
          $x["sv"] = (int)($x["sv"] ?? 0) + 1; $ok = true;
        }
      }
      unset($x);
      if (!$ok) $c["usuarios"][] = ["usuario" => $u, "hash" => password_hash($p, PASSWORD_DEFAULT), "rol" => "admin", "sv" => 0, "cambiar" => true];
      $j = json_encode($c, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
      $t = $f . ".tmp"; file_put_contents($t, $j); chmod($t, 0600); rename($t, $f);
    '
    chown "$PHP_USER:$PHP_GROUP" "$DATA_DIR/config.json"
    chmod 600 "$DATA_DIR/config.json"
    ok "Contraseña del administrador restablecida."
  fi
fi

# ---------------------------------------------------------------------------
# PHP-FPM
# ---------------------------------------------------------------------------
POOL="$(find_php_pool || true)"
if [ -n "$POOL" ]; then
  MEM_MB="$(awk '/MemTotal/{print int($2/1024)}' /proc/meminfo 2>/dev/null || echo 1024)"
  CHILDREN=$(( MEM_MB / 80 ))
  [ "$CHILDREN" -lt 4 ] && CHILDREN=4
  [ "$CHILDREN" -gt 40 ] && CHILDREN=40
  cp -a "$POOL" "$POOL.bak-control-accesos" 2>/dev/null || true
  if grep -qE '^[[:space:]]*;?[[:space:]]*pm\.max_children[[:space:]]*=' "$POOL"; then
    sed -i -E "s/^[[:space:]]*;?[[:space:]]*pm\.max_children[[:space:]]*=.*/pm.max_children = ${CHILDREN}/" "$POOL"
  else
    printf '\npm.max_children = %s\n' "$CHILDREN" >> "$POOL"
  fi
  log "PHP-FPM: pm.max_children = ${CHILDREN} (${POOL})"
fi

start_php_fpm() {
  local s rcl
  if have_systemd; then
    for s in "php${PHP_VER}-fpm" php-fpm "php-fpm${PHP_VER//./}"; do
      if systemctl cat "$s" >/dev/null 2>&1; then
        if systemctl enable --now "$s" >/dev/null 2>&1 || systemctl restart "$s" >/dev/null 2>&1; then
          PHP_SERVICE="$s"; return 0
        fi
      fi
    done
  fi
  if command -v service >/dev/null 2>&1; then
    for s in "php${PHP_VER}-fpm" php-fpm "php-fpm${PHP_VER//./}"; do
      if [ -x "/etc/init.d/$s" ] || service "$s" status >/dev/null 2>&1; then
        if service "$s" start >/dev/null 2>&1; then PHP_SERVICE="$s"; return 0; fi
      fi
    done
  fi
  if command -v rc-service >/dev/null 2>&1; then
    for s in "php-fpm${PHP_VER//./}" php-fpm; do
      rcl="$(rc-service --list 2>/dev/null || true)"
      if grep -qx "$s" <<<"$rcl"; then
        rc-update add "$s" default >/dev/null 2>&1 || true
        if rc-service "$s" start >/dev/null 2>&1; then PHP_SERVICE="$s"; return 0; fi
      fi
    done
  fi
  return 1
}

PHP_SERVICE=""
start_php_fpm || die "No se pudo iniciar PHP-FPM. Revisa: systemctl status php${PHP_VER}-fpm"
restart_service "$PHP_SERVICE" >/dev/null 2>&1 || true
log "PHP-FPM activo: ${PHP_SERVICE}"

detect_php_sock() {
  local f l
  for f in \
    /run/php/php*-fpm.sock \
    /run/php-fpm/www.sock \
    /run/php-fpm/php-fpm.sock \
    /run/php-fpm*.sock \
    /run/php/*.sock \
    /var/run/php/php*-fpm.sock \
    /var/run/php-fpm/www.sock; do
    [ -S "$f" ] && { printf '%s\n' "$f"; return 0; }
  done
  for f in \
    /etc/php-fpm.d/www.conf \
    /etc/php/*/fpm/pool.d/www.conf \
    /etc/php/*/fpm/php-fpm.d/www.conf \
    /etc/php/*/php-fpm.d/www.conf \
    /etc/php*/fpm/pool.d/www.conf \
    /etc/php*/fpm/php-fpm.d/www.conf \
    /etc/php*/php-fpm.d/www.conf; do
    [ -f "$f" ] || continue
    l="$(grep -E '^[[:space:]]*listen[[:space:]]*=' "$f" | tail -1 | cut -d= -f2- | tr -d '[:space:]')"
    [ -n "$l" ] && { printf '%s\n' "$l"; return 0; }
  done
  find /run /var/run -type s -name '*php*fpm*.sock' 2>/dev/null | head -1 || true
}

PHP_SOCK=""
for _ in $(seq 1 20); do
  PHP_SOCK="$(detect_php_sock || true)"
  [ -n "$PHP_SOCK" ] && break
  sleep 1
done
[ -n "$PHP_SOCK" ] || die "No se encontró el socket de PHP-FPM. Revisa la configuración del pool."

# nginx suele correr con otro usuario: dar acceso al socket cuando sea necesario.
if [[ "$PHP_SOCK" == /* ]] && id nginx >/dev/null 2>&1; then
  NGINX_GROUP="$(id -gn nginx 2>/dev/null || true)"
  if [ -n "$NGINX_GROUP" ] && [ -n "$POOL" ]; then
    if ! grep -qE '^[[:space:]]*listen\.group[[:space:]]*=' "$POOL"; then
      printf '\nlisten.group = %s\nlisten.mode = 0660\n' "$NGINX_GROUP" >> "$POOL"
      restart_service "$PHP_SERVICE" >/dev/null 2>&1 || true
      sleep 1
      PHP_SOCK="$(detect_php_sock || true)"
    fi
  fi
  [ -S "$PHP_SOCK" ] && chgrp "$NGINX_GROUP" "$PHP_SOCK" 2>/dev/null || true
  [ -S "$PHP_SOCK" ] && chmod 660 "$PHP_SOCK" 2>/dev/null || true
fi

if [[ "$PHP_SOCK" == /* ]]; then
  FASTCGI_PASS="unix:${PHP_SOCK}"
else
  FASTCGI_PASS="$PHP_SOCK"
fi
log "PHP-FPM escucha en: ${PHP_SOCK}"

# ---------------------------------------------------------------------------
# nginx
# ---------------------------------------------------------------------------
disable_default_nginx() {
  case "$FAMILY" in
    debian)
      rm -f /etc/nginx/sites-enabled/default
      ;;
    alpine)
      if [ -f /etc/nginx/http.d/default.conf ]; then
        mv /etc/nginx/http.d/default.conf /etc/nginx/http.d/default.conf.bak-control-accesos
      fi
      ;;
    *)
      local f
      while IFS= read -r -d '' f; do
        if grep -q 'default_server' "$f" 2>/dev/null; then
          cp -a "$f" "$f.bak-control-accesos" 2>/dev/null || true
          perl -0pi -e 's/\blisten\s+([^;]*?)\s+default_server\s*;/listen $1;/g' "$f" 2>/dev/null || \
            sed -i 's/[[:space:]]default_server//g' "$f" 2>/dev/null || true
        fi
      done < <(find /etc/nginx -type f \( -name 'nginx.conf' -o -name '*.conf' \) -print0 2>/dev/null)
      ;;
  esac
}

FASTCGI_INC="fastcgi_params"
[ -f /etc/nginx/fastcgi_params ] || FASTCGI_INC="fastcgi.conf"

NGINX_CONF=""
case "$FAMILY" in
  debian) NGINX_CONF="/etc/nginx/sites-available/control-accesos" ;;
  alpine) NGINX_CONF="/etc/nginx/http.d/control-accesos.conf" ;;
  *)      NGINX_CONF="/etc/nginx/conf.d/control-accesos.conf" ;;
esac

disable_default_nginx
install -d -m 755 "$(dirname "$NGINX_CONF")"

SERVER_NAME="${DOMAIN:-_}"
cat > "$NGINX_CONF" <<EOF
# Portal de Control de Accesos · generado por install.sh
server {
    listen 80 default_server;
    server_name ${SERVER_NAME};

    root "${APP_DIR}";
    index index.php;
    client_max_body_size 512m;

    access_log /var/log/nginx/control-accesos.access.log;
    error_log  /var/log/nginx/control-accesos.error.log;

    location = /ruta_datos.php { deny all; }
    location = /instalacion.php { deny all; }
    location ^~ /app/ { deny all; }
    location ^~ /.well-known/acme-challenge/ { root "${APP_DIR}"; }
    location ~ /\.(?!well-known) { deny all; }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include ${FASTCGI_INC};
        fastcgi_pass ${FASTCGI_PASS};
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_param PHP_VALUE "upload_max_filesize=512M \n post_max_size=512M \n max_execution_time=0 \n max_input_time=600 \n memory_limit=256M";
        fastcgi_buffering off;
        fastcgi_read_timeout 3600;
    }
}
EOF

if [ "$FAMILY" = "debian" ]; then
  ln -sfn "$NGINX_CONF" /etc/nginx/sites-enabled/control-accesos
fi

if ! nginx -t >/tmp/control-accesos-nginx-test.log 2>&1; then
  warn "nginx rechazó la configuración; probando sin default_server…"
  sed -i 's/[[:space:]]default_server//g' "$NGINX_CONF" 2>/dev/null || true
  if ! nginx -t >/tmp/control-accesos-nginx-test.log 2>&1; then
    cat /tmp/control-accesos-nginx-test.log >&2 || true
    die "La configuración de nginx no es válida. Revisa ${NGINX_CONF}."
  fi
fi
ok "Configuración de nginx validada."

start_service nginx >/dev/null 2>&1 || true
reload_nginx || warn "No se pudo recargar nginx; reinícialo manualmente."

# ---------------------------------------------------------------------------
# SELinux / AppArmor
# ---------------------------------------------------------------------------
if command -v getenforce >/dev/null 2>&1 && [ "$(getenforce 2>/dev/null || echo Disabled)" != "Disabled" ]; then
  log "Ajustando SELinux…"
  command -v setsebool >/dev/null 2>&1 && setsebool -P httpd_can_network_connect 1 >/dev/null 2>&1 || true
  command -v setsebool >/dev/null 2>&1 && setsebool -P httpd_can_network_connect_db 1 >/dev/null 2>&1 || true
  if command -v semanage >/dev/null 2>&1; then
    semanage fcontext -a -t httpd_sys_rw_content_t "${DATA_DIR}(/.*)?" >/dev/null 2>&1 || true
    restorecon -R "$DATA_DIR" >/dev/null 2>&1 || true
  fi
  chcon -R -t httpd_sys_rw_content_t "$DATA_DIR" >/dev/null 2>&1 || true
  restorecon -R "$APP_DIR" >/dev/null 2>&1 || true
fi

# ---------------------------------------------------------------------------
# Cortafuegos
# ---------------------------------------------------------------------------
if [ "$FIREWALL" -eq 1 ]; then
  if command -v firewall-cmd >/dev/null 2>&1 && firewall-cmd --state >/dev/null 2>&1; then
    firewall-cmd --permanent --add-service=http >/dev/null 2>&1 || true
    firewall-cmd --permanent --add-service=https >/dev/null 2>&1 || true
    firewall-cmd --reload >/dev/null 2>&1 || true
    ok "firewalld: puertos 80/443 abiertos."
  elif command -v ufw >/dev/null 2>&1; then
    UFW_STATUS="$(ufw status 2>/dev/null || true)"
    if grep -q '^Status: active' <<<"$UFW_STATUS"; then
      ufw allow 80/tcp >/dev/null 2>&1 || true
      ufw allow 443/tcp >/dev/null 2>&1 || true
      ok "ufw: puertos 80/443 abiertos."
    else
      log "ufw está instalado pero no activo; no se modificaron reglas."
    fi
  else
    log "No hay un cortafuegos activo detectado; no se modificaron reglas."
  fi
fi

# ---------------------------------------------------------------------------
# HTTPS opcional con Let's Encrypt
# ---------------------------------------------------------------------------
TLS_OK=0
if [ "$WANT_TLS" -eq 1 ] && [ -n "$DOMAIN" ] && [ -n "$EMAIL" ]; then
  log "Intentando configurar HTTPS para ${DOMAIN}…"
  case "$FAMILY" in
    debian) apt-get install -y --no-install-recommends certbot python3-certbot-nginx >/dev/null 2>&1 || true ;;
    fedora|rhel) dnf -y install certbot python3-certbot-nginx >/dev/null 2>&1 || true ;;
    suse) zypper --non-interactive install certbot python3-certbot-nginx >/dev/null 2>&1 || true ;;
    arch) pacman -S --needed --noconfirm certbot certbot-nginx >/dev/null 2>&1 || true ;;
    alpine) apk add --no-cache certbot certbot-nginx >/dev/null 2>&1 || true ;;
  esac
  if command -v certbot >/dev/null 2>&1; then
    if certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos -m "$EMAIL" --redirect >/tmp/control-accesos-certbot.log 2>&1; then
      TLS_OK=1; ok "HTTPS configurado para ${DOMAIN}."
    else
      warn "certbot no pudo configurar HTTPS. Revisa /tmp/control-accesos-certbot.log o usa Cloudflare Tunnel."
    fi
  else
    warn "certbot no está disponible; se deja HTTP. Configura TLS o Cloudflare Tunnel manualmente."
  fi
fi

# ---------------------------------------------------------------------------
# Comprobación final
# ---------------------------------------------------------------------------
sleep 1
if command -v curl >/dev/null 2>&1; then
  HTTP_CODE="$(curl -sS -o /tmp/control-accesos-index.html -w '%{http_code}' --max-time 10 -H "Host: ${DOMAIN:-localhost}" "http://127.0.0.1/" 2>/dev/null || echo 000)"
  if [ "$HTTP_CODE" = "200" ] && grep -q 'Control de Accesos' /tmp/control-accesos-index.html 2>/dev/null; then
    ok "El portal responde por HTTP en 127.0.0.1."
  elif [ "$HTTP_CODE" = "301" ] || [ "$HTTP_CODE" = "302" ]; then
    ok "El portal responde y redirige a HTTPS (HTTP ${HTTP_CODE})."
  else
    warn "El portal no respondió como se esperaba (HTTP ${HTTP_CODE}). Revisa: nginx -t, systemctl status nginx ${PHP_SERVICE} ${DB_SERVICE}"
  fi
  rm -f /tmp/control-accesos-index.html
fi

IP="$(hostname -I 2>/dev/null | awk '{print $1}' || true)"
[ -n "$IP" ] || IP="<IP-del-servidor>"
if [ "$TLS_OK" -eq 1 ]; then
  URL="https://${DOMAIN}/"
elif [ -n "$DOMAIN" ]; then
  URL="http://${DOMAIN}/"
else
  URL="http://${IP}/"
fi

ADMIN_LIST="$("$PHP_BIN" -r '$c=json_decode(@file_get_contents($argv[1]),true);foreach(($c["usuarios"]??[]) as $u)if(($u["rol"]??"")==="admin")echo $u["usuario"]."\n";' "$DATA_DIR/config.json" 2>/dev/null || true)"

if [ -n "$CREDS_FILE" ]; then
  CREDS_DIR="$(dirname "$CREDS_FILE")"
  [ -d "$CREDS_DIR" ] || install -d -m 700 "$CREDS_DIR"
  umask 077
  cat > "$CREDS_FILE" <<EOF
Portal de Control de Accesos
URL: ${URL}
Usuario: ${ADMIN_USER}
Contraseña: ${ADMIN_PASS:-<la contraseña existente no se puede mostrar>}
Fecha: $(date -Is)
EOF
  chmod 600 "$CREDS_FILE"
  ok "Credenciales guardadas en ${CREDS_FILE} (0600)."
fi

cat <<EOF

${C_BOLD}============================================================${C_RESET}
${C_GREEN} Portal de Control de Accesos instalado${C_RESET}
${C_BOLD}============================================================${C_RESET}
 URL:              ${URL}
 Aplicación:       ${APP_DIR}
 Datos privados:   ${DATA_DIR}
 Base de datos:    ${DB_NAME} (usuario ${DB_USER})
 Servicios:        nginx, ${PHP_SERVICE}, ${DB_SERVICE}

 Usuario administrador: ${ADMIN_USER}
EOF

if [ -n "$ADMIN_PASS" ]; then
  if [ "$CONFIG_EXISTS" -eq 1 ] && [ "$RESET_ADMIN" -eq 1 ]; then PASS_LABEL="Contraseña nueva"; else PASS_LABEL="Contraseña inicial"; fi
  cat <<EOF
 ${PASS_LABEL}:    ${ADMIN_PASS}
 (el portal pedirá cambiarla al entrar)
EOF
else
  cat <<EOF
 Administradores:       $(printf '%s' "$ADMIN_LIST" | tr '\n' ' ')
 La contraseña existente no se puede mostrar; usa --reset-admin si la perdiste.
EOF
fi

cat <<EOF

 Siguientes pasos:
  1. Abre ${URL} e inicia sesión como ${ADMIN_USER}.
  2. Configura empresa, base de datos, sedes, lectores y DVR.
  3. Si el servidor está expuesto a internet, protege MySQL y usa HTTPS
     (Let's Encrypt o Cloudflare Tunnel).
  4. Revisa los registros:
       /var/log/nginx/control-accesos.error.log
       journalctl -u ${PHP_SERVICE} -u ${DB_SERVICE} -u nginx
${C_BOLD}============================================================${C_RESET}

EOF
