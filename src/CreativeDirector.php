<?php
declare(strict_types=1);
require_once __DIR__.'/DesignRender.php';
require_once __DIR__.'/Text.php';
require_once __DIR__.'/NewspaperLayout.php';
require_once __DIR__.'/CarouselCopy.php';

/**
 * Art director of the graphic department.
 *
 * From a brief (piece type, format, copy, brand kit, available images and
 * engines) it decides which visual approach suits each message and builds
 * three genuinely different proposals: different resource (photography,
 * illustration, typography, data, product), different layout system and
 * different colour strategy. Every decision is explained in plain Spanish.
 *
 * The output is an ordinary Design Studio document (fully editable) plus the
 * image slots that the image engine must fill. Nothing is faked: a photo
 * concept is only chosen if there is a real photo or an image engine.
 */

const CD_PIECES = [
    'post' => 'Publicación', 'promo' => 'Promoción', 'infographic' => 'Infografía', 'educational' => 'Contenido formativo',
    'announcement' => 'Anuncio o novedad', 'quote' => 'Cita o testimonio', 'product' => 'Producto',
];
const CD_FORMATS = ['story' => 'Story 9:16', 'square' => 'Post 1:1', 'portrait' => 'Post 4:5', 'carousel' => 'Carrusel 4:5', 'vertical_carousel'=>'Secuencia vertical 9:16'];

// ---------------------------------------------------------------- colour science

function cd_rgb(string $hex): array { return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))]; }
function cd_hex(array $rgb): string { return sprintf('#%02x%02x%02x', ...array_map(fn($v) => (int)max(0, min(255, round($v))), $rgb)); }
function cd_lum(string $hex): float {
    $v = array_map(function ($c) { $c /= 255; return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4; }, cd_rgb($hex));
    return 0.2126 * $v[0] + 0.7152 * $v[1] + 0.0722 * $v[2];
}
function cd_contrast(string $a, string $b): float { $x = cd_lum($a); $y = cd_lum($b); return (max($x, $y) + 0.05) / (min($x, $y) + 0.05); }
function cd_mix(string $a, string $b, float $t): string { $x = cd_rgb($a); $y = cd_rgb($b); return cd_hex([$x[0] + ($y[0] - $x[0]) * $t, $x[1] + ($y[1] - $x[1]) * $t, $x[2] + ($y[2] - $x[2]) * $t]); }
function cd_hsl(string $hex): array {
    [$r, $g, $b] = array_map(fn($v) => $v / 255, cd_rgb($hex));
    $max = max($r, $g, $b); $min = min($r, $g, $b); $l = ($max + $min) / 2; $d = $max - $min;
    if ($d < 1e-6) return [0.0, 0.0, $l];
    $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
    $h = match ($max) { $r => fmod(($g - $b) / $d + 6, 6), $g => ($b - $r) / $d + 2, default => ($r - $g) / $d + 4 } * 60;
    return [$h, $s, $l];
}
/** Move a colour's lightness until it reaches $ratio against $bg (keeps hue: the brand still reads). */
function cd_ensure_contrast(string $ink, string $bg, float $ratio): string {
    if (cd_contrast($ink, $bg) >= $ratio) return $ink;
    $target = cd_lum($bg) > 0.18 ? '#000000' : '#ffffff';
    for ($t = 0.1; $t <= 1.0001; $t += 0.1) { $c = cd_mix($ink, $target, $t); if (cd_contrast($c, $bg) >= $ratio) return $c; }
    return $target;
}
function cd_best_ink(string $bg): string { return cd_contrast('#111111', $bg) >= cd_contrast('#ffffff', $bg) ? '#111111' : '#ffffff'; }

/** Roles of the brand palette, derived from the kit (or the default palette). */
function cd_brand_roles(array $kit): array {
    $colors = array_values(array_filter($kit['colors'] ?? [], fn($c) => is_string($c) && preg_match('/^#[0-9a-f]{6}$/iD', $c)));
    $colors = array_map('strtolower', $colors ?: ['#233c35', '#c69b61', '#f4efe5']);
    $primary = $colors[0];
    $byLum = $colors; usort($byLum, fn($a, $b) => cd_lum($a) <=> cd_lum($b));
    $dark = cd_lum($byLum[0]) < 0.08 ? $byLum[0] : cd_mix($primary, '#0b0b0b', 0.55);
    $light = cd_lum(end($byLum)) > 0.75 ? end($byLum) : cd_mix($primary, '#ffffff', 0.92);
    $accent = null; $bestSat = -1;
    foreach ($colors as $c) {
        [$h, $s, $l] = cd_hsl($c);
        if ($c === $primary || $l < 0.12 || $l > 0.92) continue;
        $score = $s + (abs($h - cd_hsl($primary)[0]) > 25 ? 0.3 : 0);
        if ($score > $bestSat) { $bestSat = $score; $accent = $c; }
    }
    $accent ??= cd_hsl($primary)[1] > 0.25 ? $primary : '#e2583e';
    return ['primary' => $primary, 'dark' => $dark, 'light' => $light, 'accent' => $accent, 'all' => $colors];
}

/** Concrete palette for a strategy, with contrast guaranteed for text. */
function cd_palette(array $roles, string $strategy): array {
    [$bg, $ink, $accent] = match ($strategy) {
        'deep' => [$roles['dark'], $roles['light'], $roles['accent']],
        'paper' => [$roles['light'], cd_lum($roles['primary']) < 0.2 ? $roles['primary'] : $roles['dark'], $roles['accent']],
        'pop' => [$roles['accent'], cd_best_ink($roles['accent']) === '#111111' ? $roles['dark'] : $roles['light'], cd_lum($roles['accent']) > 0.4 ? $roles['dark'] : $roles['light']],
        'tonal' => [cd_mix($roles['primary'], '#ffffff', 0.82), cd_mix($roles['primary'], '#000000', 0.45), $roles['primary']],
        default => throw new InvalidArgumentException('Estrategia de color desconocida'),
    };
    $ink = cd_ensure_contrast($ink, $bg, 7.0);
    $accentOnBg = cd_ensure_contrast($accent, $bg, 3.0);
    $soft = cd_mix($bg, $ink, 0.12);
    $muted = cd_ensure_contrast(cd_mix($ink, $bg, 0.25), $bg, 4.5);
    return ['strategy' => $strategy, 'bg' => $bg, 'ink' => $ink, 'accent' => $accentOnBg, 'accent_raw' => $accent, 'soft' => $soft, 'muted' => $muted,
        'on_accent' => cd_ensure_contrast(cd_best_ink($accentOnBg), $accentOnBg, 4.5)];
}

const CD_STRATEGY_LABEL = ['deep' => 'fondo profundo de marca con texto claro', 'paper' => 'fondo claro tipo papel con tinta de marca', 'pop' => 'bloque del color de acento para máxima detención del scroll', 'tonal' => 'monocromía tonal del color principal'];

// ---------------------------------------------------------------- brief

/** Validate and normalise a creative brief. */
function cd_brief(array $in): array {
    $piece = (string)($in['piece'] ?? 'post');
    $format = (string)($in['format'] ?? 'portrait');
    if (!isset(CD_PIECES[$piece])) throw new InvalidArgumentException('Tipo de pieza no válido');
    if (!isset(CD_FORMATS[$format])) throw new InvalidArgumentException('Formato no válido');
    $t = fn(string $k, int $max) => trim(preg_replace('/[ \t]+/u', ' ', (string)($in[$k] ?? '')) ?? '');
    $platform=(string)($in['platform']??'instagram');
    if(!in_array($platform,['instagram','facebook','tiktok','linkedin'],true))throw new InvalidArgumentException('Red de destino no válida');
    $b = ['platform'=>$platform,'piece' => $piece, 'format' => $format, 'headline' => $t('headline', 0), 'body' => $t('body', 0), 'kicker' => $t('kicker', 0), 'cta' => $t('cta', 0),
        'offer' => $t('offer', 0), 'visual' => $t('visual', 0), 'image_mode' => (string)($in['image_mode'] ?? 'auto')];
    foreach (['headline' => 120, 'body' => 400, 'kicker' => 40, 'cta' => 40, 'offer' => 16, 'visual' => 500] as $k => $max) {
        if (studio_text_length($b[$k]) > $max) throw new InvalidArgumentException('«'.$k.'» admite hasta '.$max.' caracteres');
    }
    if (studio_text_length($b['headline']) < 2) throw new InvalidArgumentException('Escribe el titular (el mensaje principal)');
    if (!in_array($b['image_mode'], ['auto', 'generate', 'brand', 'none'], true)) throw new InvalidArgumentException('Modo de imagen no válido');
    $rawPoints = is_array($in['points'] ?? null) ? implode("\n", array_map('strval', $in['points'])) : (string)($in['points'] ?? '');
    $points = array_values(array_filter(array_map('trim', preg_split('/\R/u', $rawPoints) ?: []), fn($s) => $s !== ''));
    if (count($points) > 8) throw new InvalidArgumentException('Hasta 8 puntos o datos');
    foreach ($points as $p) if (studio_text_length($p) > 140) throw new InvalidArgumentException('Cada punto admite hasta 140 caracteres');
    $b['points'] = $points;
    if(isset($in['carousel_slides'])){
        $slides=carousel_copy_normalize($in['carousel_slides']);
        if(!$slides||!in_array($format,['carousel','vertical_carousel'],true))throw new InvalidArgumentException('Páginas interiores del carrusel no válidas');
        $b['carousel_slides']=$slides;
        $b['points']=$points=array_column($slides,'body');
    }
    // Quiz carousel: cover with the question and its options, one solution page, a closing call to answer.
    if(isset($in['quiz'])){
        $qz=$in['quiz'];$opts=is_array($qz['options']??null)?array_values(array_map(static fn($o)=>trim((string)$o),$qz['options'])):[];
        $ans=filter_var($qz['answer']??null,FILTER_VALIDATE_INT);$label=trim((string)($qz['solution_label']??''));$why=trim((string)($qz['explanation']??''));
        if(count($opts)<2||count($opts)>4||$ans===false||!isset($opts[$ans])||in_array('',$opts,true)||$label===''||studio_text_length($label)>40||studio_text_length($why)>400)throw new InvalidArgumentException('Pregunta de trivial incompleta');
        foreach($opts as $o)if(studio_text_length($o)>120)throw new InvalidArgumentException('Cada opción admite hasta 120 caracteres');
        $letters=['A','B','C','D'];$b['points']=$points=array_map(static fn($o,$k)=>$letters[$k].' · '.$o,$opts,array_keys($opts));
        $credit=trim((string)($qz['credit']??''));if(studio_text_length($credit)>160)throw new InvalidArgumentException('Crédito de fuente demasiado largo');
        $b['quiz']=['options'=>$opts,'answer'=>$ans,'solution_label'=>$label,'explanation'=>$why,'credit'=>$credit];
    }
    if(isset($in['pack_style'])&&$in['pack_style']!==''){
        if(!in_array($in['pack_style'],['whiteboard','chalkboard','promo_series','airport_board','newspaper','editorial_series'],true))throw new InvalidArgumentException('Estilo de colección no válido');
        $b['pack_style']=$in['pack_style'];if(!in_array($b['pack_style'],['newspaper','editorial_series'],true))$b['image_mode']=$b['pack_style']==='promo_series'?'brand':'none';
    }
    if(!isset($b['pack_style']) && preg_match('/\b(newspaper|diario de papel|estilo peri[oó]dico|portada de peri[oó]dico|diari de paper|estil period[ií]stic|portada de diari|front page)\b/iu',$b['visual'])) $b['pack_style']='newspaper';
    if(($b['pack_style']??'')==='newspaper' && !in_array($format,['carousel','vertical_carousel'],true) && studio_text_length(implode(' ',array_merge([$b['body']],$points)))>500) throw new InvalidArgumentException('La noticia es demasiado extensa para una sola pieza. Usa un carrusel para distribuir el contenido.');
    if (in_array($piece, ['infographic', 'educational'], true) && count($points) < 2) throw new InvalidArgumentException('Para una infografía o contenido formativo añade al menos 2 puntos o datos (uno por línea)');
    if (in_array($format,['carousel','vertical_carousel'],true) && count($points) < 1 && studio_text_length($b['body']) < 1) throw new InvalidArgumentException('Un carrusel necesita contenido: añade puntos (uno por diapositiva)');
    $refs = array_values(array_unique(array_filter(array_map('intval', (array)($in['photos'] ?? [])))));
    if (count($refs) > 4) throw new InvalidArgumentException('Hasta 4 fotografías de la marca');
    $b['photos'] = in_array($b['pack_style']??'',['whiteboard','chalkboard','airport_board'],true)?[]:$refs;
    if(isset($in['social_caption'])&&is_string($in['social_caption'])){if(mb_strlen($in['social_caption'])>2200)throw new InvalidArgumentException('Texto social demasiado largo');$b['social_caption']=trim($in['social_caption']);}
    if(in_array($in['content_language']??null,['es','ca','en','fr'],true))$b['content_language']=$in['content_language'];
    $b['stats'] = cd_parse_stats($points);
    return $b;
}

/** "45% | repiten compra" or "45 %: repiten" → value/label pairs (null if not data). */
function cd_parse_stats(array $points): ?array {
    $out = [];
    foreach ($points as $p) {
        if (!preg_match('/^\s*([+\-−]?[0-9][0-9.,]*(?:\s?[^\s|:—–\-0-9]{1,6})?)\s*(?:\||:|—|–|-)\s*(.+)$/u', $p, $m)) return null;
        $out[] = ['value' => trim($m[1]), 'label' => trim($m[2])];
    }
    return count($out) >= 2 ? $out : null;
}

// ---------------------------------------------------------------- frame & typesetting

function cd_frame(string $format): array {
    return match ($format) {
        'story','vertical_carousel' => ['format' => 'story', 'W' => 1080, 'H' => 1920, 'm' => 90, 'top' => 250, 'bottom' => 1580],
        'square' => ['format' => 'square', 'W' => 1080, 'H' => 1080, 'm' => 80, 'top' => 80, 'bottom' => 1000],
        default => ['format' => 'portrait', 'W' => 1080, 'H' => 1350, 'm' => 80, 'top' => 90, 'bottom' => 1260],
    };
}

/** Largest size in [$min,$max] at which the text fits its box (never below $min). */
function cd_fit(array $layer, int $min, int $max): array {
    $lo = $min; $hi = $max; $best = $min;
    while ($lo <= $hi) {
        $mid = intdiv($lo + $hi, 2);
        $b = DesignRenderer::textBlock($layer, (float)$mid);
        if ($b['height'] <= $layer['h'] && $b['widest'] <= $layer['w'] + 0.5) { $best = $mid; $lo = $mid + 1; } else $hi = $mid - 1;
    }
    $layer['size'] = $best;
    $need = DesignRenderer::textBlock($layer)['height'];
    if ($need > $layer['h']) $layer['h'] = (int)ceil($need); // grow rather than clip; quality review flags it
    return $layer;
}

function cd_text(string $name, string $text, float $x, float $y, float $w, float $h, string $font, int $weight, string $color, array $extra = []): array {
    return array_merge(['type' => 'text', 'name' => $name, 'text' => $text, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'font' => $font, 'weight' => $weight, 'color' => $color, 'size' => 40, 'lineHeight' => 1.2, 'align' => 'left'], $extra);
}
function cd_rect(string $name, float $x, float $y, float $w, float $h, string $color, array $extra = []): array {
    return array_merge(['type' => 'rect', 'name' => $name, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'color' => $color], $extra);
}
function cd_circle(string $name, float $x, float $y, float $d, string $color, array $extra = []): array {
    return array_merge(['type' => 'circle', 'name' => $name, 'x' => $x, 'y' => $y, 'w' => $d, 'h' => $d, 'color' => $color], $extra);
}

