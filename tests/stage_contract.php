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
echo "Stage contract OK\n";
