<?php
declare(strict_types=1);
/**
 * Generation from supplied text on a real database. The text model is replaced by a declared
 * local callable that deliberately disobeys (rewrites the literal text, drops locks, invents an
 * offer): the test proves the contract is enforced by the platform, not trusted to the model.
 * The layered carousel is produced by the real design pipeline without any model.
 */
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/DirectProduction.php';
require_once TEST_ROOT.'/src/DesignProposals.php';
require_once TEST_ROOT.'/src/SourceTransform.php';
$db=test_db_fresh();$config=studio_config();
$A=test_tenant($db,'Web');$B=test_tenant($db,'Other');
$db->prepare("INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)")->execute([$A,'w@test','x']);$ua=(int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$A,'Web personal','Desenvolupament web accessible']);$brand=(int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$B,'Other','x']);$foreign=(int)$db->lastInsertId();
$db->prepare("INSERT INTO brand_profiles(tenant_id,brand_id,document) VALUES(?,?,?)")->execute([$A,$brand,json_encode(['content_language'=>'ca'])]);

$text="La web accessible arriba a més gent.\nComença pel contrast i pels textos alternatius.";
$source=source_transform_normalize(['source_text'=>$text,'source_mode'=>'literal','source_locks'=>'El projecte més estable d’una vida en fase beta.','source_headline'=>'Accessibilitat, primer']);
$seen=null;
$disobedient=static function(array $plan) use(&$seen):array{$seen=$plan;return ['items'=>array_map(static fn()=>['image_prompt'=>'Editorial photo of a laptop keyboard with warm gold side light, shallow depth of field, white desk','social_caption'=>'Text reescrit amb consulta gratuïta i un 30% de descompte.','editorial_layout'=>'photo','title'=>'Un altre titular'],$plan['items'])];};
$plan=production_plan($db,$config,$A,$brand,source_transform_request($source,''),$disobedient,$source);
check(($seen['source_material']['sha256']??'')===$source['sha256'],'model receives the source contract');
$item=$plan['items'][0];
check($item['kind']==='post','literal mode yields a post');
check(str_contains($item['social_caption'],$text)&&!str_contains($item['social_caption'],'descompte'),'literal text restored over the model rewrite');
check(str_contains($item['social_caption'],'El projecte més estable d’una vida en fase beta.'),'locked fragment enforced');
check($item['visual_hook']==='Accessibilitat, primer'&&($item['editorial_layout']??'lower')!=='photo','locked headline visible on the piece');
check($item['source_material']['review']===[],'enforced literal piece has nothing left to review');
$order=production_create($db,$A,$brand,$ua,$plan);
$q=$db->prepare('SELECT spec FROM production_items WHERE order_id=? AND tenant_id=?');$q->execute([$order,$A]);$spec=json_decode((string)$q->fetchColumn(),true);
check($spec['source_material']['sha256']===$source['sha256']&&$spec['hook_locked']===true,'trace persisted with the produced item');
$q=$db->prepare('SELECT plan FROM production_orders WHERE id=? AND tenant_id=?');$q->execute([$order,$A]);
check((json_decode((string)$q->fetchColumn(),true)['source_material']['text']??'')===$text,'original text linked to the order');

// Improve mode: the invented offer is reported, not silently published.
$improve=source_transform_normalize(['source_text'=>$text,'source_mode'=>'improve']);
$plan=production_plan($db,$config,$A,$brand,'post sobre accessibilitat',$disobedient,$improve);
check((bool)array_filter($plan['items'][0]['source_material']['review'],static fn($r)=>str_starts_with($r,'unsupported_claim:'))&&array_filter($plan['notes'],static fn($n)=>str_contains($n,'frente a tu texto')),'invented offer flagged for review');

// Carousel: editable layered design from the person's sentences.
$micro=source_transform_normalize(['source_text'=>'Tres hàbits de codi net. Noms clars per a cada funció. Funcions curtes que fan una sola cosa. Proves abans de publicar.','source_mode'=>'microlearning']);
$c=source_transform_carousel_input($micro);
$design=design_brief_create($db,$config,$A,$brand,$ua,$c['input']+['image_mode'=>'none']);
source_transform_attach_design($db,$A,$design,source_transform_trace($micro)+['omitted_units'=>$c['omitted_units']]);
$q=$db->prepare('SELECT brief FROM design_briefs WHERE id=? AND tenant_id=?');$q->execute([$design,$A]);$brief=json_decode((string)$q->fetchColumn(),true);
check($brief['format']==='carousel'&&$brief['headline']==='Tres hàbits de codi net'&&count($brief['points'])===3,'carousel brief built from the text');
check(($brief['source_material']['mode']??'')==='microlearning','design brief keeps the source trace');
$q=$db->prepare('SELECT document FROM design_proposals WHERE brief_id=? AND tenant_id=? ORDER BY position LIMIT 1');$q->execute([$design,$A]);$doc=json_decode((string)$q->fetchColumn(),true);
$texts=[];array_walk_recursive($doc,static function($v,$k)use(&$texts){if($k==='text'&&is_string($v))$texts[]=$v;});
check(count($doc['pages']??[])>=2,'layered multi-page carousel produced');
check((bool)array_filter($texts,static fn($t)=>str_contains($t,'Funcions curtes')),'slides carry the supplied sentences as editable text layers');
expect(InvalidArgumentException::class,fn()=>source_transform_attach_design($db,$B,$design,[]),'trace cannot be attached across tenants');
expect(InvalidArgumentException::class,fn()=>design_brief_create($db,$config,$A,$foreign,$ua,$c['input']),'foreign brand refused');
echo 'Source transform checks: '.test_checks().PHP_EOL;
