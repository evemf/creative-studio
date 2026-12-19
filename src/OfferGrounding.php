<?php
declare(strict_types=1);
/**
 * Commercial claims a model must not invent: a piece may mention something free, a discount, a
 * percentage, a price or a promotion only when the brief, the brand context or its documents already
 * say so. Spanish, Catalan and English. Returns the unsupported phrases found (empty = grounded).
 */
const OFFER_FAMILIES = [
    'free' => ['/\b(gratis|gratuit[oa]s?|gratu[iï]t[ae]?s?|gratu[iï]tament|gratuitamente|sin coste|sense cost|free of charge|for free|free (?:trial|consultation|session|call|demo|guide|ebook|class|workshop|quote|sample|shipping|audit|assessment))\b/iu', '/\b(gratis|gratu[iï]t|free|sin coste|sense cost|no cost)/iu'],
    'discount' => ['/\b(descuentos?|descomptes?|discounts?|rebajas?|rebaixes?|rebaixa|2x1|3x2|c[oó]digo promocional|codi promocional|promo code|coupon|cup[oó]n|cupons?)\b/iu', '/\b(descuento|descompte|discount|rebaja|rebaixa|2x1|3x2|promocional|promo|coupon|cup[oó]n|cupons?)/iu'],
    'promotion' => ['/\b(ofertas? (?:especial|limitada|exclusiva)|oferta de lanzamiento|oferta de llançament|special offer|limited offer|plazas limitadas|places limitades|limited spots|[uú]ltimas plazas|[uú]ltimes places)\b/iu', '/\b(oferta|offer|plazas|places|spots)/iu'],
];

function offer_grounding_text(mixed $value, int $depth = 0): string {
    if (is_string($value)) return $value;
    if (!is_array($value) || $depth > 6) return '';
    $out = [];
    foreach ($value as $v) $out[] = offer_grounding_text($v, $depth + 1);
    return implode("\n", array_filter($out, static fn($s) => $s !== ''));
}

/** @return list<string> unsupported phrases, at most 6 */
function unsupported_offer_terms(mixed $output, mixed $evidence): array {
    $text = offer_grounding_text($output);
    $source = mb_strtolower(offer_grounding_text($evidence));
    $found = [];
    foreach (OFFER_FAMILIES as [$claim, $support]) {
        if (preg_match_all($claim, $text, $m) && !preg_match($support, $source)) foreach ($m[0] as $phrase) $found[] = mb_strtolower($phrase);
    }
    // Prices and percentages: the exact figure must come from the supplied material.
    if (preg_match_all('/(?:[€$£]\s?\d+(?:[.,]\d+)?|\d+(?:[.,]\d+)?\s?(?:€|eur\b|euros?\b|usd\b|\$|£|%|por ciento|per cent|percent))/iu', $text, $m)) {
        foreach ($m[0] as $phrase) {
            preg_match('/\d+(?:[.,]\d+)?/', $phrase, $n);
            $number = $n[0] ?? '';
            if ($number === '' || !preg_match('/(?<![\d.,])'.preg_quote($number, '/').'(?![\d])/', $source)) $found[] = mb_strtolower(trim($phrase));
        }
    }
    return array_slice(array_values(array_unique($found)), 0, 6);
}
