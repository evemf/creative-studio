<?php
declare(strict_types=1);
// Automatic batches mix techniques: part of the stills are self-made editable designs
// (vector, typographic, data or the client's uploaded photos) instead of neural images.
// Real disposable DB and the real art director; no inference or paid calls.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/DirectProduction.php';
require_once TEST_ROOT.'/src/AutoProposals.php';
require_once TEST_ROOT.'/src/ProposalCarousel.php';
require_once TEST_ROOT.'/src/ProposalFeed.php';
putenv('STUDIO_SHARED_PROPOSALS_ENABLED=0');
$db=test_db_fresh();$A=test_tenant($db,'Agencia A');
$db->prepare("INSERT INTO users(tenant_id,email,password,role) VALUES(?,?,?,'editor')")->execute([$A,'design-a@test','x']);$user=(int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A,'Marca A','Estudio de diseño de software minimalista']);$brand=(int)$db->lastInsertId();
// A local-only workspace cannot select nonexistent photographs or image inference.
$db->prepare('INSERT INTO brand_profiles(tenant_id,brand_id,document) VALUES(?,?,?)')->execute([$A,$brand,json_encode(['creative_sources'=>['brand','library'],'editorial_interests'=>['web','automatizar','IA'],'semantic'=>['content_types'=>['education','tips','humor']]])]);
$editor=static function(array $slots):array{$ideas=proposal_editorial_library('technology','es');$items=[];foreach(array_keys($slots) as $i=>$slot){$candidate=['slot'=>$slot,'kind'=>$slots[$slot]['kind']]+$ideas[$i%count($ideas)];if(!empty($slots[$slot]['engagement_meme']))$candidate['meme_caption']=['top'=>'Cuando todo parece resuelto','bottom'=>'Y queda el último detalle'];$items[]=$candidate;}return ['items'=>$items];};

// Slot policy: auto mode only, at least one still, never the shared catalogue or neural mode.
$plan=['items'=>[['kind'=>'post'],['kind'=>'reel_video'],['kind'=>'story_image']]];
check(count(proposal_design_slots(['id'=>7,'mode'=>'auto','shared'=>0],$plan))===1,'one designed still in a mixed batch');
check(proposal_design_slots(['id'=>7,'mode'=>'neural','shared'=>0],$plan)===[],'neural mode keeps every slot neural');
check(proposal_design_slots(['id'=>7,'mode'=>'auto','shared'=>1],$plan)===[],'shared catalogue keeps original generation');
check(proposal_design_slots(['id'=>7,'mode'=>'auto','shared'=>0],['items'=>[['kind'=>'reel_video']]])===[],'video-only batch untouched');
check(proposal_design_slots(['id'=>7,'mode'=>'auto','shared'=>0],['items'=>[['kind'=>'post','content_type'=>'product'],['kind'=>'story_image','media_preference'=>'photo']]])===[],'photographic and product slots remain in the visual production path');
$four=['items'=>array_fill(0,4,['kind'=>'post'])];$seen=[];for($b=1;$b<=8;$b++)foreach(proposal_design_slots(['id'=>$b,'mode'=>'auto','shared'=>0],$four) as $s)$seen[$s]=true;
check(count($seen)===4,'legacy designed position rotates across batches');
$directed=['items'=>[
 ['kind'=>'post','art_direction'=>['treatment'=>'photographic']],
 ['kind'=>'post','art_direction'=>['treatment'=>'typographic']],
 ['kind'=>'story_image','art_direction'=>['treatment'=>'geometric']],
 ['kind'=>'post','art_direction'=>['treatment'=>'illustrated']],
]];
check(proposal_design_slots(['id'=>7,'mode'=>'auto','shared'=>0],$directed)===[1,2],'only self-sufficient chosen treatments use the local graphic editor');
check(proposal_design_slots(['id'=>8,'mode'=>'auto','shared'=>0],$directed)===[1,2],'batch identity no longer changes chosen creative treatment');

