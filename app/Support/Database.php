<?php
// Módulo generado a partir del núcleo del portal.
function conn($c){return new PDO("mysql:host=$c[host];dbname=$c[name];charset=utf8mb4",$c['user'],$c['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
function db($reset=false){static $p=null;if($reset){$p=null;return null;}if(!$p){$c=cfg()['db']??null;if(!$c)throw new Exception('Base de datos no configurada: hazlo en Configuración.');$p=conn($c);}return $p;}
function q($s,$a=[]){$t=db()->prepare($s);$t->execute($a);return $t;}
function tablas($seed=true){
 foreach([
 "CREATE TABLE IF NOT EXISTS sedes(id INT AUTO_INCREMENT PRIMARY KEY,nombre VARCHAR(80) UNIQUE)",
 "CREATE TABLE IF NOT EXISTS dispositivos(id INT AUTO_INCREMENT PRIMARY KEY,sede_id INT,nombre VARCHAR(80),ip VARCHAR(120) DEFAULT '',usuario VARCHAR(60) DEFAULT 'admin',clave TEXT,INDEX(sede_id))",
 "CREATE TABLE IF NOT EXISTS dvrs(id INT AUTO_INCREMENT PRIMARY KEY,nombre VARCHAR(80),host VARCHAR(120),puerto INT DEFAULT 80,usuario VARCHAR(60) DEFAULT 'admin',clave TEXT,canales INT DEFAULT 4,puerto_rtsp INT DEFAULT 554,modo VARCHAR(8) DEFAULT 'rtsp')",
 "CREATE TABLE IF NOT EXISTS camaras(id INT AUTO_INCREMENT PRIMARY KEY,dvr_id INT,canal INT,nombre VARCHAR(80),UNIQUE(dvr_id,canal))",
 "CREATE TABLE IF NOT EXISTS personas(id INT AUTO_INCREMENT PRIMARY KEY,codigo VARCHAR(40) UNIQUE,nombre VARCHAR(120),todas TINYINT DEFAULT 1)",
 "CREATE TABLE IF NOT EXISTS huellas(id INT AUTO_INCREMENT PRIMARY KEY,persona_id INT,dedo TINYINT,datos MEDIUMTEXT,UNIQUE(persona_id,dedo))",
 "CREATE TABLE IF NOT EXISTS cola(id INT AUTO_INCREMENT PRIMARY KEY,dispositivo_id INT,persona_id INT,codigo VARCHAR(40),accion VARCHAR(8),intentos INT DEFAULT 0,error VARCHAR(200),UNIQUE(dispositivo_id,codigo,accion))",
 "CREATE TABLE IF NOT EXISTS turnos(id INT AUTO_INCREMENT PRIMARY KEY,persona_id INT,fecha DATE,sede_id INT,inicio CHAR(5),fin CHAR(5),UNIQUE(persona_id,fecha))",
 "CREATE TABLE IF NOT EXISTS persona_sede(persona_id INT,sede_id INT,PRIMARY KEY(persona_id,sede_id))",
 "CREATE TABLE IF NOT EXISTS marcaciones(id BIGINT AUTO_INCREMENT PRIMARY KEY,dispositivo_id INT,serial VARCHAR(40),persona_codigo VARCHAR(40),nombre VARCHAR(120),ts DATETIME,UNIQUE(dispositivo_id,serial),INDEX(persona_codigo,ts))",
 "CREATE TABLE IF NOT EXISTS speedtests(id INT AUTO_INCREMENT PRIMARY KEY,ts DATETIME,metodo VARCHAR(40),descarga DECIMAL(10,2),subida DECIMAL(10,2),latencia DECIMAL(8,1),jitter DECIMAL(8,1) NULL,servidor VARCHAR(160),isp VARCHAR(80),ip VARCHAR(45),INDEX(ts))",
 "CREATE TABLE IF NOT EXISTS auditoria(id BIGINT AUTO_INCREMENT PRIMARY KEY,ts DATETIME,usuario VARCHAR(60),ip VARCHAR(45),accion VARCHAR(40),detalle VARCHAR(255),INDEX(ts))",
 "CREATE TABLE IF NOT EXISTS tarjetas(id INT AUTO_INCREMENT PRIMARY KEY,persona_id INT,numero VARCHAR(30),tecnologia VARCHAR(12) DEFAULT 'mifare',UNIQUE(numero),INDEX(persona_id))"
 ] as $s)db()->exec($s);
 if($seed&&!q("SELECT COUNT(*) FROM sedes")->fetchColumn())foreach(['Sede Norte','Sede Principal','Sede Administrativa','Sede Clínica Nueva Arenas'] as $n){
  q("INSERT INTO sedes(nombre) VALUES(?)",[$n]);
  q("INSERT INTO dispositivos(sede_id,nombre,clave) VALUES(?,?,'')",[db()->lastInsertId(),'DS-K1T321MFWX · '.$n]);}
 foreach(["ALTER TABLE dispositivos ADD INDEX ix_sede(sede_id)","ALTER TABLE dispositivos DROP INDEX sede_id","ALTER TABLE dvrs ADD COLUMN puerto_rtsp INT DEFAULT 554","ALTER TABLE dvrs ADD COLUMN modo VARCHAR(8) DEFAULT 'rtsp'","ALTER TABLE personas ADD COLUMN tarjeta VARCHAR(30) DEFAULT ''","ALTER TABLE personas ADD COLUMN foto MEDIUMTEXT","ALTER TABLE personas ADD COLUMN activo TINYINT DEFAULT 1","ALTER TABLE dispositivos ADD COLUMN puerto INT DEFAULT 80","ALTER TABLE dispositivos ADD COLUMN puerto_sdk INT DEFAULT 8000","ALTER TABLE dispositivos ADD COLUMN ultimo_ok DATETIME NULL","ALTER TABLE dispositivos ADD COLUMN ultimo_error VARCHAR(200) NULL","ALTER TABLE personas ADD COLUMN pin TEXT NULL","ALTER TABLE dispositivos ADD COLUMN abre_puerta TINYINT DEFAULT 1","ALTER TABLE dispositivos ADD COLUMN https TINYINT DEFAULT 0","ALTER TABLE dispositivos ADD COLUMN cert_pin VARCHAR(80) NULL","ALTER TABLE dvrs ADD COLUMN https TINYINT DEFAULT 0","ALTER TABLE dvrs ADD COLUMN cert_pin VARCHAR(80) NULL","ALTER TABLE dispositivos ADD COLUMN marca VARCHAR(30) DEFAULT 'hikvision'","ALTER TABLE dispositivos ADD COLUMN modelo VARCHAR(60) DEFAULT ''","ALTER TABLE dispositivos ADD COLUMN protocolo VARCHAR(20) DEFAULT 'isapi'","ALTER TABLE dispositivos ADD COLUMN serial VARCHAR(60) DEFAULT ''","ALTER TABLE dispositivos ADD COLUMN perfil_json TEXT NULL","ALTER TABLE dvrs ADD COLUMN marca VARCHAR(30) DEFAULT 'hikvision'","ALTER TABLE dvrs ADD COLUMN modelo VARCHAR(60) DEFAULT ''","ALTER TABLE dvrs ADD COLUMN protocolo VARCHAR(20) DEFAULT 'isapi'","ALTER TABLE dvrs ADD COLUMN serial VARCHAR(60) DEFAULT ''","ALTER TABLE dvrs ADD COLUMN perfil_json TEXT NULL"] as $m)try{db()->exec($m);}catch(Throwable $e){}
 try{db()->exec("INSERT IGNORE INTO tarjetas(persona_id,numero,tecnologia) SELECT id,tarjeta,'mifare' FROM personas WHERE tarjeta IS NOT NULL AND tarjeta<>''");}catch(Throwable $e){} // la tarjeta única anterior pasa a la nueva tabla
}

// ---- Copias de seguridad: configuración (config.json, secret.key, logo.png) + base de datos ----
// El archivo es NDJSON: una cabecera con la configuración y luego bloques de 200 filas por tabla.
// Contiene credenciales y datos personales: solo lo descarga un administrador y conviene guardarlo cifrado.
