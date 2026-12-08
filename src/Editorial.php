<?php
declare(strict_types=1);
function editorial_dates(int $year): array {
 if($year<1900||$year>2200)return [];
 $out=[]; $add=function($date,$title,$category,$scope,$source='')use(&$out){$out[$date][]=['title'=>$title,'category'=>$category,'scope'=>$scope,'source'=>$source];};
 $un='https://www.un.org/es/observances/list-days-weeks';
 foreach(['01-04'=>'Braille','01-24'=>'Educación','02-11'=>'Mujeres y niñas en la ciencia','02-21'=>'Lengua materna','03-08'=>'Mujer','03-21'=>'Síndrome de Down','03-22'=>'Agua','04-02'=>'Autismo','04-07'=>'Salud','04-21'=>'Creatividad e innovación','04-22'=>'Madre Tierra','04-23'=>'Libro','05-15'=>'Familias','05-17'=>'Telecomunicaciones','05-20'=>'Abejas','06-05'=>'Medio ambiente','06-18'=>'Gastronomía sostenible','06-27'=>'Pequeñas empresas','07-30'=>'Amistad','08-12'=>'Juventud','09-08'=>'Alfabetización','09-21'=>'Paz','09-27'=>'Turismo','12-03'=>'Personas con discapacidad','12-10'=>'Derechos humanos'] as $date=>$title)$add("$year-$date",$title,'international','global',$un);
 foreach(['01-01'=>'Año Nuevo','01-06'=>'Reyes','05-01'=>'Día del Trabajo','08-15'=>'Asunción','10-12'=>'Fiesta Nacional','11-01'=>'Todos los Santos','12-06'=>'Constitución','12-08'=>'Inmaculada','12-25'=>'Navidad'] as $date=>$title)$add("$year-$date",$title,'holiday','es');
 foreach(['04-23'=>'Sant Jordi','06-24'=>'Sant Joan','09-11'=>'Diada','12-26'=>'Sant Esteve'] as $date=>$title)$add("$year-$date",$title,'culture','ca');
 foreach(['02-14'=>'San Valentín','03-19'=>'Día del Padre','10-31'=>'Halloween','12-31'=>'Fin de año'] as $date=>$title)$add("$year-$date",$title,'commercial','global');
 // Gregorian Easter (Meeus/Jones/Butcher), without ext-calendar.
 $a=$year%19; $b=intdiv($year,100); $c=$year%100;
 $d=intdiv($b,4); $e=$b%4; $f=intdiv($b+8,25);
 $g=intdiv($b-$f+1,3); $h=(19*$a+$b-$d-$g+15)%30;
 $i=intdiv($c,4); $k=$c%4; $l=(32+2*$e+2*$i-$h-$k)%7;
 $m=intdiv($a+11*$h+22*$l,451);
 $n=$h+$l-7*$m+114;
 $easter=new DateTimeImmutable(sprintf('%04d-%02d-%02d',$year,intdiv($n,31),$n%31+1));
 foreach([-2=>'Viernes Santo',0=>'Pascua',1=>'Lunes de Pascua'] as $offset=>$title)$add($easter->modify(sprintf('%+d days',$offset))->format('Y-m-d'),$title,'culture',$offset===1?'ca':'es');
 $black=(new DateTimeImmutable("$year-11-01"))->modify('fourth thursday of this month')->modify('+1 day');$add($black->format('Y-m-d'),'Black Friday','commercial','global');$add($black->modify('+3 days')->format('Y-m-d'),'Cyber Monday','commercial','global');
 return $out;
}
function editorial_categories():array{return ['holiday'=>'Festividades de referencia','culture'=>'Tradiciones','international'=>'Días internacionales','commercial'=>'Fechas comerciales','custom'=>'Eventos propios'];}