// Real tick: designs stored as editable layered documents; remaining slots go to production.
$batch=auto_proposal_enqueue($db,$A,$brand,$user,'instagram','technology','auto');
check(auto_proposals_tick($db,['generation_free_only'=>true],false,$editor)===1,'batch processed');
$designs=$db->query("SELECT p.id,p.concept,p.document,p.meta,d.brief FROM design_proposals p JOIN design_briefs d ON d.id=p.brief_id WHERE p.tenant_id=$A AND JSON_UNQUOTE(JSON_EXTRACT(d.brief,'$.auto_design'))='true'")->fetchAll();
$designN=count($designs);$state=$db->query("SELECT status,error FROM auto_proposal_batches WHERE id=$batch")->fetch();check($designN>=1&&$designN<=2,'self-sufficient treatments are stored: '.$designN.' '.json_encode($state,JSON_UNESCAPED_UNICODE).' '.json_encode($db->query("SELECT kind,JSON_EXTRACT(spec,'$.art_direction.treatment') treatment FROM production_items")->fetchAll(),JSON_UNESCAPED_UNICODE));
$doc=json_decode($designs[0]['document'],true);$meta=json_decode($designs[0]['meta'],true);$brief=json_decode($designs[0]['brief'],true);
check(count($doc['pages'])===1&&count($doc['pages'][0]['layers'])>=3,'editable layers kept, not a flat image');
$types=array_column($doc['pages'][0]['layers'],'type');check(in_array('text',$types,true),'headline is an editable text layer');
check(!array_filter(array_column($doc['pages'][0]['layers'],'name'),fn($n)=>str_starts_with((string)$n,'slot:')),'no pending neural slot');
check(empty($meta['quality']['errors'])&&$meta['technique']==='graphic_design','passed design review without client photos');
check((int)$brief['auto_batch_id']===$batch&&$brief['content_language']==='es','traceable to its batch and language');
$order=(int)$db->query("SELECT order_id FROM auto_proposal_batches WHERE id=$batch")->fetchColumn();
$kinds=$db->query("SELECT kind FROM production_items WHERE order_id=$order ORDER BY position")->fetchAll(PDO::FETCH_COLUMN);
$st=$db->query("SELECT status,error FROM auto_proposal_batches WHERE id=$batch")->fetch();check(count($kinds)+$designN===3&&in_array('reel_video',$kinds,true),'designed slot not sent to neural production: '.implode(',',$kinds).' '.json_encode($st,JSON_UNESCAPED_UNICODE));
$humor=$db->query("SELECT COUNT(*) FROM production_items WHERE order_id=$order AND JSON_UNQUOTE(JSON_EXTRACT(spec,'$.editorial_family'))='humor'")->fetchColumn();check((int)$humor===1,'one meme actually persisted in the production order');
check(auto_proposals_tick($db,['proposals_auto_refill'=>false],false,$editor)===0,'no duplicate dispatch');
$row=$db->query("SELECT * FROM auto_proposal_batches WHERE id=$batch")->fetch();$plan=auto_proposal_editorial_plan($db,[],$row,auto_proposal_plan($row,[]),proposal_context($db,$A,$brand,$user),$editor);
$slot=proposal_design_slots($row,$plan)[0]??0;check(isset($plan["items"][$slot]["kind"]),"designed slot present in plan");
$db->prepare("UPDATE auto_proposal_batches SET status='queued',order_id=NULL WHERE id=?")->execute([$batch]);$db->prepare('DELETE FROM production_items WHERE order_id=?')->execute([$order]);$db->prepare('DELETE FROM production_orders WHERE id=?')->execute([$order]);
check(auto_proposals_tick($db,['generation_free_only'=>true],false,$editor)===1,'failed batch retried');
check(proposal_design_count($db,$row)===$designN&&(int)$db->query("SELECT COUNT(*) FROM design_briefs")->fetchColumn()===$designN,'retry stores no duplicate design');

// Client photographs: uploaded files are composed; logos and AI results are not.
$im=imagecreatetruecolor(1200,1500);imagefilledrectangle($im,0,0,1200,1500,0x9a6b4f);imagefilledellipse($im,600,800,700,700,0xe8d8c4);
// One upload is described as a pottery workshop, one is unrelated, one is the logo.
if(!is_dir(asset_root()))mkdir(asset_root(),0700,true);$photos=[];foreach([['manual_upload',['title'=>'Taller abierto de cerámica','tags'=>['taller','cerámica','abierto']]],['manual_upload',[]],['brand_logo_upload',['title'=>'Taller logo']]] as $k=>[$origin,$meta]){$name=bin2hex(random_bytes(24));imagejpeg($im,asset_root().'/'.$name,88);
 $db->prepare("INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,'image/jpeg',?,?)")->execute([$A,$brand,$name,"foto$k.jpg",filesize(asset_root().'/'.$name),json_encode(['origin'=>$origin]+$meta)]);$photos[$origin][]=(int)$db->lastInsertId();}
