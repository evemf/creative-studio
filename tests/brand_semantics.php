<?php
declare(strict_types=1);
require_once __DIR__.'/../src/BrandSemantics.php';
function bs_assert(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}

// Acceptance fixture: a personal web-development brand (test data only, never engine data).
$profile=[
 'editorial_interests'=>['desenvolupament web','accessibilitat','WordPress','Vue','React'],
 'editorial_exclusions'=>['política'],
 'slogans'=>[['text'=>'El projecte més estable d’una vida en fase beta.','language'=>'ca']],
 'content_language'=>'ca',
 'semantic'=>[
  'niche'=>'Desenvolupament web frontend i accessible',
  'services'=>['Desenvolupament web a mida','Auditories d’accessibilitat'],
  'keywords_secondary'=>['UX/UI','automatització','SEO'],
  'audiences'=>['Petites empreses que volen una web accessible'],
  'tone'=>['proper','didàctic','amb humor'],
  'photo_style'=>'Llum natural, blanc, gris i negre amb accents daurats',
 ],
];
$sem=brand_semantic($profile);
bs_assert($sem['keywords_primary'][0]==='desenvolupament web','primary keywords come from editorial_interests');
bs_assert($sem['topics_avoid']===['política'],'avoided topics come from exclusions');
bs_assert($sem['slogans'][0]==='El projecte més estable d’una vida en fase beta.','slogans preserved verbatim');
bs_assert($sem['languages']===['ca'],'language derived from content language');

// Validation: lists from strings, limits, unsafe characters, enum.
$n=brand_semantic_normalize(['products'=>"Curs A, Curs B, curs a",'reach'=>'local','approved_messages'=>"Primer missatge, amb coma\nSegon"]);
bs_assert($n['products']===['Curs A','Curs B'],'list dedupe and split by comma');
bs_assert($n['approved_messages']===['Primer missatge, amb coma','Segon'],'multi-line lists split by line only');
foreach([['niche'=>'<script>'],['reach'=>'galactic'],['languages'=>'catalan'],['tone'=>array_map(static fn($i)=>'to'.$i,range(1,9))],['value_proposition'=>str_repeat('a',601)]] as $bad){
 try{brand_semantic_normalize($bad);throw new LogicException('accepted '.json_encode($bad));}catch(InvalidArgumentException){}
}
bs_assert(brand_semantic_normalize(['unknown'=>'x'])===[],'unknown keys ignored');

// Relevance: declared keywords count, concepts count partially, avoided topics veto.
$a=brand_semantic_relevance($sem,'Cinc errors d’accessibilitat que trobem a cada web WordPress');
bs_assert($a['score']>0.5&&in_array('accessibilitat',$a['matched'],true),'strong fit detected: '.json_encode($a));
$b=brand_semantic_relevance($sem,'Receptes de cuina vegana per a l’estiu');
bs_assert($b['score']<0.2,'unrelated text scores low: '.json_encode($b));
$c=brand_semantic_relevance($sem,'La política i el desenvolupament web');
bs_assert($c['score']===-1.0&&$c['avoided']===['política'],'avoided topic vetoes');
$d=brand_semantic_relevance($sem,'Contrast and screen reader tips for accessibility');
bs_assert($d['score']>0&&$d['related'],'multilingual concept match counts as related');

// Digest: purpose-specific and bounded.
$copy=brand_semantic_digest($sem,'copy',600);
bs_assert(isset($copy['keywords_primary'],$copy['slogans'])&&!isset($copy['photo_style']),'copy digest excludes photography');
$visual=brand_semantic_digest($sem,'visual',600);
bs_assert(isset($visual['photo_style'])&&!isset($visual['services']),'visual digest excludes services');
bs_assert(mb_strlen(json_encode(brand_semantic_digest($sem,'strategy',300),JSON_UNESCAPED_UNICODE))<600,'digest is bounded');
bs_assert(brand_semantic_prompt([],'copy')==='','empty profile yields no prompt');
bs_assert(str_contains(brand_semantic_prompt($sem,'copy'),'Do not invent products'),'prompt carries grounding rule');

// Query terms: strongest first.
$terms=brand_semantic_query_terms($sem,5);
bs_assert($terms[0]==='desenvolupament web'&&count($terms)===5,'query terms ordered by weight');

// Suggestions: only suggestible fields, nothing already declared, never commercial fields.
$s=brand_semantic_suggest($sem,'Ajudo petites empreses amb el disseny web accessible. Disseny web accessible i ràpid per a tothom.',['Guia_accessibilitat.pdf','2024']);
bs_assert($s!==[],'some suggestions produced');
foreach($s as $row){bs_assert(in_array($row['field'],BRAND_SEMANTIC_SUGGESTIBLE,true),'suggestion field allowed');bs_assert(!in_array(mb_strtolower($row['value']),array_map('mb_strtolower',$sem['keywords_primary']),true),'no duplicate of declared keyword');}
bs_assert((bool)array_filter($s,static fn($r)=>$r['value']==='disseny web'&&$r['source']==='description'),'recurrent phrase from description suggested');
bs_assert((bool)array_filter($s,static fn($r)=>$r['field']==='knowledge_areas'&&$r['value']==='Guia accessibilitat'),'knowledge title suggested');
bs_assert(!array_filter($s,static fn($r)=>$r['value']==='2024'),'numeric titles ignored');

