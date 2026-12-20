<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/BrandSemantics.php';
require_once TEST_ROOT.'/src/BrandOnboarding.php';
require_once TEST_ROOT.'/src/ProposalContext.php';
require_once TEST_ROOT.'/src/OrchestratorRuntime.php';
$db=test_db_fresh();$a=test_tenant($db,'Agency');$b=test_tenant($db,'Other');
$db->prepare("INSERT INTO users(tenant_id,email,password) VALUES(?,?,?)")->execute([$a,'sem@example.test','x']);$actor=(int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$a,'Web personal','Desenvolupament web accessible per a petites empreses. Desenvolupament web amb WordPress i Vue.']);$brand=(int)$db->lastInsertId();
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$b,'Foreign','Foreign brand']);$foreign=(int)$db->lastInsertId();
brand_profile_update_group($db,$a,$brand,'identity',['slogans'=>[['text'=>'El projecte més estable d’una vida en fase beta.','language'=>'ca']]],$actor);

brand_semantic_save($db,$a,$brand,['keywords_primary'=>'accessibilitat, WordPress','topics_avoid'=>'apostes','niche'=>'Frontend accessible','services'=>"Auditories d'accessibilitat",'photo_style'=>'Llum natural, accents daurats'],$actor);
$p=brand_profile($db,$a,$brand);
check($p['editorial_interests']===['accessibilitat','WordPress']&&$p['editorial_exclusions']===['apostes'],'primary keywords and avoided topics stored in legacy fields');
check($p['semantic']['niche']==='Frontend accessible'&&count($p['slogans'])===1,'semantic saved without touching other groups');
brand_semantic_save($db,$a,$brand,['tone'=>'proper, didàctic'],$actor);
$p=brand_profile($db,$a,$brand);check($p['semantic']['niche']==='Frontend accessible'&&$p['semantic']['tone']===['proper','didàctic']&&$p['editorial_interests']===['accessibilitat','WordPress'],'partial save keeps untouched fields');
expect(InvalidArgumentException::class,fn()=>brand_semantic_save($db,$b,$brand,['niche'=>'x'],$actor),'cross tenant semantic save blocked');
expect(InvalidArgumentException::class,fn()=>brand_semantic_save($db,$a,$brand,['niche'=>'<img src=x>'],$actor),'markup refused');
check(brand_profile($db,$a,$brand)['semantic']['niche']==='Frontend accessible','refused save left profile intact');

$s=brand_semantic_refresh_suggestions($db,$a,$brand,$actor);
check($s!==[]&&!array_filter($s,static fn($r)=>!in_array($r['field'],BRAND_SEMANTIC_SUGGESTIBLE,true)),'suggestions only in suggestible fields');
$phrase=array_search('desenvolupament web',array_column($s,'value'),true);
check($phrase!==false,'recurrent description phrase suggested');
check(empty(brand_semantic(brand_profile($db,$a,$brand))['keywords_secondary']),'suggestions are not applied before acceptance');
$other=$phrase===0?1:0;
$r=brand_semantic_review_suggestions($db,$a,$brand,[$phrase],[$other],$actor);
check($r===['accepted'=>1,'rejected'=>1],'review counts');
$p=brand_profile($db,$a,$brand);
check(in_array('desenvolupament web',$p['semantic'][$s[$phrase]['field']]??[],true),'accepted suggestion applied');
$again=array_column(brand_semantic_refresh_suggestions($db,$a,$brand,$actor),'value');
check(!in_array($s[$other]['value'],$again,true)&&!in_array('desenvolupament web',$again,true),'rejected and accepted values are not proposed again');
expect(InvalidArgumentException::class,fn()=>brand_semantic_review_suggestions($db,$b,$brand,[0],[],$actor),'cross tenant review blocked');
expect(InvalidArgumentException::class,fn()=>brand_semantic_refresh_suggestions($db,$a,$foreign,$actor),'foreign brand suggestions blocked');

$ctx=proposal_context($db,$a,$brand,$actor);
check(($ctx['semantic']['niche']??'')==='Frontend accessible'&&in_array('accessibilitat',$ctx['semantic']['keywords_primary'],true),'proposal context carries semantic digest');
check(($ctx['semantic_visual']['photo_style']??'')==='Llum natural, accents daurats'&&!isset($ctx['semantic']['photo_style']),'visual direction separated from strategy digest');
$identity=orch_brand_identity(brand_profile($db,$a,$brand),'copy');
check(!isset($identity['semantic_suggestions'])&&!isset($identity['semantic_rejected'])&&isset($identity['semantic']['slogans'])&&!isset($identity['semantic']['photo_style']),'orchestrator receives a copy-specific digest without bookkeeping');
check(isset(orch_brand_identity(brand_profile($db,$a,$brand),'creative')['semantic']['photo_style']),'creative stage receives photography direction');
$fit=brand_editorial_profile($db,$a,$brand);
check(($fit['semantic']['services']??[])===["Auditories d'accessibilitat"],'editorial ranking profile carries declared services');
// Migration: a profile that relied on the removed engine rule keeps its language explicitly.
$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$a,'Legacy personal','x']);$legacy=(int)$db->lastInsertId();
$db->prepare('INSERT INTO brand_profiles(tenant_id,brand_id,document) VALUES(?,?,?)')->execute([$a,$legacy,json_encode(['accounts'=>[['platform'=>'instagram','name'=>'@Evelia__X']]])]);
$db->prepare('INSERT INTO brand_profiles(tenant_id,brand_id,document) VALUES(?,?,?) ON DUPLICATE KEY UPDATE document=VALUES(document)')->execute([$b,$foreign,json_encode(['content_language'=>'en','accounts'=>[['platform'=>'instagram','name'=>'@evelia__x']]])]);
(require TEST_ROOT.'/migrations/zz_20261220_explicit_content_language.php')($db);
check((brand_profile($db,$a,$legacy)['content_language']??'')==='ca','legacy implicit language persisted');
check(brand_profile($db,$b,$foreign)['content_language']==='en','explicit language never overwritten');
check(!isset(brand_profile($db,$a,$brand)['content_language']),'unrelated profiles untouched');
echo 'Brand semantics checks: '.test_checks().PHP_EOL;
