<?php
declare(strict_types=1);
require_once __DIR__.'/DesignRender.php';
require_once __DIR__.'/CreativeDirector.php';
require_once __DIR__.'/DesignQuality.php';
require_once __DIR__.'/BrandVisualSystem.php';
require_once __DIR__.'/NetworkProfiles.php';

/**
 * Composition engine: builds layered, editable compositions from a message, an optional
 * photograph, the brand's visual system and the destination network, instead of laying two
 * lines of text over a background.
 *
 * 1. photo_focus() reads the photograph: where the subject is and where it is calm.
 * 2. composition_candidates() builds one document per suitable family, in the native frame
 *    and safe area of the network, with crops aimed at the subject.
 * 3. composition_review() measures each real render: errors, subject kept visible, headline
 *    presence, empty space. composition_choose() keeps the best one, weighing the brand's
 *    system, what its team kept or discarded, and what it has published recently.
 * Deterministic for the same inputs. No model and no external call.
 */

/** Interface-free area per network and format, in canvas pixels of DESIGN_FORMATS. `rail`: right column of controls. */
function composition_frame(string $network, string $format, bool $video = false): array
{
    [$W, $H] = DESIGN_FORMATS[$format];
    $f = ['network' => $network, 'format' => $format, 'W' => $W, 'H' => $H, 'm' => 76, 'top' => 76, 'bottom' => $H - 76, 'rail' => 0, 'rail_from' => $H];
    if ($format === 'story') {
        $f = array_merge($f, studio_network_safe_area($network, $video));
    }
    return $f;
}

/** Families suited to each network's reading context; a multiplier, never a prohibition of brand identity. */
const COMPOSITION_NETWORK_FIT = [
    'instagram' => ['shape_window' => 1.15, 'collage' => 1.15, 'bleed_shape' => 1.1, 'duotone_poster' => 1.1],
    'facebook' => ['note_card' => 1.35, 'immersive' => 1.1, 'inset_echo' => 1.1, 'glyph_poster' => 1.15],
    'linkedin' => ['magazine' => 1.45, 'strips' => 1.2, 'slant_split' => 1.15, 'type_monument' => 1.2, 'collage' => 0.55, 'note_card' => 0.6, 'bleed_shape' => 0.85],
    'tiktok' => ['immersive' => 1.4, 'duotone_poster' => 1.25, 'bleed_shape' => 1.15, 'type_monument' => 1.2, 'magazine' => 0.6],
];

// ---------------------------------------------------------------- reading the photograph

/**
 * Coarse map of where the subject is: colour distance to the border and to the whole, local detail and a mild
 * centre prior. It is not object recognition; it is enough to aim crops and to keep type off the subject.
 * @return array{cols:int,rows:int,map:list<list<float>>,lum:list<list<float>>,x:float,y:float,aspect:float,w:int,h:int,spread:float}
 */
function photo_focus(string $path): array
{
    static $cache = [];
    $key = $path.'|'.@filemtime($path).'|'.@filesize($path);
    if (isset($cache[$key])) return $cache[$key];
    $src = @imagecreatefromstring((string)file_get_contents($path));
    if (!$src) throw new RuntimeException('No se pudo leer la fotografía');
    $w = imagesx($src); $h = imagesy($src); $cols = 24; $rows = max(8, min(48, (int)round(24 * $h / $w)));
    $n = 4; $im = imagecreatetruecolor($cols * $n, $rows * $n);
    imagecopyresampled($im, $src, 0, 0, 0, 0, $cols * $n, $rows * $n, $w, $h); imagedestroy($src);
    $px = []; $mean = $edgeMean = [0.0, 0.0, 0.0]; $edgeN = 0;
    for ($y = 0; $y < $rows * $n; $y++) for ($x = 0; $x < $cols * $n; $x++) {
        $c = imagecolorat($im, $x, $y); $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
        // Opponent space: lightness, red-green, yellow-blue.
        $p = [(.299 * $r + .587 * $g + .114 * $b), ($r - $g) * .9, (($r + $g) / 2 - $b) * .7]; $px[$y][$x] = $p;
        $border = $x < $n || $y < $n || $x >= ($cols - 1) * $n || $y >= ($rows - 1) * $n;
        foreach ($p as $k => $v) { $mean[$k] += $v; if ($border) $edgeMean[$k] += $v; } if ($border) $edgeN++;
    }
    imagedestroy($im);
    $total = $cols * $rows * $n * $n; foreach ([0, 1, 2] as $k) { $mean[$k] /= $total; $edgeMean[$k] /= max(1, $edgeN); }
    $map = $lum = []; $max = 1e-6;
    for ($j = 0; $j < $rows; $j++) for ($i = 0; $i < $cols; $i++) {
        $avg = [0.0, 0.0, 0.0]; $detail = 0.0;
        for ($y = $j * $n; $y < ($j + 1) * $n; $y++) for ($x = $i * $n; $x < ($i + 1) * $n; $x++) {
            $p = $px[$y][$x]; foreach ($p as $k => $v) $avg[$k] += $v / ($n * $n);
            $detail += abs($p[0] - ($px[$y][$x + 1][0] ?? $p[0])) + abs($p[0] - ($px[$y + 1][$x][0] ?? $p[0]));
        }
        $far = static fn(array $a, array $b): float => sqrt(($a[0] - $b[0]) ** 2 * .5 + ($a[1] - $b[1]) ** 2 + ($a[2] - $b[2]) ** 2);
        $u = ($i + .5) / $cols - .5; $v = ($j + .5) / $rows - .5;
        $s = ($far($avg, $mean) + 1.2 * $far($avg, $edgeMean) + 1.1 * $detail / ($n * $n)) * exp(-1.8 * ($u * $u + $v * $v));
        $map[$j][$i] = $s; $lum[$j][$i] = $avg[0] / 255; $max = max($max, $s);
    }
    $sum = $sx = $sy = 0.0;
    for ($j = 0; $j < $rows; $j++) for ($i = 0; $i < $cols; $i++) {
        $s = max(0.0, $map[$j][$i] / $max - .25) / .75; $map[$j][$i] = $s; $e = $s * $s; $sum += $e; $sx += $e * ($i + .5) / $cols; $sy += $e * ($j + .5) / $rows;
    }
    $cx = $sum > 0 ? $sx / $sum : .5; $cy = $sum > 0 ? $sy / $sum : .5; $spread = 0.0;
    for ($j = 0; $j < $rows; $j++) for ($i = 0; $i < $cols; $i++) $spread += $map[$j][$i] ** 2 * ((($i + .5) / $cols - $cx) ** 2 + (($j + .5) / $rows - $cy) ** 2);
    if (count($cache) > 8) $cache = [];
    return $cache[$key] = ['cols' => $cols, 'rows' => $rows, 'map' => $map, 'lum' => $lum, 'x' => $cx, 'y' => $cy, 'aspect' => $w / $h, 'w' => $w, 'h' => $h, 'spread' => $sum > 0 ? sqrt($spread / $sum) : .3];
}

/** focusX/focusY that place the subject at the given point (0–1) of a cover box, as far as the crop allows. */
function photo_aim(array $photo, float $w, float $h, float $atX = .5, float $atY = .5): array
{
    $scale = max($w / $photo['aspect'], $h) ; // drawn height of the cover crop when the photo is 'aspect' wide
    $dh = max($h, $w / $photo['aspect']); $dw = $dh * $photo['aspect'];
    $fx = abs($w - $dw) < 1 ? .5 : ($atX * $w - $photo['x'] * $dw) / ($w - $dw);
    $fy = abs($h - $dh) < 1 ? .5 : ($atY * $h - $photo['y'] * $dh) / ($h - $dh);
    return ['focusX' => round(max(0, min(1, $fx)), 4), 'focusY' => round(max(0, min(1, $fy)), 4)];
}

/** Mean subject weight, unevenness and luminance of a page zone covered by an image layer. */
function photo_zone(array $photo, array $layer, array $box): array
{
    $dh = max($layer['h'], $layer['w'] / $photo['aspect']); $dw = $dh * $photo['aspect'];
    $ox = $layer['x'] + ($layer['w'] - $dw) * $layer['focusX']; $oy = $layer['y'] + ($layer['h'] - $dh) * $layer['focusY'];
    $s = []; $l = [];
    for ($j = 0; $j < 10; $j++) for ($i = 0; $i < 12; $i++) {
        $x = $box[0] + ($i + .5) * $box[2] / 12; $y = $box[1] + ($j + .5) * $box[3] / 10;
        $c = (int)floor(($x - $ox) / $dw * $photo['cols']); $r = (int)floor(($y - $oy) / $dh * $photo['rows']);
        if (!isset($photo['map'][$r][$c])) continue;
        $s[] = $photo['map'][$r][$c]; $l[] = $photo['lum'][$r][$c];
    }
    if (!$s) return ['subject' => 0.0, 'lum' => .5, 'uneven' => 0.0];
    $m = array_sum($l) / count($l); $v = 0.0; foreach ($l as $x) $v += ($x - $m) ** 2;
    return ['subject' => array_sum($s) / count($s), 'lum' => $m, 'uneven' => sqrt($v / count($l))];
}

// ---------------------------------------------------------------- type

/** The words worth stressing in a headline: a figure with its noun, a quoted phrase, or the closing idea. */
function headline_emphasis(string $title): string
{
    $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
    if (preg_match('/[«“"]([^»”"]{3,40})[»”"]/u', $title, $m)) return $m[1];
    if (preg_match('/\b\d+(?:[.,]\d+)?\s?(?:%|€|\p{L}{3,})/u', $title, $m)) return $m[0];
    $clean = rtrim($title, '.!?…');
    if (preg_match('/[:;,—–-]\s+(.{4,34})$/u', $clean, $m) && count(explode(' ', $m[1])) <= 5) return $m[1];
    $words = explode(' ', $clean); if (count($words) < 3) return '';
    $stop = '/^(?:el|la|los|las|els|les|un|una|uns|unes|unos|unas|de|del|dels|al|als|a|en|amb|con|por|per|para|i|y|e|o|u|que|què|qué|no|se|es|és|the|of|to|in|and|or|for|with|is|it|your|tu|tus|teu|teva|su|sus|seu|seva|mi|más|més|lo|le|et|te|igual|así|així|hoy|avui)$/iu';
    $take = [array_pop($words)];
    while ($words && count($take) < 3 && (preg_match($stop, $take[0]) || mb_strlen(implode(' ', $take)) < 6)) array_unshift($take, array_pop($words));
    return mb_strlen(implode(' ', $take)) >= 4 ? implode(' ', $take).mb_substr($title, mb_strlen($clean)) : '';
}

/** A sign the headline itself suggests (question, figure, quotation); empty when there is none. */
function headline_glyph(string $title): string
{
    if (preg_match('/^\D{0,24}\b(\d{1,3}\s?%?)/u', $title, $m)) return str_replace(' ', '', $m[1]);
    if (str_contains($title, '?')) return '?';
    return preg_match('/[«“"]/u', $title) ? '“' : '';
}