// Editorial fit uses semantic signals.
$fit=brand_editorial_fit(['interests'=>[],'semantic'=>['services'=>['Auditories d’accessibilitat'],'keywords_secondary'=>['SEO']]],['title'=>'Com preparar una auditories d’accessibilitat','caption'=>'SEO i accessibilitat van de la mà']);
bs_assert($fit['semantic']>0&&$fit['semantic_matched'],'editorial fit adds semantic score');
echo "PASS brand semantics\n";

 // Two completely different businesses, same generator and not a hardcoded brand map.
 $fresh=brand_semantic(['content_language'=>'ca','editorial_interests'=>['fruita','producte de proximitat','temporada'],'editorial_exclusions'=>['apostes'],'semantic'=>['niche'=>'Fruiteria de proximitat','products'=>['Fruita i verdura'],'values'=>['Honestedat'],'tone'=>['proper'],'content_types'=>['tips','quiz','seasonal'],'avoid_words'=>['miracle'],'video_style'=>'Mans dels pagesos, llum natural','music_style'=>'Acústica suau','photo_style'=>'Mediterrània']]);
 $freshProfile=['name'=>'LaDeSempre','semantic'=>$fresh,'interests'=>$fresh['keywords_primary'],'exclusions'=>$fresh['topics_avoid'],'signature'=>'new-profile'];
 bs_assert(!brand_editorial_current($freshProfile,['title'=>'Què és una API?','caption'=>'Aprèn com funciona el backend i les API de JavaScript.']),'a web proposal leaked into a fruit shop');
 bs_assert(brand_editorial_current($freshProfile,['title'=>'La fruita de temporada','caption'=>'Com conservar la fruita i verdura de proximitat.']),'fruit shop proposal rejected');
 bs_assert(!brand_editorial_current($freshProfile,['title'=>'La fruita de temporada','caption'=>'Descobreix el miracle de la fruita.']),'forbidden expression allowed');
 bs_assert(!brand_editorial_current($freshProfile,['title'=>'Verdura de temporada','caption'=>'Tria verdura de temporada.','brand_signature'=>'old-profile']),'stale brand identity accepted');
 $full=brand_semantic_editor_context($fresh);
 foreach(['niche','products','values','tone','content_types','avoid_words','video_style','music_style','photo_style','topics_avoid'] as $field)bs_assert(isset($full[$field]),'field lost in editorial context: '.$field);
 try{brand_semantic_normalize(['content_types'=>['made-up']]);throw new LogicException('invalid type accepted');}catch(InvalidArgumentException){}
 echo "PASS brand change, editorial preferences and exclusions\n";

 require_once __DIR__.'/../src/BrandInference.php';
 $ai=brand_inference_validate(['suggestions'=>[['field'=>'niche','value'=>'Comercio local de fruta'],['field'=>'values','value'=>'Proximidad'],['field'=>'photo_style','value'=>'Luz natural mediterránea'],['field'=>'slogan','value'=>'De l’hort al teu cistell.'],['field'=>'palette','value'=>'#526B3D, #F5EFE1, #BD6344, #594331'],['field'=>'products','value'=>'Falso producto'],['field'=>'content_types','value'=>'invalid']]],[],['configured'=>false]);
 bs_assert(count($ai)===5&&!in_array('products',array_column($ai,'field'),true),'review-only inference accepts creative suggestions, not product claims');
 echo "PASS brand AI suggestion validation\n";

$preferences=brand_semantic_art_preferences(['photo_style'=>'Llum lateral natural','editorial_style'=>'Collage de paper','video_style'=>'Pla seqüència','contact_channels'=>'PRIVATE CONTACT','commercial_conditions'=>'PRIVATE PRICE']);
bs_assert(str_contains($preferences,'Collage de paper')&&str_contains($preferences,'Llum lateral natural')&&!str_contains($preferences,'PRIVATE')&&!str_contains($preferences,'Pla seqüència'),'Image prompts receive only relevant art preferences');
bs_assert(str_contains(brand_semantic_art_preferences(['video_style'=>'Pla seqüència','music_style'=>'Acústica'],true),'Pla seqüència'),'Motion preferences preserved');
bs_assert(mb_strlen(brand_semantic_art_preferences(['photo_style'=>str_repeat('x',1000),'editorial_style'=>str_repeat('y',1000)],false,120))<=120,'Art preferences bounded');
