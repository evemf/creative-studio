<?php
declare(strict_types=1);
require __DIR__.'/../src/AssistantGallery.php';
$base=['source'=>'design','brand_id'=>1,'kind'=>'story','title'=>'¿Qué es la IA para tu negocio?','brief_id'=>1,'pending'=>0,'quality_errors'=>0,'quality_score'=>80,'publication'=>0,'updated'=>'2026-12-10 10:00:00'];
if(!assistant_gallery_design_ready($base)||assistant_gallery_design_ready(['has_media'=>true,'quality_errors'=>2]+$base)||assistant_gallery_design_ready(['has_media'=>true,'quality_score'=>40]+$base)||assistant_gallery_design_ready(['has_media'=>true,'pending'=>1]+$base))throw new RuntimeException('An image layer does not make an unreviewed graphic ready');
$rows=[
 ['id'=>1]+$base,
 ['id'=>2,'quality_score'=>98,'pending'=>1]+$base,
 ['id'=>3,'quality_score'=>90]+$base,
 ['id'=>4,'title'=>'Cómo automatizar tus reservas']+$base,
 ['id'=>5,'brand_id'=>2]+$base,
 ['id'=>6,'kind'=>'post']+$base,
 ['id'=>7,'title'=>'Qué es la IA para tu negocio','brief_id'=>2,'quality_score'=>85]+$base,
 ['id'=>8,'source'=>'publication']+$base,
 ['id'=>9,'source'=>'publication']+$base,
];
$all=assistant_gallery_ideas($rows);
if(count($all)!==6)throw new RuntimeException('Unexpected editorial group count: '.count($all));
if(in_array(2,array_column($all,'id'),true)||in_array(1,array_column($all,'id'),true)||in_array(7,array_column($all,'id'),true))throw new RuntimeException('Duplicate or incomplete visual selected');
$best=array_values(array_filter($all,fn($x)=>$x['id']===3))[0]??null;
if(!$best||$best['variant_count']!==3)throw new RuntimeException('Missing preferred design or variants');
if(count(assistant_gallery_ideas($rows,'story'))!==5)throw new RuntimeException('Wrong format filter');
if(count(assistant_gallery_ideas($rows,'all',2))!==2)throw new RuntimeException('Limit applied before grouping');
$different=assistant_gallery_ideas([['id'=>10,'editorial_body'=>'A']+$base,['id'=>11,'editorial_body'=>'B']+$base]);
if(count($different)!==2)throw new RuntimeException('Different editorial body collapsed');
$mixed=assistant_gallery_mixed([['kind'=>'story','id'=>1],['kind'=>'story','id'=>2],['kind'=>'story','id'=>3],['kind'=>'reel','id'=>4],['kind'=>'post','id'=>5],['kind'=>'carousel','id'=>6]],4);
if(count(array_unique(array_column($mixed,'kind')))!==4)throw new RuntimeException('Mixed selection omits a format');
echo "Assistant gallery editorial grouping OK\n";

require_once __DIR__.'/../src/StarterProposals.php';
$initial=assistant_gallery_ideas(starter_entries(),'all',PHP_INT_MAX);
$expectedIds=array_map('strval',array_keys(starter_proposals()));$actualIds=array_map('strval',array_column($initial,'id'));
if(count($initial)!==count($expectedIds)||array_diff($expectedIds,$actualIds)||count($initial)<19||count(array_unique(array_column($initial,'platform')))!==4||count(array_unique(array_column($initial,'kind')))!==4)throw new RuntimeException('Initial catalogue missing original or expanded channels, formats or concepts');
foreach($initial as $e){
 if($e['brand_id']!==0||$e['publication']!==0||$e['source']!=='starter')throw new RuntimeException('Starter must not need a brand or become a publication');
 $svg=starter_svg((string)$e['id']);
 if(!str_starts_with($svg,'<svg ')||str_contains($svg,'<script'))throw new RuntimeException('Invalid starter artwork');
}
if(count(assistant_gallery_ideas([['id'=>31,'platform'=>'instagram']+$base,['id'=>32,'platform'=>'facebook']+$base]))!==1)throw new RuntimeException('Identical multichannel editorial ideas must share a card');
echo "Brand-independent starter catalogue OK\n";
require_once __DIR__.'/../src/NetworkProfiles.php';
foreach(['post','carousel','reel'] as $kind)if(count(studio_proposal_networks($kind))!==4)throw new RuntimeException('Missing reusable destination');
if(studio_proposal_networks('story')!==['instagram','facebook'])throw new RuntimeException('Stories must not be offered as ephemeral posts on other networks');
if(studio_proposal_kind('story','tiktok','image/png')!=='post'||studio_proposal_kind('story','tiktok','video/mp4')!=='reel')throw new RuntimeException('TikTok vertical media is not a story');
if(studio_network_format('tiktok',studio_proposal_format('carousel','tiktok'))!=='vertical_carousel')throw new RuntimeException('TikTok carousel must be recomposed vertically');
try{studio_proposal_target('story','linkedin');throw new LogicException('Invalid target accepted');}catch(InvalidArgumentException){}
echo "Multichannel editorial capabilities OK\n";

