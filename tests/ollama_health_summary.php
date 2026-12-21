<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ModelRegistry.php';

function check_ollama_health(bool $ok,string $label):void {
    if(!$ok)throw new RuntimeException($label);
}
$tags=['qwen3.5:9b','qwen3-embedding:0.6b','qwen3-embedding:4b'];
$ev=[];$id=0;
foreach($tags as $tag)$ev[OLLAMA_MODEL_KEYS[$tag]]=[['id'=>++$id,'metric'=>'technical_inference_v1','passed'=>1,'created_at'=>gmdate('Y-m-d H:i:s')]];
$summary=model_ollama_evidence_summary($tags,$ev);
check_ollama_health($summary['state']==='verified','Missing optional models must not demote verified installed models');
check_ollama_health($summary['installed_tags']===$tags&&str_contains($summary['detail'],'qwen3.5:4b'),'Installed and missing alternatives stay explicit');
$summary=model_ollama_evidence_summary([...$tags,'qwen3.5:4b'],$ev);
check_ollama_health($summary['state']==='configured','An installed but untested model still needs evaluation');
$failed=$ev;$failed['qwen35-9b'][0]['passed']=0;
check_ollama_health(model_ollama_evidence_summary($tags,$failed)['state']!=='verified','Failed installed chat model must not be verified');
$stale=$ev;$stale['qwen35-9b'][0]['created_at']=gmdate('Y-m-d H:i:s',time()-90000);
check_ollama_health(model_ollama_evidence_summary($tags,$stale)['state']!=='verified','Expired evidence is not current verification');
check_ollama_health(model_ollama_evidence_summary(array_slice($tags,1),$ev)['state']==='configured','Embedding-only runtime is not verified for text');
check_ollama_health(model_ollama_evidence_summary(['unregistered:1'],[])['state']==='configured','Unknown catalogue models do not certify readiness');
echo "Ollama health status and optional downloads OK\n";