/** Narrowest measure that keeps the same number of lines: no lonely word on the last line. */
function type_balance(array $l): array
{
    $lines = count(DesignRenderer::textBlock($l)['lines']); if ($lines < 2) return $l;
    $lo = $l['w'] * .5; $hi = $full = $l['w'];
    for ($i = 0; $i < 9; $i++) { $l['w'] = ($lo + $hi) / 2; $b = DesignRenderer::textBlock($l); if (count($b['lines']) > $lines || $b['widest'] > $l['w']) $lo = $l['w']; else $hi = $l['w']; }
    $l['w'] = min($full, ceil($hi * 1.025) + 4); // slack: browser and server metrics differ by a hair
    if (($l['align'] ?? 'left') === 'center') $l['x'] += ($full - $l['w']) / 2; elseif (($l['align'] ?? 'left') === 'right') $l['x'] += $full - $l['w'];
    return $l;
}

/**
 * Headline, optional kicker and body as one block inside a box, anchored to its top or bottom.
 * @return array{layers:list<array>,x:float,y:float,w:float,h:float}
 */
function type_block(array $c, array $box, array $o = []): array
{
    [$x, $y, $w, $h] = $box; $d = $c['dna']; $pal = $o['pal'] ?? $c['pal'];
    $align = $o['align'] ?? 'left'; $ink = $o['ink'] ?? $pal['ink']; $upper = $d['uppercase'] && mb_strlen($c['title']) <= 42;
    $max = (int)round(($o['max'] ?? .125) * $c['frame']['W'] * (mb_strlen($c['title']) > 44 ? .84 : 1)); $bodySize = $o['body'] ?? ($c['frame']['format'] === 'story' ? 44 : 40);
    if ($d['accessible']) $bodySize = (int)round($bodySize * 1.12);
    $showBody = $c['body'] !== '' && ($o['body_on'] ?? true); $gap = $bodySize * .75; $bodyInk = $o['body_ink'] ?? $ink; $kicker = ($o['kicker_on'] ?? true) ? $c['kicker'] : '';
    $kickerH = $kicker !== '' ? 30 * 1.25 + $gap * .8 : 0;
    $body = null; $bodyH = 0;
    if ($showBody) {
        $body = cd_text('editorial-body', $c['body'], $x, 0, min($w, $o['measure'] ?? $w), 10, $c['fonts']['body'], 400, $bodyInk, ['lineHeight' => 1.32, 'align' => $align, 'size' => $bodySize]);
        $body['h'] = ceil(DesignRenderer::textBlock($body)['height']); $body = type_balance($body); $bodyH = $body['h'] + $gap;
    }
    $style = $o['highlight'] ?? $d['highlight']; $on = $o['on'] ?? $pal['bg']; $accent = $o['accent'] ?? $pal['accent_raw'];
    $mark = headline_emphasis($c['title']);
    // A marker is a block of colour under the same ink, so ink and marker must contrast; otherwise colour the words.
    if ($style === 'marker' && cd_contrast($ink, $accent) < 4.5) $style = 'color';
    $head = cd_text('headline', $c['title'], $x, 0, $w, max(80, $h - $bodyH - $kickerH), $c['fonts']['head'], $o['weight'] ?? 800, $ink, ['lineHeight' => in_array($c['fonts']['head'], ['impact', 'condensed'], true) ? 1.08 : 1.02, 'align' => $align, 'uppercase' => $upper,
        'highlight' => $mark, 'highlightStyle' => $mark !== '' ? $style : '', 'highlightColor' => $mark !== '' ? ($style === 'color' ? cd_ensure_contrast($accent, $on, 3.2) : $accent) : '']);
    if ($mark === '') unset($head['highlightColor'], $head['highlightStyle']);
    $head['w'] = $w * .97; $head = cd_fit($head, 52, max(56, $max)); $head['w'] = $w; if ($align === 'left') $head = type_balance($head); $head['h'] = ceil(DesignRenderer::textBlock($head)['height']);
    $used = $kickerH + $head['h'] + $bodyH; $top = ($o['anchor'] ?? 'top') === 'bottom' ? $y + $h - $used : $y;
    $layers = []; $cy = $top;
    if ($kicker !== '') { $layers[] = cd_text($c['kicker_name'] ?? 'kicker', $kicker, $x, $cy, $w, 38, $c['fonts']['body'], 600, $o['kicker_ink'] ?? $ink, ['size' => 30, 'align' => $align, 'lineHeight' => 1.2]); $cy += $kickerH; }
    $head['y'] = $cy; $layers[] = $head; $cy += $head['h'] + $gap;
    if ($body) { $body['y'] = $cy; $layers[] = $body; }
    $xs = array_column($layers, 'x'); $widths = array_map(static fn($l) => $l['x'] + $l['w'], $layers);
    return ['layers' => $layers, 'x' => min($xs), 'y' => $top, 'w' => max($widths) - min($xs), 'h' => $used, 'fits' => $used <= $h + 2];
}

/** cd_palette() with a tonal page tinted by the brand accent: mixing a dark primary with white only gives grey. */
function composition_palette(array $roles, string $strategy): array
{
    $pal = cd_palette($roles, $strategy);
    if ($strategy !== 'tonal') return $pal;
    $bg = cd_mix($roles['light'], $roles['accent'], .3); $ink = cd_ensure_contrast($roles['dark'], $bg, 7);
    return ['bg' => $bg, 'ink' => $ink, 'accent_raw' => cd_hsl($roles['primary'])[1] > .2 ? $roles['primary'] : $roles['dark'], 'accent' => cd_ensure_contrast($roles['accent'], $bg, 3), 'soft' => cd_mix($bg, $ink, .12), 'muted' => cd_ensure_contrast(cd_mix($ink, $bg, .25), $bg, 4.5)] + $pal;
}

// ---------------------------------------------------------------- families

function composition_image(array $c, string $name, float $x, float $y, float $w, float $h, array $extra = []): array
{
    $aim = photo_aim($c['photo'], $w, $h, $extra['atX'] ?? .5, $extra['atY'] ?? .5); unset($extra['atX'], $extra['atY']);
    return array_merge(['type' => 'image', 'name' => $name, 'resource' => $c['resource'], 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'fit' => 'cover'], $aim, $extra);
}
function composition_texture(array $c, string $color, float $opacity = .16): array
{
    return $c['dna']['texture'] === '' ? [] : [cd_rect('textura', 0, 0, $c['frame']['W'], $c['frame']['H'], $color, ['texture' => $c['dna']['texture'], 'opacity' => $opacity, 'locked' => true])];
}

/** Full-bleed photograph; type goes to the calmest zone with a directional shade in the picture's own tone. */
function composition_immersive(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $safeW = $W - 2 * $m; $best = null;
    foreach (['bottom', 'top'] as $side) {
        $img = composition_image($c, 'image:original', 0, 0, $W, $H, ['atY' => $side === 'bottom' ? .34 : .68, 'atX' => .5]);
        $h = ($f['bottom'] - $f['top']) * .46; $box = [$m, $side === 'bottom' ? $f['bottom'] - $h : $f['top'], $safeW - ($side === 'bottom' ? $f['rail'] : 0), $h];
        $zone = photo_zone($c['photo'], $img, $box); $cost = $zone['subject'] + .5 * $zone['uneven'] + ($side === 'top' ? .02 : ($H - $f['bottom'] > 500 ? .3 : 0)); // a deep reserve would need half a page of shade
        if ($best === null || $cost < $best[0]) $best = [$cost, $side, $img, $box, $zone];
    }
    [, $side, $img, $box, $zone] = $best;
    $lightText = $zone['lum'] < .72 || $zone['uneven'] > .16; $shade = $lightText ? cd_mix($c['roles']['dark'], '#000000', .35) : $c['roles']['light'];
    $ink = $lightText ? '#ffffff' : cd_ensure_contrast($c['roles']['dark'], $c['roles']['light'], 7); $strength = $lightText ? min(.94, .62 + .5 * $zone['lum'] + .5 * $zone['uneven']) : .9;
    $t = type_block($c, $box, ['anchor' => $side, 'ink' => $ink, 'on' => $shade, 'accent' => $lightText ? cd_ensure_contrast($c['roles']['accent'], $shade, 4.5) : $c['roles']['accent'], 'highlight' => $c['dna']['highlight'] === 'marker' ? 'color' : null] + []);
    $reach = $t['h'] + ($side === 'bottom' ? $H - $f['bottom'] : $f['top']) + 260;
    // Two stacked fades: a wide soft one and a denser one right behind the type.
    $layers = [$img, cd_rect('luz', 0, $side === 'bottom' ? $H - $reach : 0, $W, $reach, $shade, ['fade' => $side === 'bottom' ? 'down' : 'up', 'opacity' => $strength]),
        cd_rect('luz-texto', 0, $side === 'bottom' ? $t['y'] - 170 : 0, $W, $side === 'bottom' ? $H - $t['y'] + 170 : $t['y'] + $t['h'] + 170, $shade, ['fade' => $side === 'bottom' ? 'down' : 'up', 'opacity' => $strength * .8])];
    return ['background' => $shade, 'layers' => array_merge($layers, composition_texture($c, '#ffffff', .1), $t['layers'])];
}

/** The photograph through the brand's own shape, with its echo behind and type set against it. */
function composition_shape_window(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $flip = $c['pick'](2, 'side') === 1; $mask = $c['dna']['shapes'][$c['pick'](count($c['dna']['shapes']), 'shape')];
    if (in_array($mask, ['quarter', 'slantRight'], true)) $mask = 'arch';
    $below = $mask === 'arch' ? true : $c['pick'](3, 'order') > 0;
    $textH = ($f['bottom'] - $f['top']) * .42; $t = type_block($c, [$m, $below ? $f['bottom'] - $textH : $f['top'], $W - 2 * $m - ($below ? $f['rail'] : 0), $textH], ['anchor' => $below ? 'bottom' : 'top', 'max' => .118, 'measure' => $W * .74]);
    $free = $below ? [$f['top'] * .55, $t['y'] - 54] : [$t['y'] + $t['h'] + 54, $H - ($f['format'] === 'story' ? $H - $f['bottom'] : 60) * .6];
    $h = $free[1] - $free[0]; $w = min($W * .84, $h * ($mask === 'arch' ? .86 : 1.12)); if ($mask === 'arch') $w = max($w, $W * .56);
    // The window runs off one edge: tension instead of a centred badge.
    $x = $flip ? -$W * .05 : $W - $w + $W * .05; $shift = $W * .055;
    $layers = array_merge([cd_rect('eco', $x + ($flip ? $shift : -$shift), $free[0] + ($mask === 'arch' ? $shift * .7 : -$shift * .35), $w, $h - ($mask === 'arch' ? $shift * .7 : 0), $c['pal']['accent_raw'], ['mask' => $mask])],
        [composition_image($c, 'image:original', $x, $free[0], $w, $h, ['mask' => $mask, 'depth' => $c['dna']['depth'] * .6])]);
    $side = $flip ? $x + $w + $shift : 0; $room = $flip ? $W - $side : $x - $shift;
    // The leftover column carries a quiet rhythm of dots of the brand, never an empty strip.
    if ($room > 150) $layers[] = cd_rect('trama', $flip ? $side + 40 : 40, $free[0] + $h * .12, min(180, $room - 80), 200, $c['pal']['ink'], ['texture' => 'dots', 'opacity' => .5]);
    return ['background' => $c['pal']['bg'], 'layers' => array_merge(composition_texture($c, $c['pal']['ink'], .1), $layers, $t['layers'])];
}

