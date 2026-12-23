<?php
declare(strict_types=1);

/**
 * Layer effects shared by the server renderer (GD) and the editor canvas
 * (public/design-effects.js): shape masks, duotone, print textures, blend modes,
 * soft depth and highlighted words. Both sides use the same outlines and the same
 * arithmetic, so what is edited is what is previewed, exported and published.
 */
const DESIGN_MASKS = ['circle' => 'Círculo', 'arch' => 'Arco', 'blob' => 'Orgánica', 'pebble' => 'Canto rodado', 'leaf' => 'Hoja', 'quarter' => 'Cuarto de círculo',
    'slantRight' => 'Corte diagonal derecho', 'slantLeft' => 'Corte diagonal izquierdo', 'slantBottom' => 'Corte inferior', 'slantTop' => 'Corte superior', 'wave' => 'Onda', 'torn' => 'Papel rasgado', 'burst' => 'Estrella'];
const DESIGN_TEXTURES = ['grain' => 'Grano de impresión', 'dots' => 'Trama de puntos', 'lines' => 'Líneas diagonales', 'grid' => 'Cuadrícula'];
const DESIGN_BLENDS = ['multiply' => 'Multiplicar', 'overlay' => 'Superponer'];
const DESIGN_FADES = ['down' => 'Hacia abajo', 'up' => 'Hacia arriba', 'left' => 'Hacia la izquierda', 'right' => 'Hacia la derecha', 'radial' => 'Radial'];
const DESIGN_HIGHLIGHTS = ['color' => 'Color', 'marker' => 'Rotulador', 'underline' => 'Subrayado'];

/** Outline of a mask in a w×h box, as [x, y] points. Mirrors maskPoints() in design-effects.js. */
function design_mask_points(string $mask, float $w, float $h): array
{
    $p = [];
    $polar = static function (callable $r, int $n = 120) use (&$p, $w, $h): void {
        $raw = []; $minX = $minY = INF; $maxX = $maxY = -INF;
        for ($i = 0; $i < $n; $i++) {
            $t = 2 * M_PI * $i / $n; $x = $r($t) * cos($t); $y = $r($t) * sin($t); $raw[] = [$x, $y];
            $minX = min($minX, $x); $maxX = max($maxX, $x); $minY = min($minY, $y); $maxY = max($maxY, $y);
        }
        foreach ($raw as [$x, $y]) $p[] = [($x - $minX) / ($maxX - $minX) * $w, ($y - $minY) / ($maxY - $minY) * $h];
    };
    $hash = static function (int $i): float { $v = sin($i * 12.9898) * 43758.5453; return $v - floor($v); };
    switch ($mask) {
        case 'circle': $polar(static fn($t) => 1.0); break;
        case 'blob': $polar(static fn($t) => 1 + .11 * sin(2 * $t + .6) + .08 * sin(3 * $t + 2.1)); break;
        case 'pebble': $polar(static fn($t) => 1 / pow(pow(abs(cos($t)), 3.2) + pow(abs(sin($t)), 3.2), 1 / 3.2) * (1 + .05 * sin($t + .8))); break;
        case 'burst': $polar(static fn($t) => 1 - .09 * (1 - abs(2 * (($t * 9 / M_PI) - floor($t * 9 / M_PI)) - 1)), 216); break;
        case 'arch':
            $r = min($w / 2, $h); $p = [[0, $h]];
            for ($i = 0; $i <= 60; $i++) { $t = M_PI + M_PI * $i / 60; $p[] = [$w / 2 + $w / 2 * cos($t), $r + $r * sin($t)]; }
            $p[] = [$w, $h]; break;
        case 'leaf':
            $r = min($w, $h) * .5; $p = [[0, 0], [$w - $r, 0]];
            for ($i = 0; $i <= 30; $i++) { $t = -M_PI / 2 + M_PI / 2 * $i / 30; $p[] = [$w - $r + $r * cos($t), $r + $r * sin($t)]; }
            $p[] = [$w, $h]; $p[] = [$r, $h];
            for ($i = 0; $i <= 30; $i++) { $t = M_PI / 2 + M_PI / 2 * $i / 30; $p[] = [$r + $r * cos($t), $h - $r + $r * sin($t)]; }
            break;
        case 'quarter':
            $p = [[0, $h]];
            for ($i = 0; $i <= 60; $i++) { $t = -M_PI / 2 + M_PI / 2 * $i / 60; $p[] = [$w * cos($t), $h + $h * sin($t)]; }
            break;
        case 'slantRight': $p = [[0, 0], [$w, 0], [$w * .82, $h], [0, $h]]; break;
        case 'slantLeft': $p = [[$w * .18, 0], [$w, 0], [$w, $h], [0, $h]]; break;
        case 'slantBottom': $p = [[0, 0], [$w, 0], [$w, $h * .86], [0, $h]]; break;
        case 'slantTop': $p = [[0, $h * .14], [$w, 0], [$w, $h], [0, $h]]; break;
        case 'wave':
            $p = [[0, 0], [$w, 0]];
            for ($i = 60; $i >= 0; $i--) $p[] = [$w * $i / 60, $h * (.95 + .05 * sin(3 * M_PI * $i / 60 + .5))];
            break;
        case 'torn':
            $p = [[0, 0], [$w, 0]]; $d = min(26.0 * $w / 1080 + 6, $h * .05);
            for ($i = 90; $i >= 0; $i--) $p[] = [$w * $i / 90, $h - $d * $hash($i + 1)];
            break;
        default: $p = [[0, 0], [$w, 0], [$w, $h], [0, $h]];
    }
    return $p;
}

