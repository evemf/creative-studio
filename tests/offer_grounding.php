<?php
declare(strict_types=1);
// Generated copy may mention free sessions, discounts, prices or percentages only when the brand said so.
require __DIR__.'/../src/OfferGrounding.php';
function og_check(bool $ok,string $why):void{if(!$ok){fwrite(STDERR,"FAIL: $why\n");exit(1);}}
$plain=['brief'=>'Campanya per explicar com automatitzar tasques repetitives'];
og_check(unsupported_offer_terms(['caption'=>'Reserva una consulta gratuïta de 15 min'],$plain)===['gratuïta'],'invented free consultation (ca) caught');
og_check(unsupported_offer_terms(['cta'=>'Pide tu sesión gratis'],$plain)!==[],'invented free session (es) caught');
og_check(unsupported_offer_terms(['caption'=>'Book a free consultation today'],$plain)!==[],'invented free consultation (en) caught');
og_check(count(unsupported_offer_terms(['caption'=>'Ahorra un 30% con el código promocional. Solo 19,99€'],$plain))===3,'discount code, percentage and price caught');
og_check(unsupported_offer_terms(['scenes'=>[['narration'=>'Oferta limitada: últimas plazas']]],$plain)!==[],'nested promotion in a script caught');
$brand=['brand'=>['description'=>'Consultoria. La primera reunió és gratuïta. Tarifa 45 € l’hora. Descompte del 10% per a entitats.']];
og_check(unsupported_offer_terms(['caption'=>'La primera reunió és gratuïta; després 45 € l’hora i un 10% de descompte per a entitats'],$brand)===[],'claims the brand stated are allowed');
og_check(unsupported_offer_terms(['caption'=>'Ara un 15% de descompte'],$brand)===['15%'],'a different figure than the stated one is caught');
og_check(unsupported_offer_terms(['caption'=>'Feel free to ask. Sugar-free recipes, 3 steps in 15 min, since 2025.'],$plain)===[],'ordinary uses of free, minutes and years are not claims');
echo "Offer grounding OK\n";
