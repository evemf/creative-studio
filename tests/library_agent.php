<?php
// Library agent, offline: multilingual concepts, pixel analysis, derived parts, sequence grouping, planning and composition quality.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/LibraryEditorial.php';
function lib_verify(bool $ok, string $what): void { if (!$ok) throw new RuntimeException('Library agent: '.$what); }
// Multilingual concepts, no false friends.
foreach (['platja' => 'beach', 'playa' => 'beach', 'beach' => 'beach', 'llibres' => 'reading', 'books' => 'reading', 'Navidad' => 'christmas', 'Nadal' => 'christmas'] as $w => $c) lib_verify(in_array($c, library_concepts_in($w), true), "$w → $c");
lib_verify(!in_array('food', library_concepts_in('platja'), true), 'platja is not food');
lib_verify(!in_array('sea', library_concepts_in('seasonal'), true), 'seasonal is not sea');
lib_verify(!in_array('sadness', library_concepts_in('woman'), true), 'woman is not sadness');
// Search: a Catalan query ranks the Spanish-named resource.
$profiles = [['concepts' => ['beach' => ['vision']], 'index' => 'playa verano'], ['concepts' => ['book' => ['name']], 'index' => 'libros']];
$scores = library_search_scores($profiles, 'platja'); lib_verify(isset($scores[0]) && !isset($scores[1]), 'platja finds the beach only');
// Sequence stems: sec_/seq_ prefixes group together, ordered by stage.
lib_verify(library_editorial_stage('sec girasol 5') === ['girasol', 5] && library_editorial_stage('seq_girasol_1') === ['girasol', 1], 'sec/seq share a stem, stage numbers kept');
lib_verify(library_editorial_stage('platja estiu') === null, 'not a sequence');
// Pixel analysis: three phases on white are three segments, left to right, with a plain background.
$dir = sys_get_temp_dir().'/libtest-'.bin2hex(random_bytes(3)); mkdir($dir);
$im = imagecreatetruecolor(1500, 600); imagefill($im, 0, 0, 0xffffff);
foreach ([[250, 0x2e7d32, 60], [750, 0x558b2f, 110], [1250, 0xf9a825, 170]] as [$cx, $col, $r]) imagefilledellipse($im, $cx, 300, $r * 2, $r * 2, $col);
imagepng($im, "$dir/phases.png");
$v = library_visual_analysis("$dir/phases.png", 'image/png');
lib_verify(count($v['segments']) === 3 && $v['segments'][0]['x'] < $v['segments'][1]['x'], 'three ordered segments');
$parts = library_derive_parts("$dir/phases.png", $v);
lib_verify(count($parts) === 3 && $parts[0]['kind'] === 'segment', 'one derived image per phase');
$p0 = imagecreatefromstring($parts[0]['png']); lib_verify(((imagecolorat($p0, 0, 0) >> 24) & 0x7f) === 127, 'segment background removed');
// White matte inside a "transparent" PNG becomes a clean cut-out; the original file is untouched.
$m = imagecreatetruecolor(800, 800); imagesavealpha($m, true); imagealphablending($m, false); imagefill($m, 0, 0, imagecolorallocatealpha($m, 0, 0, 0, 127));
imagefilledrectangle($m, 100, 100, 700, 700, imagecolorallocate($m, 252, 252, 252)); imagealphablending($m, true); imagefilledellipse($m, 400, 400, 300, 300, imagecolorallocate($m, 40, 120, 40));
imagepng($m, "$dir/matte.png"); $sha = hash_file('sha256', "$dir/matte.png");
$v = library_visual_analysis("$dir/matte.png", 'image/png'); lib_verify(!empty($v['matte']), 'white matte detected');
$parts = library_derive_parts("$dir/matte.png", $v); lib_verify(count($parts) === 1 && $parts[0]['kind'] === 'cutout', 'clean cut-out derived');
$c = imagecreatefromstring($parts[0]['png']); lib_verify(((imagecolorat($c, 2, 2) >> 24) & 0x7f) === 127 && ((imagecolorat($c, intdiv(imagesx($c), 2), intdiv(imagesy($c), 2)) >> 24) & 0x7f) === 0, 'matte transparent, subject opaque');
lib_verify(hash_file('sha256', "$dir/matte.png") === $sha, 'original untouched');
// Planning and composition on a beach photo: complete editorial documents (text + image layers), quality-gated, unique.
$b = imagecreatetruecolor(1080, 1350); for ($y = 0; $y < 1350; $y++) imageline($b, 0, $y, 1079, $y, $y < 760 ? imagecolorallocate($b, 120 + (int)($y / 20), 185, 235) : imagecolorallocate($b, 222, 198, 150));
imagepng($b, "$dir/platja_estiu.png");
$row = ['id' => 1, 'sha256' => hash_file('sha256', "$dir/platja_estiu.png"), 'mime' => 'image/png', 'width' => 1080, 'height' => 1350, 'status' => 'accepted',
    'provenance' => json_encode(['display_title' => 'platja estiu', 'category' => 'ambient', 'visual' => library_visual_analysis("$dir/platja_estiu.png", 'image/png')])];
