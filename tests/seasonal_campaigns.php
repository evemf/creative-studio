<?php
declare(strict_types=1);
require_once __DIR__.'/../src/SeasonalCampaigns.php';
function season_check(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
$b=seasonal_slots('black_friday',2027);season_check(count($b)===26&&$b[0]['when']==='2027-11-01T12:00'&&$b[25]['when']==='2027-11-26T10:00','Black Friday dates');
$b=seasonal_slots('black_friday',2026);season_check(count($b)===27,'Black Friday changes yearly');
foreach([2026,2027,2028] as $y){
 $c=seasonal_slots('christmas',$y);$dates=array_map(fn($s)=>substr($s['when'],0,10),$c);season_check(count($dates)===count(array_unique($dates)),'No duplicate Christmas events');
 foreach(['12-06','12-08','12-24','12-25','12-26','12-31'] as $day)season_check(in_array("$y-$day",$dates,true),'Holiday missing');
 foreach($dates as $date)season_check(substr($date,0,7)==="$y-12",'Christmas bounded');
}
$h=seasonal_slots('halloween',2027);season_check(str_starts_with(end($h)['when'],'2027-11-01'),'Halloween final day');
$s=seasonal_slots('summer',2027);season_check(count($s)>=39&&count($s)<=43,'Summer three per week');
try{seasonal_local_time('2027-03-28T02:30');throw new LogicException('DST accepted');}catch(InvalidArgumentException){}
echo "Seasonal calendars: dates, holiday deduplication and DST OK\n";

$catalogue=seasonal_templates();season_check(count($catalogue)>=28,'Annual campaign catalogue');
foreach(range(1,12) as $month)season_check(in_array($month,array_column($catalogue,'month'),true),'Missing month '.$month);
foreach([2026,2027,2028] as $year)foreach($catalogue as $key=>$template){
 $slots=seasonal_slots($key,$year);season_check(count($slots)>=2,'Empty campaign '.$key);
 season_check(count(array_unique(array_column($slots,'when')))===count($slots),'Duplicated date '.$key);
 foreach($slots as $s){seasonal_local_time($s['when']);foreach(['Texto base:','Dirección visual:','Llamada a la acción:','Etiquetas sugeridas:','Fase:'] as $field)season_check(str_contains($s['brief'],$field),$key.' missing '.$field);}
}
season_check(seasonal_editorial_anchor('easter',2027)->format('Y-m-d')==='2027-03-28','Easter dynamic');
season_check(seasonal_editorial_anchor('carnival',2027)->format('Y-m-d')==='2027-02-09','Carnival dynamic');
season_check(seasonal_editorial_anchor('mother',2027)->format('Y-m-d')==='2027-05-02','Mother day Spain dynamic');
season_check(seasonal_editorial_anchor('cyber_monday',2027)->format('Y-m-d')==='2027-11-29','Cyber Monday dynamic');
echo "Complete annual campaigns with copy, creative brief and CTA OK\n";

foreach(range(2025,2100) as $year)foreach(['black_friday','christmas','halloween','summer'] as $key){
 $slots=seasonal_slots($key,$year);season_check(count($slots)===count(array_unique(array_column($slots,'title'))),'Repeated editorial title '.$key.' '.$year);
 season_check(count($slots)===count(array_unique(array_column($slots,'brief'))),'Repeated editorial copy '.$key.' '.$year);
}
echo "Long campaign editorial variety through 2100 OK\n";

$rank=brand_editorial_rank(['culture'=>['title'=>'Cultura general','editorial_tags'=>['astronomía']],'sport'=>['title'=>'Práctica','editorial_tags'=>['blackball','billar']]],['description'=>'','interests'=>['Blackball']]);season_check(array_key_first($rank)==='sport','Keyword relevance');season_check(array_keys(brand_editorial_rank($rank,[]))===array_keys($rank),'Generic unchanged');season_check(str_contains(brand_editorial_campaign_context(['interests'=>['billar']]),'billar'),'Live brand context');foreach(evergreen_education_campaigns() as $key=>$c)season_check(count(seasonal_slots($key,2027))===4,'Four-week educational campaign');

$fit=brand_editorial_fit(['interests'=>['desenvolupament web']],['title'=>'What is an API?']);season_check($fit['score']>=6&&$fit['related']===['desenvolupament web'],'Cross language concept');
season_check(brand_editorial_score(['interests'=>['blackball']],['title'=>'Cue ball positioning'])>brand_editorial_score(['interests'=>['blackball']],['title'=>'Summer flowers']),'Niche concept over unrelated theme');
season_check(brand_editorial_exclusions(['exclusions'=>['apuestas']],['caption'=>'Evita apuestas online'])===['apuestas'],'Explicit exclusion');
season_check(!brand_editorial_exclusions(['exclusions'=>['API']],['title'=>'Capital de Francia']),'No substring false positive');
$rank=brand_editorial_rank(['a'=>['title'=>'Apuestas','brand_id'=>2],'b'=>['title'=>'Apuestas'],'c'=>['title'=>'Billas y deporte']],['exclusions'=>['apuestas']]);season_check(array_keys($rank)===['a','c','b'],'Existing work retained and excluded generic downranked');
$signals=['interests'=>['billar'],'favorites'=>[['title'=>'Summer flowers']],'performance_evidence'=>[['sample'=>2,'day'=>7,'platform'=>'instagram','format'=>'reel','caption'=>'Summer flowers']]];season_check(brand_editorial_score($signals,['title'=>'Blackball','kind'=>'reel','platform'=>'instagram'])>brand_editorial_score($signals,['title'=>'Summer flowers','kind'=>'reel','platform'=>'instagram']),'Explicit niche above weak signal');
echo "Brand relevance: multilingual concepts, explicit exclusions, bounded feedback and stable ordering OK\n";

$focus=editorial_interest_focus(['interests'=>['web','billar','cocina'],'exclusions'=>['cocina']],0,3);season_check($focus===[['web'],['billar'],['web']],'Topic rotation and exclusion');
season_check(editorial_interest_focus(['interests'=>[]],0,2)===[[],[]],'Generic focus safe');
$q=brand_editorial_retrieval_query(['interests'=>array_fill(0,24,str_repeat('à',80)),'description'=>str_repeat('à',5000)],['API'],'web');season_check(mb_strlen($q)<=3900&&str_contains($q,'API'),'Bounded retrieval');
season_check(brand_editorial_reason(brand_editorial_fit(['interests'=>['blackball']],['title'=>'Cue ball positioning']))==='Relacionado con: blackball','Explain related concept');
season_check(str_contains(brand_editorial_campaign_context(['interests'=>['web','billar']],2),'"focus":["billar"]'),'Live campaign rotates topic');

$quiz=seasonal_slots('january_quiz',2027);season_check(count($quiz)===93,'Daily quiz saga');season_check($quiz[0]['when']==='2027-01-01T07:00'&&$quiz[92]['when']==='2027-01-31T22:01','Quiz schedule');
foreach($quiz as $slot){$phase=editorial_quiz_phase($slot['position']);season_check((int)substr($slot['when'],8,2)===$phase['day'],'Linked daily group');}
$snapshot=['question'=>'Question','options'=>['A','B','C'],'answer'=>'B','explanation'=>'Fact','sources'=>[['name'=>'Source']]];season_check(!isset(editorial_quiz_material($snapshot,'question')['answer']),'No early answer');season_check(editorial_quiz_material($snapshot,'answer')['answer']==='B','Correct answer');season_check(editorial_quiz_material($snapshot,'explanation')['sources']===$snapshot['sources'],'Shared evidence');

$c=editorial_saga_config(['source'=>'quiz','start'=>'2027-02-01','end'=>'2027-02-28','format'=>'story','days'=>[1,3,5],'time'=>'08:00','answer_time'=>'21:00']);$v=editorial_saga_slots($c);season_check(count($v)===24&&$v[0]['group']===$v[1]['group']&&$v[1]['phase']==='answer','Configurable quiz without explanation');
$c=editorial_saga_config(['source'=>'education','start'=>'2027-01-01','end'=>'2027-01-03','format'=>'reel','time'=>'08:00']);season_check(count(editorial_saga_slots($c))===3,'Independent educational episodes');
season_check(editorial_saga_networks('story')===['instagram','facebook'],'Compatible destinations');

$learning=['question'=>'¿Qué?','answer'=>'Respuesta','explanation'=>'Hecho documentado','sources'=>[['name'=>'Fuente','url'=>'https://example.org']],'verification'=>'independent'];
$material=editorial_learning_material($learning,'education',2);season_check($material['episode']===2&&$material['sources']===$learning['sources'],'Learning evidence preserved');
$c=editorial_saga_config(['source'=>'curiosity','start'=>'2027-01-01','end'=>'2027-01-03','format'=>'story']);$pieces=editorial_saga_slots($c);season_check(count($pieces)===3&&str_contains($pieces[1]['brief'],'Episodio número 2'),'Curiosity progression');

$direction=editorial_saga_direction(['id'=>7,'template_key'=>'custom_saga','language'=>'ca'],['position'=>2,'format'=>'story'],['source'=>'quiz'],['day'=>1,'phase'=>'answer']);season_check($direction['visual_system']['key']==='saga:7'&&$direction['phase']==='answer'&&$direction['group']===1,'Linked visual direction');
try{editorial_saga_config(['source'=>'quiz','start'=>'2027-01-01','end'=>'2027-01-02','days_submitted'=>1]);throw new LogicException('Empty weekdays accepted');}catch(InvalidArgumentException){}

$quizKit=['colors'=>['#ffffff','#dd9c0e','#29241e'],'configured'=>false,'handle'=>'@marca'];
$sample=['language'=>'ca','question'=>'Quin planeta és vermell?','options'=>['Venus','Mart','Júpiter'],'answer'=>'Mart','explanation'=>'Òxids de ferro a la superfície.'];
if(extension_loaded('gd')){ $question=editorial_quiz_document($sample,'question',$quizKit);$answer=editorial_quiz_document($sample,'answer',$quizKit);$ql=array_column($question['pages'][0]['layers'],null,'name');$al=array_column($answer['pages'][0]['layers'],null,'name');foreach(['question','option-0','option-1','option-2'] as $name)season_check($ql[$name]===$al[$name]||array_intersect_key($ql[$name],array_flip(['x','y','w','h','text','size']))===array_intersect_key($al[$name],array_flip(['x','y','w','h','text','size'])),'Stable quiz geometry');season_check(!isset($ql['solution-mark'])&&isset($al['solution-mark']),'Answer revealed only in answer phase');}

$prompt=editorial_quiz_background_prompt(['question'=>'¿Qué planeta es rojo?','answer'=>'MARTE_SECRET']);season_check(!str_contains($prompt,'MARTE_SECRET')&&str_contains($prompt,'¿Qué planeta es rojo?'),'Background prompt excludes explicit answer');
if(extension_loaded('gd')){$bg=editorial_quiz_document($sample,'question',$quizKit,'story',42);$bg2=editorial_quiz_document($sample,'answer',$quizKit,'story',42);season_check($bg['pages'][0]['layers'][0]['resource']===42&&$bg2['pages'][0]['layers'][0]===$bg['pages'][0]['layers'][0],'Shared editable background');}
