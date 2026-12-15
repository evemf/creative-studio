<?php
declare(strict_types=1);
require __DIR__.'/../src/CreativeBrief.php';
$valid=['brief'=>'La inclusió laboral és important.','language'=>'ca','formats'=>['whiteboard','debate','presentation']];
$out=CreativeBrief::build($valid);
foreach(['ca','pizarra','Debate','Presentación','inclusió'] as $needle) if(!str_contains($out,$needle)) throw new RuntimeException('Missing '.$needle);
foreach([['brief'=>''],['language'=>'xx'],['formats'=>[]],['formats'=>['unknown']],['formats'=>[[]]],['brief'=>str_repeat('a',16001)]] as $bad){
 try{CreativeBrief::build(array_replace($valid,$bad));}catch(InvalidArgumentException $e){continue;}
 throw new RuntimeException('Invalid input accepted');
}
if(!str_contains($out,'Human editorial direction'))throw new RuntimeException('Missing human creative contract');
$fields=array_map(fn($name)=>['name'=>$name],['hook','scenes','cta']);
$story=['hook'=>'Pregunta','cta'=>'Comenta','scenes'=>[['duration_seconds'=>5,'visual'=>'Una persona abre un libro','shot'=>'Plano detalle','narration'=>'Mira esta página']]];
if(human_storyboard_check($story,$fields))throw new RuntimeException('Valid storyboard rejected');
$story['scenes'][0]['duration_seconds']=0;if(!human_storyboard_check($story,$fields))throw new RuntimeException('Invalid duration admitted');
$story['scenes'][0]['duration_seconds']=1;$story['scenes'][0]['narration']=str_repeat('palabra ',20);
if(!human_storyboard_check($story,$fields))throw new RuntimeException('Impossible narration admitted');
if(human_storyboard_check(['scenes'=>['custom']], [['name'=>'scenes']]))throw new RuntimeException('Custom contract changed');
if(!str_contains(human_creative_role(['agent_key'=>'scriptwriter']),'duration'))throw new RuntimeException('Missing role contract');
echo "CreativeBrief and storyboard quality OK\n";
