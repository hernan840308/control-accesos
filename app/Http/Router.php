<?php
// Despacho de endpoints a los módulos. Cada módulo atiende sus casos y sale con out()/exit.
function api_dispatch($a,$in,$adm){
  foreach(['auth','live','people','shifts','media','settings','backup'] as $m){
    $fn='api_'.$m;
    if(function_exists($fn))$fn($a,$in,$adm);
  }
}
