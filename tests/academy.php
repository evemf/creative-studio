<?php
require __DIR__.'/../src/workflow.php';
function verify(bool $ok):void {if(!$ok)throw new RuntimeException('Academy assertion failed');}
verify(count(academy_curriculum())===11);foreach(professional_skills() as $id=>$p)verify(academy_instruction($id)!=='');
verify(str_contains(stage_prompt('creative'),'retícula'));
verify(count(academy_check('creative',[]))===3);verify(!academy_check('creative',[])[0]['pass']);
verify(academy_check('script',['scenes'=>[['duration_seconds'=>5]]])[0]['pass']);
verify(!academy_check('script',['scenes'=>[['duration_seconds'=>31]]])[0]['pass']);
verify(!academy_check('script',['scenes'=>array_fill(0,7,['duration_seconds'=>30])])[0]['pass']);
verify(!academy_check('copy',['headline'=>[]])[0]['pass']);
echo "Academy checks passed\n";
