<?php
declare(strict_types=1);
// Brand designs carry the brand: the logo is placed (sized to its real proportions, with a backing chip
// on dark pages) in every carousel style, free areas get an editorial element instead of an empty canvas,
// and brands without declared interests get themes read from their own description.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CreativeDirector.php';
require_once __DIR__.'/../src/EditorialInterests.php';
$n=0;$ok=function(bool $c,string $m)use(&$n){$n++;if(!$c){fwrite(STDERR,"FAIL: $m\n");exit(1);}};
$kit=['colors'=>['#233c35','#c69b61','#f4efe5','#111111','#ffffff','#e99a32'],'heading_font'=>'impact','body_font'=>'modern','logo'=>77,'logo_aspect'=>1.0,'handle'=>'@eve','configured'=>true];
$copies=[['Tres usos de la IA que estalvien hores',['Resumeix correus llargs en tres punts.','Genera esborranys que després revises.','Classifica factures automàticament.']],
 ['El teu web carrega lent? Mira això',['Les imatges sense optimitzar són la causa habitual.','Un hosting barat pot costar clients.','Mesura abans de canviar res.']],
 ['Programar no és escriure codi',['És entendre el problema abans de tocar el teclat.','El nom d\'una variable explica una intenció.','El millor codi és el que no cal escriure.']],
 ['Automatitza el que repeteixes cada dia',['Si ho fas tres cops, es pot automatitzar.','Comença per una tasca petita.','Documenta el procés abans.']]];
foreach(['whiteboard','promo_series','airport_board','newspaper'] as $i=>$style){
 [$h,$pts]=$copies[$i];
 $brief=cd_brief(['platform'=>'instagram','piece'=>$style==='promo_series'?'promo':'educational','format'=>'carousel','headline'=>$h,'points'=>$pts,'cta'=>'Prova-ho','image_mode'=>'none','pack_style'=>$style]);
 $ps=cd_proposals($brief,['kit'=>$kit,'brand'=>['name'=>'EveliaX','context'=>''],'engine'=>false,'variation'=>7+$i]);
 $p=null;foreach($ps as $x)if(!$x['slots']&&count($x['document']['pages'])>=3){$p=$x;break;}
 $ok($p!==null,"$style produces a multipage carousel");
 $doc=studio_document($p['document']);
 foreach($doc['pages'] as $pi=>$page){
  $logos=array_values(array_filter($page['layers'],fn($l)=>$l['type']==='image'&&(int)$l['resource']===77));
  $ok(count($logos)===1,"$style page ".($pi+1)." places the brand logo");
  $ok($logos[0]['w']>=50&&$logos[0]['h']>=50&&abs($logos[0]['w']/$logos[0]['h']-1.0)<0.15,"$style logo box follows the square mark ({$logos[0]['w']}x{$logos[0]['h']})");
  $texts=array_values(array_filter($page['layers'],fn($l)=>$l['type']==='text'&&preg_match('/^\d+ \/ \d+$/',trim($l['text']))));
  $ok(count($texts)<=1,"$style page ".($pi+1)." shows the page counter once");
 }
 // Lowest content edge on single-headline pages: the canvas below the copy is not left empty.
 $page=$doc['pages'][1];[$W,$H]=DESIGN_FORMATS[$doc['format']];
 $content=array_filter($page['layers'],fn($l)=>!in_array($l['name'],['logo','logo-chip','handle','Bandeja','Borrador · base','Borrador · fieltro','Tiza blanca','marker-tray','marker','board-frame','board-surface','Marco metálico','Superficie verde','Filete de pie','Firma','progress','page'],true)&&$l['w']<$W*0.98);
 $lowest=max(array_map(fn($l)=>$l['y']+$l['h'],$content));
 $ok($lowest>$H*0.62,"$style inner page uses the lower canvas (content ends at ".round($lowest/$H*100)."%)");
}
// Dark page: logo sits on a light chip.
$brief=cd_brief(['platform'=>'instagram','piece'=>'educational','format'=>'carousel','headline'=>'Programar no és escriure codi','points'=>$copies[2][1],'cta'=>'Prova-ho','image_mode'=>'none','pack_style'=>'airport_board']);
$doc=studio_document(cd_proposals($brief,['kit'=>$kit,'brand'=>['name'=>'EveliaX','context'=>''],'engine'=>false,'variation'=>3])[0]['document']);
$ok((bool)array_filter($doc['pages'][0]['layers'],fn($l)=>$l['name']==='logo-chip'),'logo on the dark board has a light backing chip');
// Topic motifs
$c=['pal'=>['accent_raw'=>'#c69b61','bg'=>'#f4efe5','accent'=>'#8a6a3e','ink'=>'#233c35','soft'=>'#ddd','muted'=>'#666'],'copy'=>['headline'=>'','body'=>''],'variation'=>1,'frame'=>['format'=>'portrait']];
foreach(['Tres usos de la IA'=>true,'Automatitza el que repeteixes'=>true,'Refranys de sempre'=>true,'Un acudit de dilluns'=>true,'Una cosa qualsevol'=>false] as $h=>$has){$c['copy']['headline']=$h;$ok((cd_topic_motif($c,0,0,400,400)!==null)===$has,"motif for «{$h}»: ".($has?'yes':'none'));}
// Description-derived interests (only what the text names, in the content language).
$seeds=editorial_interests_from_description('Estudio creativo especializado en desarrollo web, tecnología, automatización e inteligencia artificial. Público: autónomos y pequeñas empresas. Humor y cultura.','ca');
foreach(['desenvolupament web','automatització','intel·ligència artificial','emprenedoria i petits negocis','humor','cultura'] as $want)$ok(in_array($want,$seeds,true),"derived interest «{$want}»");
$ok(!in_array('programació',$seeds,true)&&!in_array('dites i refranys',$seeds,true),'no interest the text does not name');
$ok(editorial_interests_from_description('Floristeria de barri amb rams de temporada.','ca')===[],'nothing invented for unrelated descriptions');
$nameKit=$kit;$nameKit['logo']=null;$nameKit['handle']='';
$brief=cd_brief(['platform'=>'instagram','piece'=>'post','format'=>'story','headline'=>'Las grandes ideas empiezan con un café','image_mode'=>'none']);
foreach(cd_proposals($brief,['kit'=>$nameKit,'brand'=>['name'=>'EveliaX','context'=>''],'engine'=>false,'variation'=>0]) as $proposal){
 $ok((bool)array_filter($proposal['document']['pages'][0]['layers'],fn($l)=>($l['type']??'')==='text'&&($l['text']??'')==='EveliaX'),'name-only identity is editable');
}
foreach(cd_proposals($brief,['kit'=>$nameKit,'brand'=>['name'=>'','context'=>''],'engine'=>false,'variation'=>0]) as $proposal){
 $ok(!array_filter($proposal['document']['pages'][0]['layers'],fn($l)=>in_array($l['name']??'',['brand-name','brand-signature-bg','logo'],true)),'generic composition remains neutral');
}
echo "Brand identity in designs OK ($n checks)\n";
