<?php
declare(strict_types=1);
// design_autofix() must never lose content: no layer removed, hidden, made transparent or pushed off
// the page, and no recolouring decided on pixels it could not see (photo unreadable or no resolver).
require __DIR__.'/../src/DesignQuality.php';
$n = 0;
$ok = function (bool $c, string $m) use (&$n) { $n++; if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } };

// A real dark photograph on disk, so the resolver case measures actual pixels.
$dir = sys_get_temp_dir().'/studio-autofix-'.bin2hex(random_bytes(4)); mkdir($dir);
$dark = $dir.'/dark.png'; $im = imagecreatetruecolor(540, 675); imagefill($im, 0, 0, imagecolorallocate($im, 18, 22, 28));
for ($i = 0; $i < 40; $i++) imagefilledellipse($im, random_int(0, 540), random_int(0, 675), 60, 60, imagecolorallocate($im, 40, 46, 60));
imagepng($im, $dark); imagedestroy($im);
$photoDoc = fn(string $bg) => studio_document(['format' => 'portrait', 'pages' => [['background' => $bg, 'layers' => [
    ['type' => 'image', 'name' => 'photo', 'x' => 0, 'y' => 0, 'w' => 1080, 'h' => 1350, 'resource' => 5, 'asset' => 0, 'fit' => 'cover'],
    ['type' => 'rect', 'name' => 'scrim', 'x' => 0, 'y' => 700, 'w' => 1080, 'h' => 650, 'color' => '#000000', 'opacity' => 0.55, 'fade' => 'down'],
    ['type' => 'text', 'name' => 'headline', 'x' => 80, 'y' => 980, 'w' => 920, 'h' => 200, 'text' => 'Una frase sobre la foto', 'size' => 72, 'color' => '#ffffff', 'font' => 'Inter', 'weight' => 800],
    ['type' => 'text', 'name' => 'meta', 'x' => 80, 'y' => 1200, 'w' => 920, 'h' => 60, 'text' => 'Equipo', 'size' => 30, 'color' => '#ffffff', 'font' => 'Inter', 'weight' => 400],
]]]]);
$layerKeys = fn(array $d) => array_map(fn($l) => $l['type'].'|'.$l['name'], $d['pages'][0]['layers']);

// 1. No resolver on a light page background: white text on a dark photo must stay white.
$doc = $photoDoc('#f4f1ea');
[$fixed, $changes] = design_autofix($doc, null);
$ok(array_column($fixed['pages'][0]['layers'], 'color', 'name')['headline'] === '#ffffff', 'headline keeps white over an unreadable photo');
$ok(array_column($fixed['pages'][0]['layers'], 'color', 'name')['meta'] === '#ffffff', 'meta keeps white over an unreadable photo');
$ok($layerKeys($fixed) === $layerKeys($doc), 'no layer removed or reordered without resolver');
$ok(!array_filter($changes, fn($c) => str_contains($c, 'Color')), 'no colour change reported without seeing the photo');

// 2. Resolver that fails for the image: same protection.
[$fixed] = design_autofix($doc, fn(array $l) => $l['type'] === 'image' ? null : null);
$ok(array_column($fixed['pages'][0]['layers'], 'color', 'name')['headline'] === '#ffffff', 'unresolvable photo is not recoloured blind');

// 3. Real photo: the fix may act, but the photo, scrim and texts all survive and white text stays light.
[$fixed] = design_autofix($doc, fn(array $l) => $l['type'] === 'image' ? $dark : null);
$names = array_column($fixed['pages'][0]['layers'], 'name');
foreach (['photo', 'scrim', 'headline', 'meta'] as $name) $ok(in_array($name, $names, true), "layer $name kept with resolver");
$head = array_values(array_filter($fixed['pages'][0]['layers'], fn($l) => $l['name'] === 'headline'))[0];
$ok(cd_lum($head['color']) > 0.5, 'text on a dark photo stays light when pixels are visible');

// 4. Invariant checker detects every way of losing content.
$base = $photoDoc('#f4f1ea');
$drop = $base; array_splice($drop['pages'][0]['layers'], 0, 1);
$ok((bool)design_autofix_losses($base, $drop), 'removed photo detected');
$hide = $base; $hide['pages'][0]['layers'][2]['hidden'] = true;
$ok((bool)design_autofix_losses($base, $hide), 'hidden text detected');
$fade = $base; $fade['pages'][0]['layers'][2]['opacity'] = 0.0;
$ok((bool)design_autofix_losses($base, $fade), 'transparent text detected');
$off = $base; $off['pages'][0]['layers'][3]['y'] = 1400;
$ok((bool)design_autofix_losses($base, $off), 'text pushed off the canvas detected');
$same = $base; $same['pages'][0]['layers'][3]['bg'] = '#ffffff';
$ok((bool)design_autofix_losses($base, $same), 'text painted the colour of its own label detected');
$ok(design_autofix_losses($base, $base) === [], 'unchanged document has no losses');
$added = $base; array_splice($added['pages'][0]['layers'], 2, 0, [$base['pages'][0]['layers'][1]]);
$ok(design_autofix_losses($base, $added) === [], 'an added scrim is not a loss');

