<?php
declare(strict_types=1);
require_once __DIR__.'/Embeddings.php';
require_once __DIR__.'/ModelRegistry.php';
const OWNED_OLLAMA_ACCEPTANCE_TARGETS=['qwen3.5:4b','qwen3.5:9b','qwen3-embedding:0.6b','qwen3-embedding:4b'];
/** Actual inference against an authorized owned runtime, one model per call. */
function model_evaluate_ollama(PDO $db,array $cfg,int $actor,string $target):array {
    if(!in_array($target,OWNED_OLLAMA_ACCEPTANCE_TARGETS,true))throw new InvalidArgumentException('Modelo Ollama no válido');
    if(!studio_free_model_allowed(['provider'=>'ollama','cost_class'=>'self_hosted'],$cfg))throw new RuntimeException('Ollama no autorizado como infraestructura propia; revisa STUDIO_OLLAMA_CONFIRMED');
    $key=match($target){'qwen3.5:4b'=>'qwen35-4b','qwen3.5:9b'=>'qwen35-9b','qwen3-embedding:0.6b'=>'qwen3-embedding-0.6b',default=>'qwen3-embedding-4b'};
    $task=str_starts_with($target,'qwen3-embedding:')?'embedding':'language';
    // Shared advisory lock prevents multiple acceptance requests from exhausting CPU/RAM.
    $lock='studio:ollama:acceptance';
    $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Ya hay una prueba de Ollama en ejecución');
    $ok=false;$detail='Prueba no completada';$scope='Inferencia técnica sintética';
    try{
        $t=microtime(true);
        if($task==='embedding'){
            $probe=array_replace($cfg,['embedding_model'=>$target,'embedding_dimensions'=>EMBEDDING_MODELS[$target]['native']]);
            $vec=Embedder::fromConfig($probe)->embed(['Creative Studio: prueba sintética de recuperación de conocimiento.'])[0];
            $norm=embedding_dot($vec,$vec);
            $ok=count($vec)===EMBEDDING_MODELS[$target]['native']&&is_finite($norm)&&abs($norm-1.0)<0.001;
            $detail=count($vec).' dimensiones · norma L2 al cuadrado '.round($norm,6);
        }else{
            $p=ai_provider(array_replace($cfg,['ai_provider'=>'ollama','model'=>$target,'api_key'=>'']));
            $base=substr($p['url'],0,-strlen('/v1/chat/completions'));
            $payload=['model'=>$target,'messages'=>[['role'=>'user','content'=>'Responde únicamente con la palabra ESTUDIO.']],'stream'=>false,'think'=>false,'keep_alive'=>0,'options'=>['num_predict'=>32,'temperature'=>0]];
            $headers=['Content-Type: application/json'];if($p['key']!=='')$headers[]='Authorization: Bearer '.$p['key'];
            [$status,$raw]=speech_http()('POST',$base.'/api/chat',$headers,json_encode($payload,JSON_THROW_ON_ERROR),180);
            $response=json_decode($raw,true);$answer=is_array($response)?($response['message']['content']??null):null;
            $ok=$status===200&&is_string($answer)&&trim($answer)!==''&&($response['done']??false)===true;
            $detail='HTTP '.$status.' · '.($ok?'respuesta textual completa':'sin respuesta válida');
        }
        $detail.=' · '.round(microtime(true)-$t,1).' s';
    }catch(Throwable $e){
        // No secrets, provider response or prompts in the persisted evidence.
        $detail='Inferencia no completada; comprueba los registros del servicio y la memoria disponible.';
        error_log('Ollama acceptance failed for '.$target.' ('.get_class($e).')');
    }finally{
        $q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);$q->fetchColumn();
    }
    $db->prepare('INSERT INTO model_evaluations(model_key,task,metric,value,unit,passed,detail,evaluated_by) VALUES(?,?,?,?,?,?,?,?)')->execute([$key,$task,'technical_inference_v1',(int)$ok,'ratio',(int)$ok,json_encode(['scope'=>$scope,'detail'=>$detail],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$actor]);
    return ['ok'=>$ok,'detail'=>$detail];
}
