<?php
declare(strict_types=1);
// Fixed destinations: no tenant-controlled URLs or redirects. Self-hosted and
// account-scoped endpoints come only from operator config.php.
function ai_provider(array $c): array {
 $id=$c['ai_provider']??'groq';
 $urls=['openai'=>'https://api.openai.com/v1/chat/completions','deepseek'=>'https://api.deepseek.com/chat/completions','qwen'=>'https://dashscope-intl.aliyuncs.com/compatible-mode/v1/chat/completions','siliconflow'=>'https://api.siliconflow.com/v1/chat/completions','zai'=>'https://api.z.ai/api/paas/v4/chat/completions','moonshot'=>'https://api.moonshot.ai/v1/chat/completions','groq'=>'https://api.groq.com/openai/v1/chat/completions','huggingface'=>'https://router.huggingface.co/v1/chat/completions','openrouter'=>'https://openrouter.ai/api/v1/chat/completions','google'=>'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions','mistral'=>'https://api.mistral.ai/v1/chat/completions','cerebras'=>'https://api.cerebras.ai/v1/chat/completions'];
 if($id==='cloudflare'){$acc=(string)($c['cloudflare_account_id']??'');if(!preg_match('/^[a-f0-9]{32}$/D',$acc))throw new InvalidArgumentException('Cloudflare account id missing');$urls['cloudflare']='https://api.cloudflare.com/client/v4/accounts/'.$acc.'/ai/v1/chat/completions';}
 if($id==='ollama'){$base=(string)($c['ollama_url']??'');if(!preg_match('#^https?://[a-z0-9.\-]+(:\d+)?$#iD',$base))throw new InvalidArgumentException('Ollama URL missing');$urls['ollama']=$base.'/v1/chat/completions';}
 if(!isset($urls[$id]))throw new InvalidArgumentException('Unknown AI provider');
 $key=$c['api_key']??'';
 if($id==='ollama'){
  require_once __DIR__.'/ComputeSafety.php';
  if(!studio_free_model_allowed(['provider'=>'ollama','cost_class'=>'self_hosted'],$c))throw new RuntimeException('Ollama no autorizado como infraestructura propia');
  if(!studio_ollama_private_service($c)&&!preg_match('~^http://(?:localhost|127\.0\.0\.1)(?::[0-9]{1,5})?$~D',$base))$key=$c['ollama_gateway_token']??'';
 } $model=$c['model']??'';
 if(!is_string($key)||preg_match('/[\r\n]/',$key)||!is_string($model)||trim($model)==='')throw new InvalidArgumentException('Invalid provider configuration');
 return ['url'=>$urls[$id],'key'=>$key,'model'=>$model];
}
const AI_PROVIDERS=['openai','groq','google','openrouter','cerebras','mistral','cloudflare','huggingface','siliconflow','qwen','deepseek','zai','moonshot','ollama'];