$picked=proposal_design_client_photos($db,$A,$brand,2);
check(count($picked)===2&&!array_intersect($picked,$photos['brand_logo_upload']),'only uploaded photographs, never logos');
// Photos are chosen by relevance (never alternated blindly): a matching upload is used, an unrelated topic stays pure graphic design.
$row['id']=1000;$made=0;
foreach(['Taller abierto de cerámica','Calendario fiscal del trimestre'] as $index=>$title){$item=$plan['items'][$slot];$item['title']=$title;$item['editorial_visual_concept']=$title;unset($item['image_prompt'],$item['art_direction']);
 if(proposal_single_design_store($db,$row,$plan,$item,$index))$made++;}
$techniques=$db->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(meta,'$.technique')) FROM design_proposals p JOIN design_briefs d ON d.id=p.brief_id WHERE d.variation=1000 ORDER BY p.id")->fetchAll(PDO::FETCH_COLUMN);
check($made===2&&$techniques===['resource_photo_design','graphic_design'],'relevant client photo used, unrelated topic stays graphic: '.implode(',',$techniques));
$withPhoto=$db->query("SELECT p.document,p.meta FROM design_proposals p JOIN design_briefs d ON d.id=p.brief_id WHERE d.variation=1000 AND JSON_UNQUOTE(JSON_EXTRACT(p.meta,'$.technique'))='resource_photo_design'")->fetch();
$picked=(int)(json_decode((string)($withPhoto['meta']??'{}'),true)['selected_source']['resource']??0);
check(str_contains((string)($withPhoto['document']??''),'"resource"')&&$picked===$photos['manual_upload'][0],'the matching upload (not the logo or the unrelated photo) is the image layer');

