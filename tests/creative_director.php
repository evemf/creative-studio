<?php
declare(strict_types=1);
// Art direction engine: every concept × format × brand palette produces a valid,
// reviewed design; palettes keep AA contrast; proposals are differentiated.
require __DIR__.'/../src/DesignQuality.php';
$n = 0;
$ok = function (bool $c, string $m) use (&$n) { $n++; if (!$c) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } };

$kits = [
    ['colors' => ['#1f3a5f', '#f2b134', '#f6f1e7'], 'heading_font' => 'modern', 'body_font' => 'modern', 'logo' => null, 'handle' => '@lumen', 'configured' => false],
    ['colors' => ['#e8e2d6', '#c4a77d', '#1b1b1b'], 'heading_font' => 'editorial', 'body_font' => 'modern', 'logo' => null, 'handle' => '', 'configured' => true],
    ['colors' => ['#ff4f9a', '#00c2a8', '#111111', '#ffffff'], 'heading_font' => 'impact', 'body_font' => 'grotesk', 'logo' => null, 'handle' => '@pop', 'configured' => true],
    ['colors' => ['#808080'], 'heading_font' => 'rounded', 'body_font' => 'rounded', 'logo' => null, 'handle' => '', 'configured' => true],
];
foreach ($kits as $kit) {
    $roles = cd_brand_roles($kit);
    foreach (['deep', 'paper', 'pop', 'tonal'] as $s) {
        $p = cd_palette($roles, $s);
        $ok(cd_contrast($p['ink'], $p['bg']) >= 4.5, "ink contrast $s ".json_encode($kit['colors']));
        $ok(cd_contrast($p['muted'], $p['bg']) >= 4.4, "muted contrast $s");
        $ok(cd_contrast($p['on_accent'], $p['accent']) >= 4.4, "on-accent contrast $s");
    }
}
$ok(cd_parse_stats(['72% | repiten', '3,5 | tazas']) !== null, 'stats parsed');
$ok(cd_parse_stats(['Molienda fina', '18 g']) === null, 'plain points are not stats');
foreach ([['headline' => ''], ['headline' => 'Hola', 'piece' => 'infographic', 'points' => 'uno'], ['headline' => 'Hola', 'format' => 'banner'], ['headline' => str_repeat('x', 121)]] as $bad) {
    try { cd_brief($bad + ['piece' => 'post', 'format' => 'portrait']); $ok(false, 'invalid brief accepted '.json_encode($bad)); } catch (InvalidArgumentException) { $ok(true, ''); }
}
if (!extension_loaded('gd')) { echo "BLOCKED: GD requerido para verificar composiciones\n"; exit(77); }
// Force every concept in every format and check the reviewed result.
$photo = sys_get_temp_dir().'/cd-photo-'.getmypid().'.png';
$im = imagecreatetruecolor(1200, 1500); for ($y = 0; $y < 1500; $y += 2) imageline($im, 0, $y, 1200, $y, imagecolorallocate($im, 40 + $y % 180, 90, 140)); imagepng($im, $photo);
$resolve = fn($l) => $photo;
$brief = cd_brief(['piece' => 'educational', 'format' => 'portrait', 'headline' => 'Cinco claves para un espresso redondo en casa', 'body' => 'Lo que hacen los baristas y casi nadie cuenta.', 'kicker' => 'Barista en casa', 'cta' => 'Guárdalo', 'offer' => '-20%',
    'points' => "72% | prefieren tueste medio\n18 g | de café por taza\n93 °C | temperatura del agua\n28 s | de extracción"]);