if(studio_network_caption_limit('linkedin')!==3000||studio_network_caption_limit('instagram')!==2200)throw new RuntimeException('Incorrect caption limit');
if(mb_strlen(studio_network_caption_suggestion('instagram',str_repeat('a',3000)))!==2200)throw new RuntimeException('Incorrect caption suggestion');

require_once __DIR__.'/../src/DeliveryStudio.php';
if(delivery_frame('tiktok','post',1080,1350)!==[1080,1920])throw new RuntimeException('Photo adaptation missing');
if(delivery_frame('instagram','post',1080,1920)!==[1080,1350])throw new RuntimeException('Feed adaptation missing');
if(delivery_frame('instagram','story',1080,1920)!==null||delivery_frame('linkedin','post',1080,1080)!==null)throw new RuntimeException('Already compatible media should stay original');
if(extension_loaded('gd')){$a=tempnam(sys_get_temp_dir(),'studio-source');$b=tempnam(sys_get_temp_dir(),'studio-target');try{$im=imagecreatetruecolor(400,500);imagefill($im,0,0,imagecolorallocate($im,40,80,120));imagepng($im,$a);imagedestroy($im);$before=hash_file('sha256',$a);if(!delivery_copy_asset($a,$b,'image/png','tiktok','post'))throw new RuntimeException('Reframe was not applied');$size=getimagesize($b);if($size[0]!==1080||$size[1]!==1920||hash_file('sha256',$a)!==$before)throw new RuntimeException('Reframed size or original changed');}finally{@unlink($a);@unlink($b);}}
echo "Multichannel local image adaptation OK\n";

require_once __DIR__.'/../src/CatalogueDraft.php';
$pages=[['page'=>0,'mime'=>'image/jpeg'],['page'=>1,'mime'=>'image/jpeg']];
if(catalogue_complete_pages($pages,'carousel')!==$pages)throw new RuntimeException('Carousel must preserve all pages');
foreach([[[$pages[0]],'carousel'],[[$pages[1]],'post'],[[$pages[0],$pages[0]],'carousel'],[[$pages[0]],'reel'],[[],'post']] as [$rows,$kind]){try{catalogue_complete_pages($rows,$kind);throw new LogicException('Incomplete catalogue media accepted');}catch(InvalidArgumentException){}}
if(count(catalogue_complete_pages([['page'=>0,'mime'=>'video/mp4']],'reel'))!==1)throw new RuntimeException('Ready video rejected');
echo "Catalogue draft media validation OK\n";

require_once __DIR__.'/../src/AvatarDirection.php';
$prompt=avatar_direction_prompt(['direction'=>'fantasy','eyes'=>'green','hair_color'=>'red','framing'=>'full'],'Personaje de fantasía');
foreach(['Fantasy','Eye color: green','Hair color: red','full body portrait','Preserve the same adult person'] as $s)if(!str_contains($prompt,$s))throw new RuntimeException('Avatar direction missing: '.$s);
if(avatar_direction_seed(['seed'=>'42'])!==['seed'=>42]||avatar_direction_seed([])!==[])throw new RuntimeException('Avatar seed invalid');
foreach([['direction'=>'unknown'],['eyes'=>'unknown'],['hair_color'=>[]],['hair_style'=>str_repeat('a',81)]] as $input){try{avatar_direction_prompt($input,'Valid scene');throw new LogicException('Invalid avatar direction accepted');}catch(InvalidArgumentException){}}
try{avatar_direction_seed(['seed'=>'-1']);throw new LogicException('Negative seed accepted');}catch(InvalidArgumentException){}
echo "Avatar direction controls OK\n";

if(studio_proposal_default_target('post','all','tiktok')!=='tiktok'||studio_proposal_default_target('post','linkedin','tiktok')!=='linkedin'||studio_proposal_default_target('story','linkedin','facebook')!=='facebook'||studio_proposal_default_target('story','all','')!=='instagram')throw new RuntimeException('Proposal target selection mismatch');
echo "Single proposal destination selection OK\n";

