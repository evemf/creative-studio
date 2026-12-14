<?php require __DIR__.'/../src/Providers.php';foreach(['openai','groq','huggingface','openrouter'] as $id){$p=ai_provider(['ai_provider'=>$id,'api_key'=>'test','model'=>'test']);if(!str_starts_with($p['url'],'https://'))throw new RuntimeException('URL');}foreach([['ai_provider'=>'evil','model'=>'x'],['model'=>'x','api_key'=>"x\r\n"]] as $c){try{ai_provider($c);throw new RuntimeException('accepted invalid config');}catch(InvalidArgumentException $e){}}echo "Provider routing OK\n";

require_once __DIR__.'/../src/ComputeSafety.php';
if (ai_provider(['ai_provider'=>'openai','api_key'=>'fake','model'=>'test'])['url'] !== 'https://api.openai.com/v1/chat/completions') throw new RuntimeException('OpenAI API URL');
if (studio_free_model_allowed(['provider'=>'openai','cost_class'=>'free_quota','billing_attestation'=>'no_payment_method','billing_attested_at'=>gmdate('Y-m-d')],[])) throw new RuntimeException('OpenAI classified as free');
