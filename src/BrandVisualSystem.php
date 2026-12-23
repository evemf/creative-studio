<?php
declare(strict_types=1);
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/BrandSemantics.php';
require_once __DIR__.'/DesignEffects.php';

/**
 * Visual system of a brand: how it composes, not only which colours it uses.
 *
 * Everything the brand declares (tone, personality, values, sector, story, editorial and photographic
 * style, preferences, restrictions, accessibility) is read into three axes — energy, organic, formal —
 * and into concrete decisions: shape language, texture, emphasis, tilt, depth, photo treatment, colour
 * strategies and which composition families suit it. Restrictions always win over preferences.
 * What people did with earlier proposals (visual_taste) then adjusts those weights.
 * Deterministic, no model call, and every decision keeps its reason so it can be shown to the user.
 */

/** Words (ca/es/en, accent-free prefixes) that move an axis: [axis, amount]. */
const VISUAL_VOCABULARY = [
    'energy' => [
        1 => 'atrevid|audac|bold|energ|dinamic|impact|rebel|intens|directe|directo|valent|valiente|joven|jove|urban|esport|deport|sport|fitness|festiu|festiv|divertid|divertit|innovador|disrupt|provocad|vibrant',
        -1 => 'seren|calm|tranquil|suave|suau|delicad|discret|minimal|sobri|equilibr|relax|zen|pausad|silenc|sutil|contemplativ|intim',
    ],
    'organic' => [
        1 => 'natural|natura|ecolog|organic|artesan|handmade|a mano|fet a ma|calid|proxim|cercan|familiar|human|benestar|bienestar|wellness|cuid|jard|flor|cuina|cocina|gastro|cafe|vino|infan|social|inclusi|acollid|acoged',
        -1 => 'tecnolog|software|digital|arquitect|enginyer|ingenier|precis|geometr|modern|industrial|consult|financ|legal|juridic|dades|datos|data|cientif|suis|swiss|estructur|logistic',
    ],
    'formal' => [
        1 => 'elegan|luxe|lujo|premium|exclusiv|sofistic|clasic|classic|institucional|formal|seri[oa]|professional|profesional|corporat|refin|editorial|patrimoni|museu|museo|juridic|legal|clinic|academ',
        -1 => 'divertid|divertit|jug|play|humor|informal|juvenil|infan|desenfad|gambers|alegre|optimist|espontan|casual|fresc|simpatic|friki|festiu|festiv',
    ],
];
/** Graphic resources a brand can ask for or rule out by name. */
const VISUAL_FEATURES = [
    'collage' => 'collage|recort|retall|scrapbook', 'texture' => 'textur|gra(?:no|in)|risogra|serigraf|paper|papel', 'duotone' => 'duoton|bitono|monocrom',
    'tilt' => 'inclinad|girad|torcid|rotad|tilt', 'depth' => 'ombr|sombr|shadow|profundi|profundidad|relleu|relieve', 'marker' => 'rotulador|retolador|marker|fluorescent|subrayad|subratllat|manuscrit',
    'uppercase' => 'mayuscul|majuscul|uppercase', 'gradient' => 'degrad|gradient', 'organic_shapes' => 'organic|curv|ondulad|rodon|redond', 'geometric_shapes' => 'geometr|angul|bauhaus|cuadricul|reticula|swiss|suis',
    'photo_full' => 'foto(?:graf\w*)? (?:completa|a sang|a sangre|protagonist)|full.?bleed', 'white_space' => 'espacio en blanco|espai en blanc|white space|aire|minimal|net[ae]?\b|limpi',
];

/** What each graphic resource is called on screen. */
const VISUAL_FEATURE_LABELS = [
    'collage' => 'collage y recortes', 'texture' => 'texturas', 'duotone' => 'duotono', 'tilt' => 'elementos inclinados', 'depth' => 'sombras y relieve', 'marker' => 'subrayados y rotulador',
    'uppercase' => 'titulares en mayúsculas', 'gradient' => 'degradados', 'organic_shapes' => 'formas orgánicas', 'geometric_shapes' => 'formas geométricas', 'photo_full' => 'fotografía a sangre', 'white_space' => 'espacio en blanco',
];