/** Oversized circular crop leaving the page: scale does the work. */
function composition_bleed_shape(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $right = $c['pick'](2, 'side') === 0; $mask = in_array('blob', $c['dna']['shapes'], true) ? 'blob' : (in_array('pebble', $c['dna']['shapes'], true) ? 'pebble' : 'circle');
    $t = type_block($c, [$m, $f['top'], $W - 2 * $m, ($f['bottom'] - $f['top']) * .5], ['max' => .14, 'measure' => $W * .7]);
    $y = $t['y'] + $t['h'] + 46; $size = max($W * .98, ($H - $y) * 1.12); $x = $right ? $W - $size * .86 : -$size * .14;
    $img = composition_image($c, 'image:original', $x, $y, $size, $size, ['mask' => $mask, 'atX' => $right ? .44 : .56, 'atY' => max(.2, min(.6, ($H - $y) / $size * .5))]);
    $dot = $W * .19; $dx = $right ? max(-$dot * .3, $x - $dot * .35) : $W - $dot * .75;
    return ['background' => $c['pal']['bg'], 'layers' => array_merge(composition_texture($c, $c['pal']['ink'], .1), [$img, cd_rect('contrapunto', $dx, $y + $size * .02, $dot, $dot, $c['pal']['accent_raw'], ['mask' => $c['dna']['shapes'][0] === 'arch' ? 'circle' : $c['dna']['shapes'][0]])], $t['layers'])];
}

/** Diagonal cut between picture and colour, with a parallel band that gives it speed. */
function composition_slant_split(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $up = $c['pick'](3, 'order') > 0;
    $textH = ($f['bottom'] - $f['top']) * .44; $t = type_block($c, [$m, $up ? $f['bottom'] - $textH : $f['top'], $W - 2 * $m - ($up ? $f['rail'] : 0), $textH], ['anchor' => $up ? 'bottom' : 'top', 'max' => .125]);
    if ($up) { $h = min($H * .74, $t['y'] - 72); $img = composition_image($c, 'image:original', 0, 0, $W, $h, ['mask' => 'slantBottom', 'atY' => .46]); $band = cd_rect('banda', 0, 34, $W, $h, $c['pal']['accent_raw'], ['mask' => 'slantBottom']); }
    else { $y = $t['y'] + $t['h'] + 86; $h = $H - $y; $img = composition_image($c, 'image:original', 0, $y, $W, $h, ['mask' => 'slantTop', 'atY' => .55]); $band = cd_rect('banda', 0, $y - 34, $W, $h, $c['pal']['accent_raw'], ['mask' => 'slantTop']); }
    return ['background' => $c['pal']['bg'], 'layers' => array_merge([$band, $img], composition_texture($c, $c['pal']['ink'], .08), $t['layers'])];
}

/** Layers of paper: main print, a detail of the subject and cut shapes, all from the same photograph. */
function composition_collage(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $flip = $c['pick'](2, 'side') === 1; $tilt = $c['dna']['tilt'] * ($flip ? 1 : -1);
    $textH = ($f['bottom'] - $f['top']) * .4; $t = type_block($c, [$m, $f['bottom'] - $textH, $W - 2 * $m - $f['rail'], $textH], ['anchor' => 'bottom', 'max' => .112, 'measure' => $W * .76]);
    $top = $f['format'] === 'story' ? $f['top'] * .7 : 64; $h = $t['y'] - $top - 78; $w = min($W * .7, $h * 1.02); $x = $flip ? $W - $w - $W * .07 : $W * .07;
    $d = min($h * .54, $W * .35); $dx = $flip ? max($m * .4, $x - $d * .58) : min($W - $d - $m * .4, $x + $w - $d * .42); $dy = $top + $h - $d * .78;
    $shape = $c['dna']['shapes'][0]; if (in_array($shape, ['slantRight', 'quarter'], true)) $shape = 'circle';
    // Prefer a second independent relevant image; otherwise use a detail of the original.
    $detail = $c; if (!empty($c['secondary']['resource']) && $c['secondary']['resource'] !== $c['resource'] && !empty($c['secondary']['photo'])) { $detail['resource'] = $c['secondary']['resource']; $detail['photo'] = $c['secondary']['photo']; }
    $layers = [cd_rect('papel', $flip ? -$W * .12 : $W * .42, $top - $W * .06, $W * .7, $h * .82, $c['pal']['accent_raw'], ['mask' => $shape]),
        cd_rect('trama', $flip ? $W * .06 : $W * .72, $top + 10, 230, 230, $c['pal']['ink'], ['texture' => 'dots', 'opacity' => .55]),
        composition_image($c, 'image:original', $x, $top, $w, $h, ['rotation' => $tilt, 'stroke' => '#ffffff', 'strokeWidth' => 16, 'depth' => $c['dna']['depth']]),
        composition_image($detail, 'image:detalle', $dx, $dy, $d, $d, ['mask' => 'circle', 'stroke' => $c['pal']['bg'], 'strokeWidth' => 14, 'duoDark' => $c['roles']['dark'], 'duoLight' => cd_mix($c['roles']['accent'], '#ffffff', .55), 'contrast' => 1.15])];
    if ($tilt) $layers[] = cd_rect('cinta', $x + $w * .36, $top - 24, 210, 52, cd_mix($c['pal']['accent_raw'], '#ffffff', .55), ['rotation' => $tilt * 2.2, 'opacity' => .82]);
    return ['background' => $c['pal']['bg'], 'layers' => array_merge(composition_texture($c, $c['pal']['ink'], .13), $layers, $t['layers'])];
}

/** The whole picture in two brand inks and one window where the subject recovers its real colour. */
function composition_duotone_poster(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $dark = cd_mix($c['roles']['dark'], '#000000', .2); $light = cd_mix($c['roles']['accent'], cd_lum($c['roles']['accent']) > .5 ? $c['roles']['primary'] : '#ffffff', .12);
    $textH = ($f['bottom'] - $f['top']) * .46; $t = type_block($c, [$m, $f['bottom'] - $textH, $W - 2 * $m - $f['rail'], $textH], ['anchor' => 'bottom', 'ink' => '#ffffff', 'on' => $dark, 'accent' => cd_ensure_contrast($c['roles']['accent'], $dark, 4.5), 'highlight' => 'color', 'max' => .135]);
    $bg = composition_image($c, 'image:fondo', 0, 0, $W, $H, ['atY' => .36, 'duoDark' => $dark, 'duoLight' => $light, 'contrast' => 1.12]);
    $room = $t['y'] - ($f['format'] === 'story' ? $f['top'] * .7 : 60) - 50; $d = min($W * .62, $room); $mask = $c['dna']['shapes'][0]; if (!in_array($mask, ['circle', 'arch', 'blob', 'pebble', 'leaf'], true)) $mask = 'circle';
    $dx = ($W - $d) * ($c['pick'](2, 'side') ? .82 : .18); $dy = $t['y'] - 50 - $d;
    return ['background' => $dark, 'layers' => [$bg, cd_rect('luz', 0, $t['y'] - 260, $W, $H - $t['y'] + 260, $dark, ['fade' => 'down', 'opacity' => .96]), cd_rect('luz-texto', 0, $t['y'] - 140, $W, $H - $t['y'] + 140, $dark, ['fade' => 'down', 'opacity' => .7]), cd_rect('trama', 0, 0, $W, $H, '#ffffff', ['texture' => $c['dna']['texture'] ?: 'grain', 'opacity' => .16, 'locked' => true]),
        composition_image($c, 'image:original', $dx, $dy, $d, $d, ['mask' => $mask, 'stroke' => $light, 'strokeWidth' => 10, 'depth' => $c['dna']['depth']]), ...$t['layers']]];
}

/** One picture cut in staggered strips. The slices line up, so the image stays whole. */
function composition_strips(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $n = $f['format'] === 'story' ? 3 : 4; $gap = 16; $ph = $c['photo'];
    $textH = ($f['bottom'] - $f['top']) * .4; $t = type_block($c, [$m, $f['bottom'] - $textH, $W - 2 * $m - $f['rail'], $textH], ['anchor' => 'bottom', 'max' => .115]);
    $step = $H * .035; $h = $t['y'] - 60 - $step;
    // Slices are cut by height so they line up; a narrow photograph fills less width and bleeds off one side.
    $dw = $h * $ph['aspect']; $total = min($W, $dw * .99); if ($total < $W * .52) return []; if ($total < $W * .8) $n = 3;
    $sw = ($total - $gap * ($n - 1)) / $n; $dir = $c['pick'](2, 'side'); $x0 = $dir ? 0 : $W - $total;
    $ox = max($total - $dw, min(0.0, $total * .5 - $ph['x'] * $dw)); $layers = []; $rise = [0, 1, .35, .8];
    for ($i = 0; $i < $n; $i++) { $x = $i * ($sw + $gap); $layers[] = ['type' => 'image', 'name' => $i === 1 ? 'image:original' : 'image:franja-'.($i + 1), 'resource' => $c['resource'], 'x' => $x0 + $x, 'y' => $rise[$dir ? $n - 1 - $i : $i] * $step, 'w' => $sw, 'h' => $h, 'fit' => 'cover', 'focusX' => max(0, min(1, ($ox - $x) / ($sw - $dw))), 'focusY' => .5]; }
    $i = $c['pick']($n, 'accent'); $layers[] = cd_rect('acento', $x0 + $i * ($sw + $gap), $h + $layers[$i]['y'] + $gap, $sw, 14, $c['pal']['accent_raw']);
    return ['background' => $c['pal']['bg'], 'layers' => array_merge(composition_texture($c, $c['pal']['ink'], .08), $layers, $t['layers'])];
}

/** Printed page: off-centre picture, hanging column and a vertical line of credit. */
function composition_magazine(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $flip = $c['pick'](2, 'side') === 1; $col = $W * .24; $railed = $f['rail'] > 0;
    $textH = ($f['bottom'] - $f['top']) * .44; 
    $head = type_block($c, [$m, 0, $W - 2 * $m - $f['rail'], $textH * .72], ['body_on' => false, 'weight' => 600, 'max' => .118, 'kicker_on' => false]);
    $body = cd_text('editorial-body', $c['body'], 0, 0, $W - $col - $m - $f['rail'], 10, $c['fonts']['body'], 400, $c['pal']['ink'], ['size' => $f['format'] === 'story' ? 42 : 40, 'lineHeight' => 1.32]);
    $body['h'] = ceil(DesignRenderer::textBlock($body)['height']); $used = $head['h'] + 34 + 40 + $body['h']; $top = $f['bottom'] - $used;
    $layers = []; foreach ($head['layers'] as $l) { $l['y'] += $top - $head['y']; $layers[] = $l; }
    $ruleY = $top + $head['h'] + 34; $layers[] = cd_rect('filete', $m, $ruleY, $W - 2 * $m - $f['rail'], 3, $c['pal']['ink']); $body['x'] = $col; $body['y'] = $ruleY + 30; $layers[] = $body;
    $layers[] = cd_rect('acento', $m, $ruleY, $col - $m - 40, 14, $c['pal']['accent_raw']);
    $h = $top - 56; $x = $flip ? 0 : $col; $w = $W - $col; $img = composition_image($c, 'image:original', $x, 0, $w, $h, ['atY' => .48]);
    if ($c['kicker'] !== '') { $kw = min($h - $f['top'] * ($f['format'] === 'story' ? 1 : .4) - 60, 620); $layers[] = cd_text($c['kicker_name'] ?? 'kicker', $c['kicker'], ($flip ? $w + $col / 2 : $col / 2) - $kw / 2, $h - 40 - $kw / 2 - 18, $kw, 36, $c['fonts']['body'], 600, $c['pal']['ink'], ['size' => 26, 'letterSpacing' => 2, 'rotation' => -90, 'lineHeight' => 1.2]); }
    return ['background' => $c['pal']['bg'], 'layers' => array_merge([$img], $layers)];
}

