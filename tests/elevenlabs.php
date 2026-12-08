<?php
require __DIR__.'/../src/ElevenLabs.php';
$p=eleven_payload('Bon dia, com estàs?','abcdefghijk','ca','eleven_v3');if($p['language_code']!=='ca'||$p['model_id']!=='eleven_v3')exit(1);
foreach([['ca','eleven_multilingual_v2'],['xx','invalid']] as [$lang,$model]){try{eleven_payload('Hola','abcdefghijk',$lang,$model);exit(1);}catch(InvalidArgumentException $e){}}
if(!isset(provider_accounts_catalog()['elevenlabs']))exit(1);echo "ElevenLabs payload OK\n";
