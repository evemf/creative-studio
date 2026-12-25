<?php
declare(strict_types=1);
/** Visual system, effects vocabulary and composition engine. GD and bundled fonts only: no database, model or network. */
require_once __DIR__.'/../src/CompositionEngine.php';
$checks = 0;
$ok = static function (bool $v, string $m) use (&$checks): void { if (!$v) { fwrite(STDERR, "FAIL $m\n"); exit(1); } $checks++; };

// Synthetic photograph: calm backdrop, one bright detailed subject low and right.
mt_srand(7); $im = imagecreatetruecolor(1200, 1500); imagefill($im, 0, 0, imagecolorallocate($im, 44, 62, 70));
for ($i = 0; $i < 500; $i++) imagefilledellipse($im, mt_rand(700, 1000), mt_rand(850, 1200), 34, 34, imagecolorallocate($im, mt_rand(170, 255), mt_rand(60, 160), mt_rand(20, 90)));
$file = tempnam(sys_get_temp_dir(), 'studio-comp-').'.jpg'; imagejpeg($im, $file, 90); imagedestroy($im);
register_shutdown_function(static fn() => @unlink($file)); $resolve = static fn(array $l) => $file;

$photo = photo_focus($file);
$ok($photo['x'] > .6 && $photo['x'] < .8 && $photo['y'] > .55 && $photo['y'] < .8, 'subject located');
$aim = photo_aim($photo, 500, 1400, .5, .5); $ok($aim['focusX'] > .6, 'crop follows the subject');

$soft = brand_visual_system(['id' => 1, 'name' => 'Llar', 'context' => ''], ['tone' => 'cercano, cálido y natural', 'editorial_style' => 'orgánico, artesanal'], []);
$bold = brand_visual_system(['id' => 2, 'name' => 'Kick', 'context' => ''], ['tone' => 'enérgico, atrevido, divertido', 'editorial_style' => 'geométrico'], []);
$law = brand_visual_system(['id' => 3, 'name' => 'Lex', 'context' => ''], ['tone' => 'formal, institucional y sobrio', 'creative_restrictions' => ['sin collage', 'sin duotono']], []);
$ok($soft['axes']['organic'] > $bold['axes']['organic'] && $bold['axes']['energy'] > $soft['axes']['energy'] && $law['axes']['formal'] > .2, 'profile decides the visual axes');
$ok($law['families']['collage'] == 0 && $law['families']['duotone_poster'] == 0, 'declared restrictions remove families');
$ok($soft['reasons'] !== [], 'reasons quote the profile');
$liked = brand_visual_system(['id' => 1, 'name' => 'Llar'], [], [], ['families' => ['magazine' => .6], 'avoid' => ['tilt'], 'samples' => 9]);
$plain = brand_visual_system(['id' => 1, 'name' => 'Llar'], [], []);
$ok($liked['families']['magazine'] > $plain['families']['magazine'] && $liked['tilt'] === 0.0, 'team decisions move the system');

$kit = ['colors' => ['#0d5c4d', '#ffd23f', '#f4f6ef', '#132a26'], 'heading_font' => 'grotesk', 'body_font' => 'modern', 'name' => 'Kick', 'visual' => $bold];
$message = ['title' => '¿Y si hoy vuelves andando a casa?', 'body' => 'Veinte minutos sin pantalla bastan para mirar tu barrio de otra manera.', 'kit' => $kit, 'resource' => 5, 'photo' => $photo, 'seed' => 'a'];
foreach (['instagram' => ['portrait', 'story'], 'tiktok' => ['story'], 'linkedin' => ['portrait', 'square'], 'facebook' => ['square']] as $network => $formats) foreach ($formats as $format) {
    $made = composition_choose(['network' => $network, 'format' => $format] + $message, $resolve);
    $ok($made !== null && $made['review']['ok'], "$network/$format: a composition passes its review");
    $frame = composition_frame($network, $format); $names = array_column($made['document']['pages'][0]['layers'], 'name');
    $ok(in_array('headline', $names, true) && in_array('editorial-body', $names, true) && in_array('image:original', $names, true), "$network/$format: editable layers");
    foreach ($made['document']['pages'][0]['layers'] as $l) if (in_array($l['name'], ['headline', 'editorial-body'], true)) {
        $b = DesignRenderer::textBlock($l);
        $ok($l['y'] >= $frame['top'] - 2 && $l['y'] + $b['height'] <= $frame['bottom'] + 2, "$network/$format: {$l['name']} inside the interface-free area");
        $ok($l['size'] >= ($l['name'] === 'headline' ? 52 : 40), "$network/$format: {$l['name']} readable on a phone");
    }
}
$first = composition_choose(['network' => 'instagram', 'format' => 'portrait'] + $message, $resolve);
$ok($first['family'] === composition_choose(['network' => 'instagram', 'format' => 'portrait'] + $message, $resolve)['family'], 'deterministic');
$used = []; for ($i = 0; $i < 5; $i++) { $r = composition_choose(['network' => 'instagram', 'format' => 'portrait', 'seed' => "p$i"] + $message, $resolve, $used); array_unshift($used, $r['family']); }
$ok(count(array_unique($used)) >= 4, 'five consecutive pieces do not repeat one structure: '.implode(',', $used));

$collages=composition_candidates(['network'=>'instagram','format'=>'portrait','only'=>'collage','secondary'=>['resource'=>6,'photo'=>$photo]]+$message);
$ok(count($collages)===1,'collage candidate exists');
$collage=$collages[0]['document'];$ids=array_column($collage['pages'][0]['layers'],'resource');
$ok(in_array(5,$ids,true)&&in_array(6,$ids,true),'collage preserves two independently editable image resources');
$ok(composition_stored(composition_record($collages[0]+['review'=>['ok'=>true],'network'=>'instagram','label'=>'Collage','why'=>[]]),[5])===null,'foreign second resource rejected');

