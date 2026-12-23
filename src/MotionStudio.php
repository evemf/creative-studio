<?php
declare(strict_types=1);
require_once __DIR__.'/CompositionEngine.php';
require_once __DIR__.'/MediaTools.php';

/**
 * Motion pieces from the brand's own compositions. Every scene is a complete design document of the
 * composition engine; the animation moves its real layers (photograph, shapes, headline lines, body)
 * and always settles on the exact design, so what was reviewed as a still is what the viewer reads.
 * Local GD + FFmpeg: no model, no external call. It is motion graphics, never presented as filmed or neural video.
 */
const MOTION_FPS = 30;
const MOTION_JOIN = 0.5; // seconds shared by two consecutive scenes

/** Design format whose proportions match the requested video. */
function motion_format(int $w, int $h): string
{
    $best = 'story'; $gap = INF;
    foreach (DESIGN_FORMATS as $name => [$fw, $fh]) if (($d = abs($fw / $fh - $w / $h)) < $gap) { $gap = $d; $best = $name; }
    return $best;
}

/** One idea per scene. Sentences are shown whole or the text stays together: nothing is cut or rewritten. */
function motion_script(string $title, string $copy, string $cta, string $brand): array
{
    $sentences = array_values(array_filter(array_map('trim', preg_split('/(?<=[.!?…])\s+(?=[\p{Lu}¿¡«“"\d])/u', trim($copy)) ?: [])));
    $parts = count($sentences) >= 2 && count($sentences) <= 3 && max(array_map('mb_strlen', $sentences)) <= 130 && min(array_map('mb_strlen', $sentences)) >= 12 ? $sentences : [trim($copy)];
    $out = [['role' => 'hook', 'text' => trim($title)]];
    foreach ($parts as $p) if ($p !== '') $out[] = ['role' => 'idea', 'text' => $p];
    $out[] = ['role' => 'close', 'text' => $cta !== '' && mb_strlen($cta) <= 100 ? $cta : $brand];
    return $out;
}

/** Comfortable reading time plus the entrance, in half seconds so the video editor keeps the same timing. */
function motion_seconds(string $text, string $role): float
{
    $words = max(1, count(preg_split('/\s+/u', trim($text)) ?: []));
    return max($role === 'idea' ? 3.0 : 2.5, min(7.0, round((1.3 + $words * .3) * 2) / 2));
}

/**
 * @param list<int> $resources brand images that suit the message, best first (may be empty)
 * @return array{format:string,scenes:list<array>}|null null when no complete storyboard passes review
 */
function motion_storyboard(array $script, array $kit, string $network, string $format, string $seed, array $resources, callable $resolve): ?array
{
    $kit['visual'] ??= brand_visual_system(['name' => (string)($kit['name'] ?? $seed)], [], $kit);
    $photos = [];
    foreach (array_slice(array_values(array_unique(array_filter(array_map('intval', $resources)))), 0, 3) as $id) {
        $file = $resolve(['type' => 'image', 'resource' => $id, 'asset' => 0]);
        if (is_string($file) && is_file($file)) $photos[] = ['resource' => $id, 'photo' => photo_focus($file)];
    }
    $name = mb_substr(trim((string)($kit['name'] ?? '')), 0, 40); $strategies = $kit['visual']['strategies']; $history = []; $scenes = []; $last = count($script) - 1;
    foreach ($script as $i => $s) {
        // The picture opens, returns with another reading, and leaves the ideas in between to type and shape.
        $slot = ($i % 2 === 0 ? ($photos[intdiv($i, 2) % max(1, count($photos))] ?? null) : ($photos[1 + intdiv($i, 2)] ?? null));
        $made = null;
        foreach ($slot ? [[$slot, $history], [null, $history], [null, []]] : [[null, $history], [null, []]] as [$picture, $avoid]) {
            $made = composition_choose(['avoid' => $avoid, 'title' => $s['text'], 'body' => '', 'kit' => $kit, 'network' => $network, 'format' => $format, 'video' => true, 'resource' => $picture['resource'] ?? 0, 'photo' => $picture['photo'] ?? null,
                'seed' => $seed.'|'.$i, 'strategy' => $strategies[$i % count($strategies)]] + ($name !== '' && $name !== $s['text'] && ($i === 0 || $i === $last) ? ['kicker' => $name, 'kicker_name' => 'brand-name'] : []), $resolve, $history);
            if ($made) break;
        }
        if (!$made) return null;
        array_unshift($history, $made['family']); $doc = $made['document'];
        if ($i === $last && !empty($kit['logo'])) { require_once __DIR__.'/LibraryEditorial.php'; $doc = library_editorial_brand($doc, $kit, $resolve) ?? $doc; }
        $scenes[] = ['role' => $s['role'], 'text' => $s['text'], 'seconds' => motion_seconds($s['text'], $s['role']), 'family' => $made['family'], 'document' => $doc];
    }
    return ['format' => $format, 'transitions' => motion_transitions($kit['visual'], $seed, $last), 'scenes' => $scenes];
}

