<?php
declare(strict_types=1);
require_once __DIR__.'/../src/LanguageDetect.php';
$cases=[
 // [text, expected language, should flag]
 ['¿Sabes que pots millorar l’accessibilitat de la teva web?','ca',true],
 ['La accesibilidad web no es opcional. Revisa el contraste de tus botones.','es',false],
 ['Revisa el contrast dels botons. La información debe ser clara para todos los usuarios.','ca',true],
 ['Avui parlem d’accessibilitat. Cada botó necessita un text clar.','ca',false],
 ['Visita España amb nosaltres i descobreix la ciutat.','ca',false],
 ['Aprende a programar. Fem una col·lecció de bones pràctiques per a tots els equips.','es',true],
 ['#programación @diseño Avui fem una web accessible.','ca',false],
 ['El lema és «La información es poder» i no el traduïm.','ca',false],
 ['Good accessibility helps everyone.','en',false],
];
foreach($cases as [$text,$lang,$flag]){
 $got=studio_language_mixing($text,$lang);
 if((bool)$got!==$flag)throw new RuntimeException(($flag?'missed':'false positive').': '.$text.' => '.json_encode($got,JSON_UNESCAPED_UNICODE));
}
echo "PASS language mixing\n";
