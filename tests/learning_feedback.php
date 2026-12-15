<?php
declare(strict_types=1);
require __DIR__.'/../src/CreativeFeedback.php';
function lf_check(bool $v):void{if(!$v)throw new RuntimeException('Learning feedback contract failed');}
lf_check(learning_feedback_score(0,0)===['positive'=>0,'negative'=>0,'samples'=>0,'score'=>0.5,'usable'=>false]);
lf_check(learning_feedback_score(4,0)['usable']===false);
lf_check(learning_feedback_score(5,0)['score']===0.7778);
lf_check(learning_feedback_score(0,5)['score']===0.2222);
lf_check(learning_feedback_score(10,10)['score']===0.5);
try{learning_feedback_score(-1,1);throw new LogicException('Expected validation');}catch(InvalidArgumentException){}
echo "Learning feedback contracts OK\n";
