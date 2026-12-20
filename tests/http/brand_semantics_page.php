<?php
declare(strict_types=1);
// Brand semantic profile and generation from supplied text through real HTTP requests.
require __DIR__.'/lib.php';
require_once __DIR__.'/../../src/BrandSemantics.php';
$db=test_db_fresh();$env=new HttpEnv($db);
$t=test_tenant($db,'Estudi');$other=test_tenant($db,'Altre');
$pw=http_user($db,$t,'owner@sem.test');$pwView=http_user($db,$t,'viewer@sem.test','viewer');
$ins=static function(string $sql,array $a)use($db):int{$db->prepare($sql)->execute($a);return (int)$db->lastInsertId();};
$brand=$ins('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)',[$t,'Web personal','Desenvolupament web accessible. Desenvolupament web amb WordPress.']);
$foreign=$ins('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)',[$other,'Aliena','x']);
$c=new HttpClient($env);$c->login('owner@sem.test',$pw);
$page=$c->get('brand.php?brand='.$brand.'&section=semantic');
check($page['status']===200&&str_contains($page['body'],'Qué debe saber la IA de tu negocio')&&str_contains($page['body'],'name="keywords_primary"'),'semantic section renders');
$r=$c->post('brand.php',['brand'=>(string)$brand,'semantic_profile'=>'1','keywords_primary'=>'accessibilitat, WordPress','niche'=>'Frontend accessible','audiences'=>'Petites empreses','photo_style'=>'Llum natural "daurada"','content_types'=>['tips','quiz'],'semantic_suggest'=>'1']);
check(in_array($r['status'],[302,303],true),'save redirects ('.$r['status'].': '.mb_substr(strip_tags($r['body']),0,200).')');
$p=brand_profile($db,$t,$brand);
check($p['editorial_interests']===['accessibilitat','WordPress']&&$p['semantic']['niche']==='Frontend accessible','profile saved over HTTP');
check(!empty($p['semantic_suggestions'])&&($p['inference']['status']??'')==='queued'&&$p['semantic']['content_types']===['tips','quiz'],'suggestions queued and content choices persisted without model execution');
$page=$c->get('brand.php?brand='.$brand.'&section=semantic')['body'];
check(str_contains($page,'Sugerencias pendientes')&&str_contains($page,'Llum natural &quot;daurada&quot;'),'suggestions listed and values escaped');
$idx=array_search('desenvolupament web',array_column($p['semantic_suggestions'],'value'),true);
check($idx!==false,'description phrase suggested');
$c->post('brand.php',['brand'=>(string)$brand,'semantic_review'=>'1','decision'=>[$idx=>'accept']]);
check(in_array('desenvolupament web',brand_semantic(brand_profile($db,$t,$brand))['keywords_secondary']??[],true),'accepted over HTTP');
$bad=$c->post('brand.php',['brand'=>(string)$brand,'semantic_profile'=>'1','niche'=>'<script>alert(1)</script>']);
check($bad['status']===200&&str_contains($bad['body'],'caracteres no permitidos')&&brand_profile($db,$t,$brand)['semantic']['niche']==='Frontend accessible','markup refused with a visible error');
$c->post('brand.php',['brand'=>(string)$foreign,'semantic_profile'=>'1','niche'=>'hack']);
check(!isset(brand_profile($db,$other,$foreign)['semantic']),'foreign brand untouched');
$v=new HttpClient($env);$v->login('viewer@sem.test',$pwView);
$v->get('brand.php?brand='.$brand.'&section=semantic');
$v->post('brand.php',['brand'=>(string)$brand,'semantic_profile'=>'1','niche'=>'viewer edit']);
check(brand_profile($db,$t,$brand)['semantic']['niche']==='Frontend accessible','viewer cannot edit');

// Generation from supplied text: the assistant offers it; a microlearning request becomes a layered carousel.
$a=$c->get('assistant.php?brand='.$brand)['body'];
check(str_contains($a,'Partir de mi texto')&&str_contains($a,'name="source_mode"')&&str_contains($a,'Conservar el texto literalmente'),'assistant offers source modes');
$r=$c->post('assistant.php',['action'=>'plan','brand'=>(string)$brand,'question'=>'','source_text'=>'Tres hàbits de codi net. Noms clars. Funcions curtes. Proves abans de publicar.','source_mode'=>'microlearning']);
check(in_array($r['status'],[302,303],true)&&preg_match('/graphic-create\.php\?brief=(\d+)/',$r['headers'],$m)===1,'microlearning redirects to the carousel editor');
$brief=json_decode((string)$db->query('SELECT brief FROM design_briefs WHERE id='.(int)($m[1]??0).' AND tenant_id='.$t)->fetchColumn(),true);
check(($brief['source_material']['mode']??'')==='microlearning'&&$brief['format']==='carousel','carousel stored with its source trace');
$g=$c->get('graphic-create.php?brief='.(int)($m[1]??0))['body'];
check(str_contains($g,'Basado en tu texto'),'designer shows the source link');
$r=$c->post('assistant.php',['action'=>'plan','brand'=>(string)$brand,'question'=>'','source_text'=>'Text','source_mode'=>'adapt']);
check($r['status']===200&&str_contains($r['body'],'audiencia'),'adapt without audience explains the error');
$env->stop();
echo "HTTP brand semantics OK ({$GLOBALS['__checks']} checks)\n";
