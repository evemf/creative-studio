<?php
declare(strict_types=1);
require __DIR__.'/../src/ProposalComposition.php';
foreach([[1080,1350],[1080,1920],[1080,1080]] as [$w,$h]){
 $g=proposal_headline_geometry($w,$h);
 if($g['y']<$h*.6||$g['bottom']>$h*.93||$g['x']+$g['w']>$w*.95||$g['max_size']>(int)round($w*.07))throw new RuntimeException('Mobile safe geometry');
}
foreach(['Descubre EveliaX','Descobreix EveliaX','Discover EveliaX'] as $s)if(proposal_headline_useful($s,'EveliaX'))throw new RuntimeException('Generic hook');
if(!proposal_headline_useful('Diseño que resuelve problemas','EveliaX'))throw new RuntimeException('Specific hook rejected');
echo "Editorial composition OK\n";

$styles=[];for($i=1;$i<=8;$i++)$styles[]=proposal_editorial_layout($i,'post');
if(count(array_unique($styles))!==6)throw new RuntimeException('Editorial styles must vary');
foreach(['upper','lower','paper','poster','label'] as $style){foreach([[1080,1350],[1080,1920]] as [$w,$h]){$g=proposal_editorial_geometry($w,$h,$style);if($g['y']<0||$g['bottom']>$h*.95||$g['x']+$g['w']>$w*.95)throw new RuntimeException('Unsafe editorial geometry: '.$style);}}

if(proposal_fresh_copy('Descubre EveliaX','Este es un texto de ejemplo para probar','EveliaX',[]))throw new RuntimeException('Generic hook accepted');
if(proposal_fresh_copy('Diseño que resuelve problemas','Texto original con una idea útil para tu negocio','EveliaX',[['title'=>'Diseño que resuelve problemas!']]))throw new RuntimeException('Repeated title accepted');
if(!proposal_fresh_copy('Diseño que resuelve problemas','Texto original con una idea útil para tu negocio','EveliaX',[]))throw new RuntimeException('Valid copy rejected');
if(extension_loaded('gd')){$im=imagecreatetruecolor(400,500);imagefill($im,0,0,0x151515);if(proposal_choose_image_layout($im,'upper')!=='upper')throw new RuntimeException('Clean zone rejected');imagefill($im,0,0,0xffffff);if(proposal_choose_image_layout($im,'photo')!=='photo')throw new RuntimeException('Photo-led choice overwritten');imagedestroy($im);}

if(proposal_complete_copy('Descubre EveliaX','Una propuesta de ejemplo con un texto completo','EveliaX'))throw new RuntimeException('Generic old proposal must not replenish inventory');
if(proposal_complete_copy('Disseny amb criteri','Text pendent de revisió','EveliaX'))throw new RuntimeException('Incomplete copy accepted');
if(!proposal_complete_copy('Disseny amb criteri','Una web clara ajuda a explicar què ofereixes.','EveliaX'))throw new RuntimeException('Valid Catalan caption rejected');
if(proposal_original_identity(['resource_id'=>42,'source_resource_id'=>9],['image_resource'=>7])!=='resource:7')throw new RuntimeException('Original identity mismatch');

$spec=['title'=>'Disseny amb criteri','social_caption'=>'Una web clara ajuda a explicar què ofereixes. Revisa si els botons es poden llegir i tocar des del mòbil.'];
if(!proposal_auto_ready($spec,[],'EveliaX',$spec['social_caption']))throw new RuntimeException('Useful auto copy excluded');
$spec['visual_review']=['status'=>'reviewed','recommendation'=>'improve'];
if(proposal_auto_ready($spec,[],'EveliaX',$spec['social_caption'])||!proposal_auto_ready($spec,[],'EveliaX',$spec['social_caption'],true))throw new RuntimeException('Visual review admission policy incorrect');

foreach(['poster','label'] as $style){foreach([[1080,1350],[1080,1920]] as [$w,$h]){
 $g=proposal_editorial_geometry($w,$h,$style);$p=proposal_editorial_panel($w,$h,$style,$g);
 if(!$p||$p['x']<0||$p['y']<0||$p['x']+$p['w']>$w||$p['y']+$p['h']>$h||$g['y']<$p['y']||$g['bottom']>$p['y']+$p['h'])throw new RuntimeException('Unsafe panel: '.$style);
}}

 $complete=['title'=>'Conserva millor la fruita','visual_hook'=>'Conserva millor la fruita','screen_body'=>'Separa les peces madures de les verdes per evitar que madurin totes alhora.','social_caption'=>'Separa les peces madures de les verdes per evitar que madurin totes alhora. Revisa cada dia les peces que tens al cistell.','editorial_quality'=>['passed'=>true],'editorial_origin'=>'model'];
 $proof=['editorial_screen'=>['revision'=>1,'title'=>$complete['visual_hook'],'body'=>$complete['screen_body']]];
 if(!proposal_screen_ready($complete,$proof)||proposal_screen_ready($complete,[])||proposal_screen_ready(['title'=>'Detrás de cada proyecto','social_caption'=>''] ,$proof))throw new RuntimeException('Photo-only catalogue admission');
 if(class_exists('GdImage')){
  require_once __DIR__.'/../src/DirectProduction.php';
  foreach([[1080,1350],[1080,1920]] as [$w,$h]){
   $doc=proposal_image_document(1,$w,$h,$complete['title'],['colors'=>['#526B3D','#F5EFE1','#BD6344','#594331'],'heading_font'=>'modern','body_font'=>'modern'],'paper',[],$complete['screen_body']);
   $layers=array_values(array_filter($doc['pages'][0]['layers'],static fn($l)=>$l['type']==='text'));
   if(count($layers)!==2||$layers[1]['text']!==$complete['screen_body']||$layers[1]['size']<40)throw new RuntimeException('Visible editorial body missing');
   [$overlay,$layout]=production_editorial_canvas($w,$h,$complete['title'],$complete['screen_body'],[],'paper');
   if(imagesx($overlay)!==$w||imagesy($overlay)!==$h||!isset($layout['editorial_body']))throw new RuntimeException('Editorial overlay not rendered');
   imagedestroy($overlay);
  }
 }
 echo "PASS editorial title and body composition\n";

 $clause=proposal_screen_body(['title'=>'El móvil también es el cliente','social_caption'=>'Antes de dar una web por terminada, pruébala con el pulgar: los botones deben ser fáciles de tocar, el texto debe leerse sin ampliar y el formulario no debe hacer perder el hilo. Una pantalla bonita no basta.','cta'=>'Prueba una página con el móvil.']);
 if($clause!=='Los botones deben ser fáciles de tocar, el texto debe leerse sin ampliar y el formulario no debe hacer perder el hilo.')throw new RuntimeException('Complete editorial clause discarded');