/** Alpha (0–1) of a print texture at a pixel of its repeating tile. Mirrors textureTile() in design-effects.js. */
const DESIGN_TEXTURE_TILE = ['grain' => 160, 'dots' => 22, 'lines' => 26, 'grid' => 90];
function design_texture_alpha(string $texture, int $x, int $y): float
{
    if ($texture === 'grain') {
        // 32-bit integer hash: identical to Math.imul arithmetic in the browser.
        $n = ($x * 374761393 + $y * 668265263) & 0xFFFFFFFF;
        $n = (($n ^ ($n >> 13)) * 1274126177) & 0xFFFFFFFF;
        return (($n ^ ($n >> 16)) & 255) / 255 * .55;
    }
    if ($texture === 'dots') return max(0.0, min(1.0, 4.5 - hypot($x - 10.5, $y - 10.5)));
    if ($texture === 'lines') return (($x + $y) % 26) < 3 ? 1.0 : 0.0;
    if ($texture === 'grid') return $x < 2 || $y < 2 ? 1.0 : 0.0;
    return 0.0;
}

/** Clip a truecolor image to an outline by clearing every span outside it (scanline, no per-pixel work). */
function design_clip_polygon(GdImage $im, array $points): void
{
    $w = imagesx($im); $h = imagesy($im); $n = count($points);
    imagealphablending($im, false);
    $clear = imagecolorallocatealpha($im, 0, 0, 0, 127);
    for ($y = 0; $y < $h; $y++) {
        $yy = $y + .5; $xs = [];
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$x1, $y1] = $points[$i]; [$x2, $y2] = $points[$j];
            if (($y1 > $yy) !== ($y2 > $yy)) $xs[] = $x1 + ($yy - $y1) / ($y2 - $y1) * ($x2 - $x1);
        }
        sort($xs);
        $from = 0;
        for ($k = 0; $k + 1 < count($xs); $k += 2) {
            $a = (int)round($xs[$k]); $b = (int)round($xs[$k + 1]);
            if ($a > $from) imagefilledrectangle($im, $from, $y, min($w, $a) - 1, $y, $clear);
            $from = max($from, $b);
        }
        if ($from < $w) imagefilledrectangle($im, $from, $y, $w - 1, $y, $clear);
    }
    imagealphablending($im, true);
}

/**
 * Character ranges of a highlighted phrase inside wrapped lines: list per line of [text, highlighted].
 * A phrase that no longer appears in the text (edited or translated) simply highlights nothing.
 */
function design_highlight_segments(array $lines, string $phrase): array
{
    $out = array_map(static fn(string $l) => [[$l, false]], $lines);
    $phrase = trim(preg_replace('/\s+/u', ' ', $phrase) ?? '');
    if ($phrase === '') return $out;
    $joined = implode(' ', $lines);
    $at = mb_stripos($joined, $phrase);
    if ($at === false) return $out;
    $end = $at + mb_strlen($phrase); $offset = 0;
    foreach ($lines as $i => $line) {
        $len = mb_strlen($line);
        $a = max(0, min($len, $at - $offset)); $b = max(0, min($len, $end - $offset));
        if ($b > $a) $out[$i] = array_values(array_filter([[mb_substr($line, 0, $a), false], [mb_substr($line, $a, $b - $a), true], [mb_substr($line, $b), false]], static fn($s) => $s[0] !== ''));
        $offset += $len + 1;
    }
    return $out;
}

/** True when a layer uses anything beyond the plain rect/ellipse/text vocabulary. */
function design_layer_has_effects(array $l): bool
{
    foreach (['mask', 'texture', 'blend', 'duoDark', 'highlight'] as $k) if (($l[$k] ?? '') !== '') return true;
    return (float)($l['depth'] ?? 0) > 0;
}
