<?php
declare(strict_types=1);
require __DIR__.'/../src/ProposalEditorial.php';
require __DIR__.'/../src/CulturalEditorial.php';
require __DIR__.'/../src/ArtDirection.php';
require __DIR__.'/../src/ProductionBrandMark.php';
function culture_check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
foreach(['ca','es','en'] as $lang){
 $cards=cultural_editorial_cards($lang);culture_check(count($cards)===3,'Fact pack incomplete');
 foreach($cards as $c){$r=$c['fact_reference'];culture_check(str_contains($c['social_caption'],$r['source'])&&str_contains($c['social_caption'],$r['url'])&&str_contains($c['social_caption'],$r['visual_notice']),'Missing reference or reconstruction notice');}
}
culture_check(str_contains(visual_realism_editorial_rules(),'Camera movement must reveal information'),'Motion contract missing');
if(function_exists('imagecreatetruecolor')){
 $file=tempnam(sys_get_temp_dir(),'studio-logo-');$im=imagecreatetruecolor(200,100);imagefill($im,0,0,imagecolorallocate($im,10,20,30));imagepng($im,$file);imagedestroy($im);
 try{$mark=production_brand_mark_canvas($file,1080,1920,'photo');culture_check(imagesx($mark)===1080&&imagesy($mark)===1920,'Canvas size');culture_check((imagecolorat($mark,0,0)>>24)===127,'Outside logo must remain transparent');culture_check((imagecolorat($mark,105,260)&0xffffff)===0x0a141e,'Original logo colors missing');imagedestroy($mark);}finally{unlink($file);}
}
echo "Curated evidence, realistic motion and brand mark contracts OK\n";
