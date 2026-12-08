<?php
declare(strict_types=1);
require __DIR__.'/../src/Editorial.php';
foreach ([2024=>'2024-03-31',2025=>'2025-04-20',2026=>'2026-04-05',2027=>'2027-03-28',2100=>'2100-03-28'] as $year=>$date) {
    $events=editorial_dates($year);
    $easter=new DateTimeImmutable($date);
    foreach ([-2=>'Viernes Santo',0=>'Pascua',1=>'Lunes de Pascua'] as $offset=>$title) {
        $day=$easter->modify(sprintf('%+d days',$offset))->format('Y-m-d');
        if (!in_array($title,array_column($events[$day]??[],'title'),true)) {
            throw new RuntimeException("Fecha incorrecta: $title $year");
        }
    }
}
if (editorial_dates(1899)!==[] || editorial_dates(2201)!==[]) throw new RuntimeException('Rango incorrecto');
echo "Editorial calendar OK\n";
