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

require_once __DIR__.'/../src/ImageOps.php';
if (extension_loaded('gd')) {
    $tmp = tempnam(sys_get_temp_dir(), 'focus-');
    try {
        $im=imagecreatetruecolor(400,200);
        imagefill($im,0,0,0x777777);
        imagepng($im,$tmp);
        $ok(image_auto_focus($tmp,100,100)===['focusX'=>0.5,'focusY'=>0.5],'flat image stays centred');
        for($i=0;$i<8;$i++) imagefilledrectangle($im,310+$i*8,30,313+$i*8,170,$i%2?0xffffff:0x000000);
        imagepng($im,$tmp);
        imagedestroy($im);
        $focus=image_auto_focus($tmp,100,100);
        $ok($focus['focusX']>0.6 && $focus['focusY']===0.5,'right hand detail preserved in portrait crop');
    } finally { @unlink($tmp); }
}

require_once __DIR__.'/../src/ArtDirector.php';
$choice=art_director_choose(['kind'=>'post','text'=>'Ideas para una frutería','brand_text'=>'fruta y verduras','preferred_treatment'=>'illustrated','capabilities'=>['image_engine'=>true,'stock'=>true]]);
if($choice['treatment']!=='illustrated')throw new RuntimeException('The editorial illustration was overridden');
$prompt=art_director_final_prompt(['image_prompt'=>'Cut paper illustration of a spiral of apple peels','visual_medium'=>'illustrated','visual_concept'=>'The spiral illustrates reducing food waste'], $choice,['editorial_style'=>'Tactile paper collage','contact_channels'=>'PRIVATE'],['#446633'],'upper');
foreach(['Cut paper illustration','reducing food waste','Tactile paper collage','#446633','upper left','No generated text'] as $fragment)if(!str_contains($prompt,$fragment))throw new RuntimeException('Media intent lost: '.$fragment);
if(str_contains($prompt,'PRIVATE')||str_contains($prompt,'Documentary editorial photography')||mb_strlen($prompt)>1900)throw new RuntimeException('Conflicting or excessive art direction');
echo "Concept-to-art continuity OK\n";

require_once __DIR__.'/../src/CreativeDirector.php';
$manual=cd_brief(['headline'=>'Reduce el desperdicio','body'=>'Aprovecha la fruta madura','visual'=>'A spiral of apple peels','image_mode'=>'generate']);
$manualPal=['bg'=>'#f5efe1','accent_raw'=>'#446633','ink'=>'#111111'];
$manualSem=['media_preference'=>'illustration','editorial_style'=>'Tactile paper collage','audiences'=>['Familias']];
$manualPrompt=cd_image_prompt($manual,'headline_first',$manualPal,'Example','', $manualSem);
foreach(['A spiral of apple peels','Reduce el desperdicio','Tactile paper collage','Original editorial illustration','No text, no letters'] as $fragment)$ok(str_contains($manualPrompt,$fragment),'Manual design brief carries '.$fragment);
$ok(mb_strlen($manualPrompt)<=1900,'Manual prompt stays within engine budget');
$baseRank=cd_choose($manual,['heading_font'=>'modern'],'',true);
$brandRank=cd_choose($manual,['heading_font'=>'modern'],'',true,0,$manualSem);
$ok($brandRank['considered']['headline_first']>$baseRank['considered']['headline_first'],'Illustration preference affects manual design ranking');
echo "Manual design semantic continuity OK\n";

if(extension_loaded('gd')){
 $flat=imagecreatetruecolor(160,160);imagefill($flat,0,0,0x446633);ob_start();imagepng($flat);$flatBytes=ob_get_clean();imagedestroy($flat);
 $measurement=image_ops_generated_review($flatBytes,1080,1920);
 $ok($measurement['status']==='measured'&&$measurement['channel_spread']<1.5&&$measurement['crop_fraction']>.2&&count($measurement['review_warnings'])>=2,'Generated image review records uniform output and composition crop');
}