/** Joins with the brand's temper: curved, angular or quiet. Only transitions present in every supported FFmpeg. */
function motion_transitions(array $dna, string $seed, int $n): array
{
    ['energy' => $energy, 'organic' => $organic, 'formal' => $formal] = $dna['axes'];
    $set = $formal > .3 ? ['smoothleft', 'fade', 'smoothup'] : ($organic > .15 ? ['circleopen', 'smoothup', 'smoothleft'] : ($energy > .2 ? ['slideup', 'wipeleft', 'diagtl', 'slideleft'] : ['smoothup', 'wipeleft', 'smoothleft']));
    $start = crc32($seed) % count($set); $out = [];
    for ($i = 0; $i < $n; $i++) $out[] = $set[($start + $i) % count($set)];
    return $out;
}

function motion_total(array $board): float
{
    return array_sum(array_column($board['scenes'], 'seconds')) - MOTION_JOIN * (count($board['scenes']) - 1);
}

/** Smallest box holding every visible pixel of a transparent layer, or null when it is empty. */
function motion_box(GdImage $im): ?array
{
    $W = imagesx($im); $H = imagesy($im); $k = 8; $w = intdiv($W + $k - 1, $k); $h = intdiv($H + $k - 1, $k);
    $s = imagecreatetruecolor($w, $h); imagealphablending($s, false); imagesavealpha($s, true); imagecopyresampled($s, $im, 0, 0, 0, 0, $w, $h, $W, $H);
    $x0 = $w; $y0 = $h; $x1 = $y1 = -1;
    for ($y = 0; $y < $h; $y++) for ($x = 0; $x < $w; $x++) if ((imagecolorat($s, $x, $y) >> 24 & 127) < 127) { $x0 = min($x0, $x); $x1 = max($x1, $x); $y0 = min($y0, $y); $y1 = max($y1, $y); }
    if ($x1 < 0) return null;
    $x = max(0, ($x0 - 1) * $k); $y = max(0, ($y0 - 1) * $k); $r = min($W, ($x1 + 2) * $k); $b = min($H, ($y1 + 2) * $k);
    return [$x, $y, ($r - $x) & ~1, ($b - $y) & ~1];
}

