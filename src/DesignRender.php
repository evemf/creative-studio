<?php
declare(strict_types=1);
require_once __DIR__.'/DesignStudio.php';

/**
 * Server-side renderer for Design Studio documents (PHP GD + FreeType).
 *
 * It mirrors the browser canvas renderer in public/design.js closely enough
 * to produce previews, automatic exports and pixel-based quality checks
 * without a browser: same self-hosted typefaces, same greedy word wrap, same
 * "top" text baseline, same cover/contain + focus maths. The canvas is drawn
 * at a supersampling factor and resampled down, which gives smooth edges to
 * shapes that GD would otherwise draw aliased.
 *
 * Known differences (documented, not hidden): italic is not synthesised and
 * image filters are approximations of the CSS filters used by the editor.
 */
final class DesignRenderer
{
    /** @var callable(array):?string returns a local file path for an image layer */
    private $resolve;
    private float $s = 1.0;
    /** @var array<string,GdImage|false> */
    private array $imageCache = [];

    public function __construct(callable $resolveImage)
    {
        $this->resolve = $resolveImage;
    }

    /** Render one page. $outWidth defaults to the native format width. */
    public function page(array $doc, int $index, ?int $outWidth = null, int $supersample = 2): GdImage
    {
        [$W, $H] = DESIGN_FORMATS[$doc['format']];
        $page = $doc['pages'][$index] ?? throw new InvalidArgumentException('Página inexistente');
        $outWidth ??= $W;
        if ($outWidth < 1 || $outWidth > 4096) throw new InvalidArgumentException('Resolución de exportación fuera de límites');
        $factor = max(1, min(3, $supersample));
        if ($outWidth * $outWidth * ($H / $W) * $factor * $factor > 24000000) throw new InvalidArgumentException('La resolución y el sobremuestreo exceden el límite de renderizado');
        $this->s = max(1, min(3, $supersample)) * $outWidth / $W;
        $cw = (int)round($W * $this->s); $ch = (int)round($H * $this->s);
        $im = imagecreatetruecolor($cw, $ch);
        imagealphablending($im, true);
        $this->background($im, $page, $cw, $ch);
        foreach ($page['layers'] as $l) {
            if (!empty($l['hidden'])) continue;
            $this->layer($im, $l);
        }
        if ($cw === $outWidth) return $im;
        $oh = (int)round($H * $outWidth / $W);
        $out = imagecreatetruecolor($outWidth, $oh);
        imagecopyresampled($out, $im, 0, 0, 0, 0, $outWidth, $oh, $cw, $ch);
        imagedestroy($im);
        return $out;
    }

