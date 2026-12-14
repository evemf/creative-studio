<?php
declare(strict_types=1);
require __DIR__.'/../src/ContentSeries.php';
foreach(ContentSeries::FREQUENCIES as $frequency=>$count){
 $slots=ContentSeries::slots($frequency,'2026-12-28');
 if(count($slots)!==$count || array_column($slots,'position')!==range(1,$count))throw new RuntimeException('Incorrect weekly production count');
 foreach($slots as $slot)if($slot['date']<'2026-12-28'||$slot['date']>'2027-01-03')throw new RuntimeException('Slot outside editorial week');
}
$valid=['title'=>'Educació','brief'=>'Explica la ciència','language'=>'ca','style'=>'motion','frequency'=>'intensive','next_date'=>'2026-12-28','platforms'=>['instagram','instagram','facebook']];
$fields=ContentSeries::fields($valid);
if(json_decode($fields[4],true)!==['instagram','facebook'])throw new RuntimeException('Duplicate channels');
foreach([['next_date'=>'2026-02-30'],['platforms'=>['unknown']],['brief'=>"\xff"],['frequency'=>'unknown']] as $bad){
 try{ContentSeries::fields(array_replace($valid,$bad));}catch(InvalidArgumentException $e){continue;}
 throw new RuntimeException('Invalid series accepted');
}
if(array_map([ContentSeries::class,'retryDelay'],[1,2,3,4,5,6,7,32])!==[60,120,240,480,960,1920,3600,3600])throw new RuntimeException('Retry delay not bounded');
echo "Content series regression OK\n";


require_once __DIR__.'/../src/StudioRecipes.php';
foreach(studio_recipes() as $key=>$recipe){
 $fields=ContentSeries::fields($recipe+['language'=>'ca','next_date'=>'2026-12-28']);
 if($fields[3]!==$recipe['style'])throw new RuntimeException('Invalid recipe style '.$key);
}
if(count(studio_recipes())<9||studio_recipe('cinematic')['style']!=='cinema')throw new RuntimeException('Creative recipe catalogue incomplete');
if(!str_contains(ContentSeries::styleRule('cinema'),'No sustituyas')||str_contains(ContentSeries::styleRule('cinema'),'composición sin GPU'))throw new RuntimeException('Cinema policy silently downgrades video');
echo "Native creative recipes and cinematic production policy OK\n";