// Render the self-made design with the server renderer used by previews and export.
require_once TEST_ROOT.'/src/DesignRender.php';
$img=(new DesignRenderer(design_media_resolver($db,$A,$brand)))->page(json_decode($designs[0]['document'],true),0,540);
if($out=getenv('STUDIO_TEST_RENDER_OUT'))imagepng($img,$out);check($img!==false&&imagesx($img)===540,'renders to a real raster preview');
$previewDoc=json_decode($designs[0]['document'],true,512,JSON_THROW_ON_ERROR);
$resolve=design_media_resolver($db,$A,$brand);
check(design_preview_has_visible_text($previewDoc,0,$resolve),'preview visibly renders its editable text');
$hidden=$previewDoc;
foreach($hidden['pages'][0]['layers'] as &$layer)if($layer['type']==='text')$layer['hidden']=true;
unset($layer);
check(!design_preview_has_visible_text($hidden,0,$resolve),'decorations and photos without visible text cannot pass');
$blank=studio_document(['format'=>'portrait','pages'=>[['background'=>'#ffffff','background2'=>'#eeeeee','layers'=>[]]]]);
check(!design_preview_has_visible_text($blank,0,$resolve),'a blank gradient cannot pass the preview gate');
$thin=studio_document(['format'=>'portrait','pages'=>[['background'=>'#ffffff','layers'=>[['type'=>'text','x'=>90,'y'=>90,'w'=>900,'h'=>100,'size'=>42,'text'=>'Texto editable de prueba','color'=>'#111111']]]]]);
check(design_preview_has_visible_text($thin,0,$resolve),'a minimal typographic composition is not incorrectly rejected');
$invisible=$thin;
$invisible['pages'][0]['layers'][0]['bg']='#225588';
$invisible['pages'][0]['layers'][0]['color']='#225588';
check(!design_preview_has_visible_text($invisible,0,$resolve),'a coloured label with invisible ink cannot pass');
// Carousel visual choices come from the editorial direction, never the array index.
check(proposal_carousel_style(['title'=>'CSS','editorial_visual_concept'=>'Dark chalkboard with chalk diagrams'])==='chalkboard','a requested board is a visual format, not a subject');
check(proposal_carousel_style(['title'=>'Aviation facts','editorial_visual_concept'=>'Minimal editorial photography of clouds'])==='editorial_series','subject does not force the airport layout');
check(proposal_carousel_style(['editorial_visual_concept'=>'Newspaper front page composition'])==='newspaper','explicit newspaper visual intent');
$db->prepare("INSERT INTO auto_proposal_batches(tenant_id,brand_id,user_id,day_key,platform,topic,mode,shared,sequence,requested_kind,content_language) VALUES(?,?,?,UTC_DATE(),'instagram','craft','auto',0,99,'carousel','es')")->execute([$A,$brand,$user]);
$carouselId=(int)$db->lastInsertId();
$q=$db->prepare('SELECT * FROM auto_proposal_batches WHERE id=?');$q->execute([$carouselId]);$carousel=$q->fetch();
$carouselPlan=['language'=>'es','items'=>[
 ['title'=>'Taller abierto de cerámica','carousel_slides'=>[['title'=>'Controla el espesor','body'=>'Selecciona una pieza que permita practicar el control del espesor.'],['title'=>'Cuida el borde','body'=>'Trabaja el borde con movimientos suaves para evitar marcas al secar.']],'social_caption'=>'Selecciona una pieza que permita practicar el control del espesor. Trabaja el borde con movimientos suaves para evitar marcas al secar.','editorial_cta'=>'Prueba las dos técnicas.','editorial_visual_concept'=>'Editorial photography of a taller de cerámica, with a photograph and clean type.'],
 ['title'=>'Cómo revisar una idea','carousel_slides'=>[['title'=>'Lo que no cambia','body'=>'Distingue los elementos esenciales de los detalles que pueden cambiar.'],['title'=>'Decide cuándo revisar','body'=>'Define una condición que te permita decidir cuándo revisar el resultado.']],'social_caption'=>'Distingue los elementos esenciales de los detalles que pueden cambiar. Define una condición que te permita decidir cuándo revisar el resultado.','editorial_cta'=>'Ponlo en práctica.','editorial_visual_concept'=>'Dark chalkboard with chalk typography and empty writing space.']
]];
check(proposal_carousel_store($db,$carousel,$carouselPlan)===2,'two complete brand carousels composed from actual visual intent');
$q=$db->prepare('SELECT p.concept,p.meta,p.document FROM design_proposals p JOIN design_briefs d ON d.id=p.brief_id WHERE d.tenant_id=? AND d.brand_id=? AND d.variation=? ORDER BY p.id');$q->execute([$A,$brand,$carouselId]);$actual=$q->fetchAll();
check(array_column($actual,'concept')===['composition','chalkboard'],'free editorial intent uses the brand composition; a requested board keeps its literal format');
$strip=json_decode($actual[0]['document'],true)['pages'];$names=static fn($p)=>array_filter(array_column($p['layers'],'name'),static fn($n)=>preg_match('/^(?:image|trazo)/',$n));
check((bool)array_filter(array_keys(array_slice($strip,1)),static fn($i)=>array_intersect($names($strip[$i]),$names($strip[$i+1]))),'figures continue from one page to the next');
$first=json_decode($actual[0]['document'],true);check(count($first['pages'])===4,'authored cover, two interior pages and close');
check(str_contains($actual[0]['document'],'Controla el espesor')&&str_contains($actual[0]['document'],'Trabaja el borde con movimientos suaves'),'authored titles and full body are editable');
$meta=json_decode($actual[0]['meta'],true);check((int)($meta['selected_source']['resource']??0)===$photos['manual_upload'][0],'carousel uses subject-relevant brand photo');


if($dir=getenv('STUDIO_TEST_RENDER_DIR'))foreach($db->query('SELECT p.id,p.concept,p.document FROM design_proposals p') as $r)imagepng((new DesignRenderer(design_media_resolver($db,$A,$brand)))->page(json_decode($r['document'],true),0,400),$dir.'/design-'.$r['id'].'-'.$r['concept'].'.png');
echo "Automatic batches mix self-made designs with neural production OK (".test_checks()." checks)\n";