    /**
     * Render only the selected layers of a page on a transparent canvas (for animated overlays on video).
     * Same geometry and fonts as page(), so the overlay matches the checked composition exactly.
     */
    public function overlay(array $doc, int $index, callable $keep, int $supersample = 2): GdImage
    {
        [$W, $H] = DESIGN_FORMATS[$doc['format']];
        $page = $doc['pages'][$index] ?? throw new InvalidArgumentException('Página inexistente');
        $this->s = max(1, min(2, $supersample));
        $cw = (int)round($W * $this->s); $ch = (int)round($H * $this->s);
        $im = imagecreatetruecolor($cw, $ch);
        imagealphablending($im, false); imagesavealpha($im, true);
        imagefilledrectangle($im, 0, 0, $cw, $ch, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagealphablending($im, true);
        foreach ($page['layers'] as $l) if (empty($l['hidden']) && $keep($l)) $this->layer($im, $l);
        if ($cw === $W) return $im;
        $out = imagecreatetruecolor($W, $H);
        imagealphablending($out, false); imagesavealpha($out, true);
        imagefilledrectangle($out, 0, 0, $W, $H, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $W, $H, $cw, $ch);
        imagedestroy($im);
        return $out;
    }

    public function encode(GdImage $im, string $type = 'png', int $quality = 92): string
    {
        if (!in_array($type, ['png', 'jpeg'], true)) throw new InvalidArgumentException('Formato de exportación no válido');
        ob_start();
        try {
            $ok = $type === 'jpeg' ? imagejpeg($im, null, max(1,min(100,$quality))) : imagepng($im, null, 6);
            $bytes = (string)ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $info = $bytes !== '' ? @getimagesizefromstring($bytes) : false;
        $expected = $type === 'jpeg' ? IMAGETYPE_JPEG : IMAGETYPE_PNG;
        if (!$ok || !$info || $info[2] !== $expected || $info[0] !== imagesx($im) || $info[1] !== imagesy($im)) {
            throw new RuntimeException('La exportación gráfica no es válida');
        }
        return $bytes;
    }

    // ------------------------------------------------------------------ text metrics shared with quality checks

    /** Pixel size → GD point size (GD renders at 96 dpi). */
    public static function pt(float $px): float { return $px * 0.75; }

    /** Ascent of the em box used by canvas textBaseline='top', as a fraction of the font size. */
    public static function ascentRatio(string $file): float
    {
        static $cache = [];
        if (isset($cache[$file])) return $cache[$file];
        $ratio = 0.8;
        $f = @fopen($file, 'rb');
        if ($f) {
            $head = fread($f, 12);
            $tables = unpack('n', substr($head, 4, 2))[1];
            $dir = fread($f, 16 * $tables);
            for ($i = 0; $i < $tables; $i++) {
                $tag = substr($dir, $i * 16, 4);
                if ($tag === 'hhea') {
                    $off = unpack('N', substr($dir, $i * 16 + 8, 4))[1];
                    fseek($f, $off + 4);
                    $m = unpack('nasc/ndesc', fread($f, 4));
                    $asc = $m['asc'] > 32767 ? $m['asc'] - 65536 : $m['asc'];
                    $desc = $m['desc'] > 32767 ? $m['desc'] - 65536 : $m['desc'];
                    if ($asc > 0 && $asc - $desc > 0) $ratio = $asc / ($asc - $desc);
                }
            }
            fclose($f);
        }
        return $cache[$file] = $ratio;
    }

    public static function textWidth(string $text, string $file, float $px, float $spacing = 0.0): float
    {
        if ($text === '') return 0.0;
        if (abs($spacing) < 0.01) {
            $b = imagettfbbox(self::pt($px), 0, $file, $text);
            return (float)($b[2] - $b[0]);
        }
        $w = 0.0;
        foreach (mb_str_split($text) as $ch) {
            $b = imagettfbbox(self::pt($px), 0, $file, $ch);
            $w += ($b[2] - $b[0]) + $spacing;
        }
        return $w - $spacing;
    }

    /** Greedy wrap identical to wrapLines() in design.js. */
    public static function wrap(string $text, string $file, float $px, float $max, float $spacing = 0.0): array
    {
        $out = [];
        foreach (explode("\n", $text) as $para) {
            $line = '';
            foreach (explode(' ', $para) as $word) {
                $test = $line === '' ? $word : $line.' '.$word;
                if ($line !== '' && self::textWidth($test, $file, $px, $spacing) > $max) { $out[] = $line; $line = $word; }
                else $line = $test;
            }
            $out[] = $line;
        }
        return $out;
    }

    /** Lines and total height a text layer needs at its current size. */
    public static function textBlock(array $l, ?float $size = null): array
    {
        $size ??= (float)$l['size'];
        $text = !empty($l['uppercase']) ? mb_strtoupper(studio_render_text((string)$l['text'])) : studio_render_text((string)$l['text']);
        $file = studio_font_file((string)$l['font'], (int)$l['weight']);
        $spacing = (float)($l['letterSpacing'] ?? 0); // px, as canvas letterSpacing
        $lines = self::wrap($text, $file, $size, (float)$l['w'], $spacing);
        $widest = 0.0;
        foreach ($lines as $s) $widest = max($widest, self::textWidth($s, $file, $size, $spacing));
        return ['lines' => $lines, 'height' => count($lines) * $size * (float)$l['lineHeight'], 'widest' => $widest, 'file' => $file, 'spacing' => $spacing];
    }

    // ------------------------------------------------------------------ drawing

    private function color(GdImage $im, string $hex, float $opacity = 1.0): int
    {
        $hex = ltrim($hex, '#');
        $a = (int)round(127 * (1 - max(0.0, min(1.0, $opacity))));
        return imagecolorallocatealpha($im, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)), $a);
    }

    private function background(GdImage $im, array $p, int $w, int $h): void
    {
        if (($p['background2'] ?? '') === '') { imagefilledrectangle($im, 0, 0, $w, $h, $this->color($im, $p['background'])); return; }
        [$r1, $g1, $b1] = sscanf($p['background'], '#%02x%02x%02x');
        [$r2, $g2, $b2] = sscanf($p['background2'], '#%02x%02x%02x');
        for ($y = 0; $y < $h; $y++) {
            $t = $h > 1 ? $y / ($h - 1) : 0;
            $c = imagecolorallocate($im, (int)round($r1 + ($r2 - $r1) * $t), (int)round($g1 + ($g2 - $g1) * $t), (int)round($b1 + ($b2 - $b1) * $t));
            imageline($im, 0, $y, $w, $y, $c);
        }
    }

