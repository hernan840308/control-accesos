<?php
// Módulo generado a partir del núcleo del portal.
function lunes($d){$t=strtotime($d);$w=date('N',$t);return $w==1?$d:date('Y-m-d',strtotime('+'.(8-$w).' days',$t));}
function pascua($y){$a=$y%19;$b=intdiv($y,100);$c=$y%100;$d=intdiv($b,4);$e=$b%4;$f=intdiv($b+8,25);$g=intdiv($b-$f+1,3);$h=(19*$a+$b-$d-$g+15)%30;$i=intdiv($c,4);$k=$c%4;$l=(32+2*$e+2*$i-$h-$k)%7;$m=intdiv($a+11*$h+22*$l,451);$n=$h+$l-7*$m+114;return sprintf('%d-%02d-%02d',$y,intdiv($n,31),$n%31+1);}
function festivos($y){$p=pascua($y);$s=fn($n)=>date('Y-m-d',strtotime("$p $n days"));
 $f=["$y-01-01"=>'Año Nuevo',lunes("$y-01-06")=>'Reyes Magos',lunes("$y-03-19")=>'San José',$s(-3)=>'Jueves Santo',$s(-2)=>'Viernes Santo',"$y-05-01"=>'Día del Trabajo',
 lunes($s(39))=>'Ascensión',lunes($s(60))=>'Corpus Christi',lunes($s(68))=>'Sagrado Corazón',lunes("$y-06-29")=>'San Pedro y San Pablo',"$y-07-20"=>'Independencia',"$y-08-07"=>'Batalla de Boyacá',
 lunes("$y-08-15")=>'Asunción',lunes("$y-10-12")=>'Día de la Raza',lunes("$y-11-01")=>'Todos los Santos',lunes("$y-11-11")=>'Independencia de Cartagena',"$y-12-08"=>'Inmaculada Concepción',"$y-12-25"=>'Navidad'];
 ksort($f);return $f;}

// ---- Sincronización ISAPI (digest) ----
// ---- HTTPS hacia lectores y DVR con el certificado del equipo «fijado» (pin de clave pública) ----