/** A note left on the scene, close and conversational. */
function composition_note_card(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $paper = cd_mix($c['roles']['light'], '#ffffff', .35); $ink = cd_ensure_contrast($c['roles']['dark'], $paper, 7); $pad = 58; $best = null; $w = $W - 2 * $m - $f['rail'];
    foreach (['bottom', 'top'] as $side) { $img = composition_image($c, 'image:original', 0, 0, $W, $H, ['atY' => $side === 'bottom' ? .3 : .7]); $z = photo_zone($c['photo'], $img, [$m, $side === 'bottom' ? $H * .58 : $f['top'], $w, $H * .34]); if (!$best || $z['subject'] < $best[0]) $best = [$z['subject'], $side, $img]; }
    [, $side, $img] = $best;
    $t = type_block($c, [$m + $pad, $f['top'] + $pad, $w - 2 * $pad, ($f['bottom'] - $f['top']) * .4], ['ink' => $ink, 'on' => $paper, 'max' => .092, 'accent' => $c['roles']['accent'], 'kicker_ink' => $ink]);
    $h = $t['h'] + 2 * $pad; $y = $side === 'bottom' ? $f['bottom'] - $h : $f['top']; $layers = $t['layers']; foreach ($layers as &$l) $l['y'] += $y + $pad - $t['y']; unset($l);
    $tilt = $c['dna']['tilt'] * -.5; $under = cd_rect('nota-acento', $m + 14, $y + 18, $w, $h, $c['roles']['accent'], ['rotation' => $tilt ?: 0, 'radius' => $c['dna']['axes']['organic'] > .1 ? 28 : 0]);
    return ['background' => $c['roles']['dark'], 'layers' => array_merge([$img, $under, cd_rect('nota', $m, $y, $w, $h, $paper, ['depth' => max(.3, $c['dna']['depth']), 'radius' => $c['dna']['axes']['organic'] > .1 ? 28 : 0])], $c['dna']['texture'] !== '' ? [cd_rect('textura', $m, $y, $w, $h, $ink, ['texture' => 'grain', 'opacity' => .1, 'locked' => true])] : [], $layers)];
}

/** Sharp print over its own echo in brand ink: depth from a single picture. */
function composition_inset_echo(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $dark = cd_mix($c['roles']['dark'], '#000000', .15); $light = cd_mix($c['roles']['primary'], '#ffffff', .25);
    $textH = ($f['bottom'] - $f['top']) * .4; $t = type_block($c, [$m, $f['bottom'] - $textH, $W - 2 * $m - $f['rail'], $textH], ['anchor' => 'bottom', 'ink' => '#ffffff', 'on' => $dark, 'accent' => cd_ensure_contrast($c['roles']['accent'], $dark, 4.5), 'highlight' => 'color', 'max' => .112]);
    $top = $f['format'] === 'story' ? $f['top'] * .7 : 70; $h = $t['y'] - $top - 60; $w = min($W * .72, $h * max(.75, min(1.25, $c['photo']['aspect']))); $right = $c['pick'](2, 'side') === 0; $x = $right ? $W - $w : 0;
    return ['background' => $dark, 'layers' => [composition_image($c, 'image:fondo', 0, 0, $W, $H, ['duoDark' => $dark, 'duoLight' => $light, 'blur' => 10]), cd_rect('velo', 0, 0, $W, $H, $dark, ['opacity' => .5]), cd_rect('luz', 0, $t['y'] - 200, $W, $H - $t['y'] + 200, $dark, ['fade' => 'down', 'opacity' => .9]),
        cd_rect('acento', $right ? $x - 26 : $x + $w, $top + 70, 26, $h - 140, $c['roles']['accent']), composition_image($c, 'image:original', $x, $top, $w, $h, ['depth' => $c['dna']['depth']]), ...$t['layers']]];
}

/** Type as image: the headline fills the page and brand shapes enter from the edges. */
function composition_type_monument(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $shape = $c['dna']['shapes'][$c['pick'](count($c['dna']['shapes']), 'shape')]; $down = $c['pick'](2, 'side') === 0;
    $t = type_block($c, [$m, $f['top'] + ($down ? ($f['bottom'] - $f['top']) * .22 : 0), $W - 2 * $m, ($f['bottom'] - $f['top']) * .78], ['anchor' => $down ? 'bottom' : 'top', 'max' => .2, 'measure' => $W * .72, 'body' => $f['format'] === 'story' ? 46 : 40]);
    $free = $down ? [0, $t['y'] - 60] : [$t['y'] + $t['h'] + 60, $H]; $size = max($W * .5, min($W * .95, ($free[1] - $free[0]) * 1.25)); $y = $down ? $free[1] - $size : $free[0];
    // Mixing a near-white accent with black ink gives a dull grey: the brand's own colour takes that place.
    $small = cd_mix($c['pal']['accent_raw'], $c['pal']['ink'], .55); if (cd_hsl($small)[1] < .12 && cd_hsl($c['roles']['primary'])[1] > .2) $small = $c['roles']['primary'];
    $layers = [cd_rect('forma', $W - $size * .82, $y, $size, $size, $c['pal']['accent_raw'], ['mask' => $shape]), cd_rect('forma-trama', $W - $size * .82, $y, $size, $size, $c['pal']['bg'], ['mask' => $shape, 'texture' => $c['dna']['texture'] ?: 'lines', 'opacity' => .35]),
        cd_rect('forma-menor', $W - $size * .82 - $size * .3, $down ? $free[1] - $size * .4 : $free[0] + $size * .06, $size * .4, $size * .4, $small, ['mask' => $c['dna']['shapes'][1] ?? 'circle', 'blend' => 'multiply'])];
    return ['background' => $c['pal']['bg'], 'layers' => array_merge(composition_texture($c, $c['pal']['ink'], .1), $layers, $t['layers'])];
}

/** Modular field of brand shapes, a small poster of its own. */
function composition_shape_field(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $textH = ($f['bottom'] - $f['top']) * .46;
    $t = type_block($c, [$m, $f['bottom'] - $textH, $W - 2 * $m - $f['rail'], $textH], ['anchor' => 'bottom', 'max' => .125]);
    $cols = 4; $cell = $W / $cols; $rows = (int)floor(($t['y'] - 40) / $cell); $rows = max(1, $rows); $oy = $t['y'] - 56 - $rows * $cell; $tones = [$c['pal']['accent_raw'], $c['pal']['ink'], cd_mix($c['pal']['accent_raw'], $c['pal']['bg'], .45), cd_mix($c['roles']['primary'], $c['pal']['bg'], .3)];
    $masks = array_values(array_unique([...$c['dna']['shapes'], $c['dna']['axes']['organic'] > .1 ? 'leaf' : 'quarter', 'circle'])); $layers = []; $last = -1;
    for ($r = $oy > $cell * .3 ? -1 : 0; $r < $rows; $r++) for ($i = 0; $i < $cols; $i++) {
        $k = $c['pick'](11, "cell$r-$i"); if ($k > 7 && $r >= 0) continue; $tone = $c['pick'](4, "tone$r-$i"); if ($tone === $last) $tone = ($tone + 1) % 4; $last = $tone;
        $mask = $masks[$c['pick'](count($masks), "mask$r-$i")]; $layers[] = cd_rect("modulo-$r-$i", $i * $cell, $oy + $r * $cell, $cell, $cell, $tones[$tone], ['mask' => $mask, 'rotation' => in_array($mask, ['quarter', 'arch', 'leaf'], true) ? 90 * $c['pick'](4, "rot$r-$i") : 0]);
        if ($k === 3) $layers[] = cd_rect("modulo-trama-$r-$i", $i * $cell, $oy + $r * $cell, $cell, $cell, $c['pal']['bg'], ['mask' => $mask, 'texture' => 'lines', 'opacity' => .5, 'rotation' => end($layers)['rotation']]);
    }
    return ['background' => $c['pal']['bg'], 'layers' => array_merge($layers, composition_texture($c, $c['pal']['ink'], .1), $t['layers'])];
}

/** The brand's shape repeated outwards from a corner, like a wave: rhythm without a picture. */
function composition_echo_rings(array $c): array
{
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $textH = ($f['bottom'] - $f['top']) * .5; $right = $c['pick'](2, 'side') === 0;
    $t = type_block($c, [$m, $f['bottom'] - $textH, $W - 2 * $m - $f['rail'], $textH], ['anchor' => 'bottom', 'max' => .135]);
    $shape = $c['dna']['axes']['organic'] > .1 ? 'circle' : (in_array($c['dna']['shapes'][0], ['quarter', 'slantRight', 'slantLeft'], true) ? 'rounded' : $c['dna']['shapes'][0]);
    if (!in_array($shape, ['circle', 'arch', 'rounded'], true)) $shape = 'circle';
    // The outermost wave ends above the type; the centre sits inside the page so that the core reads whole.
    $room = $t['y'] - 60; $cx = $right ? $W * .68 : $W * .32; $cy = $room * .46; $d = ($room - $cy) * 2; $layers = [];
    $tones = [cd_mix($c['pal']['accent_raw'], $c['pal']['bg'], .72), cd_mix($c['pal']['accent_raw'], $c['pal']['bg'], .42), $c['pal']['accent_raw'], $c['pal']['ink'], $c['pal']['bg']];
    foreach ([1, .76, .53, .31, .12] as $i => $k) $layers[] = cd_rect('onda-'.($i + 1), $cx - $d * $k / 2, $cy - $d * $k / 2, $d * $k, $d * $k, $tones[$i], ['mask' => $shape]);
    return ['background' => $c['pal']['bg'], 'layers' => array_merge($layers, composition_texture($c, $c['pal']['ink'], .1), $t['layers'])];
}

