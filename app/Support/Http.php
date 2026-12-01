<?php
// Módulo generado a partir del núcleo del portal.
function out($x,$c=200){http_response_code($c);if(!headers_sent()){header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');}
 echo json_encode($x,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit;}
class Aviso extends Exception{} // mensajes pensados para mostrarse a cualquier usuario (el resto de errores internos solo los ve el administrador)
// ---- Permisos por usuario (secciones, cámaras y sedes). Los administradores lo tienen todo. ----