const COMPOSITION_FAMILIES = [
    'immersive' => 'Fotografía envolvente', 'shape_window' => 'Ventana con forma propia', 'bleed_shape' => 'Gran forma a sangre', 'slant_split' => 'Corte diagonal',
    'collage' => 'Collage por capas', 'duotone_poster' => 'Cartel en duotono', 'strips' => 'Franjas en ritmo', 'magazine' => 'Página de revista',
    'note_card' => 'Nota sobre la escena', 'inset_echo' => 'Imagen y eco', 'type_monument' => 'Tipografía monumental', 'shape_field' => 'Campo de formas', 'echo_rings' => 'Ondas concéntricas', 'glyph_poster' => 'Signo gigante',
    'art_direction_cover' => 'Portada de dirección artística', 'editorial_diptych' => 'Díptico editorial de dos imágenes', 'editorial_column' => 'Columna editorial asimétrica',
];

function visual_plain(string $s): string
{
    return strtr(mb_strtolower($s), ['à' => 'a', 'á' => 'a', 'è' => 'e', 'é' => 'e', 'í' => 'i', 'ï' => 'i', 'ò' => 'o', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', '·' => '']);
}

function visual_flatten(mixed $v): string
{
    if (is_string($v)) return $v;
    return is_array($v) ? implode('. ', array_filter(array_map('visual_flatten', $v), static fn($s) => $s !== '')) : '';
}

/**
 * @param array $brand ['name'=>..., 'context'=>...]; $semantic from brand_semantic(); $kit from brand_kit()
 * @param array $taste from visual_taste(); empty for a brand without history
 */
function brand_visual_system(array $brand, array $semantic, array $kit, array $taste = []): array
{
    // Declared style weighs more than what the sector merely suggests.
    $sources = [
        [3.0, ['editorial_style', 'photo_style', 'creative_preferences', 'visual_references']],
        [2.0, ['tone', 'personality']],
        [1.0, ['values', 'sector', 'niche', 'industry', 'specialties', 'brand_story', 'market_position', 'audiences']],
    ];
    $axes = ['energy' => 0.0, 'organic' => 0.0, 'formal' => 0.0]; $reasons = [];
    $texts = [];
    foreach ($sources as [$weight, $keys]) foreach ($keys as $key) if (($t = visual_flatten($semantic[$key] ?? '')) !== '') $texts[] = [$weight, $key, visual_plain($t)];
    $texts[] = [0.6, 'context', visual_plain((string)($brand['context'] ?? ''))];
    $labels = array_map(static fn($f) => $f[2], brand_semantic_fields()) + ['context' => 'Descripción de la marca'];
    foreach (VISUAL_VOCABULARY as $axis => $sides) foreach ($sides as $sign => $words) foreach ($texts as [$weight, $key, $text]) {
        if (!preg_match_all('/\b(?:'.$words.')\w*/u', $text, $m)) continue;
        $axes[$axis] += $sign * $weight * min(2, count(array_unique($m[0])));
        $reasons[] = [$weight, ($labels[$key] ?? $key).': «'.$m[0][0].'»'];
    }
    foreach ($axes as $k => $v) $axes[$k] = round(tanh($v / 3.5), 3);

    $wanted = visual_plain(visual_flatten([$semantic['editorial_style'] ?? '', $semantic['photo_style'] ?? '', $semantic['creative_preferences'] ?? [], $semantic['visual_references'] ?? []]));
    $banned = visual_plain(visual_flatten([$semantic['creative_restrictions'] ?? []]));
    // "sin sombras" written as a preference is a restriction too.
    if (preg_match_all('/\b(?:sin|sense|evitar|no|without|avoid)\s+(?:\w+\s+){0,2}\w+/u', $wanted, $m)) { $banned .= '. '.implode('. ', $m[0]); $wanted = str_replace($m[0], ' ', $wanted); }
    $feature = [];
    foreach (VISUAL_FEATURES as $name => $re) {
        $feature[$name] = preg_match('/(?:'.$re.')/u', $banned) ? -1 : (preg_match('/(?:'.$re.')/u', $wanted) ? 1 : 0);
        if ($feature[$name] && $name !== 'white_space') $reasons[] = [3.5, $feature[$name] > 0 ? 'Preferencia declarada: '.VISUAL_FEATURE_LABELS[$name] : 'Restricción respetada: '.VISUAL_FEATURE_LABELS[$name]];
    }
    foreach ((array)($taste['avoid'] ?? []) as $name) if (isset(VISUAL_FEATURES[$name]) && $feature[$name] < 1) { $feature[$name] = -1; $reasons[] = [3.2, 'El equipo suele retirarlo al editar: '.VISUAL_FEATURE_LABELS[$name]]; }
    $accessible = (bool)preg_match('/lectura facil|accessib|accesib|contrast|baixa visio|baja vision/u', visual_plain(visual_flatten($semantic['accessibility_preferences'] ?? '')));

    [$energy, $organic, $formal] = array_values($axes);
    $on = static fn(string $f, bool $default): bool => $feature[$f] > 0 || ($feature[$f] === 0 && $default);

    $organicShapes = ['arch', 'blob', 'pebble', 'leaf', 'circle']; $geometricShapes = ['circle', 'quarter', 'slantRight', 'arch'];
    $shapes = $feature['organic_shapes'] > 0 || ($organic > 0.15 && $feature['organic_shapes'] === 0) ? $organicShapes : $geometricShapes;
    if ($feature['geometric_shapes'] > 0) $shapes = $geometricShapes;
    if ($formal > 0.45) $shapes = array_values(array_diff($shapes, ['blob', 'pebble'])) ?: ['arch'];
    // The brand keeps two signature shapes: recognisable across pieces, different from the next brand.
    $seed = crc32('visual|'.($brand['id'] ?? '').'|'.($brand['name'] ?? ''));
    $first = $seed % count($shapes); $shapes = array_values(array_unique([$shapes[$first], $shapes[($first + 1 + intdiv($seed, 7) % (count($shapes) - 1 ?: 1)) % count($shapes)]]));

    $weights = [
        'immersive' => 1.0 + 0.5 * abs($energy) + ($feature['photo_full'] > 0 ? 2 : 0),
        'shape_window' => 1.0 + 0.6 * max(0, $organic) + 0.3 * max(0, $formal),
        'bleed_shape' => 0.9 + 0.8 * max(0, $energy) - 0.5 * max(0, $formal),
        'slant_split' => 0.7 + 0.9 * max(0, $energy) - 0.6 * max(0, $organic),
        'collage' => 0.7 + 0.6 * max(0, $organic) - 0.9 * $formal + 1.5 * $feature['collage'],
        'duotone_poster' => 0.7 + 0.9 * max(0, $energy) - 0.4 * max(0, $organic) + 1.5 * $feature['duotone'],
        'strips' => 0.8 + 0.5 * max(0, -$organic) + 0.2 * max(0, $formal),
        'magazine' => 0.9 + 1.1 * max(0, $formal) + 0.5 * max(0, -$energy) + 0.6 * max(0, $feature['white_space']),
        'note_card' => 0.7 + 0.7 * max(0, $organic) - 0.7 * $formal,
        'inset_echo' => 0.6 + 0.4 * max(0, $formal),
        'art_direction_cover'=>1.05+.55*max(0,$formal), 'editorial_diptych'=>.95+.5*max(0,$energy)+.8*$feature['collage'], 'editorial_column'=>1.05+.7*max(0,$formal),
        'type_monument' => 1.0 + 0.7 * max(0, $energy), 'shape_field' => 1.0 + 0.3 * abs($organic), 'echo_rings' => 1.0, 'glyph_poster' => 0.8 - 0.3 * $formal,
    ];
    if ($feature['collage'] < 0) $weights['collage'] = $weights['editorial_diptych'] = 0;
    if ($feature['duotone'] < 0) $weights['duotone_poster'] = $weights['inset_echo'] = 0;
    foreach ($weights as $f => $w) $weights[$f] = round($w > 0 ? max(0.15, $w * (1 + (float)($taste['families'][$f] ?? 0))) : 0.0, 3);

    $strategies = $formal > 0.3 ? ['paper', 'deep', 'tonal'] : ($energy > 0.2 ? ['pop', 'deep', 'paper'] : ($organic > 0.2 ? ['tonal', 'paper', 'pop', 'deep'] : ['paper', 'deep', 'pop', 'tonal']));
    if ($feature['white_space'] > 0) $strategies = array_values(array_unique(array_merge(['paper'], $strategies)));

    usort($reasons, static fn($a, $b) => $b[0] <=> $a[0]);
    return [
        'version' => 1, 'seed' => $seed, 'axes' => $axes, 'shapes' => $shapes, 'families' => $weights, 'strategies' => $strategies,
        'texture' => $on('texture', $formal < 0.35 && ($organic > 0.1 || $energy > 0.35)) ? ($organic >= 0 ? 'grain' : 'dots') : '',
        'highlight' => $feature['marker'] > 0 ? 'marker' : ($formal > 0.3 ? 'color' : ($energy > 0.3 && $feature['marker'] === 0 ? 'marker' : ($organic > 0.3 ? 'underline' : 'color'))),
        'tilt' => $on('tilt', $formal < 0.1 && !$accessible) ? round(1.5 + 2.5 * max(0, $energy), 1) : 0.0,
        'depth' => $on('depth', true) ? round(0.45 + 0.35 * max(0, $energy) - 0.2 * max(0, $formal), 2) : 0.0,
        'uppercase' => $on('uppercase', $energy > 0.55 && $formal < 0.2) && !$accessible,
        'gradient' => $feature['gradient'] >= 0, 'accessible' => $accessible,
        'reasons' => array_slice(array_values(array_unique(array_column($reasons, 1))), 0, 6),
        'learned' => (int)($taste['samples'] ?? 0),
    ];
}

/** brand_kit() plus the brand's name and visual system: what the composition engine needs to work for a real brand. */
function brand_visual_kit(PDO $db, int $tenant, int $brand): array
{
    $q = $db->prepare('SELECT id,name,context FROM brands WHERE id=? AND tenant_id=?');
    $q->execute([$brand, $tenant]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new InvalidArgumentException('Marca no disponible');
    $kit = brand_kit($db, $tenant, $brand);
    $semantic = brand_semantic(brand_profile($db, $tenant, $brand));
    return $kit + ['name' => (string)$row['name'], 'visual' => brand_visual_system($row, $semantic, $kit, visual_taste($db, $tenant, $brand))];
}

/**
 * What this brand's team did with earlier compositions: [families => -0.6..0.8, avoid => features, samples => n].
 * Signals: kept, prepared, published, rated, discarded, and what was changed in the editor. Real performance
 * counts only against the brand's own median and with enough published pieces. Never crosses brands.
 */
function visual_taste(PDO $db, int $tenant, int $brand): array
{
    $empty = ['families' => [], 'avoid' => [], 'samples' => 0];
    $q = $db->prepare("SELECT i.id,i.publication_id,JSON_UNQUOTE(JSON_EXTRACT(i.spec,'$.composition.family')) family,p.status,d.revision,d.document,JSON_EXTRACT(i.spec,'$.composition.document') original
        FROM production_items i LEFT JOIN publications p ON p.id=i.publication_id AND p.tenant_id=i.tenant_id LEFT JOIN studio_documents d ON d.publication_id=p.id AND d.tenant_id=p.tenant_id
        WHERE i.tenant_id=? AND i.brand_id=? AND JSON_EXTRACT(i.spec,'$.composition.family') IS NOT NULL ORDER BY i.id DESC LIMIT 120");
    $q->execute([$tenant, $brand]);
    $rows = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) if (isset(COMPOSITION_FAMILIES[$r['family']])) $rows[(int)$r['id']] = $r;
    $sum = $n = [];
    // Automatic designs of the same engine: discarded, kept, taken to a draft, published.
    $q = $db->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(p.meta,'$.family')) family,u.status,d.source_id dismissed,s.source_id saved
        FROM design_proposals p JOIN design_briefs b ON b.id=p.brief_id AND b.tenant_id=p.tenant_id LEFT JOIN publications u ON u.id=p.publication_id AND u.tenant_id=p.tenant_id
        LEFT JOIN proposal_dismissals d ON d.tenant_id=p.tenant_id AND d.source='design' AND d.source_id=CAST(p.id AS CHAR) LEFT JOIN saved_proposals s ON s.tenant_id=p.tenant_id AND s.brand_id=b.brand_id AND s.source='design' AND s.source_id=CAST(p.id AS CHAR)
        WHERE b.tenant_id=? AND b.brand_id=? AND p.concept='composition' ORDER BY p.id DESC LIMIT 120");
    $q->execute([$tenant, $brand]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $kept = $r['status'] !== null && !in_array($r['status'], ['trashed', 'purged'], true);
        if (!isset(COMPOSITION_FAMILIES[$r['family']]) || (!$kept && $r['dismissed'] === null && $r['saved'] === null)) continue;
        $f = $r['family']; $n[$f] = ($n[$f] ?? 0) + 1;
        $sum[$f] = ($sum[$f] ?? 0) + ($kept ? 1.0 : 0) + ($r['status'] === 'published' ? 1.0 : 0) + ($r['saved'] !== null ? 1.0 : 0) - ($r['dismissed'] !== null ? 1.5 : 0);
    }
    if (!$rows && !$n) return $empty;
    $ids = array_keys($rows); $signal = array_fill_keys($ids, 0.0); $seen = []; $removed = [];
    if ($rows) {
    $in = implode(',', array_fill(0, count($rows), '?')); 
    $add = static function (int $id, float $v) use (&$signal, &$seen): void { if (isset($signal[$id])) { $signal[$id] += $v; $seen[$id] = true; } };
    $q = $db->prepare("SELECT item_id,SUM(CASE rating WHEN 'positive' THEN 1 ELSE -1 END) net FROM creative_feedback WHERE tenant_id=? AND brand_id=? AND item_id IN ($in) GROUP BY item_id");
    $q->execute([$tenant, $brand, ...$ids]); foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $add((int)$r['item_id'], $r['net'] <=> 0 ? ($r['net'] > 0 ? 1.5 : -2.0) : 0.0);
    $q = $db->prepare("SELECT source_id FROM proposal_dismissals WHERE tenant_id=? AND source='item' AND source_id IN ($in)");
    $q->execute([$tenant, ...array_map('strval', $ids)]); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) $add((int)$id, -1.5);
    $q = $db->prepare("SELECT source_id FROM saved_proposals WHERE tenant_id=? AND brand_id=? AND source='item' AND source_id IN ($in)");
    $q->execute([$tenant, $brand, ...array_map('strval', $ids)]); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) $add((int)$id, 1.0);
    $publications = [];
    foreach ($rows as $id => $r) {
        if (!$r['publication_id'] || in_array($r['status'], ['trashed', 'purged'], true)) continue;
        $add($id, 1.0); if ($r['status'] === 'published') { $add($id, 1.0); $publications[(int)$r['publication_id']] = $id; }
        if ((int)$r['revision'] > 1) foreach (visual_removed_features(json_decode((string)$r['original'], true) ?: [], json_decode((string)$r['document'], true) ?: []) as $f) $removed[$f] = ($removed[$f] ?? 0) + 1;
    }
    if (count($publications) >= 6) {
        $pin = implode(',', array_fill(0, count($publications), '?'));
        $q = $db->prepare("SELECT publication_id,metric,MAX(value) v FROM metric_snapshots WHERE publication_id IN ($pin) AND metric IN ('reach','views','likes','comments','shares','saved') GROUP BY publication_id,metric");
        $q->execute(array_keys($publications)); $m = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $m[(int)$r['publication_id']][$r['metric']] = (float)$r['v'];
        $rates = []; foreach ($m as $pub => $v) { $base = max($v['reach'] ?? 0, $v['views'] ?? 0); if ($base >= 50) $rates[$pub] = (($v['likes'] ?? 0) + 2 * ($v['comments'] ?? 0) + 3 * ($v['shares'] ?? 0) + 3 * ($v['saved'] ?? 0)) / $base; }
        if (count($rates) >= 6) { $sorted = array_values($rates); sort($sorted); $median = max(1e-6, $sorted[intdiv(count($sorted), 2)]); foreach ($rates as $pub => $rate) $add($publications[$pub], max(-1.0, min(1.5, log($rate / $median + 1e-6, 2)))); }
    }
    }
    foreach ($seen as $id => $_) { $f = $rows[$id]['family']; $sum[$f] = ($sum[$f] ?? 0) + $signal[$id]; $n[$f] = ($n[$f] ?? 0) + 1; }
    $families = [];
    // Shrunk towards neutral: one like or one discard nudges, it never decides.
    foreach ($sum as $f => $v) $families[$f] = round(max(-0.6, min(0.8, $v / ($n[$f] + 3))), 3);
    return ['families' => $families, 'avoid' => array_keys(array_filter($removed, static fn($c) => $c >= 2)), 'samples' => array_sum($n)];
}

