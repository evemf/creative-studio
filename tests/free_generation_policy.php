<?php
require_once __DIR__.'/../src/ComputeSafety.php';
function verify_free(bool $ok):void {if(!$ok)throw new RuntimeException('Free policy regression');}
verify_free(studio_free_only([]));
verify_free(studio_free_only(['generation_free_only'=>'false']));
verify_free(!studio_free_only(['generation_free_only'=>false]));
foreach(['paid','infra','unknown'] as $class)verify_free(!studio_free_model_allowed(['cost_class'=>$class],[]));
$m=['cost_class'=>'free_quota','provider'=>'openrouter','model'=>'example:free','billing_attestation'=>'no_payment_method','billing_attested_at'=>gmdate('Y-m-d')];
verify_free(studio_free_model_allowed($m,[]));
verify_free(!studio_free_model_allowed(array_replace($m,['model'=>'example']),[]));
verify_free(!studio_free_model_allowed(array_replace($m,['billing_attested_at'=>'2000-01-01']),[]));
$m=['cost_class'=>'self_hosted','provider'=>'ollama'];
verify_free(!studio_free_model_allowed($m,['ollama_url'=>'https://remote.example','ollama_owned_hardware_confirmed'=>true]));
verify_free(studio_free_model_allowed($m,['ollama_url'=>'http://127.0.0.1:11434','ollama_owned_hardware_confirmed'=>true]));
try {studio_require_paid_enabled();throw new LogicException('Expected block');}catch(SpendBlocked $e){}
echo "Free generation policy OK\n";
