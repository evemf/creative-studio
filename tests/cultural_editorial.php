<?php
declare(strict_types=1);
require __DIR__.'/../src/ProposalEditorial.php';
require __DIR__.'/../src/CulturalEditorial.php';
require __DIR__.'/../src/ArtDirection.php';
require __DIR__.'/../src/ProductionBrandMark.php';
function culture_check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
foreach(['ca','es','en'] as $lang){
 $cards=cultural_editorial_cards($lang);culture_check(count($cards)===11,'Fact pack incomplete');
 culture_check(count(array_unique(array_column(array_column($cards,'fact_reference'),'id')))===11,'Duplicate fact IDs');
 culture_check(count(array_unique(array_column($cards,'editorial_layout')))>=3,'Missing visual layout variety');
 $slots=array_fill_keys(['piece_1','piece_2','piece_3','piece_4'],['kind'=>'post']);
 $resolved=cultural_editorial_resolve($slots,['name'=>'','language'=>$lang],[],0);
 culture_check(count($resolved['accepted'])===4,'A four-piece localized collection must pass editorial admission in '.$lang);
 foreach($cards as $c){$r=$c['fact_reference'];culture_check(str_contains($c['social_caption'],$r['source'])&&str_contains($c['social_caption'],$r['url'])&&str_contains($c['social_caption'],$r['visual_notice']),'Missing reference or reconstruction notice');}
}
culture_check(str_contains(visual_realism_editorial_rules(),'Camera movement must reveal information'),'Motion contract missing');
if(function_exists('imagecreatetruecolor')){
 $file=tempnam(sys_get_temp_dir(),'studio-logo-');$im=imagecreatetruecolor(200,100);imagefill($im,0,0,imagecolorallocate($im,10,20,30));imagepng($im,$file);imagedestroy($im);
 try{$mark=production_brand_mark_canvas($file,1080,1920,'photo');culture_check(imagesx($mark)===1080&&imagesy($mark)===1920,'Canvas size');culture_check((imagecolorat($mark,0,0)>>24)===127,'Outside logo must remain transparent');culture_check((imagecolorat($mark,105,260)&0xffffff)===0x0a141e,'Original logo colors missing');imagedestroy($mark);}finally{unlink($file);}
}
echo "Curated evidence, realistic motion and brand mark contracts OK\n";

require_once __DIR__.'/../src/TeachingPresets.php';
require_once __DIR__.'/../src/StarterProposals.php';
foreach(teaching_presets() as $id=>$p) {culture_check(!preg_match('~/ 0[1-9]$~',$p['tag']),'Leading zero in teaching tag');culture_check(!preg_match('~>0[1-9]</text>~',teaching_preset_svg($id)),'Leading zero in teaching artwork');}
culture_check(!preg_match('~>01</text>~',starter_svg('02',1)),'Leading zero in carousel artwork');

require_once __DIR__.'/../src/EditorialPresets.php';
foreach(editorial_presets() as $id=>$p){
 $doc=editorial_preset_document($id);
 foreach($doc['pages'] as $page)foreach($page['layers'] as $layer){
  if(($layer['type']??'')!=='text')continue;
  $label=trim((string)($layer['text']??''));
  culture_check(!preg_match('~(?:^| / )0[1-9]$~',$label),'Leading zero in editorial design '.$id);
 }
}
