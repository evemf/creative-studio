<?php
declare(strict_types=1);
/**
 * Commercial claims a model must not invent: a piece may mention something free, a discount, a
 * percentage, a price or a promotion only when the brief, the brand context or its documents already
 * say so. Spanish, Catalan and English. Returns the unsupported phrases found (empty = grounded).
 */
const OFFER_NOUNS = 'consulta|consultation|sesi[oó]n|sessi[oó]|session|prueba|prova|trial|demo|demostraci[oó]n?|clase|classe|class|taller|workshop|asesor[ií]a|asesoramiento|assessoria|assessorament|auditor[ií]a|audit|diagn[oò][sò]?tic[oa]?|assessment|valoraci[oó]n?|presupuesto|pressupost|quote|env[ií]o|enviament|shipping|muestra|mostra|sample|regalo|regal|gift|entrada|inscripci[oó]n?|gu[ií]a|guide|ebook|plantilla|template|llamada|trucada|call|mes|month|reuni[oó]n?|meeting';
const OFFER_FREE = 'gratu[iï]t\\w*|gratis|sense cost|sin coste|de franc|de regalo|de regal|free of charge|at no cost';
const OFFER_FAMILIES = [
    // Something the brand would give away: "consulta gratuïta", "primera clase totalmente gratis", "free consultation", "prova-ho gratis".
    'free' => ['/\\b(?:(?:'.OFFER_NOUNS.')\\b(?:\\s+[\\p{L}\'’-]+){0,2}?\\s+(?:'.OFFER_FREE.')|(?:free|gratis)\\s+(?:[\\p{L}-]+\\s+)?(?:'.OFFER_NOUNS.')\\b|(?:prueba|pru[eé]balo|prova|prova-ho|try|reg[ií]strate|registra\'t|ap[uú]ntate|apunta\'t|inscr[ií]bete|inscriu-te|desc[aá]rga(?:la|lo)?|descarrega(?:-la|-lo)?|download|reserva|book|solicita|sol·licita|pide|demana)(?:[\\s\'’-]+[\\p{L}]+){0,2}?\\s+(?:'.OFFER_FREE.'|free))/iu', '/\\b(gratis|gratu[iï]t|free|sin coste|sense cost|no cost|de franc)/iu'],
    'discount' => ['/\\b(descuentos?|descomptes?|discounts?|rebajas?|rebaixes?|rebaixa|2x1|3x2|c[oó]digo promocional|codi promocional|promo code|coupon|cup[oó]n|cupons?)\\b/iu', '/\\b(descuento|descompte|discount|rebaja|rebaixa|2x1|3x2|promocional|promo|coupon|cup[oó]n|cupons?)/iu'],
    'promotion' => ['/\\b(ofertas? (?:especial|limitada|exclusiva)|oferta de lanzamiento|oferta de llançament|special offer|limited offer|plazas limitadas|places limitades|limited spots|[uú]ltimas plazas|[uú]ltimes places)\\b/iu', '/\\b(oferta|offer|plazas|places|spots)/iu'],
    // Events and social proof the brand never mentioned: a weekly webinar, a giveaway, a customer testimonial.
    'event' => ['/\\b(webinars?|webinaris?|masterclass(?:es)?|sorteig|sorteo|giveaway|concurso|concurs|contest)\\b/iu', '/\\b(webinar|masterclass|sorteig|sorteo|giveaway|concurso|concurs|contest)/iu'],
    'testimonial' => ['/\\b(testimonis?|testimonios?|testimonials?|ressenyes? de clients?|rese[ñn]as? de clientes?|customer reviews?|casos? d[\'’]èxit|casos? de [ée]xito|success stor(?:y|ies))\\b/iu', '/\\b(testimoni|testimonio|testimonial|ressenya|rese[ñn]a|review|[èe]xit|success stor)/iu'],
];

function offer_grounding_text(mixed $value, int $depth = 0): string {
    if (is_string($value)) return $value;
    if (!is_array($value) || $depth > 6) return '';
    $out = [];
    foreach ($value as $v) $out[] = offer_grounding_text($v, $depth + 1);
    return implode("\n", array_filter($out, static fn($s) => $s !== ''));
}

/** Match the amount and its unit. A source containing "20 products" or "20 €"
 * does not authorize "20%" off. No currency conversion or inferred rounding. */
function offer_grounding_amounts(string $text):array {
 $out=[];
 if(preg_match_all('/(?:[€$£]\s?\d+(?:[.,]\d+)?|\d+(?:[.,]\d+)?\s?(?:€|eur\b|euros?\b|usd\b|\$|£|gbp\b|%|por ciento|per cent|percent))/iu',$text,$m))foreach($m[0] as $phrase){
  if(!preg_match('/\d+(?:[.,]\d+)?/',$phrase,$n))continue;
  $unit=mb_strtolower(trim(str_replace($n[0],'',$phrase)));
  $unit=match($unit){'€','eur','euro','euros'=>'eur','$','usd'=>'usd','£','gbp'=>'gbp','%','por ciento','per cent','percent'=>'percent',default=>''};
  if($unit==='')continue;
  [$whole,$decimal]=array_pad(explode('.',str_replace(',','.',$n[0]),2),2,'');
  $number=(ltrim($whole,'0')?:'0');$decimal=rtrim($decimal,'0');if($decimal!=='')$number.='.'.$decimal;
  $out[]=['key'=>$unit.':'.$number,'phrase'=>mb_strtolower(trim($phrase))];
 }
 return $out;
}

/** @return list<string> unsupported phrases, at most 6 */
function unsupported_offer_terms(mixed $output, mixed $evidence): array {
    $text = offer_grounding_text($output);
    $source = mb_strtolower(offer_grounding_text($evidence));
    $found = [];
    foreach (OFFER_FAMILIES as [$claim, $support]) {
        if (preg_match_all($claim, $text, $m) && !preg_match($support, $source)) foreach ($m[0] as $phrase) $found[] = mb_strtolower($phrase);
    }
    $supported=array_column(offer_grounding_amounts($source),'key');
    foreach(offer_grounding_amounts($text) as $amount)if(!in_array($amount['key'],$supported,true))$found[]=$amount['phrase'];
    return array_slice(array_values(array_unique($found)), 0, 6);
}
