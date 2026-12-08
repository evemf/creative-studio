<?php
require_once __DIR__.'/../src/BrandKit.php';
$p=brand_profile_validate(['accounts'=>[['platform'=>'instagram','name'=>'@a'],['platform'=>'instagram','name'=>'@b']], 'logos'=>[['id'=>3,'usage'=>'negative']], 'slogans'=>[['text'=>'Hola','language'=>'es']]], [3]);
if(count($p['accounts'])!==2||$p['logos'][0]['id']!==3||$p['slogans'][0]['text']!=='Hola')throw new RuntimeException('profile');
try{brand_profile_validate(['logos'=>[['id'=>9]]],[3]);throw new RuntimeException('foreign logo accepted');}catch(InvalidArgumentException $e){}
echo "PASS brand profile\n";
