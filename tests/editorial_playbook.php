<?php
declare(strict_types=1);
require __DIR__.'/../src/EditorialPlaybook.php';
function play_check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$req=editorial_request_decode(editorial_request_encode('document','Manual de instalación'));
play_check($req===['genre'=>'document','topic'=>'Manual de instalación'],'roundtrip genre without changing subject');
play_check(editorial_request_decode('manzana y creatividad')['genre']==='auto','legacy unstructured requests remain valid');
$slots=array_map(fn($n)=>editorial_playbook_slot(31,$n),range(0,3));
play_check(count(array_unique(array_column($slots,'visual_grammar')))===4,'distinct visual direction per slot');
play_check(editorial_playbook_slot(1,2,'quiz')['genre']==='quiz','explicit genre wins');
$source=['ref'=>'S1#2','kind'=>'brand_document','title'=>'Manual','version'=>2,'excerpt'=>'Antes de comenzar, comprueba el estado del indicador verde. Después abre la cubierta.'];
$proof=editorial_source_proof(['evidence_ref'=>'S1#2','evidence_quote'=>'comprueba el estado del indicador verde'],[$source]);
play_check($proof!==null&&$proof['review_required']&&$proof['version']===2&&!isset($proof['excerpt']),'source passage verified without copying entire document');
play_check(editorial_source_proof(['evidence_ref'=>'S8#2','evidence_quote'=>'comprueba el estado del indicador verde'],[$source])===null,'foreign or invented citation rejected');
play_check(editorial_source_proof(['evidence_ref'=>'S1#2','evidence_quote'=>'comprueba el estado del indicador rojo'],[$source])===null,'invented passage rejected');
echo "Editorial playbook checks OK\n";