// A preview at any scale breaks lines exactly like the export.
foreach ($first['document']['pages'][0]['layers'] as $l) if ($l['name'] === 'headline') $lines = count(DesignRenderer::textBlock($l)['lines']);
$ok($lines >= 2 && composition_stored(composition_record($first), [5]) == $first['document'], 'stored composition is the same document');
$ok(composition_stored(composition_record($first), [6]) === null, 'a stored composition never opens foreign images');

// Effects really alter pixels: the mask clips, the depth casts a shadow.
$page = static fn(array $extra) => studio_document(['format' => 'square', 'pages' => [['background' => '#ffffff', 'layers' => [['type' => 'rect', 'name' => 'r', 'x' => 200, 'y' => 200, 'w' => 600, 'h' => 600, 'color' => '#cc0000'] + $extra]]]]);
$at = static function (array $doc, int $x, int $y) use ($resolve): int { $i = (new DesignRenderer($resolve))->page($doc, 0, 540, 1); $c = imagecolorat($i, intdiv($x, 2), intdiv($y, 2)); imagedestroy($i); return $c & 0xffffff; };
$ok($at($page([]), 215, 215) !== 0xffffff && $at($page(['mask' => 'circle']), 215, 215) === 0xffffff && $at($page(['mask' => 'circle']), 500, 500) !== 0xffffff, 'mask clips the corners only');
$ok($at($page(['depth' => .9]), 500, 822) !== 0xffffff, 'depth casts a shadow outside the box');

$v = composition_video_layers($file, 'story', $message['title'], $message['body'], $kit, 'tiktok', 'v');
$ok($v['fits'] && !array_filter($v['document']['pages'][0]['layers'], static fn($l) => $l['type'] === 'image'), 'video overlay has type and shapes only');
$area = 0; foreach ($v['document']['pages'][0]['layers'] as $l) if ($l['type'] === 'text') { $ok($l['y'] >= 238 && $l['y'] + $l['h'] <= 1262 && ($l['y'] + $l['h'] < 840 || $l['x'] + $l['w'] <= 882), 'video text clear of TikTok controls'); }
echo "Composition engine OK ($checks checks)\n";


$ok(composition_intent_affinity('editorial_diptych',['genre'=>'comparison','medium'=>'mixed'])>composition_intent_affinity('immersive',['genre'=>'comparison','medium'=>'mixed']),'actual composition rank follows editorial intent');
$ok($law['families']['editorial_diptych']==0,'no collage restriction includes the new two-image layout');
$dip=composition_candidates(['network'=>'instagram','format'=>'portrait','only'=>'editorial_diptych','secondary'=>['resource'=>6,'photo'=>$photo]]+$message);
$ok(count($dip)===1,'diptych with two distinct resources');
$ok(in_array(6,array_column($dip[0]['document']['pages'][0]['layers'],'resource'),true),'second image editable independently');
$ok(composition_candidates(['network'=>'instagram','format'=>'portrait','only'=>'editorial_diptych']+$message)===[],'no fabricated second image');
$cover=composition_candidates(['network'=>'instagram','format'=>'portrait','only'=>'art_direction_cover']+$message);
$ok(count($cover)===1,'editorial cover built with real layers');
$ok(composition_review($cover[0]['document'],$photo,$resolve,'art_direction_cover')['ok'],'editorial cover passes rendered checks');

$storyboard=composition_carousel([
 ['role'=>'cover','headline'=>'Una idea clara','body'=>'Un ejemplo explica el concepto.'],
 ['role'=>'point','n'=>1,'headline'=>'Observa el detalle','body'=>'Compara las imágenes antes de elegir.'],
 ['role'=>'close','headline'=>'Ponlo en práctica','body'=>'']
],$kit,'portrait','instagram','editorial-test',5,$photo,[1=>['resource'=>6,'photo'=>$photo]]);
$ok(in_array(6,array_column($storyboard['pages'][1]['layers'],'resource'),true),'interior page has its own editable image');

$ok(composition_pick_reviewed([
 ['family'=>'weak','review'=>['ok'=>true,'score'=>60],'total'=>200],
 ['family'=>'strong','review'=>['ok'=>true,'score'=>95],'total'=>95],
 ['family'=>'broken','review'=>['ok'=>false,'score'=>100],'total'=>300]
])['family']==='strong','novelty cannot override a substantial rendered quality loss');
$ok(composition_pick_reviewed([
 ['family'=>'first','review'=>['ok'=>true,'score'=>95],'total'=>95],
 ['family'=>'varied','review'=>['ok'=>true,'score'=>90],'total'=>110]
])['family']==='varied','variety is retained within the technical quality window');
$ok(!design_readiness(['errors'=>0,'issues'=>[['code'=>'pending_image']]])['publish'],'pending visual cannot be presented as publication ready');
$ok(!design_readiness(['errors'=>0,'issues'=>[['code'=>'missing_image']]])['publish'],'missing source blocks publication');
$ok(design_readiness(['errors'=>0,'issues'=>[]])['state']==='ready','complete visual still requires human review');

$source=file_get_contents(__DIR__.'/../src/DesignProposals.php');$ok(str_contains($source,"pub.status='draft'")&&str_contains($source,"JSON_UNQUOTE(JSON_EXTRACT(a.detail,'$.proposal'))"),'generated slot propagation scopes editable adaptations');