    private function layer(GdImage $canvas, array $l): void
    {
        $s = $this->s;
        $w = max(1, (int)round($l['w'] * $s)); $h = max(1, (int)round($l['h'] * $s));
        $rot = (float)($l['rotation'] ?? 0);
        // Text and stickers may draw outside their box (background pad, stroke): give them a margin.
        $pad = in_array($l['type'], ['text', 'sticker'], true) ? (int)ceil(max($l['size'] * 0.6, ($l['strokeWidth'] ?? 0) + 8) * $s) : 0;
        $blend = (string)($l['blend'] ?? '');
        if ((float)($l['depth'] ?? 0) > 0) $this->depth($canvas, $l, $w, $h, $rot);
        if (abs($rot) < 0.01 && $l['type'] !== 'image' && $blend === '' && ($l['mask'] ?? '') === '' && ($l['texture'] ?? '') === '') {
            $this->draw($canvas, $l, (int)round($l['x'] * $s), (int)round($l['y'] * $s), $w, $h, (float)$l['opacity']);
            return;
        }
        $tmp = imagecreatetruecolor($w + 2 * $pad, $h + 2 * $pad);
        imagesavealpha($tmp, true);
        imagealphablending($tmp, false);
        imagefill($tmp, 0, 0, imagecolorallocatealpha($tmp, 0, 0, 0, 127));
        imagealphablending($tmp, true);
        $this->draw($tmp, $l, $pad, $pad, $w, $h, 1.0);
        if (abs($rot) >= 0.01) {
            $rotated = imagerotate($tmp, -$rot, imagecolorallocatealpha($tmp, 0, 0, 0, 127));
            imagedestroy($tmp);
            $tmp = $rotated;
            imagesavealpha($tmp, true);
        }
        $cx = ($l['x'] + $l['w'] / 2) * $s; $cy = ($l['y'] + $l['h'] / 2) * $s;
        $dx = (int)round($cx - imagesx($tmp) / 2); $dy = (int)round($cy - imagesy($tmp) / 2);
        // imagefill/clip leave untouched pixels fully transparent, so blend modes only touch the drawn shape.
        if ($blend !== '') imagelayereffect($canvas, $blend === 'multiply' ? IMG_EFFECT_MULTIPLY : IMG_EFFECT_OVERLAY);
        $this->composite($canvas, $tmp, $dx, $dy, (float)$l['opacity']);
        if ($blend !== '') { imagelayereffect($canvas, IMG_EFFECT_NORMAL); imagealphablending($canvas, true); }
        imagedestroy($tmp);
    }

    /** Soft shadow of the layer's own outline: blurred at low resolution, then scaled up. */
    private function depth(GdImage $canvas, array $l, int $w, int $h, float $rot): void
    {
        $blur = min(90.0, 26 + 0.06 * min($l['w'], $l['h'])) * $this->s; $k = max(1.0, $blur / 6);
        $margin = (int)ceil($blur * 2 / $k); $sw = (int)ceil($w / $k); $sh = (int)ceil($h / $k);
        $m = imagecreatetruecolor($sw + 2 * $margin, $sh + 2 * $margin);
        $mask = (string)($l['mask'] ?? ''); if ($l['type'] === 'circle') $mask = 'circle';
        $flat = [];
        foreach (design_mask_points($mask, $sw, $sh) as [$x, $y]) array_push($flat, (int)round($x) + $margin, (int)round($y) + $margin);
        imagefilledpolygon($m, $flat, 0xFFFFFF);
        for ($i = 0; $i < 8; $i++) imagefilter($m, IMG_FILTER_GAUSSIAN_BLUR);
        $mw = imagesx($m); $mh = imagesy($m); $a = imagecreatetruecolor($mw, $mh); imagealphablending($a, false); imagesavealpha($a, true);
        $strength = 0.55 * (float)$l['depth'] * (float)$l['opacity'];
        for ($y = 0; $y < $mh; $y++) for ($x = 0; $x < $mw; $x++) imagesetpixel($a, $x, $y, (127 - (int)round((imagecolorat($m, $x, $y) & 255) / 255 * $strength * 127)) << 24);
        imagedestroy($m);
        if (abs($rot) >= 0.01) { $r = imagerotate($a, -$rot, imagecolorallocatealpha($a, 0, 0, 0, 127)); imagedestroy($a); $a = $r; imagesavealpha($a, true); }
        $dw = (int)round(imagesx($a) * $k); $dh = (int)round(imagesy($a) * $k);
        $cx = ($l['x'] + $l['w'] / 2) * $this->s; $cy = ($l['y'] + $l['h'] / 2) * $this->s + $blur * 0.45;
        imagecopyresampled($canvas, $a, (int)round($cx - $dw / 2), (int)round($cy - $dh / 2), 0, 0, $dw, $dh, imagesx($a), imagesy($a));
        imagedestroy($a);
    }