$rankRow=$row+['license'=>'cc0'];$pr=json_decode($rankRow['provenance'],true);$pr['scope']='shared-approved';$rankRow['provenance']=json_encode($pr);
lib_verify(count(reusable_background_rank([$rankRow],['title'=>'Beach holiday','visuals'=>'ocean beach'],'image'))===1,'multilingual global selection');
lib_verify(reusable_background_rank([$rankRow],['title'=>'Coding APIs','visuals'=>'cinematic realistic high quality lighting'],'image')===[],'unrelated global asset is not selected');
lib_verify(reusable_background_rank([$rankRow],['title'=>'platja'],'image',1080,1350,[1=>true])===[],'recent original excluded');
lib_verify(reusable_background_rank([$rankRow],['title'=>'platja'],'image',1080,1350,[],['platja'])===[],'brand exclusions respected');
lib_verify(!library_editorial_copy_admissible(['title'=>'platja estiu','body'=>'Un texto'], $row), 'reject asset title as copy');
lib_verify(!library_editorial_copy_admissible(['title'=>'cartel paredblanca','body'=>'Texto de ejemplo'], $row), 'reject internal prefix');
lib_verify(!library_editorial_copy_admissible(['title'=>'El verano nos espera','body'=>'¿Qué detalle te llama más la atención?'], $row), 'reject generic filler');
lib_verify(library_editorial_copy_admissible(['title'=>'Un paseo junto al mar','body'=>'Camina por la orilla al atardecer.'], $row), 'accept editorial copy');
lib_verify(!library_editorial_render_current(['quality'=>'{"errors":0}']), 'legacy render must not enter catalogue');
lib_verify(library_editorial_render_current(['quality'=>json_encode(['errors'=>0,'editorial_render_revision'=>LIBRARY_EDITORIAL_RENDER_REVISION])]), 'current render eligible');
$longCopy = ['genre'=>'reflection','body'=>'Antes de cambiar un proceso, comprueba dónde se pierde más tiempo. '.str_repeat('El contenido ampliado se conserva en el texto social. ', 5)];
lib_verify(library_photo_overlay_entry($longCopy)['body'] === 'Antes de cambiar un proceso, comprueba dónde se pierde más tiempo.', 'a complete useful sentence stays visible while the long reflection remains in the caption');
lib_verify(mb_strlen($longCopy['body'])>150, 'original caption remains intact');
lib_verify(library_photo_overlay_entry(['genre'=>'reflection','body'=>str_repeat('Una explicación extensa sin cortes. ',6)])['body']!=='','never turn a real reflection into an empty photo');
// Runtime recipes are independent of visual filenames, and never fall back to static copy.
$dynamic=$rankRow;$meta=json_decode($dynamic['provenance'],true);$meta['semantic']=['status'=>'ready','description'=>'Pizarra verde vacía','concepts'=>['board']];
$meta['display_title']='Pizarra verde';$meta['visual']['panel']=['area'=>0.55,'luminance'=>48,'x'=>0.1,'y'=>0.1,'w'=>0.8,'h'=>0.7];$dynamic['provenance']=json_encode($meta);
$targets=library_recipe_targets([$dynamic],[]);$target=reset($targets);
lib_verify($target&&$target['layout']==='surface','dark board is a neutral writable surface');
lib_verify(library_recipe_plans([$dynamic])===[],'unplanned asset does not create static posts');
$raw=['recipes'=>[['genre'=>'tips','title'=>'Cómo dividir una decisión compleja','body'=>'Separa la decisión en pasos que puedas revisar sin comprometer todo el trabajo.','points'=>['Anota dos opciones y el coste de revertir cada una.','Define una condición que te haría cambiar de criterio.'],'cta'=>'Prueba el método en tu próximo proyecto.'],['genre'=>'quiz','title'=>'¿Qué opción reduce el riesgo?','body'=>'Debes probar un cambio en un sistema sin interrumpir el trabajo de todo el equipo.','options'=>['Cambiar todo a la vez','Probar en un entorno aislado','Eliminar la versión previa'],'answer'=>'Probar en un entorno aislado','explanation'=>'Permite observar las consecuencias sin alterar el entorno de trabajo del equipo.']]];
$recipes=library_recipe_validate($raw,$target);lib_verify(count($recipes)===2,'different editorial formats for one neutral resource');
$bad=$raw;$bad['recipes'][1]['answer']='Una respuesta inventada';lib_verify(count(library_recipe_validate($bad,$target))===1,'quiz rejects unmatched answers');
$meta['editorial_recipes']=['signature'=>$target['signature'],'status'=>'ready','recipes'=>$recipes];$dynamic['provenance']=json_encode($meta);
$rp=library_recipe_plans([$dynamic]);lib_verify(count($rp)===2&&count(array_filter($rp,static fn($p)=>$p['kind']==='carousel'))===1,'persisted recipes create post and two-page quiz');
foreach($rp as $p)lib_verify($p['rows'][0]['id']===$dynamic['id'],'original is reused without repurposing its filename as copy');
$meta['editorial_recipes']['signature']='wrong';$dynamic['provenance']=json_encode($meta);lib_verify(library_recipe_plans([$dynamic])===[],'stale source fingerprint cannot create proposals');
$plans = library_editorial_plans([$row]);
lib_verify(count($plans) >= 1 && count($plans) <= LIBRARY_EDITORIAL_PER_RESOURCE, 'plans for one resource');
$titles = array_map(static fn($p) => $p['entry']['title'], $plans); lib_verify(count(array_unique($titles)) === count($titles), 'no repeated headline');
foreach ($plans as $p) { foreach ($titles as $t) lib_verify(!preg_match('/platja_|\.png|estiu$/i', $t), 'no filenames in text'); }
$resolver = static fn(array $l) => (int)($l['resource'] ?? 0) === 1 ? "$dir/platja_estiu.png" : null;
foreach ($plans as $key => $p) {
    $out = library_editorial_compose($p, $resolver);
    lib_verify(is_array($out), "composition $key passes the quality gate");
    [$doc, $quality] = $out;
    lib_verify(($quality['errors'] ?? 1) === 0, "composition $key has no quality errors");
    $layers = array_merge(...array_map(static fn($pg) => $pg['layers'], $doc['pages']));
    if ($p['layout'] === 'photo') foreach($doc['pages'] as $pg) {
        $frame=cd_frame($p['format']);
        lib_verify((bool)array_filter($pg['layers'], static fn($l)=>$l['type']==='image' && ($l['fit']??'')==='cover' && (float)$l['x']===0.0 && (float)$l['y']===0.0 && (float)$l['w']===(float)$frame['W'] && (float)$l['h']===(float)$frame['H']), 'photo fills the publication');
    }
    lib_verify(count(array_filter($layers, static fn($l) => $l['type'] === 'text')) >= 2 && count(array_filter($layers, static fn($l) => $l['type'] === 'image')) >= 1, 'editable text and image layers');
    foreach ($layers as $l) if ($l['type'] === 'rect') lib_verify(!(($l['w'] ?? 0) * ($l['h'] ?? 0) > 0.5 * 1080 * 1350 && ($l['opacity'] ?? 1) > 0.9 && empty($l['fade'])), 'no large opaque rectangle');
}
// Exercise the actual page composer, not just its editorial copy.
foreach ([3,5,8] as $n) {
 $sequenceRows=[];
 for($i=$n;$i>=1;$i--){
  $stage=$row;$stage['id']=1000+$n-$i;$stage['sha256']=hash('sha256','stage-'.$i);
  $stage['provenance']=json_encode(['display_title'=>'seq_mariposa_'.$i,'category'=>'sequence','visual'=>['width'=>1080,'height'=>1350,'content_box'=>['x'=>0.1,'y'=>0.1,'w'=>0.8,'h'=>0.8]]]);
  $sequenceRows[]=$stage;
 }
 $expected=array_reverse(array_column($sequenceRows,'id'));
 $groups=library_editorial_sequences($sequenceRows);
 lib_verify(array_column($groups['mariposa']??[],'id')===$expected,'sequence stage order');
 $seqPlans=array_filter(library_editorial_plans($sequenceRows),static fn($p)=>$p['layout']==='sequence');
 lib_verify(count($seqPlans)===2,'distinct editorial angles');
 foreach($seqPlans as $plan){
  $doc=library_editorial_document($plan);
  lib_verify(count($doc['pages'])===$n,'carousel page count matches available stages');
  $actual=[];
  foreach($doc['pages'] as $page){
   $images=array_values(array_filter($page['layers'],static fn($l)=>$l['type']==='image'));
   lib_verify(count($images)===1,'one visual per phase');$actual[]=(int)$images[0]['resource'];
  }
  lib_verify($actual===$expected,'no repeated or reversed phases');
 }
}
lib_verify(!library_editorial_render_current(['quality'=>json_encode(['errors'=>0,'layout'=>'sequence','editorial_render_revision'=>LIBRARY_EDITORIAL_RENDER_REVISION])]),'retire old sequence revision');
lib_verify(library_editorial_render_current(['quality'=>json_encode(['errors'=>0,'layout'=>'sequence','editorial_render_revision'=>LIBRARY_SEQUENCE_RENDER_REVISION])]),'accept new sequence revision');
array_map('unlink', glob("$dir/*")); rmdir($dir);
echo "Library agent checks passed\n";

require_once __DIR__.'/../src/ReusableBackgrounds.php';
// Rows as stored: accepted, licensed and with real dimensions (the ranker also checks crop fit and brand exclusions).
$rankBase=['status'=>'accepted','license'=>'cc0','width'=>1600,'height'=>1600];
$rankRows=[
 $rankBase+['id'=>71,'mime'=>'image/png','provenance'=>json_encode(['scope'=>'shared-approved','display_title'=>'Platja i estiu','tags'=>['platja','estiu']])],
 $rankBase+['id'=>72,'mime'=>'image/png','provenance'=>json_encode(['scope'=>'private','display_title'=>'Beach'])],
 $rankBase+['id'=>73,'mime'=>'video/mp4','provenance'=>json_encode(['scope'=>'shared-approved','display_title'=>'Beach'])],
];
lib_verify(array_column(reusable_background_rank($rankRows,['title'=>'Beach in summer']),'id')===[71],'global selection matches languages and excludes private or wrong media');
lib_verify(reusable_background_rank($rankRows,['title'=>'Beach in summer'],'image',1080,1350,[71=>true])===[],'recent global original not selected again');
