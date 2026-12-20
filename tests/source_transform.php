<?php
declare(strict_types=1);
require_once __DIR__.'/../src/SourceTransform.php';
function st(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
st(source_transform_normalize(['source_text'=>"  \n "])===null,'empty source is no source');
$text="L’accessibilitat web no és un extra.\nÉs la base perquè tothom pugui fer servir la teva web.";
$s=source_transform_normalize(['source_text'=>$text,'source_mode'=>'literal','source_locks'=>"El projecte més estable d’una vida en fase beta.\n\n",'source_headline'=>'Accessibilitat, primer']);
st($s['mode']==='literal'&&count($s['locks'])===1&&$s['sha256']===hash('sha256',$text),'normalized');
foreach([['source_text'=>'x','source_mode'=>'rewrite_all'],['source_text'=>'x','source_mode'=>'adapt'],['source_text'=>str_repeat('a',2201),'source_mode'=>'literal'],['source_text'=>'x','source_headline'=>str_repeat('h',91)],['source_text'=>'x','source_locks'=>array_map(static fn($i)=>"l$i",range(1,9))],['source_text'=>"a\x01b"]] as $bad){
 try{source_transform_normalize($bad);throw new LogicException('accepted '.json_encode($bad));}catch(InvalidArgumentException){}
}
// Literal: the model's rewrite is discarded; the lock is restored; the headline is locked and visible.
$item=source_transform_apply($s,['kind'=>'post','social_caption'=>'Una versió reescrita pel model.','editorial_layout'=>'photo']);
st(str_contains($item['social_caption'],$text),'literal text restored');
st(str_starts_with($item['social_caption'],'El projecte més estable d’una vida en fase beta.'),'missing lock enforced');
st($item['visual_hook']==='Accessibilitat, primer'&&$item['hook_locked']&&$item['editorial_layout']==='lower','locked headline visible');
st($item['source_material']['sha256']===$s['sha256']&&in_array('literal_text',$item['source_material']['enforced'],true),'trace kept');
st(!array_key_exists('text',$item['source_material'])&&mb_strlen($item['source_material']['excerpt'])<=400,'trace does not duplicate whole text');
// Improve: typographic apostrophes/whitespace are equivalent for locks; invented figures are flagged.
$i=source_transform_normalize(['source_text'=>'Fem webs accessibles per a petites empreses.','source_mode'=>'improve','source_locks'=>"webs accessibles"]);
$ok=source_transform_apply($i,['kind'=>'post','social_caption'=>"Fem  webs\naccessibles, pensades per a petites empreses."]);
st($ok['source_material']['review']===[]&&!in_array('locked_fragments',$ok['source_material']['enforced'],true),'whitespace-equivalent lock accepted');
$bad=source_transform_apply($i,['kind'=>'post','social_caption'=>'Webs accessibles amb un 20% de descompte i consulta gratuïta.']);
st((bool)array_filter($bad['source_material']['review'],static fn($r)=>str_starts_with($r,'unsupported_claim:')),'invented offer flagged: '.json_encode($bad['source_material']['review']));
// Summary must be shorter.
$sum=source_transform_normalize(['source_text'=>'Un text curt.','source_mode'=>'summarize']);
st(in_array('summary_not_shorter',source_transform_check($sum,'Un text curt i força més llarg que l’original.'),true),'summary length');
// Request derivation and instruction never embed the source text.
st(source_transform_request($s,'')==='post sobre: Accessibilitat, primer','request from headline');
st(source_transform_request($s,'Un reel')==='Un reel','explicit request wins');
st(!str_contains(source_transform_instruction($s),'base perquè'),'instruction carries no source text');
st(str_starts_with(source_transform_request(source_transform_normalize(['source_text'=>'Idea','source_mode'=>'campaign']),''),'post, carrusel y reel'),'campaign formats');
// Carousel from the person's own sentences: nothing invented, nothing lost silently.
$long='Cinc bones pràctiques de desenvolupament. Escriu HTML semàntic abans de pensar en estils. Comprova el contrast de cada color amb eines automàtiques i amb persones reals, perquè les eines no ho detecten tot. Fes servir etiquetes als formularis. Prova la web només amb el teclat.';
$c=source_transform_carousel_input(source_transform_normalize(['source_text'=>$long,'source_mode'=>'microlearning','source_locks'=>'Accessibilitat és qualitat']));
st($c['input']['headline']==='Cinc bones pràctiques de desenvolupament','first sentence becomes cover: '.$c['input']['headline']);
$pts=explode("\n",$c['input']['points']);
st(count($pts)>=5&&max(array_map('mb_strlen',$pts))<=140,'points bounded');
st(source_transform_fold(implode(' ',array_slice($pts,0,-1)))===source_transform_fold(mb_substr($long,mb_strlen('Cinc bones pràctiques de desenvolupament. '))),'slides keep every word in order');
st(end($pts)==='Accessibilitat és qualitat','lock absent from text gets its own slide');
st(source_transform_units('a b c',2)===['a','b','c'],'word split never drops words');
echo "PASS source transform\n";
