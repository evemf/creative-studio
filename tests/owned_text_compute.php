<?php
declare(strict_types=1);
require __DIR__.'/../src/Providers.php';
require_once __DIR__.'/../src/ComputeSafety.php';
$c=['ai_provider'=>'ollama','model'=>'qwen','ollama_url'=>'https://inference.example.org','ollama_owned_hardware_confirmed'=>true,'ollama_remote_authorized'=>true,'ollama_remote_owned_confirmed'=>true,'ollama_gateway_token'=>str_repeat('a',40)];
$p=ai_provider($c);
if($p['url']!=='https://inference.example.org/v1/chat/completions'||$p['key']!==$c['ollama_gateway_token'])throw new RuntimeException('Invalid remote gateway');
foreach(['ollama_owned_hardware_confirmed','ollama_remote_authorized','ollama_remote_owned_confirmed','ollama_gateway_token'] as $k){
 try{ai_provider(array_replace($c,[$k=>false]));}catch(RuntimeException $e){continue;}
 throw new RuntimeException('Unverified gateway accepted: '.$k);
}
echo "Owned text compute OK\n";
