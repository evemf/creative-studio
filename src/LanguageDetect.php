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

/**
 * Sentences written in the confusable sibling language (ca <-> es) inside text meant for one
 * language, e.g. "¿Sabes que pots…". A sentence is flagged only when it carries an orthographic
 * marker of the other language AND its words lean that way, so proper nouns alone never trigger it.
 * Hashtags, mentions, URLs and quoted material are ignored. Returns the offending sentences.
 */
function studio_language_mixing(string $text, string $expected): array {
    $markers = ['es' => '/[ñ¿¡]|ción\b|ciones\b/u', 'ca' => '/[èòà]|l·l|ció\b|cions\b/u'];
    $other = ['ca' => 'es', 'es' => 'ca'][$expected] ?? null;
    if ($other === null) return [];
    $clean = preg_replace(['/https?:\/\/\S+/u', '/[#@][\p{L}\p{N}_]+/u', '/[«"“][^»"”]*[»"”]/u'], ' ', $text) ?? $text;
    $out = [];
    foreach (preg_split('/(?<=[.!?…])\s+|\n+/u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $sentence) {
        $s = trim($sentence);
        if ($s === '' || !preg_match($markers[$other], mb_strtolower($s))) continue;
        // Inverted marks are Spanish punctuation regardless of the word balance.
        if ($other === 'es' && preg_match('/[¿¡]/u', $s)) { $out[] = $s; continue; }
        if (studio_detect_language($s) === $other) $out[] = $s;
    }
    return array_slice($out, 0, 5);
}