/** Layers of a scene as animated parts, back to front. Consecutive still layers are flattened together. */
function motion_actors(array $doc, callable $resolve, string $dir): array
{
    [$W, $H] = DESIGN_FORMATS[$doc['format']]; $layers = $doc['pages'][0]['layers']; $r = new DesignRenderer($resolve); $parts = []; $still = []; $n = 0;
    $save = static function (GdImage $im, ?array $box = null) use ($dir, &$n): string {
        if ($box) { $c = imagecreatetruecolor($box[2], $box[3]); imagealphablending($c, false); imagesavealpha($c, true); imagecopy($c, $im, 0, 0, $box[0], $box[1], $box[2], $box[3]); $im = $c; }
        $f = $dir.'/a'.(++$n).'.png'; if (!imagepng($im, $f, 0)) throw new RuntimeException('No se pudo preparar la animación'); return $f;
    };
    $one = static fn(array $l): GdImage => $r->overlay(['format' => $doc['format'], 'pages' => [['layers' => [$l]] + $doc['pages'][0]]], 0, static fn() => true, 1);
    $flush = static function () use (&$still, &$parts, $one, $r, $doc, $save): void {
        if (!$still) return;
        $im = $r->overlay(['format' => $doc['format'], 'pages' => [['layers' => $still] + $doc['pages'][0]]], 0, static fn() => true, 1); $still = [];
        if ($box = motion_box($im)) $parts[] = ['kind' => 'still', 'file' => $save($im, $box), 'box' => $box];
    };
    foreach ($layers as $l) {
        if (!empty($l['hidden'])) continue;
        $full = $l['x'] <= 2 && $l['y'] <= 2 && $l['x'] + $l['w'] >= $W - 2 && $l['y'] + $l['h'] >= $H - 2;
        $glyph = $l['type'] === 'text' && !in_array($l['name'], ['headline', 'editorial-body', 'brand-name', 'kicker'], true);
        if ($l['type'] !== 'image' && $l['type'] !== 'text' && ($full || ($l['texture'] ?? '') !== '' || ($l['fade'] ?? '') !== '')) { $still[] = $l; continue; }
        if (abs((float)($l['rotation'] ?? 0)) > .4 && $l['type'] === 'text') { $still[] = $l; continue; }
        $im = $one($l); $box = motion_box($im); if (!$box) continue;
        $flush();
        if ($l['type'] === 'image') {
            // Undecorated photographs move inside their own crop; framed or tilted ones move as an object.
            $inner = abs((float)($l['rotation'] ?? 0)) < .1 && empty($l['strokeWidth']) && empty($l['depth']) && ($l['shadow'] ?? 0) == 0 && !str_starts_with($l['name'], 'logo') && !str_starts_with($l['name'], 'brand');
            $parts[] = ['kind' => $inner ? 'photo' : 'object', 'full' => $full, 'file' => $save($im, $box), 'box' => $box] + ($inner ? ['plain' => $save($one(['mask' => ''] + $l), $box)] : []);
        } elseif ($l['type'] === 'text' && !$glyph) {
            $b = DesignRenderer::textBlock($l); $step = $l['size'] * $l['lineHeight']; $count = count($b['lines']); $pad = $l['size'] * .3; $lines = [];
            for ($k = 0; $k < $count; $k++) {
                $y0 = $k === 0 ? $box[1] : max($box[1], (int)round($l['y'] + $k * $step)); $y1 = $k === $count - 1 ? $box[1] + $box[3] : min($box[1] + $box[3], (int)round($l['y'] + ($k + 1) * $step));
                if ($y1 - $y0 < 4) continue;
                $strip = [$box[0], $y0, $box[2], $y1 - $y0]; $lines[] = ['file' => $save($im, $strip), 'box' => $strip];
            }
            $parts[] = ['kind' => $l['name'] === 'headline' ? 'headline' : 'copy', 'lines' => $lines, 'box' => $box];
        } else $parts[] = ['kind' => $glyph ? 'glyph' : ($l['h'] < 12 ? 'rule' : 'shape'), 'file' => $save($im, $box), 'box' => $box];
    }
    $flush();
    return $parts;
}

/** Eased progress 0→1 between two moments, as an FFmpeg expression. */
function motion_ease(float $from, float $length, int $power = 4): string
{
    return sprintf('(1-pow(1-clip((t-%.3F)/%.3F,0,1),%d))', $from, $length, $power);
}