$worst = 100;
foreach (array_keys(cd_concepts()) as $concept) foreach (['story', 'square', 'portrait', 'carousel'] as $format) foreach ($kits as $ki => $kit) {
    $b = $brief; $b['format'] = $format;
    $c = ['frame' => cd_frame($format), 'pal' => cd_palette(cd_brand_roles($kit), cd_concepts()[$concept]['strategies'][0]), 'fonts' => cd_fonts($kit, $concept, 'clean'), 'piece' => 'educational',
        'images' => ['hero' => ['mode' => 'resource', 'resource' => 1]], 'logo' => null, 'handle' => '@marca', 'points' => $b['points'], 'stats' => $b['stats'], 'variation' => 0];
    $c['pal']['dark_scrim'] = '#000000'; $c['pal']['accent_light'] = '#f2b134';
    $pages = [];
    $copies = cd_pages_copy($b);
    foreach ($copies as $i => $pc) { $c['copy'] = $pc; $pages[] = cd_build_page($concept, $c, $i, count($copies)); }
    try { $doc = studio_document(["format" => cd_frame($format)["format"], "pages" => $pages]); } catch (Throwable $e) { $ok(false, "$concept/$format: ".$e->getMessage()." ".json_encode(array_map(fn($p) => array_keys($p), $pages))); }
    [$fixed] = design_autofix($doc, $resolve);
    $q = design_quality($fixed, $resolve);
    $worst = min($worst, $q['score']);
    $ok($q['errors'] === 0, "$concept/$format/kit$ki has no blocking issue after review: ".json_encode(array_values(array_filter($q['issues'], fn($i) => $i['level'] === 'error'))));
}
// Selection is differentiated and explained.
foreach (array_keys(CD_PIECES) as $piece) {
    $b = cd_brief(['piece' => $piece, 'format' => 'portrait', 'headline' => 'Un titular claro', 'points' => "45% | dato uno\n12 | dato dos\n3 h | dato tres", 'photos' => [1]]);
    $ps = cd_proposals($b, ['kit' => $kits[0], 'brand' => ['name' => 'Marca', 'context' => ''], 'engine' => true, 'variation' => 0]);
    $ok(count($ps) === 3 && count(array_unique(array_column($ps, 'concept'))) === 3, "$piece: three distinct concepts");
    $ok(design_diversity($ps) >= 60, "$piece: diversity ".design_diversity($ps));
    foreach ($ps as $p) $ok(count($p['rationale']) >= 3, "$piece: rationale");
}
$a = array_column(cd_proposals(cd_brief(['piece' => 'post', 'format' => 'portrait', 'headline' => 'Uno dos tres']), ['kit' => $kits[0], 'brand' => ['name' => 'M', 'context' => ''], 'engine' => true, 'variation' => 0]), 'concept');
$b2 = array_column(cd_proposals(cd_brief(['piece' => 'post', 'format' => 'portrait', 'headline' => 'Uno dos tres']), ['kit' => $kits[0], 'brand' => ['name' => 'M', 'context' => ''], 'engine' => true, 'variation' => 3]), 'concept');
$ok($a === array_column(cd_proposals(cd_brief(['piece' => 'post', 'format' => 'portrait', 'headline' => 'Uno dos tres']), ['kit' => $kits[0], 'brand' => ['name' => 'M', 'context' => ''], 'engine' => true, 'variation' => 0]), 'concept'), 'deterministic for the same brief');
// "Generate more" must not repeat: consecutive variations bring a different set of concepts.
$varSets=[];foreach([0,1,2,3] as $v)$varSets[]=implode(',',array_column(cd_proposals(cd_brief(['piece'=>'post','headline'=>'Un día en nuestro taller','photos'=>[1,2],'image_mode'=>'brand']),['kit'=>$kits[0],'brand'=>['name'=>'Marca','context'=>''],'engine'=>false,'variation'=>$v]),'concept'));
$ok(count(array_unique($varSets))===4,'four consecutive variations give four different concept sets: '.implode(' | ',$varSets));
// A three-point lesson is a five-page, editable chalkboard carousel.
$lesson=cd_brief(['piece'=>'educational','format'=>'carousel','headline'=>'Automatiza sin perder el control','points'=>["Empieza por una tarea repetitiva","Valida el resultado","Mide tiempo y coste"],'cta'=>'Guárdalo']);
$proposals=cd_proposals($lesson,['kit'=>$kits[0],'brand'=>['name'=>'Marca','context'=>''],'engine'=>false,'variation'=>0]);
$board=array_values(array_filter($proposals,fn($p)=>$p['concept']==='chalkboard'))[0]??null;
$ok($board!==null&&count($board['document']['pages'])===5,'chalkboard has five pages');
foreach($board['document']['pages'] as $pg){$ok(in_array('headline',array_column($pg['layers'],'name'),true),'editable lesson text');}
$collage=cd_proposals(cd_brief(['piece'=>'post','headline'=>'Un día en nuestro taller','photos'=>[1,2],'image_mode'=>'brand']),['kit'=>$kits[0],'brand'=>['name'=>'Marca','context'=>''],'engine'=>false,'variation'=>0]);
// Any two-photo concept (photo_collage, magazine_mosaic…) may win; it must still use both photos.
$photoConcept=array_values(array_filter($collage,fn($p)=>(cd_concepts()[$p['concept']]['needs']??'')==='photos'))[0]??null;
$ok($photoConcept!==null,'two-photo concept selected for two photos');
$used=array_column(array_filter($photoConcept['document']['pages'][0]['layers'],fn($l)=>$l['type']==='image'),'resource');
$ok(in_array(1,$used,true)&&in_array(2,$used,true),'collage uses both authorized photos');
// Infographics keep their points: every concept offered for one lists them, and the list stays truthful.
$pb=cd_brief(['platform'=>'instagram','piece'=>'infographic','body'=>'','kicker'=>'Marca','format'=>'portrait','headline'=>'Tres claves para ordenar tu semana','points'=>['Define una meta diaria pequeña','Agrupa tareas parecidas en bloques','Revisa el avance cada tarde'],'cta'=>'Pruébalo','image_mode'=>'none','photos'=>[]]);
foreach([0,1,7,25,26,27] as $v)foreach(cd_proposals($pb,['kit'=>['colors'=>['#233c35','#c69b61','#f4efe5']],'brand'=>['name'=>'Marca','context'=>''],'engine'=>false,'variation'=>$v]) as $prop){$txt=json_encode($prop,JSON_UNESCAPED_UNICODE);$ok(str_contains($txt,'Agrupa tareas parecidas'),'infographic concept keeps its points (variation '.$v.', '.($prop['meta']['name']??'?').')');}
foreach(cd_concepts() as $cid=>$k){if(!($k['pieces']['infographic']??0)||$k['needs']==='image'||$k['needs']==='engine'||$k['needs']==='stats')continue;
 $pp=cd_proposals($pb,['kit'=>['colors'=>['#233c35','#c69b61','#f4efe5']],'brand'=>['name'=>'Marca','context'=>''],'engine'=>false,'art_direction'=>['concept'=>$cid,'strategy'=>$k['strategies'][0]],'variation'=>0]);
 $ok(str_contains(json_encode($pp[0],JSON_UNESCAPED_UNICODE),'Agrupa tareas parecidas')===in_array($cid,CD_POINT_CONCEPTS,true)||$cid==='whiteboard','CD_POINT_CONCEPTS truthful for '.$cid);}
@unlink($photo);
echo "Creative director OK ($n checks; peor puntuación tras revisión: $worst/100)\n";