    /** Repeating print texture painted in the layer colour. */
    private function texture(GdImage $im, array $l, int $x, int $y, int $w, int $h, float $opacity): void
    {
        $n = DESIGN_TEXTURE_TILE[$l['texture']]; $size = max(1, (int)round($n * $this->s));
        $tile = imagecreatetruecolor($size, $size); imagealphablending($tile, false); imagesavealpha($tile, true);
        [$r, $g, $b] = sscanf($l['color'], '#%02x%02x%02x');
        for ($j = 0; $j < $size; $j++) for ($i = 0; $i < $size; $i++) {
            $a = design_texture_alpha($l['texture'], (int)floor($i / $this->s), (int)floor($j / $this->s)) * $opacity;
            imagesetpixel($tile, $i, $j, ((127 - (int)round(127 * $a)) << 24) | ($r << 16) | ($g << 8) | $b);
        }
        imagesettile($im, $tile);
        imagefilledrectangle($im, $x, $y, $x + $w - 1, $y + $h - 1, IMG_COLOR_TILED);
        imagedestroy($tile);
    }

    /** Alpha-aware copy with global opacity. */
    private function composite(GdImage $dst, GdImage $src, int $dx, int $dy, float $opacity): void
    {
        if ($opacity >= 0.995) { imagecopy($dst, $src, $dx, $dy, 0, 0, imagesx($src), imagesy($src)); return; }
        // Scale the alpha channel; layers with partial opacity are rare and small in practice.
        $w = imagesx($src); $h = imagesy($src);
        imagealphablending($src, false);
        for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($src, $x, $y);
            $a = ($c >> 24) & 0x7F;
            if ($a === 127) continue;
            $na = 127 - (int)round((127 - $a) * $opacity);
            imagesetpixel($src, $x, $y, ($c & 0xFFFFFF) | ($na << 24));
        }
        imagealphablending($src, true);
        imagecopy($dst, $src, $dx, $dy, 0, 0, $w, $h);
    }

    private function draw(GdImage $im, array $l, int $x, int $y, int $w, int $h, float $opacity): void
    {
        $s = $this->s;
        switch ($l['type']) {
            case 'rect':
            case 'line':
                if (($l['texture'] ?? '') !== '') { $this->texture($im, $l, $x, $y, $w, $h, $opacity); if (($l['mask'] ?? '') !== '') $this->clipLayer($im, $l, $x, $y, $w, $h); break; }
                if (($l['fade'] ?? '') !== '') { $this->fade($im, $l, $x, $y, $w, $h, $opacity); if (($l['mask'] ?? '') !== '') $this->clipLayer($im, $l, $x, $y, $w, $h); break; }
                if (($l['mask'] ?? '') !== '') {
                    $flat = []; foreach (design_mask_points($l['mask'], $w, $h) as [$px, $py]) array_push($flat, (int)round($x + $px), (int)round($y + $py));
                    imagefilledpolygon($im, $flat, $this->color($im, $l['color'], $opacity)); break;
                }
                $this->roundRect($im, $x, $y, $w, $h, (int)round($l['radius'] * $s), $this->color($im, $l['color'], $opacity));
                if (!empty($l['stroke']) && $l['strokeWidth'] > 0) $this->strokeRect($im, $x, $y, $w, $h, (int)round($l['strokeWidth'] * $s), $this->color($im, $l['stroke'], $opacity));
                break;
            case 'circle':
                imagefilledellipse($im, $x + intdiv($w, 2), $y + intdiv($h, 2), $w, $h, $this->color($im, $l['color'], $opacity));
                if (!empty($l['stroke']) && $l['strokeWidth'] > 0) {
                    imagesetthickness($im, max(1, (int)round($l['strokeWidth'] * $s)));
                    imageellipse($im, $x + intdiv($w, 2), $y + intdiv($h, 2), $w, $h, $this->color($im, $l['stroke'], $opacity));
                    imagesetthickness($im, 1);
                }
                break;
            case 'image':
                $this->image($im, $l, $x, $y, $w, $h);
                break;
            case 'text':
                $this->text($im, $l, $x, $y, $opacity);
                break;
            case 'sticker':
                $this->roundRect($im, $x, $y, $w, $h, (int)round(28 * $s), $this->color($im, '#ffffff', $opacity));
                $label = ['link' => 'ENLACE', 'question' => 'PREGUNTA', 'poll' => 'ENCUESTA', 'countdown' => 'CUENTA ATRÁS', 'mention' => '@', 'hashtag' => '#', 'location' => 'UBICACIÓN'][$l['sticker']] ?? 'ENLACE';
                $text = trim((string)$l['text']) !== '' ? mb_strtoupper((string)$l['text']) : $label;
                $file = studio_font_file('modern', 800);
                $px = min($l['h'], $l['w']) * 0.3 * $s;
                $tw = self::textWidth($text, $file, $px);
                imagettftext($im, self::pt($px), 0, (int)round($x + ($w - $tw) / 2), (int)round($y + $h / 2 + $px * 0.36), $this->color($im, $l['color'], $opacity), $file, $text);
                break;
        }
    }

    private function fade(GdImage $im, array $l, int $x, int $y, int $w, int $h, float $opacity): void
    {
        [$r, $g, $b] = sscanf($l['color'], '#%02x%02x%02x');
        if ($l['fade'] === 'radial') {
            // Vignette: transparent centre, layer colour at the edges. Drawn small and scaled: gradients carry no detail.
            $n = 96; $g2 = imagecreatetruecolor($n, $n); imagealphablending($g2, false); imagesavealpha($g2, true);
            for ($j = 0; $j < $n; $j++) for ($i = 0; $i < $n; $i++) {
                $t = min(1.0, max(0.0, (hypot(($i + .5) / $n * 2 - 1, ($j + .5) / $n * 2 - 1) - .35) / .95)); $t = $t * $t * (3 - 2 * $t);
                imagesetpixel($g2, $i, $j, ((127 - (int)round(127 * $t * $opacity)) << 24) | ($r << 16) | ($g << 8) | $b);
            }
            imagecopyresampled($im, $g2, $x, $y, 0, 0, $w, $h, $n, $n); imagedestroy($g2);
            return;
        }
        if (in_array($l['fade'], ['left', 'right'], true)) {
            for ($i = 0; $i < $w; $i++) {
                $t = $w > 1 ? $i / ($w - 1) : 1; if ($l['fade'] === 'left') $t = 1 - $t; $t = $t * $t * (3 - 2 * $t);
                imageline($im, $x + $i, $y, $x + $i, $y + $h - 1, imagecolorallocatealpha($im, $r, $g, $b, 127 - (int)round(127 * $t * $opacity)));
            }
            return;
        }
        for ($i = 0; $i < $h; $i++) {
            $t = $h > 1 ? $i / ($h - 1) : 1;
            if (($l['fade'] ?? '') === 'up') $t = 1 - $t;
            $t = $t * $t * (3 - 2 * $t); // smoothstep: soft start like a photographic grad filter
            $c = imagecolorallocatealpha($im, $r, $g, $b, 127 - (int)round(127 * $t * $opacity));
            imageline($im, $x, $y + $i, $x + $w - 1, $y + $i, $c);
        }
    }

    /** Clip a temporary layer (transparent outside its own drawing) to its mask. */
    private function clipLayer(GdImage $im, array $l, int $x, int $y, int $w, int $h): void
    {
        design_clip_polygon($im, array_map(static fn($p) => [$p[0] + $x, $p[1] + $y], design_mask_points($l['mask'], $w, $h)));
    }

    private function roundRect(GdImage $im, int $x, int $y, int $w, int $h, int $r, int $c): void
    {
        $r = max(0, min($r, intdiv($w, 2), intdiv($h, 2)));
        if ($r < 2) { imagefilledrectangle($im, $x, $y, $x + $w - 1, $y + $h - 1, $c); return; }
        imagefilledrectangle($im, $x + $r, $y, $x + $w - 1 - $r, $y + $h - 1, $c);
        imagefilledrectangle($im, $x, $y + $r, $x + $r - 1, $y + $h - 1 - $r, $c);
        imagefilledrectangle($im, $x + $w - $r, $y + $r, $x + $w - 1, $y + $h - 1 - $r, $c);
        foreach ([[$x + $r, $y + $r, 180], [$x + $w - 1 - $r, $y + $r, 270], [$x + $w - 1 - $r, $y + $h - 1 - $r, 0], [$x + $r, $y + $h - 1 - $r, 90]] as [$cx, $cy, $start]) {
            imagefilledarc($im, $cx, $cy, 2 * $r, 2 * $r, $start, $start + 90, $c, IMG_ARC_PIE);
        }
    }

    private function strokeRect(GdImage $im, int $x, int $y, int $w, int $h, int $t, int $c): void
    {
        imagefilledrectangle($im, $x, $y, $x + $w - 1, $y + $t - 1, $c);
        imagefilledrectangle($im, $x, $y + $h - $t, $x + $w - 1, $y + $h - 1, $c);
        imagefilledrectangle($im, $x, $y + $t, $x + $t - 1, $y + $h - $t - 1, $c);
        imagefilledrectangle($im, $x + $w - $t, $y + $t, $x + $w - 1, $y + $h - $t - 1, $c);
    }

    private function load(array $l): GdImage|false
    {
        $key = ($l['resource'] ? 'r' : 'a').($l['resource'] ?: $l['asset']);
        if (array_key_exists($key, $this->imageCache)) return $this->imageCache[$key];
        $path = ($this->resolve)($l);
        if (!$path || !is_file($path) || filesize($path) > 50 * 1024 * 1024) throw new RuntimeException('Recurso gráfico no disponible o demasiado grande');
        $dim = @getimagesize($path);
        if (!$dim || $dim[0] < 1 || $dim[1] < 1 || $dim[0] * $dim[1] > 40000000) throw new RuntimeException('Dimensiones de imagen inválidas');
        $img = @imagecreatefromstring((string)file_get_contents($path));
        if (!$img) throw new RuntimeException('No se pudo decodificar el recurso gráfico');
        if ($img) { imagepalettetotruecolor($img); imagealphablending($img, true); imagesavealpha($img, true); }
        return $this->imageCache[$key] = $img;
    }

    private function image(GdImage $canvas, array $l, int $x, int $y, int $w, int $h): void
    {
        $src = $this->load($l);
        $frame = imagecreatetruecolor($w, $h);
        imagesavealpha($frame, true);
        imagealphablending($frame, false);
        imagefill($frame, 0, 0, imagecolorallocatealpha($frame, 0, 0, 0, 127));
        imagealphablending($frame, true);
        if (!$src) {
            imagefilledrectangle($frame, 0, 0, $w, $h, imagecolorallocate($frame, 0xdd, 0xdd, 0xdd));
        } else {
            $iw = imagesx($src); $ih = imagesy($src);
            $sc = $l['fit'] === 'contain' ? min($w / $iw, $h / $ih) : max($w / $iw, $h / $ih);
            $dw = (int)ceil($iw * $sc); $dh = (int)ceil($ih * $sc);
            $dx = (int)round(($w - $dw) * $l['focusX']); $dy = (int)round(($h - $dh) * $l['focusY']);
            imagecopyresampled($frame, $src, $dx, $dy, 0, 0, $dw, $dh, $iw, $ih);
            if ($l['flipX'] && $l['flipY']) imageflip($frame, IMG_FLIP_BOTH);
            elseif ($l['flipX']) imageflip($frame, IMG_FLIP_HORIZONTAL);
            elseif ($l['flipY']) imageflip($frame, IMG_FLIP_VERTICAL);
            $this->filters($frame, $l);
        }
        $r = (int)round($l['radius'] * $this->s);
        if (($l['mask'] ?? '') !== '') design_clip_polygon($frame, design_mask_points($l['mask'], $w, $h));
        elseif ($r > 1) $this->clipCorners($frame, min($r, intdiv($w, 2), intdiv($h, 2)));
        $this->composite($canvas, $frame, $x, $y, (float)$l['opacity']);
        imagedestroy($frame);
        if (!empty($l['stroke']) && $l['strokeWidth'] > 0) {
            $color = $this->color($canvas, $l['stroke'], (float)$l['opacity']); $t = max(1, (int)round($l['strokeWidth'] * $this->s));
            if (($l['mask'] ?? '') === '') $this->strokeRect($canvas, $x, $y, $w, $h, $t, $color);
            else {
                $flat = []; foreach (design_mask_points($l['mask'], $w, $h) as [$px, $py]) array_push($flat, (int)round($x + $px), (int)round($y + $py));
                imagesetthickness($canvas, $t); imagepolygon($canvas, $flat, $color); imagesetthickness($canvas, 1);
            }
        }
    }

    /** Approximations of the CSS filters applied by the editor. */
    private function filters(GdImage $im, array $l): void
    {
        if (abs($l['brightness'] - 1) > 0.01) imagefilter($im, IMG_FILTER_BRIGHTNESS, (int)round(($l['brightness'] - 1) * 160));
        if (abs($l['contrast'] - 1) > 0.01) imagefilter($im, IMG_FILTER_CONTRAST, (int)round(-($l['contrast'] - 1) * 60));
        $gray = max((float)$l['grayscale'], $l['saturate'] < 1 ? 1 - (float)$l['saturate'] : 0.0);
        if ($gray > 0.01) {
            $copy = imagecreatetruecolor(imagesx($im), imagesy($im));
            imagecopy($copy, $im, 0, 0, 0, 0, imagesx($im), imagesy($im));
            imagefilter($copy, IMG_FILTER_GRAYSCALE);
            imagecopymerge($im, $copy, 0, 0, 0, 0, imagesx($im), imagesy($im), (int)round(100 * min(1.0, $gray)));
            imagedestroy($copy);
        }
        if (($l['duoDark'] ?? '') !== '') {
            // Linear gradient map dark + (light - dark) × grey, with native operations only.
            [$dr, $dg, $db] = sscanf($l['duoDark'], '#%02x%02x%02x'); [$lr, $lg, $lb] = sscanf($l['duoLight'], '#%02x%02x%02x');
            $w = imagesx($im); $h = imagesy($im);
            imagefilter($im, IMG_FILTER_GRAYSCALE);
            imagelayereffect($im, IMG_EFFECT_MULTIPLY);
            imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, imagecolorallocate($im, max(0, $lr - $dr), max(0, $lg - $dg), max(0, $lb - $db)));
            imagelayereffect($im, IMG_EFFECT_NORMAL); imagealphablending($im, true);
            imagefilter($im, IMG_FILTER_COLORIZE, $dr, $dg, $db);
        }
        for ($i = 0, $n = (int)min(12, round($l['blur'] * $this->s / 2)); $i < $n; $i++) imagefilter($im, IMG_FILTER_GAUSSIAN_BLUR);
    }

    private function clipCorners(GdImage $im, int $r): void
    {
        $w = imagesx($im); $h = imagesy($im);
        imagealphablending($im, false);
        $clear = imagecolorallocatealpha($im, 0, 0, 0, 127);
        for ($j = 0; $j < $r; $j++) for ($i = 0; $i < $r; $i++) {
            $d = sqrt(($r - $i - 0.5) ** 2 + ($r - $j - 0.5) ** 2);
            if ($d <= $r) continue;
            foreach ([[$i, $j], [$w - 1 - $i, $j], [$i, $h - 1 - $j], [$w - 1 - $i, $h - 1 - $j]] as [$px, $py]) imagesetpixel($im, $px, $py, $clear);
        }
        imagealphablending($im, true);
    }

    private function text(GdImage $im, array $l, int $x, int $y, float $opacity): void
    {
        $s = $this->s;
        $px = (float)$l['size'] * $s;
        // Line breaks are decided once, at design size: a preview at any scale breaks exactly like the export.
        $block = self::textBlock($l); $block['widest'] *= $s; $block['spacing'] *= $s;
        $file = $block['file']; $lines = $block['lines']; $lh = $px * $l['lineHeight'];
        $w = $l['w'] * $s;
        if (!empty($l['bg'])) {
            $pad = $px * 0.35;
            $wmax = min($w, max(1.0, $block['widest']));
            $bx = $l['align'] === 'center' ? $x + ($w - $wmax) / 2 : ($l['align'] === 'right' ? $x + $w - $wmax : $x);
            $this->roundRect($im, (int)round($bx - $pad), (int)round($y - $pad * 0.6), (int)round($wmax + $pad * 2), (int)round(count($lines) * $lh + $pad * 1.2), (int)round($l['radius'] > 0 ? $l['radius'] * $s : $pad * 0.8), $this->color($im, $l['bg'], $opacity));
        }
        $ascent = self::ascentRatio($file) * $px;
        $fg = $this->color($im, $l['color'], $opacity);
        $segments = ($l['highlight'] ?? '') !== '' ? design_highlight_segments($lines, !empty($l['uppercase']) ? mb_strtoupper($l['highlight']) : $l['highlight']) : null;
        foreach ($lines as $i => $line) {
            $lw = self::textWidth($line, $file, $px, $block['spacing']);
            $lx = $l['align'] === 'center' ? $x + ($w - $lw) / 2 : ($l['align'] === 'right' ? $x + $w - $lw : $x);
            $by = $y + $i * $lh + $ascent;
            $marks = [];
            if ($segments) {
                $prefix = '';
                foreach ($segments[$i] as [$part, $on]) {
                    if ($on) { $sx = $lx + self::advance($prefix, $part, $file, $px, $block['spacing']); $core = rtrim($part); $marks[] = [$core, $sx, self::textWidth($core, $file, $px, $block['spacing'])]; }
                    $prefix .= $part;
                }
                foreach ($marks as [, $sx, $sw]) {
                    $mc = $this->color($im, $l['highlightColor'], $opacity);
                    if ($l['highlightStyle'] === 'marker') imagefilledrectangle($im, (int)round($sx - $px * .1), (int)round($by - $px * .8), (int)round($sx + $sw + $px * .1), (int)round($by + $px * .2), $mc);
                    if ($l['highlightStyle'] === 'underline') imagefilledrectangle($im, (int)round($sx), (int)round($by + $px * .1), (int)round($sx + $sw), (int)round($by + $px * .19), $mc);
                }
            }
            if (!empty($l['shadow'])) $this->glyphs($im, $line, $lx + 0, $by + $px * 0.06, $px, $file, $block['spacing'], $this->color($im, '#000000', 0.35 * $opacity));
            if (!empty($l['stroke']) && $l['strokeWidth'] > 0) {
                $r = $l['strokeWidth'] * $s / 2; $sc = $this->color($im, $l['stroke'], $opacity);
                for ($a = 0; $a < 360; $a += 30) $this->glyphs($im, $line, $lx + cos(deg2rad($a)) * $r, $by + sin(deg2rad($a)) * $r, $px, $file, $block['spacing'], $sc);
            }
            if ($marks && $l['highlightStyle'] === 'color') {
                $prefix = '';
                foreach ($segments[$i] as [$part, $on]) {
                    $this->glyphs($im, $part, $lx + self::advance($prefix, $part, $file, $px, $block['spacing']), $by, $px, $file, $block['spacing'], $on ? $this->color($im, $l['highlightColor'], $opacity) : $fg);
                    $prefix .= $part;
                }
            } else $this->glyphs($im, $line, $lx, $by, $px, $file, $block['spacing'], $fg);
        }
    }

    /** Pen position after $prefix when $next follows, measured on real metrics (trailing spaces included). */
    private static function advance(string $prefix, string $next, string $file, float $px, float $spacing): float
    {
        if ($prefix === '') return 0.0;
        $probe = mb_substr(ltrim($next), 0, 1); if ($probe === '') return self::textWidth($prefix, $file, $px, $spacing);
        return self::textWidth($prefix.$probe, $file, $px, $spacing) - self::textWidth($probe, $file, $px, $spacing);
    }

    private function glyphs(GdImage $im, string $text, float $x, float $baseline, float $px, string $file, float $spacing, int $color): void
    {
        if (abs($spacing) < 0.01) { imagettftext($im, self::pt($px), 0, (int)round($x), (int)round($baseline), $color, $file, $text); return; }
        foreach (mb_str_split($text) as $ch) {
            imagettftext($im, self::pt($px), 0, (int)round($x), (int)round($baseline), $color, $file, $ch);
            $b = imagettfbbox(self::pt($px), 0, $file, $ch);
            $x += ($b[2] - $b[0]) + $spacing;
        }
    }
}

