<?php
declare(strict_types=1);
require __DIR__.'/../src/ArtDirection.php';
$n = 0; $ok = function (bool $c, string $m) use (&$n) { $n++; if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } };
$ok(art_category('Mockup de una taza para la cafetería') === 'mockup', 'merch detected');
$ok(art_category('Il·lustració d\'una bibliotecària') === 'illustration', 'Catalan illustration detected');
$ok(art_category('Foto de producto: aceite de oliva') === 'product', 'product detected');
$ok(art_category('Campaña de lanzamiento de otoño') === 'campaign', 'campaign detected');
$ok(art_category('Un día en el mercado') === 'photo', 'photo by default');
foreach (ART_CATEGORIES as $c) {
    $p = art_direction_prompt($c, 'olive oil from a cooperative', ['copy_space' => true, 'palette' => 'olive green and cream']);
    $ok(mb_strlen($p) > 300 && mb_strlen($p) <= 1900, "$c prompt is a full shot spec");
    $ok(str_contains($p, 'No text, letters, logos') && str_contains($p, 'rather than an empty single-colour backdrop'), "$c forbids text and flat backdrops");
    $ok(str_contains($p, 'olive green and cream') && str_contains($p, 'headline'), "$c carries palette and copy space");
}
$ok(str_contains(art_direction_prompt('product', 'jam jar'), 'completely blank and unbranded'), 'packaging labels left blank for the real brand art');
$ok(art_direction_prompt('photo', 'market', ['variant' => 1]) === art_direction_prompt('photo', 'market', ['variant' => 1]), 'deterministic per variant');
$a = array_map(fn($v) => art_direction_prompt('photo', 'market', ['variant' => $v]), range(0, 7));
$ok(count(array_unique($a)) > 1, 'variants change lens or light');
try { art_direction_prompt('meme', 'x'); $ok(false, 'unknown category refused'); } catch (InvalidArgumentException) { $ok(true, ''); }
echo "Art direction OK ($n checks)\n";

require __DIR__.'/creative_packs.php';

require __DIR__.'/reel_sound_effects.php';

require __DIR__.'/reel_layers.php';