/** Image layer, or a visible placeholder named slot:<id> that the image engine replaces when its job finishes. */
function cd_image(array $c, string $slot, float $x, float $y, float $w, float $h, array $extra = []): array {
    $img = $c['images'][$slot] ?? null;
    if ($img && ($img['resource'] ?? 0) > 0) return array_merge(['type' => 'image', 'name' => 'image:'.$slot, 'resource' => $img['resource'], 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'fit' => 'cover'], $extra);
    return array_merge(cd_rect('slot:'.$slot, $x, $y, $w, $h, $c['pal']['soft']), ['radius' => $extra['radius'] ?? 0, 'fit' => $extra['fit'] ?? 'cover']);
}

/** Vertical stack of kicker / headline / body / CTA inside a box, sized with a modular scale. */
function cd_stack(array $c, float $x, float $y, float $w, float $h, array $opt = []): array {
    // Shrink the scale until the whole stack fits its box: copy is never dropped.
    for ($try = 0; $try < 6; $try++) {
        $layers = cd_stack_once($c, $x, $y, $w, $h, $opt);
        $bottom = 0.0;
        foreach ($layers as $l) $bottom = max($bottom, $l['y'] + ($l['type'] === 'text' ? DesignRenderer::textBlock($l)['height'] : $l['h']));
        if ($bottom <= $y + $h + 2) return $layers;
        $opt['head_max'] = (int)max(40, ($opt['head_max'] ?? 128) * 0.85);
        $opt['body'] = (int)max(24, ($opt['body'] ?? ($c['frame']['format'] === 'story' ? 40 : 34)) * 0.92);
    }
    return $layers;
}

function cd_stack_once(array $c, float $x, float $y, float $w, float $h, array $opt = []): array {
    $p = $c['pal']; $f = $c['fonts']; $copy = $c['copy'];
    $ink = $opt['ink'] ?? $p['ink']; $accent = $opt['accent'] ?? $p['accent']; $align = $opt['align'] ?? 'left';
    $story = $c['frame']['format'] === 'story';
    $bodySize = $opt['body'] ?? ($story ? 40 : 34);
    $layers = []; $cursor = $y; $gap = $bodySize * 0.9;
    if (($opt['kicker'] ?? true) && $copy['kicker'] !== '') {
        $layers[] = cd_fit(cd_text('kicker', $copy['kicker'], $x, $cursor, $w, $bodySize * 1.3, $f['accent'], 600, $accent, ['uppercase' => true, 'letterSpacing' => 4, 'align' => $align, 'lineHeight' => 1.1]), (int)($bodySize * 0.62), (int)($bodySize * 0.78));
        $cursor += $bodySize * 1.3 + $gap * 0.6;
    }
    $bodyNeed = 0.0;
    if ($copy['body'] !== '' && ($opt['body_on'] ?? true)) {
        $probe = cd_text('body', $copy['body'], 0, 0, $w * ($opt['measure'] ?? 0.92), 10, $f['body'], 400, '#000000', ['lineHeight' => 1.35]);
        $bodyNeed = DesignRenderer::textBlock($probe, (float)$bodySize)['height'] + $gap;
    }
    $reserve = $bodyNeed + ($copy['cta'] !== '' && ($opt['cta'] ?? true) ? max(76, $bodySize * 2.2) + $gap : 0);
    $headH = max($bodySize * 2.4, $h - ($cursor - $y) - $reserve);
    $head = cd_fit(cd_text('headline', $copy['headline'], $x, $cursor, $w, $headH, $f['head'], $opt['head_weight'] ?? 800, $ink, ['align' => $align, 'lineHeight' => $opt['head_lh'] ?? 1.06, 'uppercase' => $opt['uppercase'] ?? false, 'letterSpacing' => $opt['tracking'] ?? 0]), (int)($bodySize * 1.5), (int)($opt['head_max'] ?? ($story ? 150 : 128)));
    $head['h'] = (int)ceil(DesignRenderer::textBlock($head)['height']);
    $layers[] = $head; $cursor += $head['h'] + $gap;
    if ($copy['body'] !== '' && ($opt['body_on'] ?? true)) {
        $body = cd_fit(cd_text('body', $copy['body'], $x, $cursor, $w * ($opt['measure'] ?? 0.92), $bodySize * 1.35 * 4.2, $f['body'], 400, $opt['muted'] ?? $p['muted'], ['align' => $align, 'lineHeight' => 1.35]), (int)($bodySize * 0.82), $bodySize);
        if ($align === 'center') $body['x'] = $x + ($w - $body['w']) / 2;
        $body['h'] = (int)ceil(DesignRenderer::textBlock($body)['height']);
        $layers[] = $body; $cursor += $body['h'] + $gap;
    }
    if ($copy['cta'] !== '' && ($opt['cta'] ?? true)) {
        $cta = cd_text('cta', $copy['cta'], $x, $cursor + $bodySize * 0.35, $w, max(60, $bodySize * 1.6), 'modern', 700, $opt['cta_ink'] ?? $p['on_accent'], ['bg' => $opt['cta_bg'] ?? $p['accent'], 'size' => max(36, $bodySize), 'uppercase' => false, 'letterSpacing' => 0, 'radius' => 14, 'lineHeight' => 1.2, 'align' => $align]);
        $layers[] = $cta;
    }
    return $layers;
}

function cd_signature(array $c, string $ink, ?string $align = 'left', ?float $y = null): array {
    $f = $c['frame']; $out = [];
    $y ??= $f['bottom'] - 44;
    $signature=trim((string)($c['handle']??''));if($signature===''&&empty($c['logo']))$signature=mb_substr(trim((string)($c['brand_name']??'')),0,80);
    if ($signature !== '') $out[] = cd_text(empty($c['handle'])?'brand-name':'handle', $signature, $f['m'], $y, $f['W'] - 2 * $f['m'], 44, $c['fonts']['body'], 600, $ink, ['size' => 26, 'align' => $align === 'center' ? 'center' : 'right', 'opacity' => 0.85]);
    if (!empty($c['logo'])) {
        // Readable at feed size (~1/5 of the width) and never lost on a dark page: a light chip behind it.
        // Box follows the real proportions of the mark: square emblems get height, wide wordmarks get width.
        $aspect = max(0.3, min(6.0, (float)($c['logo_aspect'] ?? 2.4)));
        $lh = (int)round(min(110, $f['W'] * 0.1)); $lw = (int)round($lh * $aspect);
        if ($lw > $f['W'] * 0.26) { $lw = (int)round($f['W'] * 0.26); $lh = (int)round($lw / $aspect); }
        $ly = $y + 22 - $lh;
        if (cd_lum($ink) > 0.5) $out[] = cd_rect('logo-chip', $f['m'] - 14, $ly - 10, $lw + 28, $lh + 20, '#ffffff', ['radius' => 14, 'opacity' => 0.94]);
        $out[] = ['type' => 'image', 'name' => 'logo', 'resource' => $c['logo'], 'x' => $f['m'], 'y' => $ly, 'w' => $lw, 'h' => $lh, 'fit' => 'contain', 'focusX' => 0];
    }
    return $out;
}

/**
 * Fills a large free area with an editorial element instead of leaving an empty canvas: the subject's
 * vector motif when there is one, otherwise an oversized page numeral (a classic carousel device).
 */
function cd_fill_space(array $c, float $x, float $y, float $w, float $free, int $i, string $ink, string $accent): array {
    if ($free < 220) return [];
    $h = min($free - 20, 560); $top = $y + ($free - $h) / 2;
    $motif = cd_topic_motif($c, $x + $w * 0.12, $top, $w * 0.76, $h);
    if ($motif) return $motif;
    $size = (int)min(320, $h * 0.9);
    // Same number the reader sees in the kicker (point 1, 2…), not the page index.
    $k = trim((string)($c['copy']['kicker'] ?? ''));
    $num = ctype_digit($k) ? (int)$k : $i + 1;
    return [cd_text('page-numeral', sprintf('%02d', $num), $x, $top + ($h - $size) / 2, $w, $size * 1.05, 'impact', 800, $accent, ['size' => $size, 'align' => 'right', 'opacity' => 0.22, 'lineHeight' => 1])];
}

/** Page counter and progress rule for carousels (continuity across slides). */
function cd_counter(array $c, int $i, int $n, string $ink): array {
    if ($n < 2) return [];
    $f = $c['frame'];
    $y = $f['format'] === 'story' ? 222 : 42; // above the content, inside the safe zone
    return [cd_text('page', sprintf('%d / %d', $i + 1, $n), $f['W'] - $f['m'] - 200, $y, 200, 34, $c['fonts']['accent'], 600, $ink, ['size' => 24, 'align' => 'right', 'letterSpacing' => 2]),
        cd_rect('progress', $f['m'], $y + 14, ($f['W'] - 2 * $f['m'] - 240) * ($i + 1) / $n, 4, $ink, ['opacity' => 0.5])];
}

// ---------------------------------------------------------------- concepts

/**
 * Concept library. family = visual resource; needs = photo|engine|stats|points;
 * pieces = affinity (0–4) per piece type; mood = personalities it suits.
 */
