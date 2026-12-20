<?php
declare(strict_types=1);
// Generated copy may mention free sessions, discounts, prices or percentages only when the brand said so.
require __DIR__.'/../src/OfferGrounding.php';
function og_check(bool $ok,string $why):void{if(!$ok){fwrite(STDERR,"FAIL: $why\n");exit(1);}}
$plain=['brief'=>'Campanya per explicar com automatitzar tasques repetitives'];
og_check(str_contains(implode('|',unsupported_offer_terms(['caption'=>'Reserva una consulta gratuïta de 15 min'],$plain)),'consulta gratuïta'),'invented free consultation (ca) caught');
og_check(unsupported_offer_terms(['caption'=>'La primera classe totalment gratis'],$plain)!==[],'free class with words in between caught');
og_check(unsupported_offer_terms(['cta'=>'Prova-ho gratis avui'],$plain)!==[],'free trial CTA caught');
// Talking about third-party tools that have free plans is information, not an offer from the brand.
og_check(unsupported_offer_terms(['caption'=>'Zapier té una versió gratuïta i hi ha eines gratuïtes per començar. Muchas apps son gratis.'],$plain)===[],'free tools mentioned as information are not offers');
og_check(unsupported_offer_terms(['cta'=>'Pide tu sesión gratis'],$plain)!==[],'invented free session (es) caught');
og_check(unsupported_offer_terms(['caption'=>'Book a free consultation today'],$plain)!==[],'invented free consultation (en) caught');
og_check(count(unsupported_offer_terms(['caption'=>'Ahorra un 30% con el código promocional. Solo 19,99€'],$plain))===3,'discount code, percentage and price caught');
og_check(unsupported_offer_terms(['scenes'=>[['narration'=>'Oferta limitada: últimas plazas']]],$plain)!==[],'nested promotion in a script caught');
$brand=['brand'=>['description'=>'Consultoria. La primera reunió és gratuïta. Tarifa 45 € l’hora. Descompte del 10% per a entitats.']];
og_check(unsupported_offer_terms(['caption'=>'La primera reunió és gratuïta; després 45 € l’hora i un 10% de descompte per a entitats'],$brand)===[],'claims the brand stated are allowed');
og_check(unsupported_offer_terms(['caption'=>'Ara un 15% de descompte'],$brand)===['15%'],'a different figure than the stated one is caught');
og_check(unsupported_offer_terms(['caption'=>'Feel free to ask. Sugar-free recipes, 3 steps in 15 min, since 2025.'],$plain)===[],'ordinary uses of free, minutes and years are not claims');
og_check(unsupported_offer_terms(['calendar'=>[['title'=>'Story – Recordatori del webinar setmanal'],['title'=>'Story – Testimoni animat (fictici)']]],$plain)===['webinar','testimoni'],'invented events and testimonials caught');
og_check(unsupported_offer_terms(['title'=>'Recordatori del webinar'],['brand'=>['description'=>'Fem un webinar mensual obert']])===[],'a webinar the brand runs is allowed');
echo "Offer grounding OK\n";

og_check(unsupported_offer_terms(['caption'=>'Cada cesta cuesta 20 €'],['description'=>'Ofrecemos 20 variedades'])===['20 €'],'plain quantity cannot authorize a price');
og_check(unsupported_offer_terms(['caption'=>'Descuento del 20%'],['description'=>'Descuento disponible. Precio 20 €'])===['20%'],'price cannot authorize a discount percentage');
og_check(unsupported_offer_terms(['caption'=>'Tarifa 20 USD'],['description'=>'Tarifa 20 euros'])===['20 usd'],'currency cannot be silently changed');
og_check(unsupported_offer_terms(['carousel_slides'=>[['body'=>'Precio de lanzamiento 19,90 €']]],['description'=>'Tarifa EUR: 19.9 euros'])===[],'equivalent decimal and explicit currency allowed');
echo "Commercial amount and currency grounding OK\n";
