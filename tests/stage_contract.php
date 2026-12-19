<?php
declare(strict_types=1);
// Campaign stages ask for one flat contract; a complete contract nested per platform is accepted, a partial one is not.
require __DIR__.'/../src/workflow.php';
function sc_check(bool $ok,string $why):void{if(!$ok){fwrite(STDERR,"FAIL: $why\n");exit(1);}}
sc_check(str_contains(stage_prompt('copy'),'"caption"')&&str_contains(stage_prompt('copy'),'not one per platform'),'copy prompt states the flat contract');
sc_check(str_contains(stage_prompt('creative'),'"palette"')&&str_contains(stage_prompt('creative'),'not nested'),'creative prompt states the flat contract');
$copy=['caption'=>'Text de la publicació amb context suficient.','headline'=>'Tasques repetitives, menys temps','cta'=>'Explica’ns el teu cas','hashtags'=>['#automatitzacio']];
sc_check(stage_result('copy',['instagram'=>$copy])['headline']===$copy['headline'],'complete contract nested per platform accepted');
$fail=null;try{stage_result('copy',['instagram'=>['reel'=>['caption'=>'x','cta'=>'y']]]);}catch(RuntimeException $e){$fail=$e->getMessage();}
sc_check($fail==='Missing output field: caption'||str_starts_with((string)$fail,'Missing output field'),'partial nested output still rejected');
sc_check(stage_result('copy',$copy)===$copy,'flat contract unchanged');
$today=new DateTimeImmutable('2026-12-19',new DateTimeZone('Europe/Madrid'));
$plan=stage_calendar_plan([['title'=>'Reel: introducció','date'=>'2024-11-05'],['title'=>'Carrusel pas a pas','date'=>'2024-11-10'],['title'=>'Story mini-guia','date'=>'2024-11-12']],$today);
sc_check(array_column($plan,'date')===['2026-12-20','2026-12-25','2026-12-27'],'past plan re-anchored from tomorrow keeping its rhythm');
sc_check(stage_calendar_plan([['title'=>'A','date'=>'2026-12-28']],$today)[0]['date']==='2026-12-28','future dates untouched');
$fail=null;try{stage_calendar_plan([['title'=>'Automatitza sense codi'],['title'=>'automatitza, sense codi!']],$today);}catch(RuntimeException $e){$fail=$e->getMessage();}
sc_check(str_starts_with((string)$fail,'Repeated calendar entry'),'repeated entry titles refused');
sc_check(str_contains(stage_prompt('strategy'),'8–12 entries'),'strategy prompt asks for a full month');
echo "Stage contract OK\n";