/** The sign the headline contains (a question, a figure, a quotation) at the scale of the page. */
function composition_glyph_poster(array $c): array
{
    $glyph = headline_glyph($c['title']); if ($glyph === '') return [];
    $f = $c['frame']; [$W, $H, $m] = [$f['W'], $f['H'], $f['m']]; $textH = ($f['bottom'] - $f['top']) * .46; $t = type_block($c, [$m, $f['bottom'] - $textH, $W - 2 * $m - $f['rail'], $textH], ['anchor' => 'bottom', 'max' => .115]);
    $room = $t['y'] - 40; $size = mb_strlen($glyph) > 2 ? 400 : 400; $g = cd_text('signo', $glyph, 0, 0, $W, $size, $c['fonts']['head'], 800, $c['pal']['accent_raw'], ['size' => $size, 'lineHeight' => 1, 'align' => 'center']);
    $shape = $c['dna']['shapes'][0]; $d = min($W * .92, $room * 1.02); $x = ($W - $d) * ($c['pick'](2, 'side') ? .9 : .1); $y = $room - $d;
    $g['color'] = cd_ensure_contrast($c['pal']['bg'], $c['pal']['accent_raw'], 3.2); $g['x'] = $x; $g['w'] = $d; $g['size'] = min(400, $d * .8); $g['h'] = $g['size']; $g['y'] = $y + ($d - $g['size']) / 2;
    return ['background' => $c['pal']['bg'], 'layers' => array_merge([cd_rect('forma', $x, $y, $d, $d, $c['pal']['accent_raw'], ['mask' => in_array($shape, ['slantRight', 'quarter'], true) ? 'circle' : $shape])], composition_texture($c, $c['pal']['ink'], .12), [$g], $t['layers'])];
}

/** Below the text limit of a vertical screen the apps draw their own controls: close the page with a brand shape, not a void. */
function composition_vertical_close(array $page, array $c): array
{
    $f = $c['frame']; if ($f['format'] !== 'story' || $f['H'] - $f['bottom'] < 240) return $page;
    $low = 0; $picture = false;
    foreach ($page['layers'] as $l) { if ($l['type'] === 'text') $low = max($low, $l['y'] + $l['h']); if ($l['type'] === 'image' && $l['y'] + $l['h'] > $f['H'] - 40) $picture = true; }
    if ($picture || $low > $f['bottom'] + 4) return $page;
    $shape = $c['dna']['shapes'][0]; $y = $low + 90; $d = max(420, ($f['H'] - $y) * 1.35);
    $close = [cd_rect('cierre', $f['W'] - $d * .8, $y, $d, $d, $c['pal']['accent_raw'], ['mask' => $shape]), cd_rect('cierre-trama', 60, $f['H'] - 250, 260, 170, $c['pal']['ink'], ['texture' => 'dots', 'opacity' => .4])];
    $first = 0; foreach ($page['layers'] as $i => $l) if (($l['name'] ?? '') === 'textura') { $first = $i + 1; break; }
    array_splice($page['layers'], $first, 0, $close); return $page;
}

// ---------------------------------------------------------------- candidates, review and choice

/**
 * @param array{title:string,body?:string,kicker?:string,kit:array,network?:string,format:string,resource?:int,photo?:array,seed?:string,only?:?string} $in
 * @return list<array{family:string,strategy:string,document:array}>
 */
/** The editorial genre is a composition decision, not just prompt decoration.
 * Positive affinities never override a brand restriction or a failing render. */
function composition_intent_affinity(string $family,array $intent):float {
 $genre=(string)($intent['genre']??'auto');$medium=(string)($intent['medium']??'');
 $groups=[
  'tutorial'=>['editorial_column','magazine','strips','editorial_diptych'],
  'document'=>['editorial_column','magazine','art_direction_cover'],
  'comparison'=>['editorial_diptych','editorial_column','slant_split','strips'],
  'quiz'=>['glyph_poster','type_monument','art_direction_cover'],
  'fact'=>['magazine','art_direction_cover','editorial_column'],
  'proverb'=>['type_monument','glyph_poster','art_direction_cover'],
  'reflection'=>['art_direction_cover','type_monument','editorial_column'],
  'product'=>['art_direction_cover','immersive','shape_window'],
  'story'=>['art_direction_cover','editorial_diptych','immersive'],
  'humor'=>['collage','editorial_diptych','glyph_poster'],
 ];
 $wanted=$groups[$genre]??[];$rank=array_search($family,$wanted,true);
 $score=$rank===false?0:18-3*$rank;
 if($medium==='illustrated'&&in_array($family,['art_direction_cover','editorial_column','shape_window'],true))$score+=8;
 if($medium==='mixed'&&in_array($family,['editorial_diptych','collage'],true))$score+=8;
 if($medium==='typographic'&&in_array($family,['type_monument','glyph_poster','editorial_column'],true))$score+=8;
 return $score;
}
/** Distinct layouts use the same editable document primitives and safe-area grid
 * as the rest of the studio. They are never flattened into a decorative bitmap. */
function composition_art_direction_cover(array $c):array {
 $f=$c['frame'];[$W,$H,$m]=[$f['W'],$f['H'],$f['m']];$height=$f['bottom']-$f['top'];
 $pal=$c['pal'];$t=type_block($c,[$m,$f['top'],$W-2*$m-$f['rail'],$height*.48],['max'=>.132,'measure'=>$W*.82,'highlight'=>'color']);
 if(!$t['fits'])return [];
 $y=$t['y']+$t['h']+36;$h=$H-$y-$m;
 if($h<.30*$H)return [];
 // Magazine-like cover: deliberately quiet headline and a full, unmasked artwork.
 $layers=[cd_rect('editorial-rule',$m,$y-17,$W-2*$m,4,$pal['accent_raw']),
  composition_image($c,'image:original',$m,$y,$W-2*$m,$h,['atY'=>.5])];
 return ['background'=>$pal['bg'],'layers'=>array_merge($layers,$t['layers'])];
}
function composition_editorial_diptych(array $c):array {
 $f=$c['frame'];[$W,$H,$m]=[$f['W'],$f['H'],$f['m']];$second=$c['secondary']??[];
 if(empty($second['resource'])||$second['resource']===$c['resource']||empty($second['photo']))return [];
 $height=$f['bottom']-$f['top'];$t=type_block($c,[$m,$f['bottom']-$height*.46,$W-2*$m-$f['rail'],$height*.46],['anchor'=>'bottom','max'=>.12,'measure'=>$W*.84]);
 if(!$t['fits'])return [];
 $top=$f['format']==='story'?max($m,$f['top']*.55):$m;$h=$t['y']-$top-50;if($h<$H*.26)return [];
 $gap=18;$total=$W-2*$m-$gap;$w=$total*.58;$detail=$c;$detail['resource']=(int)$second['resource'];$detail['photo']=$second['photo'];
 $flip=$c['pick'](2,'diptych-side')===1;$x=$flip?$m+$total-$w+$gap:$m;$sx=$flip?$m:$m+$w+$gap;
 $layers=[composition_image($c,'image:original',$x,$top,$w,$h),composition_image($detail,'image:detalle',$sx,$top+$h*.16,$total-$w,$h*.84),cd_rect('editorial-rule',$m,$t['y']-24,$W-2*$m,4,$c['pal']['accent_raw'])];
 return ['background'=>$c['pal']['bg'],'layers'=>array_merge($layers,$t['layers'])];
}
function composition_editorial_column(array $c):array {
 $f=$c['frame'];[$W,$H,$m]=[$f['W'],$f['H'],$f['m']];if($f['format']==='story')return [];
 $span=$W-2*$m;$gap=40;$textW=$span*.53;$imageW=$span-$textW-$gap;$height=$f['bottom']-$f['top'];
 $flip=$c['pick'](2,'column-side')===1;$tx=$flip?$m+$imageW+$gap:$m;$ix=$flip?$m:$m+$textW+$gap;
 $t=type_block($c,[$tx,$f['top']+30,$textW,$height-60],['max'=>.102,'measure'=>$textW,'highlight'=>'color']);
 if(!$t['fits'])return [];
 $layers=[composition_image($c,'image:original',$ix,$f['top'],$imageW,$height,['atY'=>.48]),cd_rect('editorial-rule',$tx,$f['top'],$textW,5,$c['pal']['accent_raw'])];
 return ['background'=>$c['pal']['bg'],'layers'=>array_merge($layers,$t['layers'])];
}

function composition_candidates(array $in): array
{
    $kit = $in['kit']; $dna = $kit['visual'] ?? brand_visual_system(['name' => $kit['name'] ?? ''], [], $kit);
    $roles = cd_brand_roles($kit); $network = $in['network'] ?? 'instagram'; $seed = (string)($in['seed'] ?? $in['title']);
    $fonts = ['head' => $kit['heading_font'] ?? 'grotesk', 'body' => $kit['body_font'] ?? 'modern'];
    $photo = $in['photo'] ?? null; $graphic = ['type_monument', 'shape_field', 'echo_rings', 'glyph_poster']; $out = [];
    foreach (array_keys(COMPOSITION_FAMILIES) as $n => $family) {
        if (!empty($in['only']) && $in['only'] !== $family) continue;
        if (($dna['families'][$family] ?? 0) <= 0 && empty($in['only'])) continue;
        if (in_array($family, $in['avoid'] ?? [], true)) continue;
        if (($photo === null) !== in_array($family, $graphic, true)) continue;
        $pick = static fn(int $k, string $what): int => $k > 0 ? (int)(hexdec(substr(hash('sha256', $dna['seed'].'|'.$seed.'|'.$family.'|'.$what), 0, 7)) % $k) : 0;
        $strategy = $in['strategy'] ?? $dna['strategies'][($pick(97, 'colour') < 55 ? 0 : 1 + $pick(max(1, count($dna['strategies']) - 1), 'colour2')) % count($dna['strategies'])];
        $c = ['frame' => composition_frame($network, $in['format'], !empty($in['video'])), 'title' => trim($in['title']), 'body' => trim((string)($in['body'] ?? '')), 'kicker' => trim((string)($in['kicker'] ?? '')), 'kicker_name' => $in['kicker_name'] ?? 'kicker', 'resource' => (int)($in['resource'] ?? 0),
            'photo' => $photo, 'secondary' => $in['secondary'] ?? null, 'dna' => $dna, 'roles' => $roles, 'pal' => composition_palette($roles, $strategy), 'fonts' => $fonts, 'pick' => $pick];
        try { $page = ('composition_'.$family)($c); if (!$page) continue; $page = composition_vertical_close($page, $c); $doc = studio_document(['format' => $in['format'], 'pages' => [$page]]); }
        catch (InvalidArgumentException) { continue; }
        $out[] = ['family' => $family, 'strategy' => $strategy, 'document' => $doc];
    }
    return $out;
}

/** Share of the photograph's subject that stays visible: inside a crop and not under type or an opaque card. */
function composition_subject_visible(array $page, array $photo, int $W, int $H): float
{
    $main = null; $over = []; $extra = [];
    foreach ($page['layers'] as $i => $l) {
        if (!empty($l['hidden'])) continue;
        if ($l['type'] === 'image' && str_starts_with($l['name'], 'image:') && $l['duoDark'] === '') { if ($l['name'] === 'image:original') { $main = $l; $over = []; } $extra[] = $l; continue; }
        if ($main && $l['type'] === 'text' && abs($l['rotation']) < 1) $over[] = [$l['x'], $l['y'], $l['w'], $l['h']];
        if ($main && $l['type'] === 'rect' && $l['fade'] === '' && $l['texture'] === '' && $l['opacity'] > .7) $over[] = [$l['x'], $l['y'], $l['w'], $l['h']];
    }
    if (!$main) return 0.0;
    $sum = $seen = 0.0; $views = [];
    foreach ($extra as $l) if ($l['name'] !== 'image:detalle') { $dh = max($l['h'], $l['w'] / $photo['aspect']); $dw = $dh * $photo['aspect']; $views[] = [$l, $l['x'] + ($l['w'] - $dw) * $l['focusX'], $l['y'] + ($l['h'] - $dh) * $l['focusY'], $dw, $dh]; }
    foreach ($photo['map'] as $r => $row) foreach ($row as $k => $s) {
        $e = $s * $s; if ($e < .04) continue; $sum += $e;
        foreach ($views as [$l, $ox, $oy, $dw, $dh]) {
            $x = $ox + ($k + .5) / $photo['cols'] * $dw; $y = $oy + ($r + .5) / $photo['rows'] * $dh;
            if ($x < max(0, $l['x']) || $x > min($W, $l['x'] + $l['w']) || $y < max(0, $l['y']) || $y > min($H, $l['y'] + $l['h'])) continue;
            if (in_array($l['mask'], ['circle', 'blob', 'pebble'], true) && hypot(($x - $l['x']) / $l['w'] * 2 - 1, ($y - $l['y']) / $l['h'] * 2 - 1) > 1) continue;
            foreach ($over as [$bx, $by, $bw, $bh]) if ($x > $bx && $x < $bx + $bw && $y > $by && $y < $by + $bh) continue 2;
            $seen += $e; break;
        }
    }
    return $sum > 0 ? $seen / $sum : 1.0;
}