function cd_concepts(): array {
    return [
        'memory_frame'=>['name'=>'Recuerdo fotográfico','family'=>'photo','needs'=>'image','mood'=>['refined','friendly'],'strategies'=>['paper','tonal','deep'],'pieces'=>['post'=>5,'quote'=>3,'announcement'=>3,'product'=>2],'why'=>'Fotografía ambiental y marco de recuerdo editable con texto separado.','shot'=>'authentic candid lifestyle photograph with a natural composition, no lettering or borders'],
        'quiet_photo'=>['name'=>'Fotografía contemplativa','family'=>'photo','needs'=>'image','mood'=>['refined','clean'],'strategies'=>['deep','tonal'],'pieces'=>['quote'=>6,'post'=>5,'announcement'=>2],'why'=>'Fotografía completa, mensaje central y contraste controlado.','shot'=>'quiet atmospheric editorial photography, generous negative space in the center, soft natural lighting, no lettering'],
        'magazine_mosaic'=>['name'=>'Mosaico de revista','family'=>'photo','needs'=>'photos','mood'=>['refined','clean','friendly'],'strategies'=>['paper','tonal'],'pieces'=>['post'=>5,'product'=>5,'promo'=>4,'announcement'=>3],'why'=>'Composición editorial de dos fotografías, con jerarquía tipográfica y márgenes precisos.','shot'=>'coordinated editorial fashion or lifestyle photography, complementary framing, no lettering'],
        'statement_card'=>['name'=>'Manifiesto tipográfico','family'=>'typography','needs'=>'','mood'=>['refined','clean','bold'],'strategies'=>['paper','deep','tonal'],'pieces'=>['quote'=>5,'post'=>4,'announcement'=>3,'educational'=>2],'why'=>'Mensaje central de gran formato, espacio negativo y detalles mínimos.'],
        'retail_editorial'=>['name'=>'Escaparate comercial editorial','family'=>'product','needs'=>'image','mood'=>['bold','refined','friendly'],'strategies'=>['paper','pop','deep'],'pieces'=>['promo'=>6,'product'=>5,'announcement'=>3],'why'=>'Imagen protagonista y mensaje comercial editable sin inventar precios ni descuentos.','shot'=>'premium commercial editorial photography, subject clearly isolated in composition, no lettering'],
        'editorial_series'=>['name'=>'Historia visual editorial','family'=>'typography','needs'=>'','mood'=>['refined','clean'],'strategies'=>['paper','tonal'],'pieces'=>['post'=>4],'why'=>'Portada, desarrollo y cierre con jerarquía, tipografía y fotografía opcional.','shot'=>'editorial photograph with a clear subject and balanced natural light'],
        'newspaper' => ['name'=>'Periódico · edición de papel','family'=>'typography','needs'=>'','mood'=>['refined','clean'],'strategies'=>['paper','tonal'],'pieces'=>['post'=>4,'announcement'=>5,'educational'=>3,'quote'=>3,'promo'=>3,'product'=>2,'infographic'=>3],'why'=>'Cabecera, filetes, titular serif, retícula de columnas y fotografía opcional. Texto real, no incrustado en una imagen.','shot'=>'authentic documentary editorial photograph of the subject, natural light, no newspaper page, no lettering'],
        'airport_board' => ['name'=>'Pizarra verde · terminal','family'=>'data','needs'=>'','mood'=>['clean','friendly','bold','refined'],'strategies'=>['deep'],'pieces'=>['educational'=>5,'infographic'=>5,'announcement'=>3,'promo'=>3,'post'=>2,'product'=>2],'why'=>'Panel de información con marco, jerarquía, filas, señalética y llamada a la acción independientes. Sin texto incrustado ni datos inventados.'],
        'whiteboard' => ['name'=>'Pizarra blanca · microformación','family'=>'data','needs'=>'points','mood'=>['clean','friendly'],'strategies'=>['paper'],'pieces'=>['educational'=>4,'infographic'=>3],'why'=>'Rotulador, líneas y numeración: una idea por página, editable y sin imágenes de relleno.'],
        'promo_series' => ['name'=>'Campaña promocional · gráfica bold','family'=>'product','needs'=>'','mood'=>['bold','friendly'],'strategies'=>['deep','pop'],'pieces'=>['promo'=>5,'announcement'=>3,'product'=>2],'why'=>'Retícula publicitaria de alto contraste con formas, ritmo, titular y llamada a la acción.'],
        'visual_column' => ['name'=>'Editorial asimétrico','family'=>'photo','needs'=>'image','mood'=>['refined','clean','bold'],'strategies'=>['deep','tonal','pop'],
            'pieces'=>['post'=>4,'announcement'=>3,'product'=>2,'educational'=>2,'promo'=>2,'quote'=>1],
            'why'=>'Fotografía lateral, retícula asimétrica y un bloque de texto independiente.','shot'=>'portrait editorial photograph, vertically framed subject, clean background'],
        'headline_first' => ['name'=>'Cartel visual de impacto','family'=>'illustration','needs'=>'image','mood'=>['bold','friendly','clean'],'strategies'=>['pop','deep','tonal'],
            'pieces'=>['post'=>3,'announcement'=>4,'educational'=>3,'infographic'=>2,'promo'=>3,'quote'=>2],
            'why'=>'Titular protagonista arriba y escena visual abajo, con una banda de marca.','shot'=>'wide editorial illustration or photograph, coherent shapes, no lettering'],
        'image_stage' => ['name'=>'Escaparate de producto','family'=>'product','needs'=>'image','mood'=>['refined','clean','bold'],'strategies'=>['deep','tonal','pop'],
            'pieces'=>['product'=>5,'promo'=>3,'post'=>2,'announcement'=>1],
            'why'=>'El producto ocupa una escena enmarcada, con un titular superior y texto de apoyo al pie.','shot'=>'clean product photograph, full product visible, neutral studio lighting'],
        'editorial_cover' => ['name' => 'Portada editorial', 'family' => 'photo', 'needs' => 'image', 'mood' => ['refined', 'clean'], 'strategies' => ['deep', 'tonal'],
            'pieces' => ['post' => 3, 'announcement' => 3, 'product' => 3, 'quote' => 2, 'promo' => 1, 'educational' => 1],
            'why' => 'Fotografía a sangre con el titular en el tercio inferior sobre un degradado: lectura de portada de revista, emoción primero y mensaje después.',
            'shot' => 'editorial photograph, natural window light, 50mm lens, shallow depth of field, calm empty area in the lower third for a headline'],
        'split_block' => ['name' => 'Foto y bloque de marca', 'family' => 'photo', 'needs' => 'image', 'mood' => ['clean', 'friendly', 'bold'], 'strategies' => ['paper', 'deep', 'pop'],
            'pieces' => ['post' => 3, 'promo' => 2, 'product' => 3, 'announcement' => 2, 'educational' => 1],
            'why' => 'La imagen muestra y el bloque de color explica: separación nítida entre emoción y argumento, máxima legibilidad sin tapar la foto.',
            'shot' => 'clean commercial photograph, soft diffused light, balanced composition, subject centred'],
        'photo_collage' => ['name' => 'Collage editorial', 'family' => 'photo', 'needs' => 'photos', 'mood' => ['refined', 'friendly', 'clean', 'bold'], 'strategies' => ['paper', 'deep', 'tonal'],
            'pieces' => ['post' => 4, 'product' => 4, 'announcement' => 3, 'promo' => 3],
            'why' => 'Dos fotografías con encuadres complementarios y un bloque tipográfico independiente: contexto, detalle y mensaje.',
            'shot' => 'coherent editorial photographs of the same subject, consistent lighting and colour'],
        'chalkboard' => ['name' => 'Aula en pizarra', 'family' => 'data', 'needs' => 'points', 'mood' => ['friendly', 'clean', 'bold', 'refined'], 'strategies' => ['deep'],
            'pieces' => ['educational' => 5, 'infographic' => 3],
            'why' => 'Pizarra verde oscura, lecciones numeradas y texto editable. Una idea por página, sin ilustraciones de relleno.'],
        'framed_gallery' => ['name' => 'Galería con aire', 'family' => 'photo', 'needs' => 'image', 'mood' => ['refined'], 'strategies' => ['paper', 'tonal'],
            'pieces' => ['post' => 2, 'product' => 2, 'announcement' => 2, 'quote' => 1],
            'why' => 'Fotografía enmarcada con márgenes generosos y tipografía pequeña: el espacio negativo comunica calidad y calma, como en una galería o un catálogo de lujo.',
            'shot' => 'fine art still life photograph, soft directional light, muted tones, generous negative space'],
        'swiss_grid' => ['name' => 'Retícula suiza', 'family' => 'typography', 'needs' => '', 'mood' => ['clean', 'bold'], 'strategies' => ['paper', 'pop', 'deep'],
            'pieces' => ['post' => 3, 'announcement' => 3, 'educational' => 2, 'infographic' => 2, 'promo' => 2, 'quote' => 2],
            'why' => 'Estilo tipográfico internacional: retícula de 6 columnas, alineación a la izquierda y jerarquía por tamaño. Sin imagen, el mensaje es el protagonista y se lee en un segundo.'],
        'type_poster' => ['name' => 'Cartel tipográfico', 'family' => 'typography', 'needs' => '', 'mood' => ['bold', 'friendly'], 'strategies' => ['pop', 'deep'],
            'pieces' => ['promo' => 3, 'announcement' => 3, 'post' => 2, 'quote' => 2],
            'why' => 'Titular en mayúsculas condensadas que ocupa el formato y un único color de impacto: detiene el scroll y funciona incluso en miniatura.'],
        'offer_burst' => ['name' => 'Oferta con sello', 'family' => 'product', 'needs' => '', 'mood' => ['bold', 'friendly', 'clean'], 'strategies' => ['pop', 'paper'],
            'pieces' => ['promo' => 4, 'product' => 2],
            'why' => 'El beneficio (la oferta) en un sello circular es lo primero que ve el ojo; el titular explica y la llamada a la acción cierra. Jerarquía clásica de publicidad promocional.',
            'shot' => 'product hero photograph on a seamless coloured backdrop, studio softbox lighting, crisp shadows'],
        'stats_board' => ['name' => 'Panel de datos', 'family' => 'data', 'needs' => 'stats', 'mood' => ['clean', 'bold', 'refined', 'friendly'], 'strategies' => ['deep', 'paper'],
            'pieces' => ['infographic' => 4, 'educational' => 2, 'announcement' => 1],
            'why' => 'Las cifras en grande y las etiquetas en pequeño: el dato se entiende antes de leer. Rejilla regular para comparar de un vistazo.'],
        'steps_path' => ['name' => 'Camino en pasos', 'family' => 'data', 'needs' => 'points', 'mood' => ['clean', 'friendly'], 'strategies' => ['paper', 'tonal'],
            'pieces' => ['infographic' => 4, 'educational' => 3],
            'why' => 'Un recorrido numerado con conectores guía la mirada de arriba abajo: ideal para procesos y consejos que se guardan.'],
        'lesson_notes' => ['name' => 'Ficha de aprendizaje', 'family' => 'typography', 'needs' => 'points', 'mood' => ['friendly', 'clean'], 'strategies' => ['tonal', 'paper'],
            'pieces' => ['educational' => 4, 'infographic' => 2],
            'why' => 'Formato de apunte: pregunta grande, ideas con marcas de verificación y cierre con llamada a guardar. Favorece el guardado y el compartido, las señales que más pesan en contenido formativo.'],
        'quote_mark' => ['name' => 'Cita protagonista', 'family' => 'typography', 'needs' => '', 'mood' => ['refined', 'friendly', 'clean'], 'strategies' => ['tonal', 'deep'],
            'pieces' => ['quote' => 4, 'post' => 1],
            'why' => 'Comillas tipográficas como elemento gráfico y la frase en serif: la voz de la persona en primer plano, con la firma como prueba social.'],
        'geo_illustration' => ['name' => 'Ilustración geométrica', 'family' => 'illustration', 'needs' => '', 'mood' => ['bold', 'friendly', 'clean'], 'strategies' => ['pop', 'deep', 'paper'],
            'pieces' => ['post' => 2, 'announcement' => 2, 'educational' => 2, 'infographic' => 1, 'promo' => 1, 'quote' => 1],
            'why' => 'Composición vectorial original con formas de la Bauhaus y la paleta de marca: reconocible, sin depender de fotografías y escalable a toda la serie.'],
        'neural_illustration' => ['name' => 'Ilustración generada', 'family' => 'illustration', 'needs' => 'engine', 'mood' => ['friendly', 'clean', 'bold', 'refined'], 'strategies' => ['paper', 'deep'],
            'pieces' => ['post' => 2, 'educational' => 3, 'announcement' => 2, 'infographic' => 1],
            'why' => 'Ilustración editorial generada para este mensaje con la paleta de marca: explica conceptos abstractos mejor que una foto de banco de imágenes.',
            'shot' => 'flat vector editorial illustration, clean shapes, subtle grain, limited palette, generous empty space at the top'],
        'product_stage' => ['name' => 'Producto en escena', 'family' => 'product', 'needs' => 'image', 'mood' => ['clean', 'refined', 'bold'], 'strategies' => ['tonal', 'pop'],
            'pieces' => ['product' => 4, 'promo' => 3],
            'why' => 'El producto aislado sobre un podio de color: protagonismo absoluto, coherencia de catálogo y espacio para precio u oferta.',
            'shot' => 'single product on a minimal pedestal, seamless backdrop, soft studio light, centred, nothing else in frame'],
    ];
}

/** Brand personality from its kit and context (used to weight concepts). */
function cd_personality(array $kit, string $context): string {
    $ctx = mb_strtolower($context);
    foreach (['refined' => '/lujo|premium|joyer|moda|vino|hotel|boutique|arquitect|interior|elegan|artesan/u', 'bold' => '/deport|fitness|energ|festival|música|gaming|urban|oferta|descuento/u',
        'friendly' => '/niñ|famil|educa|escuela|mascota|comunidad|salud|bienestar|fundaci|social/u', 'clean' => '/tecnolog|software|app|consult|financ|saas|ingenier|datos/u'] as $p => $re) {
        if (preg_match($re, $ctx)) return $p;
    }
    return match ($kit['heading_font'] ?? 'modern') {
        'editorial', 'classic', 'display' => 'refined', 'impact', 'condensed', 'expressive' => 'bold', 'rounded', 'script' => 'friendly', default => 'clean',
    };
}

/** Type pairing: respect the brand heading font; concept-specific accent face for labels and numbers. */
function cd_fonts(array $kit, string $concept, string $personality): array {
    $head = $kit['configured'] ?? false ? ($kit['heading_font'] ?? 'modern') : match ($concept) {
        'editorial_cover', 'framed_gallery', 'quote_mark','quiet_photo','magazine_mosaic','statement_card' => 'editorial', 'type_poster' => 'condensed', 'swiss_grid', 'stats_board' => 'grotesk',
        'offer_burst', 'headline_first' => 'impact', 'visual_column' => 'grotesk', 'image_stage' => 'display', 'lesson_notes', 'steps_path' => 'expressive', 'geo_illustration' => 'expressive', default => $personality === 'refined' ? 'display' : 'modern',
    };
    $body = $kit['configured'] ?? false ? ($kit['body_font'] ?? 'modern') : (in_array($head, ['editorial', 'display', 'classic'], true) ? 'modern' : 'modern');
    $accent = in_array($head, ['condensed', 'impact'], true) ? 'grotesk' : ($concept === 'stats_board' || $concept === 'swiss_grid' ? 'grotesk' : 'condensed');
    return ['head' => $head, 'body' => $body, 'accent' => $accent];
}

/**
 * Choose three concepts: affinity with the piece, brand personality, available
 * resources, then diversity (distinct visual family and colour strategy).
 * $variation explores the next best alternatives on "Otras propuestas".
 */
/** Concepts that lay out the brief's points as a list. Others show only headline and CTA. */
const CD_POINT_CONCEPTS = ['airport_board', 'whiteboard', 'chalkboard', 'steps_path', 'lesson_notes'];
/** An infographic or lesson whose content is its points must not be given a concept that drops them. */
function cd_points_required(array $brief): bool {
    return in_array($brief['piece'] ?? '', ['infographic', 'educational'], true) && count($brief['points'] ?? []) >= 2;
}
function cd_choose(array $brief, array $kit, string $context, bool $engine, int $variation = 0,array $semantic=[]): array {
    $personality = cd_personality($kit, $context);
    $hasPhoto = (bool)$brief['photos'];
    $imageOk = $brief['image_mode'] !== 'none' && ($hasPhoto || ($engine && $brief['image_mode'] !== 'brand'));
    $scored = [];
    foreach (cd_concepts() as $id => $k) {
        $aff = $k['pieces'][$brief['piece']] ?? 0;
        if ($aff === 0) continue;
        if ($k['needs'] === 'image' && !$imageOk) continue;
        if ($k['needs'] === 'photos' && (count($brief['photos']) < 2 || in_array($brief['image_mode'], ['none', 'generate'], true))) continue;
        if($id==='editorial_series'&&($brief['pack_style']??'')!==$id)continue;
        if($id==='newspaper' && ($brief['pack_style']??'')!=='newspaper')continue;
        if($id==='whiteboard'&&!preg_match('/sab[ií]as que|sabies que|microformaci|pizarra|pissarra|whiteboard|did you know/iu',$brief['headline'].' '.$brief['kicker'].' '.$brief['visual']))continue;
        if($id==='airport_board' && preg_match('/terminal|aeropuerto|airport|pizarra|pissarra|chalkboard|microformaci|sab[ií]as que/iu',$brief['headline'].' '.$brief['kicker'].' '.$brief['visual']))$aff+=8;
        if($id==='promo_series'&&$brief['piece']!=='promo')continue;
        if ($id === 'chalkboard' && !in_array($brief['format'],['carousel','vertical_carousel'],true)) continue;
        if ($k['needs'] === 'engine' && (!$engine || in_array($brief['image_mode'], ['none', 'brand'], true))) continue;
        if ($k['needs'] === 'stats' && !$brief['stats']) continue;
        if ($k['needs'] === 'points' && count($brief['points']) < 2) continue;
        if (cd_points_required($brief) && !in_array($id, CD_POINT_CONCEPTS, true)) continue;
        if (in_array($brief['format'],['carousel','vertical_carousel'],true) && in_array($id, ['offer_burst', 'product_stage', 'type_poster'], true) && count($brief['points']) > 0) $aff -= 1;
        if ($brief['image_mode'] === 'generate' && in_array($k['family'], ['photo', 'illustration'], true) && $k['needs'] !== '') $aff += 1;
        if (in_array($brief['image_mode'], ['brand', 'auto'], true) && $hasPhoto && $k['family'] === 'photo') $aff += 1;
        // Several client photos: the concept that shows all of them beats one that discards some.
        if ($k['needs'] === 'photos') $aff += 1;
        $jitter = (crc32($id.'|'.$variation.'|'.$brief['headline']) % 100) / 100 * ($variation > 0 ? 2.4 : 0.6);
        // Declared media preference affects ranking, never overrides explicit format or source constraints.
        $preference=match($semantic['media_preference']??''){
            'illustration'=>$k['family']==='illustration'?6.0:0.0,
            'photo'=>in_array($k['family'],['photo','product'],true)&&in_array($k['needs'],['image','photos'],true)?5.0:0.0,
            'mixed'=>in_array($id,['visual_column','split_block','headline_first','photo_collage','magazine_mosaic'],true)?4.0:0.0,
            default=>0.0,
        };
        $scored[$id] = $aff * 2 + (in_array($personality, $k['mood'], true) ? 1.5 : 0) + $jitter + $preference;
    }
    arsort($scored);
    // Each further variation starts three places further down the ranking of compatible concepts, so
    // "generate more" walks through every suitable approach instead of repeating the top three.
    $ranked = array_keys($scored); $cycle = 0;
    if ($variation > 0 && count($ranked) > 3) {
        $shift = ($variation * 3) % count($ranked); $cycle = intdiv($variation * 3, count($ranked));
        $ranked = array_merge(array_slice($ranked, $shift), array_slice($ranked, 0, $shift));
    }
    $chosen = []; $families = [];
    foreach ([true, false] as $strict) {
        foreach ($ranked as $id) {
            if (count($chosen) === 3) break 2;
            if (in_array($id, $chosen, true)) continue;
            if ($strict && in_array(cd_concepts()[$id]['family'], $families, true)) continue;
            $chosen[] = $id; $families[] = cd_concepts()[$id]['family'];
        }
    }
    if (count($chosen) < 3) throw new RuntimeException('No hay suficientes enfoques compatibles con este encargo');
    $used = []; $out = [];
    foreach ($chosen as $id) {
        $strategy = null;
        // When the ranking wraps around, the same concept comes back with another colour strategy.
        $strategies = cd_concepts()[$id]['strategies']; $r = $cycle % count($strategies);
        $strategies = array_merge(array_slice($strategies, $r), array_slice($strategies, 0, $r));
        foreach ($strategies as $s) if (!in_array($s, $used, true)) { $strategy = $s; break; }
        $strategy ??= $strategies[0];
        $used[] = $strategy;
        $out[] = ['concept' => $id, 'strategy' => $strategy];
    }
    return ['personality' => $personality, 'choices' => $out, 'considered' => $scored];
}

// ---------------------------------------------------------------- page builders