require_once __DIR__.'/../src/ExplorationIdeas.php';
$ideas=['ideas'=>[['kind'=>'post','title'=>'Una mirada nueva','caption'=>'Observa cómo cambia la luz durante el día','visual'=>'Luz natural','script'=>'Composición editorial'],['kind'=>'post','title'=>'Aprender del proceso','caption'=>'Aprende a reconocer cada etapa del proceso','visual'=>'Contraluz','script'=>'Otra composición']]];
if(count(exploration_idea_validate($ideas,'instagram','post')['ideas'])!==2)throw new RuntimeException('Ideas válidas rechazadas');
$sameCopy=$ideas;$sameCopy['ideas'][1]['caption']=$sameCopy['ideas'][0]['caption'];
try{exploration_idea_validate($sameCopy,'instagram','post');throw new LogicException('Textos duplicados aceptados');}catch(InvalidArgumentException){}
$duplicates=$ideas;$duplicates['ideas'][1]['title']=$duplicates['ideas'][0]['title'].'!';
try{exploration_idea_validate($duplicates,'instagram','post');throw new LogicException('Duplicados aceptados');}catch(InvalidArgumentException){}
echo "Original idea validation OK\n";

if(count(catalogue_complete_pages([['page'=>0,'mime'=>'video/mp4']],'story'))!==1)throw new RuntimeException('Video story rejected');

$media=[['id'=>90,'brand_id'=>1,'automatic'=>true,'visual_identity'=>'resource:7','visual_hook'=>'old','kind'=>'post'],['id'=>91,'brand_id'=>1,'automatic'=>true,'visual_identity'=>'resource:7','editorial_revision'=>2,'kind'=>'story'],['id'=>92,'brand_id'=>2,'automatic'=>true,'visual_identity'=>'resource:7'],['id'=>93,'brand_id'=>1,'automatic'=>false,'visual_identity'=>'resource:7']];
if(array_column(assistant_gallery_distinct_media($media),'id')!==[91,92,93])throw new RuntimeException('Automatic visual duplicates not grouped correctly');

$balanced=[];foreach(['story','reel','post','carousel'] as $kind)for($i=0;$i<12;$i++)$balanced[]=['kind'=>$kind,'id'=>$kind.'-'.$i];
$first=assistant_gallery_page($balanced,'all',1);$second=assistant_gallery_page($balanced,'all',2);
if(count($first)!==16||count($second)!==16||array_intersect(array_column($first,'id'),array_column($second,'id')))throw new RuntimeException('Balanced pagination failed');
foreach(array_count_values(array_column($first,'kind')) as $n)if($n!==4)throw new RuntimeException('Expected four per format');
if(count(assistant_gallery_page($balanced,'story',1))!==12||assistant_gallery_page_count($balanced,'all')!==3)throw new RuntimeException('Filtered pagination failed');

require_once __DIR__.'/../src/MediaStream.php';
foreach([[null,[0,99]],['bytes=0-0',[0,0]],['bytes=90-',[90,99]],['bytes=90-200',[90,99]],['bytes=-10',[90,99]],['bytes=-200',[0,99]],['bytes=100-',null],['bytes=10-2',null],['bytes=-0',null],['bytes=0-1,4-5',null]] as [$range,$expected]){
 if(media_byte_range(100,$range)!==$expected)throw new RuntimeException('Invalid media byte range');
}
if(media_byte_range(0,null)!==null)throw new RuntimeException('Empty media accepted');
echo "Authenticated media byte ranges OK\n";

// Uneven inventories must fill pages rather than leaving twelve holes.
$uneven=[];foreach(['story'=>2,'reel'=>1,'post'=>37,'carousel'=>1] as $kind=>$n)for($i=0;$i<$n;$i++)$uneven[]=['kind'=>$kind,'id'=>$kind.'-'.$i];
$seen=[];for($page=1;$page<=assistant_gallery_page_count($uneven,'all');$page++){$chunk=assistant_gallery_page($uneven,'all',$page);if($page<3&&count($chunk)!==16)throw new RuntimeException('Sparse formats waste page capacity');foreach($chunk as $e){if(isset($seen[$e['id']]))throw new RuntimeException('Duplicate paginated entry');$seen[$e['id']]=true;}}
if(count($seen)!==count($uneven)||assistant_gallery_page_count($uneven,'all')!==3)throw new RuntimeException('Uneven inventory lost entries');
echo "Complete mixed gallery pagination OK\n";