/** One scene: every actor enters on its own beat and holds still long enough to be read. */
function motion_scene_render(string $ffmpeg, array $scene, array $dna, callable $resolve, string $dir, string $out, int $timeout = 240): void
{
    $doc = $scene['document']; [$W, $H] = DESIGN_FORMATS[$doc['format']]; $D = $scene['seconds']; $fps = MOTION_FPS; $energy = (float)$dna['axes']['energy'];
    $speed = max(.75, 1 - .25 * $energy); // livelier brands enter faster
    $base = (new DesignRenderer($resolve))->page(['format' => $doc['format'], 'pages' => [['layers' => []] + $doc['pages'][0]]], 0, $W, 1); imagepng($base, "$dir/base.png", 1);
    $args = ['-i', "$dir/base.png"]; $f = []; $input = 0; $hold = sprintf('loop=loop=-1:size=1:start=0,setpts=N/%d/TB,trim=duration=%.3F', $fps, $D);
    $f[] = "[0:v]format=yuv420p,$hold"."[v0]"; $v = 0; $lead = $scene['role'] === 'hook' ? .9 : 0.0; $beat = .05 - $lead; $shapes = 0; $part = 0; // the hook is already arriving on the first frame: it is also the cover
    $lay = static function (string $src, string $x, string $y) use (&$f, &$v): void { $f[] = "[v$v]$src"."overlay=x='$x':y='$y':eval=frame:format=yuv420:eof_action=repeat[v".($v + 1).']'; $v++; };
    $add = static function (string $file) use (&$args, &$input): int { $args[] = '-i'; $args[] = $file; return ++$input; };
    $actors = motion_actors($doc, $resolve, $dir); $assembled = in_array('object', array_column($actors, 'kind'), true); // a collage holds together: its pieces do not drift apart
    foreach ($actors as $a) {
        [$x, $y, $w, $h] = $a['box']; $t = sprintf('%.3F', max(0, $beat)); $part++;
        if ($a['kind'] === 'still') { $i = $add($a['file']); $f[] = "[$i:v]format=rgba,$hold"."[a$i]"; $lay("[a$i]", (string)$x, (string)$y); continue; }
        if ($a['kind'] === 'photo') {
            $i = $add($a['plain']); $m = $add($a['file']); $z = $a['full'] ? .09 : .07; $zoom = sprintf('(%.3F*on/%d)', $z / 2, (int)round($D * $fps));
            // Continuous sub-pixel push towards the picture; the crop that frames it does not move.
            $f[] = "[$i:v]format=yuv420p,$hold,perspective=x0='W*$zoom':y0='H*$zoom':x1='W*(1-$zoom)':y1='H*$zoom':x2='W*$zoom':y2='H*(1-$zoom)':x3='W*(1-$zoom)':y3='H*(1-$zoom)':interpolation=linear:sense=source:eval=frame[p$i]";
            $f[] = "[$m:v]format=rgba,alphaextract,format=gray,$hold"."[m$i]"; $f[] = "[p$i][m$i]alphamerge".($a['full'] ? '' : ",fade=t=in:st=$t:d=0.3:alpha=1")."[a$i]";
            if ($a['full']) $lay("[a$i]", (string)$x, (string)$y);
            else { $e = motion_ease($beat, .8 * $speed); $side = $x + $w / 2 < $W * .4 ? -1 : ($x + $w / 2 > $W * .6 ? 1 : 0); $lay("[a$i]", $side ? sprintf('%d+%d*(1-%s)', $x, $side * 160, $e) : (string)$x, $side ? (string)$y : sprintf('%d+%d*(1-%s)', $y, 140, $e)); $beat += .12; }
            continue;
        }
        if (in_array($a['kind'], ['object', 'shape', 'glyph', 'rule'], true)) {
            $i = $add($a['file']); $start = min(.7, .05 + .09 * $shapes++) - $lead; $t = sprintf('%.3F', max(0, $start)); $e = motion_ease($start, ($a['kind'] === 'object' ? .75 : .65) * $speed, 4); $cx = $x + $w / 2; $cy = $y + $h / 2;
            if ($a['kind'] === 'rule') { $f[] = "[$i:v]format=rgba,$hold,scale=w='max(2,trunc(iw*$e/2)*2)':h=ih:eval=frame:flags=fast_bilinear[a$i]"; $lay("[a$i]", (string)$x, (string)$y); continue; }
            // Quiet drift while the text is read; pieces that bleed only move outwards or along their edge.
            $amp = (10 + 8 * max(0, $energy)) * ($dna['accessible'] ? .4 : 1); $wave = sprintf('sin(t*%.2F+%d)', .9 + .15 * ($part % 3), $part); $out1 = sprintf('(1+%s)/2', $wave);
            $left = $x <= 2; $right = $x + $w >= $W - 2; $up = $y <= 2; $down = $y + $h >= $H - 2;
            if ($left || $right || $up || $down) {
                // What bleeds off the page comes from that edge.
                $dx = $left === $right ? 0 : ($left ? -$w : $w); $dy = $dx ? 0 : ($up === $down ? 0 : ($up ? -$h : $h)); if (!$dx && !$dy) $dy = 200;
                $f[] = "[$i:v]format=rgba,$hold".($dx || abs($dy) !== 200 ? '' : ",fade=t=in:st=$t:d=0.3:alpha=1")."[a$i]";
                $mx = $left === $right ? ($up || $down ? "$amp*$wave" : '0') : ($left ? "-$amp*$out1" : "$amp*$out1"); $my = $up === $down ? ($left || $right ? "$amp*$wave" : '0') : ($up ? "-$amp*$out1" : "$amp*$out1");
                $lay("[a$i]", "$x+$mx".($dx ? sprintf('+%d*(1-%s)', $dx, $e) : ''), "$y+$my".($dy ? sprintf('+%d*(1-%s)', $dy, $e) : '')); continue;
            }
            if ($assembled) $amp = 0;
            $f[] = "[$i:v]format=rgba,$hold".($start <= -.3 ? '' : ",fade=t=in:st=$t:d=0.2:alpha=1").",scale=w='max(2,trunc(iw*(0.55+0.45*$e)/2)*2)':h='max(2,trunc(ih*(0.55+0.45*$e)/2)*2)':eval=frame:flags=bilinear[a$i]";
            $lay("[a$i]", sprintf('%.1F-overlay_w/2', $cx), sprintf('%.1F-overlay_h/2', $cy).($a['kind'] === 'object' ? "+$amp*$wave" : "+$amp*.8*$wave")); continue;
        }
        $head = $a['kind'] === 'headline'; $beat = max($beat, ($head ? .28 : .4) - $lead);
        foreach ($a['lines'] as $line) {
            [$lx, $ly, $lw, $lh] = $line['box']; $i = $add($line['file']); $e = motion_ease($beat, ($head ? .6 : .5) * $speed, 4);
            // Each line rises out of its own baseline and stops exactly where the design has it.
            $f[] = "[$i:v]format=rgba,pad=w=iw:h=ih*2:x=0:y=ih:color=black@0,$hold,crop=w=$lw:h=$lh:x=0:y='$lh*$e':exact=1[a$i]";
            $lay("[a$i]", (string)$lx, (string)$ly); $beat += $head ? .1 : .07;
        }
        $beat += .12;
    }
    $f[] = "[v$v]trim=duration=".sprintf('%.3F', $D).",setsar=1,format=yuv420p[out]";
    media_ffmpeg($ffmpeg, array_merge($args, ['-filter_complex_threads', '2', '-filter_complex', implode(';', $f), '-map', '[out]', '-r', (string)$fps, '-t', sprintf('%.3F', $D), '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '12', '-threads', '2', $out]), $timeout);
}

/** Render the storyboard to a silent MP4. Returns its duration. */
function motion_render(array $cfg, array $board, array $kit, string $out, int $w, int $h, callable $resolve): float
{
    if ($w < 320 || $h < 320 || $w > 1920 || $h > 1920 || $w % 2 || $h % 2) throw new InvalidArgumentException('Tamaño de vídeo no válido.');
    $n = count($board['scenes']); if ($n < 2 || $n > 6) throw new InvalidArgumentException('Guion de animación no válido.');
    $ffmpeg = $cfg['ffmpeg_binary'] ?? '/usr/bin/ffmpeg'; $dna = $kit['visual'] ?? brand_visual_system(['name' => (string)($kit['name'] ?? '')], [], $kit);
    $dir = sys_get_temp_dir().'/studio-motion-'.bin2hex(random_bytes(8)); if (!mkdir($dir, 0700)) throw new RuntimeException('Temporal no disponible.');
    try {
        // A production item is reserved for ten minutes: scenes, join and the simple fallback must all fit in that time.
        $limit = hrtime(true) / 1e9 + 330; $args = []; $f = []; $at = 0.0; $prev = '[0:v]';
        foreach ($board['scenes'] as $i => $scene) {
            $left = (int)($limit - hrtime(true) / 1e9); if ($left < 15) throw new RuntimeException('Animación demasiado larga para el tiempo disponible.');
            motion_scene_render($ffmpeg, $scene, $dna, $resolve, $dir, "$dir/s$i.mp4", $left); foreach (glob("$dir/*.png") ?: [] as $p) unlink($p);
            array_push($args, '-i', "$dir/s$i.mp4");
            if ($i) { $at += $board['scenes'][$i - 1]['seconds'] - MOTION_JOIN; $f[] = sprintf('%s[%d:v]xfade=transition=%s:duration=%.2F:offset=%.3F[x%d]', $prev, $i, $board['transitions'][$i - 1] ?? 'fade', MOTION_JOIN, $at, $i); $prev = "[x$i]"; }
        }
        $f[] = $prev."scale=$w:$h:flags=lanczos,setsar=1,format=yuv420p[out]"; $total = motion_total($board);
        media_ffmpeg($ffmpeg, array_merge($args, ['-filter_complex_threads', '2', '-filter_complex', implode(';', $f), '-map', '[out]', '-an', '-t', sprintf('%.3F', $total), '-r', (string)MOTION_FPS, '-c:v', 'libx264', '-preset', 'veryfast', '-threads', '2', '-crf', '19', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', $out]), 120);
        return $total;
    } finally { foreach (glob($dir.'/*') ?: [] as $p) @unlink($p); @rmdir($dir); }
}

/**
 * Scenes for the video editor: the design without its headline as an image of the brand, and the headline as
 * editable text in the same place. $store receives JPEG bytes and a name and returns the new resource id.
 */
function motion_editor_scenes(array $documents, array $scenes, callable $resolve, callable $store): array
{
    $out = []; $r = new DesignRenderer($resolve);
    foreach (array_values($documents) as $i => $raw) {
        $doc = studio_document($raw); [$W, $H] = DESIGN_FORMATS[$doc['format']]; $head = null;
        foreach ($doc['pages'][0]['layers'] as &$l) if ($l['type'] === 'text' && $l['name'] === 'headline') { $head = $l; $l['hidden'] = true; } unset($l);
        if (!$head || !isset($scenes[$i])) throw new InvalidArgumentException('Escena animada incompleta.');
        $at = ($head['y'] + $head['h'] / 2) / $H;
        $out[] = ['asset' => $store($r->encode($r->page($doc, 0, $W, 1), 'jpeg', 92), 'Escena '.($i + 1).' · fondo.jpg'), 'text' => $head['text'], 'textColor' => $head['color'], 'textSize' => (int)max(20, min(140, round($head['size']))), 'font' => $head['font'],
            'textPos' => $at < .42 ? 'top' : ($at > .6 ? 'bottom' : 'middle'), 'fit' => 'cover'] + $scenes[$i];
    }
    return $out;
}