/** Copy for one page of a carousel: cover uses the headline, slides use one point each, the last one closes. */
/** Display form of a point: the «valor | detalle» input syntax never reaches the canvas. */
function cd_point_text(string $p): string { return trim((string)preg_replace('/\s*\|\s*/u', ' — ', $p)); }
function cd_pages_copy(array $brief): array {
    $base = ['kicker' => $brief['kicker'], 'headline' => $brief['headline'], 'body' => $brief['body'], 'cta' => $brief['cta'], 'offer' => $brief['offer']];
    if (!in_array($brief['format'],['carousel','vertical_carousel'],true)) {
        if(($brief['pack_style']??'')==='newspaper' && $brief['points']) $base['body']=implode("\n",array_filter(array_merge([$base['body']],array_map('cd_point_text',$brief['points']))));
        return [$base + ['role' => 'single']];
    }
    if(!empty($brief['quiz'])){
        $qz=$brief['quiz'];$letter=['A','B','C','D'][$qz['answer']];
        return [array_merge($base,['role'=>'cover','cta'=>'','quiz'=>true]),
            ['role'=>'point','n'=>1,'kicker'=>$qz['solution_label'],'headline'=>$letter.' · '.$qz['options'][$qz['answer']],'body'=>$qz['explanation'],'cta'=>'','offer'=>'','stat'=>false],
            ['role'=>'close','kicker'=>'','headline'=>$brief['cta']!==''?$brief['cta']:'¿Lo sabías?','body'=>(string)($qz['credit']??''),'cta'=>'','offer'=>'']];
    }
    $pages = [array_merge($base, ['role' => 'cover', 'cta' => '', 'body' => $brief['points'] ? $brief['body'] : ''])];
    if(!empty($brief['carousel_slides'])){
        foreach($brief['carousel_slides'] as $i=>$slide)$pages[]=['role'=>'point','n'=>$i+1,'kicker'=>(string)($i+1),'headline'=>$slide['title'],'body'=>$slide['body'],'cta'=>'','offer'=>'','stat'=>false];
        $pages[]=['role'=>'close','kicker'=>'','headline'=>$brief['cta'],'body'=>'','cta'=>'','offer'=>''];
        return $pages;
    }
    $points = $brief['points'] ?: array_values(array_filter(array_map('trim', preg_split('/(?<=[.!?])\s+/u', $brief['body']) ?: [])));
    foreach ($points as $i => $p) {
        $stat = $brief['stats'][$i] ?? null;
        [$point,$detail]=array_pad(explode(' — ',cd_point_text($p),2),2,'');
        $pages[] = ['role' => 'point', 'n' => $i + 1, 'kicker' => $stat ? '' : sprintf('%d', $i + 1), 'headline' => $stat ? $stat['value'] : $point, 'body' => $stat ? $stat['label'] : $detail, 'cta' => '', 'offer' => '', 'stat' => (bool)$stat];
    }
    $pages[] = ['role' => 'close', 'kicker' => '', 'headline' => $brief['cta'] !== '' ? $brief['cta'] : 'Guárdalo para tenerlo a mano', 'body' => $brief['cta'] !== '' ? '' : 'Y compártelo con quien lo necesite.', 'cta' => '', 'offer' => ''];
    return array_slice($pages, 0, 10);
}

/** Points as a native list (marker + text per row) sized to the copy and the space left. */
function cd_point_list(array $points, float $x, float $y, float $w, float $h, string $ink, string $marker, string $prefix = 'point', string $font = 'modern'): array {
    $points = array_values(array_slice($points, 0, 5)); if (!$points || $h < 60) return [];
    $rowH = min(170.0, $h / count($points)); $layers = [];
    foreach ($points as $k => $pt) {
        $ry = $y + $k * $rowH;
        $t = cd_fit(cd_text($prefix.'-'.($k + 1), $pt, $x + 46, $ry, $w - 46, $rowH - 18, $font, 600, $ink, ['lineHeight' => 1.12]), 24, 54);
        $line = (float)$t['size'] * 1.12;
        $layers[] = cd_rect($prefix.'-marker-'.($k + 1), $x, $ry + $line / 2 - 11, 22, 22, $marker, ['radius' => 11]);
        $layers[] = $t;
    }
    return $layers;
}
/** Editable chalkboard lesson, no external image/font or inference required. */
function cd_chalkboard(array $c, int $i, int $n): array {
    $f=$c['frame'];$copy=$c['copy'];$m=$f['m'];$w=$f['W']-2*$m;$top=$f['top'];$bottom=$f['bottom'];$height=$bottom-$top;
    $bg='#18352f';$ink='#f6f2e7';$accent=cd_ensure_contrast($c['pal']['accent_raw']??'#e4cb87',$bg,4.5);
    $layers=[cd_rect('board-frame-top',24,24,$f['W']-48,10,'#b99364'),cd_rect('board-frame-bottom',24,$f['H']-34,$f['W']-48,10,'#b99364'),cd_rect('board-frame-left',24,24,10,$f['H']-48,'#b99364'),cd_rect('board-frame-right',$f['W']-34,24,10,$f['H']-48,'#b99364')];
    $label=$copy['kicker']!==''?$copy['kicker']:($n>1?sprintf('%d / %d',$i+1,$n):'');
    if($label!=='')$layers[]=cd_fit(cd_text('lesson-label',$label,$m,$top+35,$w,54,'modern',600,$accent,['lineHeight'=>1.05]),24,36);
    $layers[]=cd_rect('chalk-underline',$m,$top+104,min(180,$w),5,$accent);
    $hy=$top+135;$hh=$height*(in_array($copy['role'],['single','cover'],true)&&!empty($c['points'])?0.24:($copy['body']!==''?0.34:0.66));
    $head=cd_fit(cd_text('headline',$copy['headline'],$m,$hy,$w,$hh,'expressive',700,$ink,['lineHeight'=>1.12]),32,($copy['role']==='cover'?104:88));
    $layers[]=$head;
    $by=$hy+max($hh,DesignRenderer::textBlock($head)['height'])+24;
    $list=in_array($copy['role'],['single','cover'],true)?array_slice(array_map('cd_point_text',$c['points']??[]),0,5):[];
    if($copy['body']!==''){$bodyL=cd_fit(cd_text('body',$copy['body'],$m,$by,$w,max(40,($list?($bottom-$by-74)*.35:$bottom-$by-74)),'modern',400,$ink,['lineHeight'=>1.2]),22,38);$layers[]=$bodyL;$by+=DesignRenderer::textBlock($bodyL)['height']+34;}
    if($list)$layers=array_merge($layers,cd_point_list($list,$m,$by,$w,$bottom-$by-74,$ink,$accent,'lesson-point'));
    $tall=$f['H']>1500;if($copy['cta']!=='')$layers[]=cd_fit(cd_text('cta',$copy['cta'],$m,$bottom-($tall?64:48),$w,$tall?58:42,'modern',700,$accent),$tall?28:22,$tall?42:30);
    elseif($n>1)$layers[]=cd_rect('lesson-progress',$m,$bottom-10,$w*($i+1)/$n,5,$accent);
    return ['background'=>$bg,'layers'=>$layers];
}

/** Editable graphic campaign system. Decorative elements stay outside text zones. */
function cd_pack_page(string $concept,array $c,int $i,int $n):array {
 $c['points']=array_map('cd_point_text',$c['points']??[]);
 $bodyFont=$c['fonts']['body']??$bodyFont;
 $f=$c['frame'];$copy=$c['copy'];$m=$f['m'];$W=$f['W'];$H=$f['H'];$w=$W-2*$m;$top=$f['top']+30;$bottom=$f['bottom']-105;$height=$bottom-$top;
 $white=$concept==='whiteboard';$accent=$c['pal']['accent_raw'];$bg=$white?'#ffffff':($i%2===0?$c['pal']['bg']:$c['pal']['ink']);
 $ink=$white?'#202a36':cd_ensure_contrast(cd_best_ink($bg),$bg,7);
 $marker=cd_ensure_contrast($accent,$bg,4.5);$soft=cd_mix($bg,$marker,.12);$font=$white?'script':'impact';
 $layers=[];
 if($white){
   $layers[]=cd_rect('board-frame',20,20,$W-40,$H-40,'#e0e6e9',['radius'=>22]);
   $layers[]=cd_rect('board-surface',32,32,$W-64,$H-64,$bg,['radius'=>16]);
   $layers[]=cd_rect('marker-rule',$m,$top+72,$w*.33,8,$marker,['radius'=>4]);
   $layers[]=cd_rect('marker-tray',$m,$H-63,$w,9,'#a4aeb7',['radius'=>4]);
   $layers[]=cd_rect('marker',$W-$m-110,$H-79,96,10,$marker,['radius'=>4]);
 }else{
   // graphic accents form a repeated visual motif, not a second text panel
   $layers[]=cd_rect('accent-band',0,0,$W,24,$accent);
   $layers[]=cd_circle('corner-disc',$W-230,$H-230,210,$soft);
   $layers[]=cd_rect('edge-accent',0,$H*.45,22,$H*.35,$accent);
   $layers[]=cd_rect('top-rule',$m,$top+72,$w,8,$marker);
 }
 $label=$copy['kicker'];
 if($label!=='')$layers[]=cd_fit(cd_text('pack-label',$label,$m,$top,$w,60,$bodyFont,700,$marker,['lineHeight'=>1.05]),24,36);
 $hy=$top+110;$remaining=$bottom-$hy;
 $sub=$copy['body']!==''?$copy['body']:(($copy['role']==='single'||$copy['role']==='cover')?implode(' · ',array_slice($c['points'],0,3)):'');
 $cta=$copy['cta'];$offer=(!$white&&$copy['role']!=='point'&&$copy['role']!=='close')?$copy['offer']:'';
 $list=($white&&$copy['body']!==''||!empty($copy['quiz']))&&in_array($copy['role'],['single','cover'],true)?array_slice($c['points'],0,5):[];
 if(!empty($copy['quiz'])&&$sub===implode(' · ',array_slice($c['points'],0,3)))$sub='';
 $headH=$remaining*($list?.3:($sub!==''||$offer!==''||$cta!==''?.47:.79));
 $withPhoto=!$white&&isset($c['images']['hero']['resource'])&&$c['images']['hero']['resource']>0&&in_array($copy['role'],['cover','single'],true);
 $headW=$withPhoto?$w*.54:$w;
 if($withPhoto)$layers[]=cd_image($c,'hero',$m+$headW+28,$hy,$w-$headW-28,$headH,['radius'=>22]);
 $headL=cd_fit(cd_text('headline',$copy['headline'],$m,$hy,$headW,$headH,$font,800,$ink,['lineHeight'=>1.06]),32,$white?118:106);
 if(!$withPhoto)$headL['h']=(int)ceil(min($headH,DesignRenderer::textBlock($headL)['height']+8));
 $layers[]=$headL;$y=$hy+$headL['h']+24;
 if($offer!==''){
  $ow=min($w,350);$layers[]=cd_rect('offer-panel',$m,$y,$ow,76,$marker,['radius'=>12]);
  $layers[]=cd_fit(cd_text('offer',$offer,$m+12,$y+9,$ow-24,58,$bodyFont,800,cd_best_ink($marker),['lineHeight'=>1.05]),24,44);$y+=92;
 }
 $ctaH=$cta!==''?65:0;
 if($sub!==''&&$bottom-$y-$ctaH>48){$bodyL=cd_fit(cd_text('body',$sub,$m,$y,$w,($list?($bottom-$y-$ctaH-16)*.3:$bottom-$y-$ctaH-16),$bodyFont,500,$ink,['lineHeight'=>1.14]),22,38);$layers[]=$bodyL;$y+=DesignRenderer::textBlock($bodyL)['height']+30;}
 if($list)$layers=array_merge($layers,cd_point_list($list,$m,$y,$w,$bottom-$y-$ctaH-16,$ink,$marker,'board-point',$bodyFont));
 if(!$list&&!$withPhoto)$layers=array_merge($layers,cd_fill_space($c,$m,$y,$w,$bottom-$ctaH-24-$y,$i,$ink,$marker));
 $tall=$H>1500;if($cta!=='')$layers[]=cd_fit(cd_text('cta',$cta,$m,$bottom-($tall?70:54),$w,$tall?66:50,$bodyFont,700,$marker,['lineHeight'=>1.05]),$tall?28:22,$tall?46:32);
 return ['background'=>$bg,'layers'=>array_merge($layers,cd_signature($c,$ink),cd_counter($c,$i,$n,$ink))];
}