// 5. Overlap near the bottom of a story cannot push text below the page.
$story = studio_document(['format' => 'story', 'pages' => [['background' => '#202020', 'layers' => [
    ['type' => 'text', 'name' => 'a', 'x' => 80, 'y' => 1380, 'w' => 920, 'h' => 200, 'text' => 'Titular largo que ocupa', 'size' => 80, 'color' => '#ffffff', 'font' => 'Inter', 'weight' => 800],
    ['type' => 'text', 'name' => 'b', 'x' => 80, 'y' => 1420, 'w' => 920, 'h' => 160, 'text' => 'Segundo texto encima', 'size' => 64, 'color' => '#ffffff', 'font' => 'Inter', 'weight' => 400],
]]]]);
[$fixed] = design_autofix($story, null);
foreach ($fixed['pages'][0]['layers'] as $l) $ok($l['y'] < 1920 && $l['y'] + $l['h'] > 0, 'story text «'.$l['name'].'» still on the canvas');
$ok(count($fixed['pages'][0]['layers']) === 2, 'story keeps both texts');

// Background photos must cover the whole canvas: margins or letterboxing are flagged and fixed by covering,
// never by removing the photo. Framed photos over other pictures and transparent cut-outs are left alone.
$cut = $dir.'/cut.png'; $im = imagecreatetruecolor(400, 400); imagesavealpha($im, true); imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127)); imagefilledellipse($im, 200, 200, 300, 300, imagecolorallocate($im, 200, 60, 40)); imagepng($im, $cut); imagedestroy($im);
$bgDoc = fn(array $img, array $below = []) => studio_document(['format' => 'portrait', 'pages' => [['background' => '#ffffff', 'layers' => array_merge($below, [$img + ['type' => 'image', 'resource' => 5, 'asset' => 0],
    ['type' => 'text', 'name' => 'headline', 'x' => 80, 'y' => 980, 'w' => 920, 'h' => 200, 'text' => 'Una frase sobre la foto', 'size' => 72, 'color' => '#ffffff', 'font' => 'Inter', 'weight' => 800]])]]]);
$resolveDark = fn(array $l) => $l['type'] === 'image' ? $dark : null;
$gapCodes = fn(array $d, $r) => array_values(array_filter(design_quality($d, $r)['issues'], fn($i) => $i['code'] === 'background_gap'));
$margin = $bgDoc(['name' => 'photo', 'x' => 40, 'y' => 40, 'w' => 1000, 'h' => 1270, 'fit' => 'cover'], [['type' => 'rect', 'name' => 'base', 'x' => 0, 'y' => 0, 'w' => 1080, 'h' => 1350, 'color' => '#eeeeee']]);
$ok(count($gapCodes($margin, $resolveDark)) === 1, 'background photo with margins is flagged');
[$fixed, $changes] = design_autofix($margin, $resolveDark);
$photo = array_values(array_filter($fixed['pages'][0]['layers'], fn($l) => $l['name'] === 'photo'))[0];
$ok($photo['x'] == 0 && $photo['y'] == 0 && $photo['w'] == 1080 && $photo['h'] == 1350 && $photo['fit'] === 'cover' && empty($photo['hidden']), 'autofix makes the background photo cover the canvas');
$ok($layerKeys($fixed) === $layerKeys($margin), 'covering the canvas keeps every layer');
$ok(count($gapCodes($bgDoc(['name' => 'fondo', 'x' => 0, 'y' => 0, 'w' => 1080, 'h' => 1350, 'fit' => 'contain']), $resolveDark)) === 1, 'letterboxed background is flagged');
$ok($gapCodes($bgDoc(['name' => 'photo', 'x' => 0, 'y' => 0, 'w' => 1080, 'h' => 1350, 'fit' => 'cover']), $resolveDark) === [], 'full-bleed background passes');
$ok($gapCodes($bgDoc(['name' => 'marco', 'x' => 90, 'y' => 90, 'w' => 900, 'h' => 1100, 'fit' => 'cover'], [['type' => 'image', 'name' => 'textura', 'x' => 0, 'y' => 0, 'w' => 1080, 'h' => 1350, 'resource' => 6, 'asset' => 0, 'fit' => 'cover']]), $resolveDark) === [], 'framed photo over another picture is a deliberate frame');
$ok($gapCodes($bgDoc(['name' => 'photo', 'x' => 60, 'y' => 60, 'w' => 960, 'h' => 1230, 'fit' => 'contain']), fn(array $l) => $l['type'] === 'image' ? $cut : null) === [], 'transparent cut-out is not treated as a background');
@unlink($dark); @unlink($cut); @rmdir($dir);
echo "design_autofix: $n checks passed\n";