/** Measured review of a real render. `ok` is false for anything that should never be proposed. */
function composition_review(array $doc, ?array $photo, callable $resolve, string $family=''): array
{
    [$W, $H] = DESIGN_FORMATS[$doc['format']]; $q = design_quality($doc, $resolve); $page = $doc['pages'][0]; $notes = [];
    $im = (new DesignRenderer($resolve))->page($doc, 0, 216, 1); $w = imagesx($im); $h = imagesy($im);
    // Largest flat rectangle: empty space that nobody designed.
    $cols = 12; $rows = (int)round(12 * $H / $W); $flat = [];
    for ($j = 0; $j < $rows; $j++) for ($i = 0; $i < $cols; $i++) { $min = 255; $max = 0; for ($y = (int)($j * $h / $rows); $y < (int)(($j + 1) * $h / $rows); $y += 2) for ($x = (int)($i * $w / $cols); $x < (int)(($i + 1) * $w / $cols); $x += 2) { $p = imagecolorat($im, $x, $y); $l = (($p >> 16 & 255) * 3 + ($p >> 8 & 255) * 6 + ($p & 255)) / 10; $min = min($min, $l); $max = max($max, $l); } $flat[$j][$i] = $max - $min < 22 ? 1 : 0; }
    imagedestroy($im); $best = 0; $heights = array_fill(0, $cols, 0);
    for ($j = 0; $j < $rows; $j++) for ($i = 0; $i < $cols; $i++) { $heights[$i] = $flat[$j][$i] ? $heights[$i] + 1 : 0; $lowest = $heights[$i]; for ($k = $i; $k >= 0 && $lowest > 0; $k--) { $lowest = min($lowest, $heights[$k]); $best = max($best, $lowest * ($i - $k + 1)); } }
    $empty = $best / ($cols * $rows); $head = 0.0; $headSize = 0;
    foreach ($page['layers'] as $l) if ($l['name'] === 'headline') { $b = DesignRenderer::textBlock($l); $head = $b['widest'] * $b['height'] / ($W * $H); $headSize = $l['size']; }
    $subject = $photo ? composition_subject_visible($page, $photo, $W, $H) : 1.0;
    $score = 100.0 - 30 * $q['errors'] - 5 * $q['warnings'];
    // An editorial margin is part of the design, not missing content.
    $emptyLimit=in_array($family,['art_direction_cover','editorial_column','magazine','type_monument'],true)?.48:.30;
    if ($empty > $emptyLimit) { $score -= 70 * ($empty - $emptyLimit); $notes[] = 'gran área plana; comprobar equilibrio visual'; }
    if ($head < .1) { $score -= 200 * (.1 - $head); $notes[] = 'titular con poca presencia'; }
    if ($photo && $subject < .75) { $score -= 60 * (.75 - $subject); $notes[] = 'sujeto parcialmente tapado o recortado'; }
    return ['ok' => $q['errors'] === 0 && (!$photo || $subject >= .42) && $headSize >= 52, 'score' => round(max(0, $score), 1), 'subject_visible' => round($subject, 2), 'empty' => round($empty, 2), 'headline' => round($head, 3), 'issues' => array_column($q['issues'], 'code'), 'notes' => $notes];
}

/**
 * Best composition for a message, a brand and a network.
 * @param list<string> $history families used recently by the brand, newest first
 */
function composition_choose(array $in, callable $resolve, array $history = []): ?array
{
    $dna = $in['kit']['visual'] ?? brand_visual_system(['name' => $in['kit']['name'] ?? ''], [], $in['kit']); $in['kit']['visual'] = $dna;
    $fit = COMPOSITION_NETWORK_FIT[$in['network'] ?? 'instagram'] ?? []; $best = null; $tried = []; $passing = [];
    foreach (composition_candidates($in) as $cand) {
        $f = $cand['family']; $intent=$in['intent']??[]; $r = composition_review($cand['document'], $in['photo'] ?? null, $resolve, $f);
        if (!$r['ok']) { $fixed = design_autofix($cand['document'], $resolve)[0]; $again = composition_review($fixed, $in['photo'] ?? null, $resolve, $f); if ($again['ok']) { $cand['document'] = $fixed; $r = $again; } }
        $repeat = 0.0; foreach (array_slice($history, 0, 8) as $rank => $old) if ($old === $f) $repeat += 55 / (1 + $rank);
        $chance = (hexdec(substr(hash('sha256', ($in['seed'] ?? $in['title']).'|'.$f), 0, 4)) % 100) / 100 * 20;
        $total = $r['score'] + 17 * ($dna['families'][$f] ?? 0) * ($fit[$f] ?? 1) - $repeat + $chance + (in_array($f,['collage','editorial_diptych'],true) && !empty($in['secondary']) ? 22 : 0) + composition_intent_affinity($f,$intent); $tried[$f] = ['score' => $r['score'], 'total' => round($total, 1), 'ok' => $r['ok']];
        if ($r['ok']) $passing[] = $cand + ['review' => $r, 'total' => round($total, 1)];
    }
    if (!$passing) return null;
    $best = composition_pick_reviewed($passing);
    $best['considered'] = $tried; $best['label'] = COMPOSITION_FAMILIES[$best['family']];
    $best['network'] = $in['network'] ?? 'instagram'; $best['why'] = array_slice($dna['reasons'], 0, 3);
    if(composition_intent_affinity($best['family'],$in['intent']??[])>0)$best['why'][]='Estructura adaptada al género editorial y medio visual';
    return $best;
}

// ---------------------------------------------------------------- from a photograph to a finished piece

/** Colours and faces for a piece without a configured brand, taken from the photograph itself instead of one house palette. */
function composition_neutral_kit(string $file, string $seed): array
{
    $src = @imagecreatefromstring((string)file_get_contents($file)); if (!$src) return [];
    $im = imagecreatetruecolor(32, 32); imagecopyresampled($im, $src, 0, 0, 0, 0, 32, 32, imagesx($src), imagesy($src)); imagedestroy($src);
    $bins = array_fill(0, 12, 0.0);
    for ($y = 0; $y < 32; $y++) for ($x = 0; $x < 32; $x++) { $c = imagecolorat($im, $x, $y); [$h, $s, $l] = cd_hsl(sprintf('#%06x', $c & 0xffffff)); if ($l > .12 && $l < .92) $bins[(int)($h / 30) % 12] += $s * (1 - abs($l - .5)); }
    imagedestroy($im); arsort($bins); $main = array_key_first($bins) * 30 + 15; $n = hexdec(substr(hash('sha256', 'neutral|'.$seed), 0, 6));
    // The picture's own hue anchors the darks and the paper; the accent is its warm or cool counterpart.
    $accent = ($main + [180, 150, 30, 210][$n % 4]) % 360; $fonts = [['grotesk', 'modern'], ['editorial', 'modern'], ['modern', 'modern'], ['condensed', 'modern']];
    $fonts = array_values(array_filter($fonts, static fn($f) => isset(STUDIO_FONTS[$f[0]], STUDIO_FONTS[$f[1]]))); [$head, $body] = $fonts[intdiv($n, 7) % count($fonts)];
    return ['colors' => [composition_hsl_hex($main, .42, .2), composition_hsl_hex($accent, .74, .56), composition_hsl_hex($main, .3, .95), composition_hsl_hex($main, .35, .09)], 'heading_font' => $head, 'body_font' => $body];
}
function composition_hsl_hex(float $h, float $s, float $l): string
{
    $f = static function (float $n) use ($h, $s, $l): int { $k = fmod($n + $h / 30, 12); return (int)round(255 * ($l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1)))); };
    return sprintf('#%02x%02x%02x', $f(0), $f(8), $f(4));
}

function composition_format(int $w, int $h): string { return $h / $w > 1.5 ? 'story' : ($h > $w ? 'portrait' : ($w > $h ? 'wide' : 'square')); }

/** Families of the brand's latest pieces, newest first, so consecutive proposals do not share a structure. */
function composition_history(PDO $db, int $tenant, int $brand, int $except = 0): array
{
    $q = $db->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(spec,'$.composition.family')) FROM production_items WHERE tenant_id=? AND brand_id=? AND id<>? AND JSON_EXTRACT(spec,'$.composition.family') IS NOT NULL ORDER BY id DESC LIMIT 8");
    $q->execute([$tenant, $brand, $except]); return array_values(array_filter($q->fetchAll(PDO::FETCH_COLUMN), 'is_string'));
}

/**
 * Finished, signed and editable composition for a photograph; null when no candidate passes the review
 * (the caller keeps its simpler layout). The returned document is the one previewed, edited and exported.
 * @param callable $resolve design media resolver that knows $resource and the brand's logo
 */
function composition_for_photo(string $file, int $resource, string $format, string $title, string $body, array $kit, string $network, string $seed, callable $resolve, array $history = [], bool $sign = true, array $options = []): ?array
{
    if (trim($title) === '') return null;
    if (empty($kit['colors'])) $kit = composition_neutral_kit($file, $seed) + $kit;
    $kit['visual'] ??= brand_visual_system(['name' => (string)($kit['name'] ?? $seed)], [], $kit);
    $photo = photo_focus($file);
    $in = ['title' => $title, 'body' => $body, 'kit' => $kit, 'network' => $network, 'format' => $format, 'resource' => $resource, 'photo' => $photo, 'seed' => $seed, 'secondary' => $options['secondary'] ?? null, 'intent'=>$options['intent']??[]];
    // Without a logo the brand signs in the type block, as part of the design; with one, the mark gets its own legible place.
    $name = $sign ? mb_substr(trim((string)($kit['name'] ?? '')), 0, 40) : ''; $named = $name === '' ? [] : ['kicker' => $name, 'kicker_name' => 'brand-name']; $logo = $sign && !empty($kit['logo']);
    $best = composition_choose($in + ($logo ? [] : $named), $resolve, $history);
    if (!$best || !$logo) return $best;
    require_once __DIR__.'/LibraryEditorial.php';
    $signed = library_editorial_brand($best['document'], ['name' => ''] + $kit, $resolve);
    if ($signed && in_array('logo-marca', array_column($signed['pages'][0]['layers'], 'name'), true)) {
        $review=composition_review($signed,$photo,$resolve,$best['family']);
        if($review['ok']){$best['document']=$signed;$best['review']=$review;return $best;}
    }
    if ($named && ($again = composition_choose(['only' => $best['family']] + $in + $named, $resolve))) return $again;
    return null; // A required signature could not be placed safely.
}