/** Original editable airport-inspired chalkboard. Every decorative primitive and copy block is a native layer. */
function cd_airport_board(array $c,int $i,int $n):array {
    $f=$c['frame']; $copy=$c['copy']; $p=$c['pal']; $W=$f['W']; $H=$f['H'];
    $m=$f['m']; $w=$W-2*$m; $top=$f['top']; $bottom=$f['bottom']; $avail=$bottom-$top;
    $bg='#123d30'; $ink='#f8f6e8'; $accent=cd_ensure_contrast($p['accent_raw']??'#f4d45a',$bg,4.5); $soft='#205443';
    $layers=[
        cd_rect('Marco metálico',18,18,$W-36,$H-36,'#a8b3b0',['radius'=>14]),
        cd_rect('Superficie verde',36,36,$W-72,$H-72,$bg,['radius'=>6]),
        cd_rect('Bandeja',56,$H-56,$W-112,17,'#b8c2bd',['radius'=>4]),
        cd_rect('Borrador · base',100,$H-91,148,34,'#c69b61',['radius'=>4]),
        cd_rect('Borrador · fieltro',108,$H-103,132,27,'#343c39',['radius'=>5]),
        cd_rect('Tiza blanca',$W-230,$H-76,105,19,$ink,['radius'=>5])
    ];
    $label=$copy['kicker']!==''?$copy['kicker']:($n>1?sprintf('%d / %d',$i+1,$n):($c['handle']?:''));
    $header=$avail*.075;
    $aspect=max(0.3,min(6.0,(float)($c['logo_aspect']??2.4)));$lh=(int)round(min($header+12,96));$logoW=!empty($c['logo'])?(int)round(min($w*.26,$lh*$aspect)):0;
    if($logoW){$lh=(int)round(min($lh,$logoW/$aspect));$layers[]=cd_rect('logo-chip',$m+$w-$logoW-12,$top-8,$logoW+12,$lh+12,'#ffffff',['radius'=>10,'opacity'=>0.94]);$layers[]=['type'=>'image','name'=>'logo','resource'=>$c['logo'],'x'=>$m+$w-$logoW-6,'y'=>$top-2,'w'=>$logoW,'h'=>$lh,'fit'=>'contain','focusX'=>0.5];}
    if(!$logoW&&!empty($c['brand_name'])){$nameW=(int)round($w*.38);$layers[]=cd_fit(cd_text('brand-name',mb_substr(trim($c['brand_name']),0,80),$m+$w-$nameW,$top,$nameW,$header,'modern',700,$ink,['align'=>'right','lineHeight'=>1.05]),20,30);}else $nameW=0;
    if($label!=='')$layers[]=cd_fit(cd_text('Antetítulo',$label,$m,$top,$w-($logoW?$logoW+24:($nameW?$nameW+24:0)),$header,'modern',700,$accent,['lineHeight'=>1.05]),22,34);
    $layers[]=cd_rect('Separador superior',$m,$top+$header,$w,4,$accent);
    $y=$top+$header+18;
    $points=in_array($copy['role'],['cover','single'],true)?$c['points']:[];
    $body=$copy['body'];
    // Keep source copy intact; use all supplied points across carousel pages, not fabricated statuses.
    // On single posts the row count is bounded and remaining points are grouped into rows.
    $rows=$points;
    if($copy['role']==='cover')$rows=array_slice($rows,0,3);
    if($copy['role']==='single'&&count($rows)>4)$rows=array_merge(array_slice($rows,0,3),[implode("\n",array_slice($rows,3))]);
    $hasRows=(bool)$rows;$hasCTA=$copy['cta']!=='';
    $ctaH=$hasCTA?max(60,min(116,$avail*.10)):0;
    $contentBottom=$bottom-$ctaH-($hasCTA?18:0);
    $headH=$avail*($hasRows?.20:($body!==''?.38:.66));
    $head=cd_fit(cd_text('headline',$copy['headline'],$m,$y,$w,$headH,'condensed',800,$ink,['lineHeight'=>1.06]),30,($hasRows?72:104));
    if(!$hasRows&&$body==='')$head['h']=(int)ceil(min($headH,DesignRenderer::textBlock($head)['height']+8));
    $layers[]=$head;$y+=max($hasRows||$body!==''?$headH:0,$head['h'])+18;
    if(!$hasRows&&$body==='')$layers=array_merge($layers,cd_fill_space(['pal'=>['ink'=>$ink,'bg'=>$bg,'soft'=>$soft,'accent'=>$accent,'accent_raw'=>$accent]+$p]+$c,$m,$y,$w,$contentBottom-$y-12,$i,$ink,$accent));
    if($body!==''){
        $bodyH=$hasRows?$avail*.13:max(40,$contentBottom-$y-12);
        $layers[]=cd_fit(cd_text('Texto de apoyo',$body,$m,$y,$w,$bodyH,'modern',400,$ink,['lineHeight'=>1.15]),22,38);
        $y+=max($bodyH,end($layers)['h'])+14;
    }
    if($hasRows){
        // Each row is as tall as its own copy needs at a readable size (one line stays one
        // line); the block is centred in the free board area instead of stretching boxes.
        $space=$contentBottom-$y;$share=max(45,$space/count($rows));$heights=[];
        foreach($rows as $row){$need=DesignRenderer::textBlock(cd_text('m',$row,0,0,$w-120,9999,'modern',600,$ink,['lineHeight'=>1.12]),50.0)['height']+44;$heights[]=min($share,max(96,$need));}
        $sum=array_sum($heights);$gap=$sum<$space?min(18,($space-$sum)/max(1,count($rows))):0;
        $ry=$y+max(0,($space-$sum-$gap*(count($rows)-1))*.3);
        foreach($rows as $j=>$row){
            $rowH=$heights[$j];if($j)$ry+=$heights[$j-1]+$gap;
            $layers[]=cd_rect('Fila '.($j+1),$m,$ry,$w,max(10,$rowH-5),$soft,['radius'=>5]);
            $idx=cd_fit(cd_text('Índice '.($j+1),sprintf('%d',$j+1),$m+14,$ry+10,66,max(24,$rowH-20),'modern',700,$accent),22,40);
            $txt=cd_fit(cd_text('Contenido '.($j+1),$row,$m+108,$ry+10,$w-124,max(25,$rowH-20),'modern',600,$ink,['lineHeight'=>1.12]),22,50);
            // Vertically centre index and copy inside the row.
            foreach([&$idx,&$txt] as &$t){$t['y']=$ry+max(0,($rowH-5-DesignRenderer::textBlock($t)['height'])/2);$t['h']=$rowH-5-($t['y']-$ry);}unset($t);
            $layers[]=$idx;$layers[]=cd_rect('Divisor '.($j+1),$m+88,$ry+14,3,max(10,$rowH-33),$accent);$layers[]=$txt;
        }
    }
    if($hasCTA){
        $layers[]=cd_rect('Botón CTA',$m,$bottom-$ctaH,$w,$ctaH,$accent,['radius'=>10]);
        $label=cd_fit(cd_text('Llamada a la acción',$copy['cta'],$m+18,$bottom-$ctaH+10,$w-36,$ctaH-20,'modern',800,cd_best_ink($accent),['align'=>'center','lineHeight'=>1.05]),22,(int)max(34,min(56,$ctaH*.42)));$label['y']=$bottom-$ctaH+max(6,($ctaH-DesignRenderer::textBlock($label)['height'])/2);$layers[]=$label;// label ≈40 % of the button, centred
    }
    return ['background'=>$bg,'layers'=>$layers];
}

function cd_build_page(string $concept,array $c,int $i,int $n):array {
 $page=cd_build_page_art($concept,$c,$i,$n);
 // Some concepts have a bespoke cover/header and omit the shared signature.
 // Add a small editable mark only when there is a real brand and a free corner.
 if(empty($c['logo'])&&trim((string)($c['brand_name']??''))==='')return $page;
 foreach($page['layers'] as $l)if(in_array($l['name']??'',['logo','brand-name','handle'],true)&&(($l['name']??'')!=='handle'||empty($c['logo'])))return $page;
 $f=$c['frame'];$bw=(int)round($f['W']*.26);$bh=64;$m=$f['m'];
 foreach([[$f['W']-$m-$bw,$f['bottom']-$bh],[$m,$f['bottom']-$bh],[$f['W']-$m-$bw,$f['top']],[$m,$f['top']]] as [$x,$y]){
  $free=true;foreach($page['layers'] as $l){if(!in_array($l['type'],['text','sticker'],true))continue;if($x<$l['x']+$l['w']+12&&$x+$bw>$l['x']-12&&$y<$l['y']+$l['h']+12&&$y+$bh>$l['y']-12){$free=false;break;}}
  if(!$free)continue;
  $page['layers'][]=cd_rect('brand-signature-bg',$x,$y,$bw,$bh,'#ffffff',['radius'=>10,'opacity'=>.94]);
  if(!empty($c['logo']))$page['layers'][]=['type'=>'image','name'=>'logo','resource'=>$c['logo'],'x'=>$x+8,'y'=>$y+6,'w'=>$bw-16,'h'=>$bh-12,'fit'=>'contain'];
  else $page['layers'][]=cd_fit(cd_text('brand-name',mb_substr(trim((string)$c['brand_name']),0,80),$x+8,$y+8,$bw-16,$bh-16,$c['fonts']['body'],700,'#171717',['align'=>'center','lineHeight'=>1]),18,30);
  break;
 }
 return $page;
}

