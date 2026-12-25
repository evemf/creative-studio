<?php
require __DIR__.'/../src/MediaGeneration.php';
function verify($ok){if(!$ok)throw new RuntimeException('Remote policy failed');}
$c=['sdxl_owned_confirmed'=>true,'sdxl_remote'=>['url'=>'https://gpu.example.org','token'=>str_repeat('a',64),'owned_confirmed'=>true,'no_external_billing_confirmed'=>true]];
foreach(['sdxl-portrait','sdxl-reference'] as $id){$r=media_generation_config($c,'image',$id);verify(compute_zero_charge_route($r));}
foreach(['owned_confirmed','no_external_billing_confirmed'] as $key){$bad=$c;$bad['sdxl_remote'][$key]=false;verify(!compute_zero_charge_route(media_generation_config($bad,'image','sdxl-portrait')));}
echo "Remote owned SDXL policy OK\n";

require_once __DIR__.'/../src/NeuralEnvironment.php';
$env=['STUDIO_COMFY_OWNED_CONFIRMED'=>'1','STUDIO_COMFY_NO_EXTERNAL_BILLING'=>'1','STUDIO_COMFY_URL'=>'https://gpu.example.org','STUDIO_COMFY_TOKEN'=>str_repeat('a',64),'STUDIO_FLUX_OWNED_READY'=>'1','STUDIO_FLUX_LICENSE_CONFIRMED'=>'1','STUDIO_FLUX_UNET'=>'flux.safetensors','STUDIO_FLUX_CLIP_L'=>'clip.safetensors','STUDIO_FLUX_T5'=>'t5.safetensors','STUDIO_FLUX_VAE'=>'ae.safetensors'];
$fluxCfg=studio_neural_environment($env);
verify(count($fluxCfg['media_routes'])===4);
verify(compute_zero_charge_route(media_generation_config($fluxCfg,'image','flux-schnell-story')));
foreach(['STUDIO_FLUX_OWNED_READY','STUDIO_FLUX_LICENSE_CONFIRMED','STUDIO_COMFY_NO_EXTERNAL_BILLING','STUDIO_FLUX_T5'] as $key){$bad=$env;$bad[$key]='';verify(empty(studio_neural_environment($bad)['media_routes']));}
