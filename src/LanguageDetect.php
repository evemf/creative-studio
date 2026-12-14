<?php
declare(strict_types=1);
/**
 * Lexical language identification for ca / es / en, for quality checks of short texts.
 * Uses orthographic markers (è ò à ï l·l are Catalan; ñ ¿ ¡ Spanish) and frequent function
 * words. Deterministic and explainable; returns null when there is not enough evidence.
 */
function studio_detect_language(string $text): ?string {
    $t = mb_strtolower($text);
    $score = ['ca' => 0.0, 'es' => 0.0, 'en' => 0.0, 'fr' => 0.0];
    $score['ca'] += 2 * preg_match_all('/[èòà]|l·l|ï|ny\b|\bny/u', $t);
    $score['es'] += 2 * preg_match_all('/[ñ¿¡]|ción\b|ciones\b/u', $t);
    $score['ca'] += 1.5 * preg_match_all('/ció\b|cions\b/u', $t);
    $score['fr'] += 2 * preg_match_all('/[œ]|(?:eaux|aient)\b/u', $t);
    $words = [
        'fr' => ['avec','vous','nous','votre','notre','est','sont','pour','dans','sans','chez','cette','ces','des','une','les','aux','du','sur','plus','très','aussi','chaque','aujourd','comment','pourquoi','bonjour','merci','faire','tout','tous','peut','être','vraiment','découvrez','apprendre','choisir','meilleur','travail','conseils'],
        'ca' => ['amb', 'els', 'les', 'és', 'per', 'perquè', 'què', 'molt', 'també', 'aquest', 'aquesta', 'això', 'fer', 'fem', 'som', 'són', 'nostre', 'nostra', 'vostre', 'teniu', 'tenim', 'prop', 'veritat', 'dels', 'pels', 'una', 'cada', 'avui', 'però', 'sense', 'gràcies', 'benvinguts', 'on', 'qui', 'quan', 'tot', 'tots', 'hi', 'ho', 'li', 'seu', 'seva', 'meu', 'meva', 'aquí', 'ara', 'més', 'mai', 'sempre', 'ja', 'encara', 'bon', 'bona', 'tothom', 'dia', 'gent', 'nosaltres', 'vosaltres', 'heu', 'han', 'fins', 'tens', 'pots', 'pot', 'cal', 'dins', 'fora', 'allò', 'així', 'mateix', 'mateixa', 'segons', 'abans', 'després', 'només', 'tasca', 'feina', 'llengua', 'treball', 'moviment', 'aigua', 'fulles', 'llum', 'escriu', 'torna', 'triar'],
        'es' => ['el', 'los', 'las', 'con', 'por', 'para', 'que', 'muy', 'también', 'este', 'esta', 'esto', 'hacer', 'hacemos', 'somos', 'son', 'nuestro', 'nuestra', 'tenemos', 'cerca', 'verdad', 'del', 'una', 'cada', 'hoy', 'pero', 'sin', 'gracias', 'bienvenidos', 'donde', 'quien', 'cuando', 'todo', 'todos', 'su', 'mi', 'aquí', 'ahora', 'más', 'nunca', 'siempre', 'ya', 'todavía', 'y', 'es', 'en', 'un', 'hola', 'buenos', 'buenas', 'días', 'gente', 'nosotros', 'hasta', 'muchas'],
        'en' => ['the', 'and', 'with', 'of', 'to', 'is', 'are', 'for', 'your', 'our', 'we', 'you', 'this', 'that', 'it', 'in', 'on', 'at', 'from', 'by', 'be', 'have', 'has', 'today', 'thanks', 'welcome', 'more', 'never', 'always', 'an', 'hello', 'good', 'morning', 'everyone', 'people'],
    ];
    preg_match_all('/[\p{L}·]+/u', $t, $m);
    foreach ($m[0] as $w) foreach ($words as $lang => $list) if (in_array($w, $list, true)) $score[$lang] += 1;
    arsort($score);
    $top = array_key_first($score);
    $vals = array_values($score);
    return $vals[0] > 0 && $vals[0] > $vals[1] ? $top : null;
}