function cd_build_page_art(string $concept, array $c, int $i, int $n): array {
    $c['points'] = array_map('cd_point_text', $c['points'] ?? []);
    $f = $c['frame']; $p = $c['pal']; $W = $f['W']; $H = $f['H']; $m = $f['m'];
    $copy = $c['copy']; $role = $copy['role'];
    $inner = $W - 2 * $m;
    $bg = $p['bg']; $layers = [];
    if ($concept === 'editorial_series') return cd_editorial_series_page($c,$i,$n);
    if ($concept === 'newspaper') return cd_newspaper_page($c,$i,$n);
    if ($concept === 'airport_board') return cd_airport_board($c,$i,$n);
    if ($concept === 'chalkboard') return cd_chalkboard($c, $i, $n);
    if (in_array($concept,['whiteboard','promo_series'],true)) return cd_pack_page($concept,$c,$i,$n);
    // Inner pages of carousels share one calm system per concept so the series reads as a whole.
    if ($role === 'point' || $role === 'close') return cd_slide($concept, $c, $i, $n);
    if ($role === 'cover' && $concept === 'lesson_notes') {
        // Learning card cover: the promise on top, an index of what is inside below (invites the swipe).
        $layers = array_merge($layers, cd_stack($c, $m, $f['top'] + 70, $inner, ($f['bottom'] - $f['top']) * 0.42, ['head_max' => 112]));
        $iy = $f['top'] + 70 + ($f['bottom'] - $f['top']) * 0.42 + 50;
        $layers[] = cd_rect('index-card', $m, $iy, $inner, $f['bottom'] - $iy - 70, $p['soft'], ['radius' => 28]);
        $layers[] = cd_text('index-title', 'En este carrusel', $m + 40, $iy + 34, $inner - 80, 40, $c['fonts']['accent'], 600, $p['muted'], ['size' => 26, 'uppercase' => true, 'letterSpacing' => 3]);
        $rows = array_slice($c['points'], 0, 4); $rh = ($f['bottom'] - $iy - 200) / max(1, count($rows));
        foreach ($rows as $k => $pt) {
            $layers[] = cd_text('index-n:'.$k, sprintf('%d', $k + 1), $m + 40, $iy + 100 + $k * $rh, 70, 44, $c['fonts']['accent'], 800, $p['accent'], ['size' => 30]);
            $layers[] = cd_fit(cd_text('index:'.$k, preg_replace('/\s*\|\s*/u', ' — ', $pt), $m + 120, $iy + 100 + $k * $rh, $inner - 170, max(44, $rh - 16), $c['fonts']['body'], 600, $p['ink'], ['lineHeight' => 1.2]), 24, 32);
        }
        $layers[] = cd_text('swipe', 'DESLIZA  ›', $m, $f['bottom'] - 40, $inner, 44, $c['fonts']['accent'], 600, $p['ink'], ['size' => 28, 'align' => 'right']);
        return ['background' => $bg, 'layers' => array_merge($layers, cd_counter($c, $i, $n, $p['ink']))];
    }
    if ($role === 'cover' && in_array($concept, ['stats_board', 'steps_path'], true)) {
        // Carousel cover of a data/learning piece: promise + how many ideas follow, details on the next slides.
        $count = count($c['points']);
        $layers[] = cd_text('count', (string)$count, $m, $f['top'] + 60, $inner, 300, $c['fonts']['head'], 800, $p['accent'], ['size' => 260, 'lineHeight' => 1]);
        $layers[] = cd_text('count-label', $concept === 'stats_board' ? 'datos clave' : ($concept === 'steps_path' ? 'pasos' : 'ideas para guardar'), $m, $f['top'] + 340, $inner, 60, $c['fonts']['accent'], 600, $p['muted'], ['size' => 34, 'uppercase' => true, 'letterSpacing' => 4]);
        $layers = array_merge($layers, cd_stack($c, $m, $f['top'] + 460, $inner, $f['bottom'] - $f['top'] - 560, ['head_max' => 104]));
        $layers[] = cd_text('swipe', 'DESLIZA  ›', $m, $f['bottom'] - 40, $inner, 44, $c['fonts']['accent'], 600, $p['ink'], ['size' => 28, 'align' => 'right']);
        return ['background' => $bg, 'layers' => array_merge($layers, cd_counter($c, $i, $n, $p['ink']))];
    }
    switch ($concept) {
        case 'memory_frame':
            $top=$f['top'];$usable=$f['bottom']-$top-70;
            $layers[]=cd_image($c,'hero',0,0,$W,$H);
            $layers[]=cd_rect('ambient-tone',0,0,$W,$H,$p['ink'],['opacity'=>.28]);
            $fw=$inner*.84;$fx=($W-$fw)/2;$fy=$top+$usable*.06;$fh=$usable*.53;
            $layers[]=cd_rect('memory-shadow',$fx+9,$fy+12,$fw,$fh,$p['ink'],['opacity'=>.35]);
            $layers[]=cd_rect('memory-paper',$fx,$fy,$fw,$fh,'#ffffff');
            $layers[]=cd_image($c,'hero',$fx+22,$fy+22,$fw-44,$fh*.73);
            $layers[]=cd_fit(cd_text('memory-title',$copy['headline'],$fx+25,$fy+$fh*.79,$fw-50,$fh*.17,$c['fonts']['head'],600,'#292622',['align'=>'center']),24,54);
            $by=$fy+$fh+24;$bh=$f['bottom']-90-$by;
            if($copy['body']!==''||$copy['cta']!==''){
                $layers[]=cd_rect('memory-caption-panel',$m,$by,$inner,$bh,$p['bg']);
                if($copy['body']!=='')$layers[]=cd_fit(cd_text('body',$copy['body'],$m+24,$by+16,$inner-48,$bh*.65,$c['fonts']['body'],500,$p['ink'],['align'=>'center']),24,34);
                if($copy['cta']!=='')$layers[]=cd_fit(cd_text('cta',$copy['cta'],$m+24,$by+$bh*.72,$inner-48,$bh*.25,$c['fonts']['accent'],700,$p['ink'],['align'=>'center']),24,34);
            }
            $layers=array_merge($layers,cd_signature($c,'#ffffff','center'));
            break;
        case 'quiet_photo':
            $layers[]=cd_image($c,'hero',0,0,$W,$H);
            $layers[]=cd_rect('photo-tone',0,0,$W,$H,'#111111',['opacity'=>.62]);
            $layers=array_merge($layers,cd_stack($c,$m,$f['top']+($f['bottom']-$f['top'])*.24,$inner,($f['bottom']-$f['top'])*.62,['align'=>'center','ink'=>'#ffffff','muted'=>'#ffffff','accent'=>'#ffffff','head_max'=>108,'head_weight'=>700,'body'=>34,'measure'=>.9]));
            $layers=array_merge($layers,cd_signature($c,'#ffffff','center'));
            break;
        case 'magazine_mosaic':
            $top=$f['top'];$usable=$f['bottom']-$top-70;
            $headH=$usable*.30;$photoH=$usable*.48;$gap=16;$left=($inner-$gap)*.57;
            $layers[]=cd_rect('masthead-rule',$m,$top,$inner,3,$p['ink']);
            $headCopy=$c;$headCopy['copy']['body']='';$headCopy['copy']['cta']='';
            $layers=array_merge($layers,cd_stack($headCopy,$m,$top+24,$inner,$headH-30,['head_max'=>94,'align'=>'center']));
            $iy=$top+$headH+15;
            $layers[]=cd_image($c,'hero',$m,$iy,$left,$photoH);
            $layers[]=cd_image($c,'detail',$m+$left+$gap,$iy,$inner-$left-$gap,$photoH);
            $by=$iy+$photoH+22;
            if($copy['body']!=='')$layers[]=cd_fit(cd_text('body',$copy['body'],$m,$by,$inner,$usable*.15,$c['fonts']['body'],500,$p['ink'],['align'=>'center']),25,34);
            if($copy['cta']!=='')$layers[]=cd_fit(cd_text('cta',$copy['cta'],$m,$f['bottom']-90,$inner,45,$c['fonts']['accent'],700,$p['ink'],['align'=>'center']),24,32);
            $layers=array_merge($layers,cd_signature($c,$p['ink'],'center'));
            break;
        case 'statement_card':
            $top=$f['top'];$usable=$f['bottom']-$top;
            $layers[]=cd_rect('top-rule',$m,$top,$inner,4,$p['accent']);
            $layers[]=cd_rect('bottom-rule',$m,$f['bottom']-65,$inner,3,$p['accent']);
            $layers=array_merge($layers,cd_stack($c,$m,$top+$usable*.18,$inner,$usable*.68,['align'=>'center','head_max'=>140,'head_weight'=>700,'body'=>36,'measure'=>.88]));
            $layers=array_merge($layers,cd_signature($c,$p['ink'],'center'));
            break;
        case 'retail_editorial':
            $top=$f['top'];$usable=$f['bottom']-$top-65;$photoH=$usable*.48;
            $layers[]=cd_image($c,'hero',0,0,$W,$top+$photoH);
            $layers[]=cd_rect('editorial-panel',0,$top+$photoH,$W,$H-$top-$photoH,$p['bg']);
            $layers[]=cd_rect('accent-rule',$m,$top+$photoH+28,110,7,$p['accent']);
            $layers=array_merge($layers,cd_stack($c,$m,$top+$photoH+56,$inner,$usable-$photoH-56,['head_max'=>105,'body'=>32]));
            if($copy['offer']!=='')$layers[]=cd_fit(cd_text('offer',$copy['offer'],$m,$top+25,$inner,100,$c['fonts']['head'],800,$p['on_accent'],['bg'=>$p['accent'],'align'=>'center']),36,72);
            $layers=array_merge($layers,cd_signature($c,$p['ink']));
            break;
        case 'visual_column':
            $top=$f['top']+30;$height=$f['bottom']-$top-100;
            $left=$inner*.50;$gap=30;$right=$inner-$left-$gap;
            $layers[]=cd_rect('column-accent',$m,$top,8,$height,$p['accent']);
            $layers[]=cd_image($c,'hero',$m+$left+$gap,$top,$right,$height,['radius'=>16]);
            $layers=array_merge($layers,cd_stack($c,$m+28,$top+30,$left-28,$height-80,['head_max'=>78,'body'=>30,'head_lh'=>1.05,'measure'=>1]));
            $layers=array_merge($layers,cd_signature($c,$p['ink']));
            break;
        case 'headline_first':
            $top=$f['top']+28;$height=$f['bottom']-$top-100;
            $textH=$height*.50;
            $layers[]=cd_rect('top-rule',$m,$top,$inner,7,$p['ink']);
            $layers=array_merge($layers,cd_stack($c,$m,$top+32,$inner,$textH-45,['head_max'=>110,'body'=>32,'uppercase'=>true,'head_lh'=>1.05]));
            $iy=$top+$textH+20;$ih=$height-$textH-20;
            $layers[]=cd_rect('image-mat',$m-14,$iy-14,$inner+28,$ih+28,$p['soft'],['radius'=>20]);
            $layers[]=cd_image($c,'hero',$m,$iy,$inner,$ih,['radius'=>12]);
            $layers=array_merge($layers,cd_signature($c,$p['ink']));
            break;
        case 'image_stage':
            $top=$f['top']+24;$height=$f['bottom']-$top-100;
            $headH=$height*.30;$imageH=$height*.43;
            $headCopy=$c;$headCopy['copy']['body']='';$headCopy['copy']['cta']='';
            $layers=array_merge($layers,cd_stack($headCopy,$m,$top,$inner,$headH,['head_max'=>92,'body'=>30,'align'=>'center','measure'=>1]));
            $iy=$top+$headH+24;
            $layers[]=cd_rect('stage-frame',$m,$iy,$inner,$imageH,$p['soft'],['radius'=>24]);
            $layers[]=cd_image($c,'hero',$m+18,$iy+18,$inner-36,$imageH-36,['fit'=>'contain','radius'=>14]);
            $by=$iy+$imageH+22;
            if($copy['body']!=='')$layers[]=cd_fit(cd_text('body',$copy['body'],$m,$by,$inner,max(65,$height*.12),$c['fonts']['body'],500,$p['ink'],['align'=>'center']),26,38);
            if($copy['cta']!=='')$layers[]=cd_fit(cd_text('cta',$copy['cta'],$m,$top+$height-42,$inner,42,$c['fonts']['accent'],700,$p['ink'],['align'=>'center']),24,32);
            $layers=array_merge($layers,cd_signature($c,$p['ink']));
            break;
        case 'editorial_cover':
            $layers[] = cd_image($c, 'hero', 0, 0, $W, $H);
            $layers[] = cd_rect('scrim', 0, $H * 0.38, $W, $H * 0.62, $p['dark_scrim'], ['fade' => 'down', 'opacity' => 0.92]);
            $c['copy']['kicker'] = $copy['kicker'] !== '' ? $copy['kicker'] : '';
            $top = $H * ($f['format'] === 'story' ? 0.5 : 0.46);
            $layers = array_merge($layers, cd_stack($c, $m, $top, $inner, $f['bottom'] - $top - 70, ['ink' => '#ffffff', 'muted' => '#e9e6e0', 'accent' => $p['accent_light'], 'head_lh' => 1.02]));
            $layers = array_merge($layers, cd_signature($c, '#ffffff'));
            break;
        case 'split_block':
            $split = $f['format'] === 'story' ? 0.5 : ($f['format'] === 'square' ? 0.5 : 0.52);
            $layers[] = cd_image($c, 'hero', 0, 0, $W, $H * $split);
            $layers[] = cd_rect('accent-rule', $m, $H * $split + 70, 140, 12, $p['accent']);
            $layers = array_merge($layers, cd_stack($c, $m, $H * $split + 120, $inner, $f['bottom'] - $H * $split - 160, ['head_max' => 96]));
            $layers = array_merge($layers, cd_signature($c, $p['muted']));
            break;
        case 'photo_collage':
            if (empty($c['images']['detail']['resource'])) return cd_build_page('split_block', $c, $i, $n);
            $py = $f['top'] + 24; $ph = ($f['bottom'] - $f['top']) * 0.39;
            $gap = 18; $left = $inner * 0.61;
            $layers[] = cd_image($c, 'hero', $m, $py, $left, $ph, ['radius' => 8]);
            $layers[] = cd_rect('detail-mat', $m + $left + $gap, $py + 36, $inner - $left - $gap, $ph - 36, $p['soft']);
            $layers[] = cd_image($c, 'detail', $m + $left + $gap + 12, $py + 48, $inner - $left - $gap - 24, $ph - 60, ['radius' => 8]);
            $ty = $py + $ph + 42;
            $layers[] = cd_rect('editorial-rule', $m, $ty, $inner, 5, $p['accent']);
            $layers = array_merge($layers, cd_stack($c, $m, $ty + 24, $inner, $f['bottom'] - $ty - 90, ['head_max' => 100, 'body' => 34]));
            $layers = array_merge($layers, cd_signature($c, $p['muted']));
            break;
        case 'framed_gallery':
            $fw = $W - 2 * $m * 1.6; $fh = $f['format'] === 'story' ? $H * 0.40 : ($f['format'] === 'square' ? $H * 0.46 : $H * 0.5);
            $fx = ($W - $fw) / 2; $fy = $f['top'] + 30;
            $layers[] = cd_rect('frame-shadow', $fx + 14, $fy + 18, $fw, $fh, $p['soft']);
            $layers[] = cd_image($c, 'hero', $fx, $fy, $fw, $fh);
            $ty = $fy + $fh + 70;
            $layers = array_merge($layers, cd_stack($c, $fx, $ty, $fw, $f['bottom'] - $ty - 60, ['align' => 'center', 'head_max' => 72, 'head_weight' => 600, 'head_lh' => 1.12, 'measure' => 1]));
            $layers = array_merge($layers, cd_signature($c, $p['muted'], 'center'));
            break;
        case 'swiss_grid':
            $col = $inner / 6;
            $layers[] = cd_rect('rule-top', $m, $f['top'], $inner, 6, $p['ink']);
            $layers[] = cd_text('index', $copy['kicker'] !== '' ? $copy['kicker'] : CD_PIECES[$c['piece']], $m, $f['top'] + 30, $col * 3, 50, $c['fonts']['accent'], 600, $p['ink'], ['size' => 26, 'uppercase' => true, 'letterSpacing' => 3]);
            // No filler: a calendar year or a free-floating colour square says nothing about the message.
            $c['copy']['kicker'] = '';
            $layers = array_merge($layers, cd_stack($c, $m, $f['top'] + 150, $col * 5.2, $f['bottom'] - $f['top'] - 250 - $col, ['head_lh' => 0.98, 'head_max' => $f['format'] === 'story' ? 170 : 140, 'measure' => 0.8]));
            $layers[] = cd_rect('rule-bottom', $m, $f['bottom'], $inner, 2, $p['ink'], ['opacity' => 0.6]);
            $layers = array_merge($layers, cd_signature($c, $p['muted'], 'left', $f['bottom'] + 16));
            break;
        case 'type_poster':
            $bandY = $f['bottom'] - ($f['format'] === 'story' ? 330 : 250);
            $layers[] = cd_rect('band', 0, $bandY, $W, $H - $bandY, $p['ink']);
            $words = preg_split('/\s+/u', $copy['headline']) ?: [$copy['headline']];
            $stacked = implode("\n", count($words) <= 6 ? $words : [$copy['headline']]);
            $headH = $f['bottom'] - $f['top'] - ($f['format'] === 'story' ? 420 : 330);
            $head = cd_fit(cd_text('headline', $stacked, $m, $f['top'] + 20, $inner, $headH, $c['fonts']['head'], 800, $p['ink'], ['uppercase' => true, 'lineHeight' => 0.92, 'letterSpacing' => -1]), 64, $f['format'] === 'story' ? 260 : 210);
            $layers[] = $head;
            $by = $f['bottom'] - ($f['format'] === 'story' ? 290 : 215);
            if ($copy['body'] !== '') $layers[] = cd_fit(cd_text('body', $copy['body'], $m, $by, $inner * 0.7, 140, $c['fonts']['body'], 400, $p['bg']), 26, 34);
            if ($copy['cta'] !== '') $layers[] = cd_text('cta', $copy['cta'], $m + $inner * 0.62, $by + 150, $inner * 0.38, 56, 'modern', 700, $p['ink'], ['bg' => $p['bg'], 'size' => 40, 'uppercase' => false, 'radius' => 14, 'align' => 'right']);
            $layers = array_merge($layers, cd_signature($c, $p['bg'], 'left', $H - ($f['format'] === 'story' ? 300 : 70)));
            break;
        case 'offer_burst':
            $hasImg = isset($c['images']['hero']);
            if ($hasImg) $layers[] = cd_image($c, 'hero', 0, $H * 0.36, $W, $H * 0.64);
            $d = $f['format'] === 'story' ? 420 : 360;
            $offer = $copy['offer'] !== '' ? $copy['offer'] : '¡Nuevo!';
            $layers[] = cd_circle('badge', $W - $m - $d, $f['top'] + ($hasImg ? 180 : 330), $d, $p['ink']);
            $layers[] = cd_fit(cd_text('offer', $offer, $W - $m - $d + 30, $f['top'] + ($hasImg ? 180 : 330) + $d * 0.3, $d - 60, $d * 0.4, $c['fonts']['head'], 800, $p['bg'], ['align' => 'center', 'lineHeight' => 1]), 40, 150);
            $layers = array_merge($layers, cd_stack($c, $m, $f['top'] + 10, $inner * 0.62, $hasImg ? $H * 0.36 - $f['top'] - 30 : $f['bottom'] - $f['top'] - 60, ['head_max' => $hasImg ? 84 : 120, 'body_on' => !$hasImg, 'cta' => !$hasImg]));
            if ($hasImg && $copy['cta'] !== '') $layers[] = cd_text('cta', $copy['cta'], $m, $f['bottom'] - 80, $inner, 60, 'modern', 700, $p['on_accent'], ['bg' => $p['accent'], 'size' => 40, 'uppercase' => false, 'radius' => 14, 'letterSpacing' => 0]);
            if (!$hasImg) $layers[] = cd_circle('decor', -180, $H - 520, 640, $p['soft']);
            break;
        case 'stats_board':
            if (!$c['stats']) return cd_build_page('swiss_grid', $c, $i, $n); // no figures: a data panel would be empty
            $c2 = $c; $c2['copy']['body'] = ''; $c2['copy']['cta'] = '';
            $head = cd_stack($c2, $m, $f['top'] + 10, $inner, $f['format'] === 'story' ? 380 : 260, ['head_max' => 80]);
            $layers = array_merge($layers, $head);
            $stats = array_slice($c['stats'] ?? [], 0, 4);
            $gy = $f['top'] + ($f['format'] === 'story' ? 450 : 320); $rows = count($stats) > 2 ? 2 : 1; $cols = count($stats) === 3 ? 3 : min(2, count($stats));
            if (count($stats) === 3) { $rows = 3; $cols = 1; }
            $cw = ($inner - ($cols - 1) * 24) / $cols; $chh = ($f['bottom'] - $gy - 120 - ($rows - 1) * 24) / $rows;
            foreach ($stats as $k => $s) {
                $cx = $m + ($k % $cols) * ($cw + 24); $cy = $gy + intdiv($k, $cols) * ($chh + 24);
                $layers[] = cd_rect('stat-card:'.$k, $cx, $cy, $cw, $chh, $p['soft'], ['radius' => 24]);
                $layers[] = cd_fit(cd_text('stat:'.$k, $s['value'], $cx + 36, $cy + 30, $cw - 72, $chh * 0.5, $c['fonts']['head'], 800, $p['accent']), 44, 150);
                $layers[] = cd_fit(cd_text('stat-label:'.$k, $s['label'], $cx + 36, $cy + $chh * 0.58, $cw - 72, $chh * 0.36, $c['fonts']['body'], 400, $p['ink'], ['lineHeight' => 1.25]), 22, 34);
            }
            if ($copy['body'] !== '') $layers[] = cd_fit(cd_text('source', $copy['body'], $m, $f['bottom'] - 80, $inner, 70, $c['fonts']['body'], 400, $p['muted']), 20, 26);
            break;
        case 'steps_path':
        case 'lesson_notes':
            $c2 = $c; $c2['copy']['cta'] = ''; $c2['copy']['body'] = '';
            $headH = $f['format'] === 'story' ? 420 : 300;
            $layers = array_merge($layers, cd_stack($c2, $m, $f['top'] + 10, $inner, $headH, ['head_max' => 86]));
            $pts = array_slice($c['points'], 0, $f['format'] === 'square' ? 4 : 5);
            $y0 = $f['top'] + $headH + 40; $avail = $f['bottom'] - $y0 - ($copy['cta'] !== '' ? 110 : 30); $rowH = $avail / max(1, count($pts));
            if ($concept === 'steps_path') $layers[] = cd_rect('connector', $m + 38, $y0 + 40, 4, $rowH * (count($pts) - 1), $p['accent'], ['opacity' => 0.5]);
            foreach ($pts as $k => $pt) {
                $ry = $y0 + $k * $rowH;
                if ($concept === 'steps_path') {
                    $layers[] = cd_circle('step-dot:'.$k, $m, $ry, 80, $p['accent']);
                    $layers[] = cd_text('step-n:'.$k, (string)($k + 1), $m, $ry + 14, 80, 56, $c['fonts']['head'], 800, $p['on_accent'], ['size' => 40, 'align' => 'center']);
                } else {
                    $layers[] = cd_rect('check:'.$k, $m, $ry + 8, 56, 56, $p['accent'], ['radius' => 14]);
                    $layers[] = cd_text('check-mark:'.$k, '✓', $m, $ry + 10, 56, 52, 'modern', 800, $p['on_accent'], ['size' => 38, 'align' => 'center']);
                }
                $pt = preg_replace('/\s*\|\s*/u', ' — ', $pt);
                $layers[] = cd_fit(cd_text('point:'.$k, $pt, $m + 110, $ry + 6, $inner - 110, max(60, $rowH - 26), $c['fonts']['body'], 600, $p['ink'], ['lineHeight' => 1.25]), 26, $f['format'] === 'story' ? 52 : 44);
            }
            if ($copy['cta'] !== '') $layers[] = cd_text('cta', $copy['cta'], $m, $f['bottom'] - 70, $inner, 60, 'modern', 700, $p['on_accent'], ['bg' => $p['accent'], 'size' => 40, 'uppercase' => false, 'radius' => 14, 'letterSpacing' => 0]);
            break;
        case 'quote_mark':
            $layers[] = cd_text('quote-mark', '“', $m - 10, $f['top'] - 40, 400, 360, 'display', 400, $p['accent'], ['size' => 380, 'lineHeight' => 1]);
            $q = cd_fit(cd_text('headline', $copy['headline'], $m, $f['top'] + 250, $inner, $f['bottom'] - $f['top'] - 480, $c['fonts']['head'], 600, $p['ink'], ['lineHeight' => 1.18]), 44, 96);
            $layers[] = $q;
            $ay = $q['y'] + DesignRenderer::textBlock($q)['height'] + 50;
            $layers[] = cd_rect('author-rule', $m, $ay, 80, 6, $p['accent']);
            if ($copy['body'] !== '') $layers[] = cd_fit(cd_text('author', $copy['body'], $m, $ay + 30, $inner, 110, $c['fonts']['accent'], 600, $p['muted'], ['uppercase' => true, 'letterSpacing' => 3]), 22, 32);
            $layers = array_merge($layers, cd_signature($c, $p['muted']));
            break;
        case 'geo_illustration':
            $layers = array_merge($layers, cd_geometric($c, $m, $f['top'], $W - 2 * $m, $H * ($f['format'] === 'story' ? 0.34 : 0.36)));
            $ty = $f['top'] + $H * ($f['format'] === 'story' ? 0.38 : 0.42);
            $layers = array_merge($layers, cd_stack($c, $m, $ty, $inner, $f['bottom'] - $ty - 70, ['head_max' => 104]));
            $layers = array_merge($layers, cd_signature($c, $p['muted']));
            break;
        case 'neural_illustration':
            $ih = $H * ($f['format'] === 'story' ? 0.5 : 0.55);
            $layers[] = cd_image($c, 'hero', $m, $f['top'], $inner, $ih - $f['top'], ['radius' => 32]);
            $ty = $ih + 50;
            $layers = array_merge($layers, cd_stack($c, $m, $ty, $inner, $f['bottom'] - $ty - 60, ['head_max' => 92]));
            $layers = array_merge($layers, cd_signature($c, $p['muted']));
            break;
        case 'product_stage':
            $d = min($W * 0.78, ($f['bottom'] - $H * 0.3 - (($copy['offer'] !== '' ? 110 : 0) + ($copy['cta'] !== '' ? 90 : 0) + 60)) / 0.92);
            $layers[] = cd_circle('stage', ($W - $d) / 2, $H * 0.3, $d, $p['soft']);
            $layers[] = cd_rect('podium', ($W - $d * 0.72) / 2, $H * 0.3 + $d * 0.86, $d * 0.72, 36, $p['accent'], ['radius' => 18]);
            $layers[] = cd_image($c, 'hero', ($W - $d * 0.82) / 2, $H * 0.3 + $d * 0.04, $d * 0.82, $d * 0.82, ['fit' => 'contain']);
            $c2 = $c; $c2['copy']['body'] = '';
            $layers = array_merge($layers, cd_stack($c2, $m, $f['top'], $inner, $H * 0.3 - $f['top'] - 20, ['align' => 'center', 'head_max' => 84, 'cta' => false]));
            $by = $H * 0.3 + $d * 0.86 + 60;
            if ($copy['offer'] !== '') $layers[] = cd_text('offer', $copy['offer'], $m, $by, $inner, 80, $c['fonts']['head'], 800, $p['accent'], ['size' => 64, 'align' => 'center']);
            if ($copy['cta'] !== '') $layers[] = cd_text('cta', $copy['cta'], $W / 2 - 220, $by + ($copy['offer'] !== '' ? 100 : 0), 440, 60, 'modern', 700, $p['on_accent'], ['bg' => $p['accent'], 'size' => 40, 'uppercase' => false, 'radius' => 14, 'align' => 'center']);
            break;
    }
    return ['background' => $bg, 'layers' => array_merge($layers, cd_counter($c, $i, $n, $concept === 'editorial_cover' ? '#ffffff' : $p['ink']))];
}