/** Graphic resources present in the proposal and gone from the version the team saved. */
function visual_removed_features(array $before, array $after): array
{
    $has = static function (array $doc): array {
        $f = ['tilt' => false, 'texture' => false, 'depth' => false, 'marker' => false, 'uppercase' => false, 'duotone' => false];
        foreach ($doc['pages'] ?? [] as $p) foreach ($p['layers'] ?? [] as $l) {
            if (!empty($l['hidden'])) continue;
            $f['tilt'] = $f['tilt'] || (abs((float)($l['rotation'] ?? 0)) > 0.4 && abs((float)($l['rotation'] ?? 0)) < 20);
            $f['texture'] = $f['texture'] || ($l['texture'] ?? '') !== ''; $f['depth'] = $f['depth'] || (float)($l['depth'] ?? 0) > 0;
            $f['marker'] = $f['marker'] || in_array($l['highlightStyle'] ?? '', ['marker', 'underline'], true);
            $f['uppercase'] = $f['uppercase'] || (!empty($l['uppercase']) && ($l['name'] ?? '') === 'headline'); $f['duotone'] = $f['duotone'] || ($l['duoDark'] ?? '') !== '';
        }
        return $f;
    };
    if (empty($before['pages']) || empty($after['pages'])) return [];
    $a = $has($before); $b = $has($after);
    return array_keys(array_filter($a, static fn($v, $k) => $v && !$b[$k], ARRAY_FILTER_USE_BOTH));
}