/** What is stored with the piece: enough to rebuild, explain and learn; never the full scoring trace. */
function composition_record(array $c): array
{
    return ['engine' => 1, 'network' => $c['network'], 'family' => $c['family'], 'label' => $c['label'], 'strategy' => $c['strategy'], 'review' => $c['review'], 'why' => $c['why'], 'document' => $c['document']];
}

/** Stored composition of a piece when every image in it is one of the allowed resources; null otherwise. */
function composition_stored(mixed $record, array $allowed): ?array
{
    if (!is_array($record) || !is_array($record['document'] ?? null)) return null;
    try { $doc = studio_document($record['document']); } catch (InvalidArgumentException) { return null; }
    foreach ($doc['pages'] as $p) foreach ($p['layers'] as $l) if ($l['type'] === 'image' && (($l['asset'] ?? 0) || !in_array((int)$l['resource'], $allowed, true))) return null;
    return $doc;
}

/** Editable text layers over moving footage: the picture stays free and the type avoids the network's controls. */
function composition_video_layers(string $frame, string $format, string $title, string $body, array $kit, string $network, string $seed): array
{
    if (empty($kit['colors'])) $kit = composition_neutral_kit($frame, $seed) + $kit;
    $dna = $kit['visual'] ?? brand_visual_system(['name' => (string)($kit['name'] ?? $seed)], [], $kit); $roles = cd_brand_roles($kit);
    $f = composition_frame($network, $format, true); [$W, $H, $m] = [$f['W'], $f['H'], $f['m']];
    $n = hexdec(substr(hash('sha256', $dna['seed'].'|'.$seed), 0, 6)); $modes = $dna['axes']['formal'] > .3 ? ['fade', 'wedge'] : ($dna['axes']['organic'] > .15 ? ['card', 'fade'] : ['wedge', 'fade', 'card']); $mode = $modes[$n % count($modes)];
    $pal = composition_palette($roles, $dna['strategies'][$n % count($dna['strategies'])]);
    $c = ['frame' => $f, 'title' => trim($title), 'body' => trim($body), 'kicker' => '', 'dna' => $dna, 'roles' => $roles, 'pal' => $pal, 'fonts' => ['head' => $kit['heading_font'] ?? 'grotesk', 'body' => $kit['body_font'] ?? 'modern'], 'pick' => static fn(int $k): int => $n % $k];
    $w = $W - 2 * $m - $f['rail']; $h = ($f['bottom'] - $f['top']) * .46; $box = [$m, $f['bottom'] - $h, $w, $h]; $base = ['anchor' => 'bottom', 'max' => .1, 'body' => 42];
    if ($mode === 'card') {
        // The card sits wherever the first frames leave the subject free.
        $photo = photo_focus($frame); $view = ['x' => 0, 'y' => 0, 'w' => $W, 'h' => $H, 'focusX' => .5, 'focusY' => .5]; $pad = 48;
        $up = photo_zone($photo, $view, [$m, $f['top'], $w, 380])['subject'] <= photo_zone($photo, $view, [$m, $f['bottom'] - 380, $w, 380])['subject'] + .05; $cw = $up ? $W - 2 * $m : $w;
        $t = type_block($c, [$m + $pad, $up ? $f['top'] + $pad : $box[1], $cw - 2 * $pad, $h - $pad], ['ink' => $pal['ink'], 'max' => .086, 'anchor' => $up ? 'top' : 'bottom'] + $base); $y = $t['y'] - $pad;
        $layers = [cd_rect('tarjeta-acento', $m + 14, $y + 16, $cw, $t['h'] + 2 * $pad, $roles['accent'], ['radius' => 26]), cd_rect('tarjeta', $m, $y, $cw, $t['h'] + 2 * $pad, $pal['bg'], ['radius' => 26, 'depth' => max(.25, $dna['depth'])]), ...$t['layers']];
    } elseif ($mode === 'wedge') {
        // Colour from the top edge, cut on a slant: the footage keeps the lower two thirds.
        $t = type_block($c, [$m, $f['top'], $W - 2 * $m, $h], ['anchor' => 'top'] + $base); $bottom = $t['y'] + $t['h'] + 130;
        $layers = [cd_rect('banda', 0, 0, $W, $bottom + 30, $pal['accent_raw'], ['mask' => 'slantBottom']), cd_rect('base', 0, 0, $W, $bottom, $pal['bg'], ['mask' => 'slantBottom']), ...$t['layers']];
    } else {
        // Shade from the top edge only: a lower fade would have to darken half the footage to clear the app's captions.
        $dark = cd_mix($roles['dark'], '#000000', .35); $t = type_block($c, [$m, $f['top'], $W - 2 * $m, $h], ['anchor' => 'top', 'ink' => '#ffffff', 'on' => $dark, 'accent' => cd_ensure_contrast($roles['accent'], $dark, 4.5), 'highlight' => 'color'] + $base); $low = $t['y'] + $t['h'];
        $layers = [cd_rect('luz', 0, 0, $W, $low + 420, $dark, ['fade' => 'up', 'opacity' => .92]), cd_rect('luz-texto', 0, 0, $W, $low + 180, $dark, ['fade' => 'up', 'opacity' => .8]), ...$t['layers']];
    }
    return ['mode' => $mode, 'fits' => $t['fits'], 'document' => studio_document(['format' => $format, 'pages' => [['background' => $roles['dark'], 'layers' => $layers]]])];
}

// ---------------------------------------------------------------- carousels

/**
 * A carousel drawn as one long strip: brand shapes and the photograph cross from one page to the next, so each
 * swipe completes a figure the previous page left open. Every page keeps its own hierarchy and editable layers.
 * @param list<array{role:string,headline:string,body?:string,n?:int}> $copies as returned by cd_pages_copy()
 */
function composition_carousel(array $copies, array $kit, string $format, string $network, string $seed, int $resource = 0, ?array $photo = null,array $pageAssets=[]): array
{
    $dna = $kit['visual']; $roles = cd_brand_roles($kit); $f = composition_frame($network, $format); [$W, $H, $m] = [$f['W'], $f['H'], $f['m']];
    $n = count($copies); $base = hexdec(substr(hash('sha256', $dna['seed'].'|'.$seed), 0, 7)); $strategy = $dna['strategies'][$base % count($dna['strategies'])]; $pal = composition_palette($roles, $strategy);
    $fonts = ['head' => $kit['heading_font'] ?? 'grotesk', 'body' => $kit['body_font'] ?? 'modern']; $shapes = array_values(array_diff($dna['shapes'], ['slantRight', 'slantLeft'])) ?: ['circle']; $name = mb_substr(trim((string)($kit['name'] ?? '')), 0, 40);
    $pick = static fn(int $k, string $w): int => $k > 0 ? (int)(hexdec(substr(hash('sha256', $base.$w), 0, 7)) % $k) : 0;
    $tones = [$pal['accent_raw'], cd_mix($pal['accent_raw'], $pal['bg'], .5), cd_mix($roles['primary'], $pal['bg'], .25)];
    $strip = []; $pages = []; $low = $f['bottom']; $high = $f['top'];
    // Elements in strip coordinates: x runs over all pages.
    $cross = static function (string $label, float $x, float $y, float $w, float $h, array $layer) use (&$strip): void { $strip[] = compact('label', 'x', 'y', 'w', 'h', 'layer'); };
    foreach ($copies as $i => $copy) {
        $c = ['frame' => $f, 'title' => trim($copy['headline']), 'body' => trim((string)($copy['body'] ?? '')), 'kicker' => $i === 0 ? $name : '', 'kicker_name' => 'brand-name', 'dna' => $dna, 'roles' => $roles, 'pal' => $pal, 'fonts' => $fonts, 'pick' => $pick, 'photo' => $photo, 'resource' => $resource];
        $role = $copy['role']; $height = $low - $high; $layers = [];
        if ($role === 'cover') {
            if ($photo) {
                $t = type_block($c, [$m, $low - $height * .44, $W - 2 * $m, $height * .44], ['anchor' => 'bottom', 'max' => .13]); $coverTop = $t['y'];
            } else $t = type_block($c, [$m, $high + $height * .2, $W - 2 * $m, $height * .8], ['anchor' => 'bottom', 'max' => .17]);
            $layers = $t['layers'];
        } elseif ($role === 'close') {
            $inv = composition_palette($roles, $strategy === 'deep' ? 'pop' : 'deep'); $c['pal'] = $inv; $c['kicker'] = $name;
            $t = type_block($c, [$m, $high + $height * .3, $W - 2 * $m, $height * .7], ['anchor' => 'bottom', 'max' => .14]); $layers = $t['layers'];
            if ($photo && $t['y'] - $high > 320) { $d = min($W * .56, $t['y'] - $high - 60); array_unshift($layers, composition_image($c, 'image:cierre', $m, $high, $d, $d, ['mask' => $shapes[0], 'duoDark' => $inv['bg'], 'duoLight' => $inv['accent_raw']])); }
            $pages[$i] = ['background' => $inv['bg'], 'layers' => $layers]; continue;
        } elseif(isset($pageAssets[$i])) {
            $a=$pageAssets[$i];$c['photo']=$a['photo'];$c['resource']=$a['resource'];$c['kicker']=(string)($copy['n']??$i);$c['kicker_name']='page-number';
            $textH=$height*.49;$imageH=$height-$textH-32;$flip=$i%2===1;$width=$W-2*$m-$f['rail'];
            $textY=$flip?$high:$high+$imageH+32;$imageY=$flip?$high+$textH+32:$high;
            $t=type_block($c,[$m,$textY,$width,$textH],['max'=>.09,'body'=>40,'highlight'=>'color']);
            if(!$t['fits'])return composition_carousel($copies,$kit,$format,$network,$seed,$resource,$photo,[]);
            $layers=array_merge([composition_image($c,'image:page-'.$i,$m,$imageY,$width,$imageH)],$t['layers']);
        } else {
            $number = (string)($copy['n'] ?? $i); $top = $i % 2 === 1; $size = 360;
            // Text sits opposite to the shape that enters this page, and swaps on the next one.
            $numeral = cd_text('numero', $number, $m - 8, 0, 420, $size, $fonts['head'], 800, cd_ensure_contrast($pal['accent_raw'], $pal['bg'], 3.0), ['size' => $size, 'lineHeight' => 1]);
            $t = type_block($c, [$m, $high + $size + 50, $W - 2 * $m, $height - $size - 50], ['anchor' => 'top', 'max' => mb_strlen($c['title']) > 60 ? .076 : .1, 'body' => 44, 'measure' => $W * .78]);
            $used = $size + 50 + $t['h']; $start = $top ? $low - $used : $high + min(60, ($height - $used) / 2); $numeral['y'] = $start; $shift = $start + $size + 50 - $t['y'];
            foreach ($t['layers'] as $l) { $l['y'] += $shift; $layers[] = $l; } array_unshift($layers, $numeral);
        }
        $pages[$i] = ['background' => $pal['bg'], 'layers' => $layers];
    }
    // Free vertical band around a join, given what both pages write near it.
    $band = static function (int $i, float $reach) use (&$pages, $W, $H): array {
        $busy = [];
        foreach ([[$i - 1, $W - $reach, $W], [$i, 0, $reach]] as [$p, $x0, $x1]) foreach ($pages[$p]['layers'] ?? [] as $l) {
            if ($l['type'] === 'rect') continue; $b = $l['type'] === 'text' ? DesignRenderer::textBlock($l) : ['widest' => $l['w'], 'height' => $l['h']];
            if ($l['x'] < $x1 + 20 && $l['x'] + $b['widest'] > $x0 - 20) $busy[] = [$l['y'] - 34, $l['y'] + max($l['h'], $b['height']) + 34];
        }
        sort($busy); $at = 0.0; $best = [0.0, 0.0]; foreach ([...$busy, [$H, $H]] as [$a, $b]) { if ($a - $at > $best[1] - $best[0]) $best = [$at, $a]; $at = max($at, $b); }
        return $best;
    };
    if ($photo) {
        // The picture leaves the cover and ends on page two: the reason to swipe is visible.
        $second = $H; foreach ($pages[1]['layers'] ?? [] as $l) if ($l['type'] === 'text') $second = min($second, $l['y']);
        $height = $coverTop - 50; $over = !isset($pageAssets[1])&&$second - 40 >= $height * .72 ? .4 : 0; $ph = $over ? min($height, $second - 40) : $height; $pw = $W * (1 + $over);
        $cross('image:original', 0, 0, $pw, $ph, composition_image($c = ['photo' => $photo, 'resource' => $resource], 'image:original', 0, 0, $pw, $ph, ['atX' => .4]));
    }
    for ($i = $photo ? 2 : 1; $i < $n; $i++) {
        if(isset($pageAssets[$i])||isset($pageAssets[$i-1]))continue;
        $best = null;
        foreach ([.62, .5, .38, .28] as $share) { $size = $W * $share; [$a, $b] = $band($i, $size / 2); if ($b - $a >= $size * .62) { $best = [$size, $a, $b]; break; } }
        if (!$best) continue;
        [$size, $a, $b] = $best;
        // Against an edge the figure bleeds off the page; between two texts it floats centred in the gap.
        $y = $a <= 0 ? min($b - $size, $size * -.12) : ($b >= $H ? max($a, $H - $size * .88) : ($a + $b - $size) / 2); if ($a > 0 && $b < $H && $b - $a < $size) continue;
        $mask = $shapes[$i % count($shapes)];
        if ($photo && $i === intdiv($n, 2) + 1) { $cross("image:detalle-$i", $i * $W - $size / 2, $y, $size, $size, composition_image(['photo' => $photo, 'resource' => $resource], "image:detalle-$i", 0, 0, $size, $size, ['mask' => $mask])); continue; }
        $cross("trazo-$i", $i * $W - $size / 2, $y, $size, $size, ['type' => 'rect', 'color' => $tones[$pick(2, "t$i")], 'mask' => $mask]);
        $cross("trazo-trama-$i", $i * $W - $size / 2, $y, $size, $size, ['type' => 'rect', 'color' => $pal['bg'], 'mask' => $mask, 'texture' => $dna['texture'] ?: 'lines', 'opacity' => .3]);
        $small = $size * .34; [$a2, $b2] = [$y + $size * .7, $y + $size * .7 + $small]; [$fa, $fb] = $band($i, $size / 2 + $small);
        if ($a2 > $fa && $b2 < $fb) $cross("contrapunto-$i", $i * $W + $size * ($i % 2 ? .22 : -.56), $a2, $small, $small, ['type' => 'rect', 'color' => $pal['ink'], 'mask' => $shapes[($i + 1) % count($shapes)]]);
    }
    foreach ($pages as $i => &$page) {
        $under = $page['background'] === $pal['bg'] ? composition_texture(['dna' => $dna, 'frame' => $f], $pal['ink'], .1) : [];
        foreach ($strip as $s) { $x = $s['x'] - $i * $W; if ($x < $W && $x + $s['w'] > 0) $under[] = ['name' => $s['label'], 'x' => $x, 'y' => $s['y'], 'w' => $s['w'], 'h' => $s['h']] + $s['layer']; }
        $page['layers'] = array_merge($under, $page['layers']);
    }
    unset($page);
    return studio_document(['format' => $format, 'pages' => array_values($pages)]);
}

