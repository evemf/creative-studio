<?php
require __DIR__.'/../src/MediaGeneration.php';
$r=['enabled'=>true,'operator_confirmed'=>true,'commercial_license_confirmed'=>true,'cost_class'=>'self_hosted','url'=>'https://gpu.example.org','remote_authorized'=>true,'gateway_token'=>str_repeat('a',32)];
$c=['media_generation'=>['image'=>$r]];
if(media_gateway_headers(media_generation_config($c,'image'))!==['Authorization: Bearer '.str_repeat('a',32)])throw new RuntimeException('Auth missing');
foreach(['http://gpu.example.org','https://gpu.example.org/path','https://user@gpu.example.org'] as $url){$c['media_generation']['image']['url']=$url;try{media_generation_config($c,'image');}catch(RuntimeException){continue;}throw new LogicException('Unsafe origin accepted');}
echo "Remote gateway policy OK\n";
