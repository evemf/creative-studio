<?php
require __DIR__.'/../src/ReferenceMedia.php';
$name='studio-'.str_repeat('a',32).'.png';$graph=['1'=>['class_type'=>'LoadImage','inputs'=>['image'=>'__REFERENCE_IMAGE__']]];
if(reference_media_graph($graph,$name)['1']['inputs']['image']!==$name)exit(1);
foreach([[$graph,'../bad.png'],[[], $name],[['1'=>['class_type'=>'Other','inputs'=>['image'=>'__REFERENCE_IMAGE__']]],$name]] as [$g,$n]){try{reference_media_graph($g,$n);exit(1);}catch(InvalidArgumentException $e){}}
echo "Reference graph OK\n";