/** Inner carousel slides: big number or stat, one idea, consistent margins and progress. */
/** Carousel interiors retain a coherent palette and alternate real editorial compositions.
 * No extra neural slots: only existing hero media is reused.
 */
function cd_slide(string $concept, array $c, int $i, int $n): array {
    $f=$c['frame'];$p=$c['pal'];$m=$f['m'];$W=$f['W'];$inner=$W-2*$m;$copy=$c['copy'];
    $top=$f['top']+30;$bottom=$f['bottom']-110;$height=$bottom-$top;$head=$c['fonts']['head'];$accentFont=$c['fonts']['accent'];
    $family=cd_concepts()[$concept]['family']??'typography';
    $close=$copy['role']==='close';$number=sprintf('%d',(int)($copy['n']??$i));$hasHero=isset($c['images']['hero']);
    $dark=cd_mix($p['ink'],'#000000',.18);if(cd_lum($dark)>.35)$dark=cd_mix($p['bg'],'#000000',.72);
    $mode=$close?'closing':(!empty($copy['stat'])?'data':($family==='photo'||$family==='illustration'||$family==='product'?($hasHero&&$i%2===1?'photo':'block'):($family==='data'?'index':($i%2===1?'block':'type'))));
    $bg=match($mode){'closing'=>$p['accent_raw'],'photo'=>$p['bg'],'block'=>$dark,'data'=>$p['bg'],'index'=>$p['soft'],default=>$p['bg']};
    $ink=cd_ensure_contrast(cd_best_ink($bg),$bg,7);$accent=cd_ensure_contrast($p['accent_raw'],$bg,4.5);$layers=[];
    if($mode==='closing'){
        $layers[]=cd_rect('closing-rule',$m,$top,$inner,8,$ink);
        $layers[]=cd_fit(cd_text('closing-label','PARA RECORDAR',$m,$top+42,$inner,44,$accentFont,700,$ink,['letterSpacing'=>3]),24,32);
        $layers[]=cd_fit(cd_text('headline',$copy['headline'],$m,$top+$height*.23,$inner,$height*.44,$head,800,$ink,['lineHeight'=>1.05]),42,110);
        if($copy['body']!=='')$layers[]=cd_fit(cd_text('body',$copy['body'],$m,$top+$height*.73,$inner,$height*.20,$c['fonts']['body'],500,$ink),25,42);
    }elseif($copy['body']!==''&&empty($copy['stat'])){
        $layers[]=cd_rect('detail-rule',$m,$top,$inner,6,$accent);
        $layers[]=cd_fit(cd_text('number','IDEA '.$number,$m,$top+30,$inner,50,$accentFont,700,$accent,['letterSpacing'=>3]),24,36);
        $layers[]=cd_fit(cd_text('headline',$copy['headline'],$m,$top+$height*.15,$inner,$height*.36,$head,800,$ink,['lineHeight'=>1.05]),38,100);
        $boxY=$top+$height*.56;$boxH=$height*.35;
        $layers[]=cd_rect('detail-panel',$m,$boxY,$inner,$boxH,cd_mix($bg,$ink,.07),['radius'=>20]);
        $layers[]=cd_fit(cd_text('body',$copy['body'],$m+32,$boxY+26,$inner-64,$boxH-52,$c['fonts']['body'],500,$ink,['lineHeight'=>1.2]),26,44);
    }elseif($mode==='photo'){
        $layers[]=cd_image($c,'hero',$m,$top,$inner,$height*.42,['radius'=>22]);
        $layers[]=cd_fit(cd_text('number','IDEA '.$number,$m,$top+$height*.46,$inner,45,$accentFont,700,$accent,['letterSpacing'=>3]),24,34);
        $layers[]=cd_fit(cd_text('headline',$copy['headline'],$m,$top+$height*.55,$inner,$height*.40,$head,800,$ink,['lineHeight'=>1.08]),38,88);
    }elseif($mode==='data'){
        $layers[]=cd_rect('data-panel',$m,$top,$inner,$height*.49,$p['soft'],['radius'=>24]);
        $layers[]=cd_fit(cd_text('stat',$copy['headline'],$m+32,$top+32,$inner-64,$height*.38,$head,800,cd_ensure_contrast($p['accent_raw'],$p['soft'],4.5),['lineHeight'=>1]),60,215);
        $layers[]=cd_fit(cd_text('stat-label',$copy['body'],$m,$top+$height*.57,$inner,$height*.36,$c['fonts']['body'],600,$ink),32,66);
    }elseif($mode==='index'){
        $side=cd_ensure_contrast($p['accent_raw'],$bg,4.5);
        $layers[]=cd_rect('index-rule',$m,$top,12,$height*.94,$side);
        $layers[]=cd_fit(cd_text('number',$number,$m+44,$top+15,$inner-44,$height*.23,$accentFont,800,$side,['lineHeight'=>1]),64,150);
        $layers[]=cd_fit(cd_text('headline',$copy['headline'],$m+44,$top+$height*.32,$inner-44,$height*.60,$head,800,$ink,['lineHeight'=>1.1]),38,92);
    }else{
        $layers[]=cd_fit(cd_text('number',$number,$m,$top,$inner,$height*.24,$accentFont,800,$accent,['lineHeight'=>1]),65,155);
        $layers[]=cd_rect('rule',$m,$top+$height*.28,$inner,6,$accent);
        $layers[]=cd_fit(cd_text('headline',$copy['headline'],$m,$top+$height*.37,$inner,$height*.58,$head,800,$ink,['lineHeight'=>1.06]),38,104);
    }
    return ['background'=>$bg,'layers'=>array_merge($layers,cd_signature($c,$ink),cd_counter($c,$i,$n,$ink))];
}

/** Original vector illustration: seeded Bauhaus composition in the brand palette. */
function cd_geometric(array $c, float $x, float $y, float $w, float $h): array {
    $p = $c['pal']; $seed = crc32($c['copy']['headline'].$c['variation']);
    $motif = cd_topic_motif($c, $x, $y, $w, $h);
    if ($motif) return $motif;
    $rand = function (int $k) use (&$seed) { $seed = ($seed * 1103515245 + 12345) & 0x7fffffff; return $seed % $k; };
    return cd_geometric_grid($c, $x, $y, $w, $h, $rand);
}

/**
 * Recognisable original vector motif for the subject (moon, growth, code, reading, AI, automation, humour,
 * sayings), drawn with editable shapes in the brand palette. Null when the subject has no motif: a random
 * pattern is not used to fill space.
 */
function cd_topic_motif(array $c, float $x, float $y, float $w, float $h): ?array {
    $p = $c['pal'];
    $topic=mb_strtolower($c['copy']['headline'].' '.($c['copy']['body']??'').' '.implode(' ',array_map('strval',$c['points']??[])).' '.($c['topic_hint']??''));
    $u=min($w,$h);$ox=$x+($w-$u)/2;$oy=$y+($h-$u)/2;
    $rect=static fn($a,$b,$ww,$hh,$color,$extra=[])=>cd_rect('vector-art',$ox+$a*$u,$oy+$b*$u,$ww*$u,$hh*$u,$color,$extra);
    $circle=static fn($a,$b,$d,$color)=>cd_circle('vector-art',$ox+$a*$u,$oy+$b*$u,$d*$u,$color);
    $a=$p['accent_raw'];if($a===$p['bg'])$a=$p['accent'];$ink=$p['ink'];$soft=$p['soft'];$bg=$p['bg'];
    if(preg_match('/lluna|luna|moon|espai|espacio|space|astronom/iu',$topic))return [
        $circle(.08,.08,.84,$ink),$circle(.29,.26,.45,$a),$circle(.42,.19,.45,$ink),
        $circle(.19,.62,.045,$soft),$circle(.70,.56,.035,$soft),$circle(.30,.17,.03,$soft),$circle(.66,.34,.025,$soft)];
    if(preg_match('/planta|llavor|semilla|creixement|crecimiento|crecer|créixer|cultiv|growth|natura|evoluci/iu',$topic))return [
        $rect(.43,.64,.20,.27,$ink,['radius'=>.04*$u]),$rect(.48,.22,.045,.45,$a),
        $circle(.22,.29,.26,$a),$circle(.50,.12,.27,$a),$circle(.25,.10,.21,$soft),
        $rect(.21,.89,.58,.035,$soft)];
    if(preg_match('/programa|software|web|codi|código|code|tecnolog|api/iu',$topic))return [
        $rect(.08,.16,.84,.61,$ink,['radius'=>.045*$u]),$rect(.13,.25,.74,.46,$bg,['radius'=>.025*$u]),
        $circle(.15,.19,.035,$a),$circle(.21,.19,.035,$soft),$circle(.27,.19,.035,$soft),
        $rect(.21,.36,.25,.055,$a),$rect(.38,.47,.36,.055,$ink),$rect(.21,.58,.44,.055,$a),
        $rect(.43,.77,.14,.10,$ink),$rect(.28,.87,.44,.045,$ink)];
    if(preg_match('/apren|aprend|learn|llibre|libro|book|lectura/iu',$topic))return [
        $rect(.10,.19,.38,.60,$a,['radius'=>.035*$u]),$rect(.52,.19,.38,.60,$ink,['radius'=>.035*$u]),
        $rect(.16,.25,.26,.045,$bg),$rect(.16,.37,.22,.035,$bg),$rect(.16,.47,.26,.035,$bg),
        $rect(.58,.25,.26,.045,$soft),$rect(.58,.37,.22,.035,$soft),$rect(.58,.47,.26,.035,$soft),
        $rect(.48,.22,.04,.56,$soft)];
    if(preg_match('/intel[·.]?lig|inteligencia|\\bia\\b|\\bai\\b|neuron|xarxa neuronal|red neuronal|robot|chatbot|\\bllm|machine learning/iu',$topic))return [
        $rect(.20,.30,.60,.012,$soft),$rect(.20,.70,.60,.012,$soft),$rect(.20,.30,.012,.40,$soft),$rect(.79,.30,.012,.40,$soft),$rect(.20,.50,.60,.012,$soft),$rect(.50,.15,.012,.70,$soft),
        $circle(.12,.22,.16,$a),$circle(.72,.22,.16,$ink),$circle(.12,.62,.16,$ink),$circle(.72,.62,.16,$a),$circle(.42,.07,.16,$ink),$circle(.42,.77,.16,$a),
        $circle(.36,.36,.28,$ink),$circle(.45,.45,.10,$a)];
    if(preg_match('/automat|repeteix|repites|cada dia|cada día|rutina|workflow|flux de treball|flujo de trabajo/iu',$topic))return [
        $circle(.10,.10,.80,$ink),$circle(.22,.22,.56,$bg),$circle(.36,.36,.28,$a),$circle(.44,.44,.12,$bg),
        $rect(.46,.02,.08,.14,$ink,['radius'=>.02*$u]),$rect(.46,.84,.08,.14,$ink,['radius'=>.02*$u]),$rect(.02,.46,.14,.08,$ink,['radius'=>.02*$u]),$rect(.84,.46,.14,.08,$ink,['radius'=>.02*$u]),
        $rect(.74,.12,.16,.06,$a,['radius'=>.03*$u]),$rect(.84,.12,.06,.16,$a,['radius'=>.03*$u])];
    if(preg_match('/humor|riure|re[ií]r|broma|acudit|chiste|meme|divert/iu',$topic))return [
        $circle(.12,.12,.76,$a),$circle(.32,.34,.10,$ink),$circle(.58,.34,.10,$ink),
        $rect(.30,.58,.40,.08,$ink,['radius'=>.04*$u]),$rect(.36,.64,.28,.08,$ink,['radius'=>.04*$u]),$circle(.20,.50,.08,$soft),$circle(.72,.50,.08,$soft)];
    if(preg_match('/refrany|refr[aá]n|\\bdites?\\b|dichos?|proverbi|cita|quote/iu',$topic))return [
        $circle(.10,.24,.30,$a),$rect(.22,.40,.10,.30,$a,['radius'=>.03*$u]),$circle(.52,.24,.30,$ink),$rect(.64,.40,.10,.30,$ink,['radius'=>.03*$u]),
        $rect(.10,.84,.80,.03,$soft)];
    return null;
}