/**
 * Verify that the final preview contains visible editable text, rather than
 * relying on a sparse grid of sampled colours (which misses thin glyphs).
 * Render the same composition without text and compare all preview pixels.
 * Backgrounds, photos and gradients alone cannot satisfy this check.
 */
function design_preview_has_visible_text(array $doc, int $page, callable $resolve): bool {
    $layers = $doc['pages'][$page]['layers'] ?? [];
    $withoutText = $doc;
    $referenceLayers = [];
    $hasText = false;
    foreach ($layers as $layer) {
        if ($layer['type'] !== 'text' || !empty($layer['hidden'])) {
            $referenceLayers[] = $layer;
            continue;
        }
        if (trim((string)$layer['text']) !== '' && (float)$layer['opacity'] > 0) $hasText = true;
        // Preserve the text box itself: a coloured label with invisible ink
        // is not evidence that the glyphs have actually been drawn.
        if (($layer['bg'] ?? '') !== '') {
            $layer['color'] = $layer['bg'];
            $layer['shadow'] = false;
            $layer['stroke'] = '';
            $layer['strokeWidth'] = 0;
            $referenceLayers[] = $layer;
        }
    }
    if (!$hasText) return false;
    $withoutText['pages'][$page]['layers'] = $referenceLayers;
    $renderer = new DesignRenderer($resolve);
    $full = $renderer->page($doc, $page, 540, 2);
    try {
        $plain = $renderer->page($withoutText, $page, 540, 2);
        try {
            $w = imagesx($full); $h = imagesy($full);
            $minimum = max(24, (int)ceil($w * $h * 0.0005));
            $changed = 0;
            for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) {
                $a = imagecolorat($full, $x, $y); $b = imagecolorat($plain, $x, $y);
                if ($a === $b) continue;
                $delta = max(abs((($a >> 16) & 255) - (($b >> 16) & 255)),
                    abs((($a >> 8) & 255) - (($b >> 8) & 255)), abs(($a & 255) - ($b & 255)));
                if ($delta >= 24 && ++$changed >= $minimum) return true;
            }
            return false;
        } finally { imagedestroy($plain); }
    } finally { imagedestroy($full); }
}

/** Resolver for a tenant: brand resources by id, publication assets by id. Never crosses tenants. */
function design_media_resolver(PDO $db, int $tenant, int $brand): callable
{
    require_once __DIR__.'/Assets.php';
    return static function (array $l) use ($db, $tenant, $brand): ?string {
        if ($l['resource']) {
            $s = $db->prepare("SELECT filename FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png','image/webp')");
            $s->execute([$l['resource'], $tenant, $brand]);
        } else {
            $s = $db->prepare("SELECT filename FROM publication_assets WHERE id=? AND tenant_id=? AND mime IN ('image/jpeg','image/png')");
            $s->execute([$l['asset'], $tenant]);
        }
        $f = $s->fetchColumn();
        return is_string($f) && preg_match('/^[a-f0-9]{48}$/D', $f) ? asset_root().'/'.$f : null;
    };
}