/** Engine proposal in the shape of cd_proposals(), for the flows that store design proposals. Null when it is not a clear pass. */
function composition_proposal(array $brief, array $kit, callable $resolve, string $seed, array $history = []): ?array
{
    $network = (string)($brief['platform'] ?? 'instagram'); $resource = (int)($brief['photos'][0] ?? 0); $photo = null; $secondary=null; $frame = cd_frame($brief['format']);
    if ($resource) { $file = $resolve(['type' => 'image', 'resource' => $resource, 'asset' => 0]); if (!is_string($file)) return null; $photo = photo_focus($file); }
    $second=(int)($brief['photos'][1]??0);if($second&&$second!==$resource&&($file2=$resolve(['type'=>'image','resource'=>$second,'asset'=>0])))$secondary=['resource'=>$second,'photo'=>photo_focus($file2)];
    $label = ''; $family = 'panorama'; $strategy = $kit['visual']['strategies'][0];
    if (in_array($brief['format'], ['carousel', 'vertical_carousel'], true)) {
        $copies=cd_pages_copy($brief);$pageAssets=[];
        foreach((array)($brief['page_photos']??[]) as $index=>$id){
            $index=(int)$index;$id=(int)$id;
            if($index<1||$index>=count($copies)-1||$id<=0||!($file=$resolve(['type'=>'image','resource'=>$id,'asset'=>0])))continue;
            $pageAssets[$index]=['resource'=>$id,'photo'=>photo_focus($file)];
        }
        $doc = composition_carousel($copies, $kit, $frame['format'], $network, $seed, $resource, $photo,$pageAssets);
        $used=false;foreach($doc['pages'] as $page)foreach($page['layers'] as $l)if(str_starts_with($l['name'],'image:page-'))$used=true;
        if($used)$family='editorial_storyboard';
        $label = $used?'Secuencia editorial: imágenes propias de cada mensaje':'Secuencia continua: las figuras cruzan de una página a la siguiente';
    } else {
        $name = mb_substr(trim((string)($kit['name'] ?? '')), 0, 40); $logo = !empty($kit['logo']);
        $made = composition_choose(['title' => $brief['headline'], 'body' => $brief['body'], 'kit' => $kit, 'network' => $network, 'format' => $frame['format'], 'resource' => $resource, 'photo' => $photo, 'seed' => $seed,'secondary'=>$secondary,'intent'=>['genre'=>$brief['editorial_play']['genre']??'auto','medium'=>$brief['creative_concept']['medium']??'']] + ($name !== '' && !$logo ? ['kicker' => $name, 'kicker_name' => 'brand-name'] : []), $resolve, $history);
        if (!$made) return null;
        $doc = $made['document']; $family = $made['family']; $label = $made['label']; $strategy = $made['strategy'];
    }
    if (!empty($kit['logo'])) { require_once __DIR__.'/LibraryEditorial.php'; $doc = library_editorial_brand($doc, $kit, $resolve) ?? $doc; }
    $reasons = $kit['visual']['reasons'] ? ' Según el perfil de la marca: '.implode('; ', array_slice($kit['visual']['reasons'], 0, 3)).'.' : '';
    return ['position' => 0, 'concept' => 'composition', 'name' => $label, 'family' => $family, 'strategy' => $strategy, 'palette' => composition_palette(cd_brand_roles($kit), $strategy),
        'fonts' => ['head' => $kit['heading_font'] ?? 'grotesk', 'body' => $kit['body_font'] ?? 'modern', 'accent' => $kit['body_font'] ?? 'modern'], 'rationale' => $label.'.'.$reasons, 'document' => $doc, 'slots' => []];
}
/** Families of the brand's latest engine designs, newest first. */
function composition_design_history(PDO $db, int $tenant, int $brand): array
{
    $q = $db->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(p.meta,'$.family')) FROM design_proposals p JOIN design_briefs b ON b.id=p.brief_id AND b.tenant_id=p.tenant_id WHERE b.tenant_id=? AND b.brand_id=? AND p.concept='composition' ORDER BY p.id DESC LIMIT 8");
    $q->execute([$tenant, $brand]); return array_values(array_filter($q->fetchAll(PDO::FETCH_COLUMN), 'is_string'));
}

/** Destinations shown on the brand page. */
const BRAND_STYLE_SAMPLES = [['instagram', 'portrait'], ['linkedin', 'square'], ['tiktok', 'story']];

/** First declared sentence that fits a headline; the brand's name when there is none. Never written for the brand. */
function composition_brand_line(array $kit, array $semantic, string $context): string
{
    foreach ([$semantic['values'] ?? '', $context, $semantic['brand_story'] ?? ''] as $raw) foreach (is_array($raw) ? [implode(', ', array_filter($raw, 'is_string'))] : [(string)$raw] as $text) {
        $line = trim((string)(preg_split('/(?<=[.!?])\s+|[\n;:]/u', trim($text), 2)[0] ?? ''), " .\t");
        if (mb_strlen($line) >= 10 && mb_strlen($line) <= 70) return mb_strtoupper(mb_substr($line, 0, 1)).mb_substr($line, 1);
    }
    return (string)$kit['name'];
}
function composition_style_sample(array $kit, array $semantic, string $context, int $n): ?array
{
    [$network, $format] = BRAND_STYLE_SAMPLES[$n]; $line = composition_brand_line($kit, $semantic, $context); $none = static fn() => null;
    $in = ['title' => $line, 'body' => '', 'kit' => $kit, 'network' => $network, 'format' => $format, 'resource' => 0, 'photo' => null, 'seed' => 'sample-'.$n] + ($line !== $kit['name'] ? ['kicker' => mb_substr((string)$kit['name'], 0, 40), 'kicker_name' => 'brand-name'] : []);
    // Each sample avoids the family of the previous ones, as consecutive real pieces do.
    $history = []; for ($i = 0; $i < $n; $i++) $history[] = array_values(array_intersect(array_keys($kit['visual']['families']), ['type_monument', 'shape_field', 'echo_rings', 'glyph_poster']))[($kit['visual']['seed'] + $i) % 3];
    return composition_choose($in, $none, $history)['document'] ?? null;
}

/** Never trade a large measured quality loss for a novelty or brand-style bonus.
 * Variety remains a tie breaker among comparably good rendered candidates. */
function composition_pick_reviewed(array $candidates): ?array {
    $eligible = array_values(array_filter($candidates, static fn($c) => !empty($c['review']['ok'])));
    if (!$eligible) return null;
    $peak = max(array_map(static fn($c) => (float)$c['review']['score'], $eligible));
    $best = null;
    foreach ($eligible as $c) {
        if ((float)$c['review']['score'] < $peak - 12) continue;
        if ($best === null || $c['total'] > $best['total']) $best = $c;
    }
    return $best;
}