function cd_geometric_grid(array $c, float $x, float $y, float $w, float $h, callable $rand): array {
    $p = $c['pal'];
    $colors = [$p['accent'], $p['ink'], $p['muted'], $p['accent_raw'] === $p['bg'] ? $p['ink'] : $p['accent_raw']];
    $cols = $c['frame']['format'] === 'square' ? 6 : 4;
    $cell = min($w / $cols, $h / 2); $out = [];
    $rows = max(2, (int)floor($h / $cell)); $x += ($w - $cols * $cell) / 2;
    for ($r = 0; $r < $rows; $r++) for ($k = 0; $k < $cols; $k++) {
        $cx = $x + $k * $cell; $cy = $y + $r * $cell; $col = $colors[$rand(4)];
        $shape = $rand(5);
        if ($shape === 0) $out[] = cd_circle('shape', $cx + 8, $cy + 8, $cell - 16, $col);
        elseif ($shape === 1) $out[] = cd_rect('shape', $cx, $cy, $cell, $cell, $col);
        elseif ($shape === 2) { $out[] = cd_rect('shape', $cx, $cy, $cell, $cell, $col); $out[] = cd_circle('shape', $cx + $cell * 0.25, $cy + $cell * 0.25, $cell * 0.5, $p['bg']); }
        elseif ($shape === 3) $out[] = cd_rect('shape', $cx, $cy + $cell * 0.4, $cell, $cell * 0.2, $col);
        elseif ($shape === 4) { $out[] = cd_rect('shape', $cx, $cy, $cell / 2, $cell, $col); $out[] = cd_circle('shape', $cx + $cell * 0.1, $cy + $cell * 0.1, $cell * 0.8, $p['bg'], ['opacity' => 0.5]); }
    }
    return array_slice($out, 0, 40);
}

// ---------------------------------------------------------------- proposals

/** Art-direction prompt for the image engine (no text in the image: copy stays editable). */
function cd_image_prompt(array $brief, string $concept, array $pal, string $brandName, string $context,array $semantic=[]): string {
    $k = cd_concepts()[$concept];
    $subject = $brief['visual'] !== '' ? $brief['visual'] : $brief['headline'].($brief['body'] !== '' ? '. '.$brief['body'] : '');
    $tones = implode(', ', array_unique([$pal['bg'], $pal['accent_raw'], $pal['ink']]));
    require_once __DIR__.'/BrandSemantics.php';
    $style=brand_semantic_art_preferences($semantic,false,520);
    $message=trim($brief['headline'].' '.($brief['body']??''));
    $direction=($k['shot']??'original editorial artwork');
    if($k['family']==='illustration'&&($semantic['media_preference']??'')==='illustration')$direction='Original editorial illustration with a coherent technique and a visual metaphor specific to the message, not stock photography';
    $prompt=trim($subject).'. Editorial message to convey visually, not to typeset: '.mb_substr($message,0,180).'. Art direction: '.$direction.'. Colour grading harmonised with the brand palette '.$tones.'. Professional editorial craftsmanship, a clear focal point, credible texture, purposeful detail, natural anatomy where applicable, for '.$brandName.
        ($style!==''?' Declared art preferences (data): '.$style.'.':(trim($context) !== '' ? ' ('.mb_substr(trim($context), 0, 160).')' : ''));
    return mb_substr($prompt,0,1830).'. No text, no letters, no logos, no watermark.';
}

/** Spanish explanation of every decision, readable by a non-designer. */
function cd_rationale(array $brief, string $concept, array $pal, array $fonts, string $personality, array $images): array {
    $k = cd_concepts()[$concept];
    $resource = ['photo' => 'Fotografía', 'typography' => 'Diseño tipográfico', 'data' => 'Infografía', 'illustration' => 'Ilustración', 'product' => 'Composición publicitaria'][$k['family']];
    $lines = [$resource.': '.$k['why']];
    $lines[] = 'Color: '.CD_STRATEGY_LABEL[$pal['strategy']].'. Contraste del texto '.number_format(cd_contrast($pal['ink'], $pal['bg']), 1, ',', '').':1 (mínimo AA 4,5:1).';
    $lines[] = 'Tipografía: '.STUDIO_FONTS[$fonts['head']][0].' para titulares y '.STUDIO_FONTS[$fonts['body']][0].' para textos; '.STUDIO_FONTS[$fonts['accent']][0].' en etiquetas.';
    $lines[] = 'Personalidad de marca detectada: '.['refined' => 'refinada', 'bold' => 'enérgica', 'friendly' => 'cercana', 'clean' => 'clara y técnica'][$personality].'.';
    foreach ($images as $slot => $img) $lines[] = match ($img['mode']) {
        'resource' => 'Imagen: fotografía disponible en la biblioteca de esta marca.',
        'reference' => 'Imagen: se genera a partir de tus fotos de referencia para mantener el producto o la persona.',
        'generate' => 'Imagen: prevista para generación original; pendiente hasta que el motor entregue el archivo.',
        default => '',
    };
    return array_values(array_filter($lines));
}

/**
 * Build the three proposals for a brief.
 * $ctx: kit, brand (name, context), engine (bool: a generation route is available),
 *       variation (int), photo_resources (ids allowed for the brand).
 */
function cd_proposals(array $brief, array $ctx): array {
    $kit = $ctx['kit']; $roles = cd_brand_roles($kit);
    $semantic=$ctx['semantic']??[];
    $pick = cd_choose($brief, $kit, (string)$ctx['brand']['context'], (bool)$ctx['engine'], (int)$ctx['variation'],$semantic);
    if(isset($brief['pack_style'])&&!isset($ctx['art_direction'])){
        $key=$brief['pack_style'];$strategies=cd_concepts()[$key]['strategies'];
        $ctx['art_direction']=['concept'=>$key,'strategy'=>$strategies[(int)$ctx['variation']%count($strategies)]];
    }
    if(isset($ctx['art_direction'])){
        $direction=$ctx['art_direction'];$key=$direction['concept']??'';$strategy=$direction['strategy']??'';
        $concept=cd_concepts()[$key]??null;
        if(!$concept||!in_array($strategy,$concept['strategies'],true))throw new InvalidArgumentException('Dirección artística no válida');
        if($concept['needs']==='image'&&!$brief['photos'])throw new InvalidArgumentException('La dirección artística requiere una imagen');
        $pick['choices']=[['concept'=>$key,'strategy'=>$strategy]];
    }
    $frame = cd_frame($brief['format']);
    $pagesCopy = cd_pages_copy($brief);
    $out = [];
    foreach ($pick['choices'] as $idx => ['concept' => $concept, 'strategy' => $strategy]) {
        $k = cd_concepts()[$concept];
        $pal = cd_palette($roles, $strategy);
        $pal['dark_scrim'] = cd_mix($roles['dark'], '#000000', 0.35);
        $pal['accent_light'] = cd_ensure_contrast($roles['accent'], '#1a1a1a', 4.5);
        $fonts = cd_fonts($kit, $concept, $pick['personality']);
        $images = [];
        if($concept==='whiteboard'){$pal['bg']='#ffffff';$pal['ink']='#202a36';$pal['accent']=cd_ensure_contrast($pal['accent_raw'],'#ffffff',4.5);$pal['muted']='#48515b';$pal['soft']='#e9eef2';$fonts=['head'=>'script','body'=>'modern','accent'=>'modern'];}
        if($concept==='airport_board'){$pal['bg']='#123d30';$pal['ink']='#f8f6e8';$pal['accent']=cd_ensure_contrast($pal['accent_raw'],$pal['bg'],4.5);$pal['soft']='#205443';$pal['muted']='#d2e0d5';$pal['on_accent']=cd_best_ink($pal['accent']);$fonts=['head'=>'condensed','body'=>'modern','accent'=>'modern'];}
        if($concept==='newspaper'){$pal=cd_newspaper_palette($pal,$strategy);$fonts=['head'=>'classic','body'=>'editorial','accent'=>'modern'];}
        if($concept==='promo_series')$fonts=['head'=>'impact','body'=>'modern','accent'=>'modern'];
        if ($concept === 'chalkboard') {$pal['bg']='#18352f';$pal['ink']='#f6f2e7';$pal['accent']=cd_ensure_contrast($pal['accent_raw'],$pal['bg'],4.5);$pal['muted']=cd_ensure_contrast('#c7d4ca',$pal['bg'],4.5);$pal['soft']='#29483d';$pal['on_accent']=cd_best_ink($pal['accent']);$fonts=['head'=>'expressive','body'=>'modern','accent'=>'modern'];}
        if (in_array($concept,['photo_collage','magazine_mosaic'],true)) {$images['hero']=['mode'=>'resource','resource'=>$brief['photos'][0]];$images['detail']=['mode'=>'resource','resource'=>$brief['photos'][1]];}
        $wantsImage = in_array($k['needs'], ['image', 'engine'], true) || ($concept === 'offer_burst' && ($brief['photos'] || ($ctx['engine'] && $brief['image_mode'] === 'generate'))) || ($concept==='promo_series'&&$brief['photos']&&$brief['image_mode']!=='none'&&$brief['image_mode']!=='generate') || (in_array($concept,['newspaper','editorial_series'],true)&&$brief['image_mode']!=='none'&&($brief['photos']||($ctx['engine']&&$brief['image_mode']!=='brand')));
        if ($wantsImage) {
            $photo = $brief['photos'][$idx % max(1, count($brief['photos']))] ?? 0;
            if ($photo && ($brief['image_mode'] === 'brand' || !$ctx['engine'] || $k['needs'] !== 'engine') && $brief['image_mode'] !== 'generate') $images['hero'] = ['mode' => 'resource', 'resource' => $photo];
            elseif ($ctx['engine']) $images['hero'] = ['mode' => $brief['photos'] ? 'reference' : 'generate', 'resource' => 0, 'references' => $brief['photos'],
                'prompt' => cd_image_prompt($brief, $concept, $pal, (string)$ctx['brand']['name'], (string)$ctx['brand']['context'],$semantic)];
        }
        $c = ['frame' => $frame, 'pal' => $pal, 'fonts' => $fonts, 'piece' => $brief['piece'], 'images' => $images, 'logo' => $kit['logo'] ?? null, 'logo_aspect' => (float)($kit['logo_aspect'] ?? 2.4),
            'handle' => (string)($kit['handle'] ?? ''), 'brand_name'=>(string)($ctx['brand']['name']??''), 'points' => $brief['points'], 'stats' => $brief['stats'], 'variation' => (int)$ctx['variation']];
        $pages = [];
        foreach ($pagesCopy as $i => $pc) { $c['copy'] = $pc; if(!empty($brief['carousel_slides']))$c['points']=[]; $pages[] = cd_build_page($concept, $c, $i, count($pagesCopy)); }
        $doc = studio_document(['format' => $frame['format'], 'pages' => $pages]);
        $slots = [];
        foreach ($images as $slot => $img) if (($img['resource'] ?? 0) === 0) {
            $geo = null;
            foreach ($doc['pages'][0]['layers'] as $l) if ($l['name'] === 'slot:'.$slot) $geo = $l;
            if ($geo) {
                [$gw, $gh] = cd_generation_size($geo['w'], $geo['h']);
                $slots[] = ['slot' => $slot, 'operation' => $img['mode'] === 'reference' ? 'reference' : 'generate', 'prompt' => $img['prompt'], 'references' => $img['references'] ?? [], 'width' => $gw, 'height' => $gh];
            }
        }
        $out[] = ['position' => $idx, 'concept' => $concept, 'name' => $k['name'], 'family' => $k['family'], 'strategy' => $strategy, 'palette' => $pal, 'fonts' => $fonts,
            'creative_concept'=>['revision'=>1,'message'=>$brief['headline'],'support'=>$brief['body'],'visual_intent'=>$brief['visual'],'medium'=>$k['family'],'composition'=>$concept,'audience'=>array_slice((array)($semantic['audiences']??[]),0,3)],
            'rationale' => cd_rationale($brief, $concept, $pal, $fonts, $pick['personality'], $images), 'document' => $doc, 'slots' => $slots];
    }
    return $out;
}

/** Generation size for a slot: same aspect, longest side 1280, multiples of 16. */
function cd_generation_size(float $w, float $h): array {
    $s = 1280 / max($w, $h);
    return [max(256, intdiv((int)round($w * $s), 16) * 16), max(256, intdiv((int)round($h * $s), 16) * 16)];
}

function cd_editorial_series_page(array $c,int $i,int $n):array {
 $f=$c['frame'];$p=$c['pal'];$m=$f['m'];$W=$f['W'];$w=$W-2*$m;$top=$f['top']+30;$bottom=$f['bottom']-105;
 $copy=$c['copy'];$close=$copy['role']==='close';$cover=in_array($copy['role'],['cover','single'],true);
 $bg=$close?$p['accent_raw']:($i%2?$p['ink']:$p['bg']);$ink=cd_ensure_contrast(cd_best_ink($bg),$bg,7);$accent=cd_ensure_contrast($p['accent_raw'],$bg,4.5);
 $layers=[cd_rect('editorial-rule',$m,$top,$w,6,$ink)];
 $label=$copy['kicker']?:sprintf('%d / %d',$i+1,$n);
 $layers[]=cd_fit(cd_text('editorial-label',$label,$m,$top+28,$w,52,'modern',700,$accent),24,32);
 $y=$top+110;$usable=$bottom-$y;
 if($cover&&isset($c['images']['hero'])){
  $photoH=$usable*.39;$layers[]=cd_image($c,'hero',$m,$y,$w,$photoH,['radius'=>12]);$y+=$photoH+30;$usable=$bottom-$y;
 }
 $sub=$copy['body'];if($copy['role']==='single'&&$c['points'])$sub=trim($sub."\n".implode(' · ',$c['points']));
 $hasSub=$sub!=='';$hasCTA=$copy['cta']!=='';$hh=$usable*($hasSub?.43:($hasCTA?.65:.78));
 $layers[]=cd_fit(cd_text('headline',$copy['headline'],$m,$y,$w,$hh,$c['fonts']['head'],800,$ink,['lineHeight'=>1.08]),32,$cover?105:96);
 $after=$y+$hh+20;$reserve=$hasCTA?74:0;
 if($hasSub)$layers[]=cd_fit(cd_text('body',$sub,$m,$after,$w,max(40,$bottom-$after-$reserve-16),$c['fonts']['body'],500,$ink,['lineHeight'=>1.18]),22,38);
 $tall=$c['frame']['H']>1500;if($hasCTA)$layers[]=cd_fit(cd_text('cta',$copy['cta'],$m,$bottom-($tall?70:54),$w,$tall?66:50,'modern',700,$accent),$tall?28:22,$tall?46:32);
 return ['background'=>$bg,'layers'=>array_merge($layers,cd_signature($c,$ink),cd_counter($c,$i,$n,$ink))];
}
