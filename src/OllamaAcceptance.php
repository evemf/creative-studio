<?php
declare(strict_types=1);
require_once __DIR__.'/Embeddings.php';
require_once __DIR__.'/ModelRegistry.php';
require_once __DIR__.'/OllamaRuntime.php';

function ollama_acceptance_targets():array { return array_keys(OLLAMA_MODEL_KEYS); }

/** Real inference on a confirmed owned runtime. The optional second probe
 * uses the same model and context, so load and generation time are comparable.
 * The benchmark can observe a slow response beyond the regular deadline,
 * but it cannot approve it for automated production. */
function model_evaluate_ollama(PDO $db,array $cfg,int $actor,string $target,int $runs=1):array {
    if(!isset(OLLAMA_MODEL_KEYS[$target])||!in_array($runs,[1,2],true))throw new InvalidArgumentException('Modelo o número de pruebas no válido');
    if(!studio_free_model_allowed(['provider'=>'ollama','cost_class'=>'self_hosted'],$cfg))throw new RuntimeException('Ollama no autorizado como infraestructura propia; revisa STUDIO_OLLAMA_CONFIRMED');
    $key=OLLAMA_MODEL_KEYS[$target];
    $task=isset(EMBEDDING_MODELS[$target])?'embedding':'language';
    $lock='studio:ollama:acceptance';
    $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
    if((int)$q->fetchColumn()!==1)throw new RuntimeException('Ya hay una prueba de Ollama en ejecución');
    $ok=false;$detail='Prueba no completada';$timings=[];
    try{
        $t=microtime(true);
        try{
            if($task==='embedding'){
                $probe=array_replace($cfg,['embedding_model'=>$target,'embedding_dimensions'=>EMBEDDING_MODELS[$target]['native']]);
                $vec=Embedder::fromConfig($probe)->embed(['Creative Studio: prueba sintética de recuperación de conocimiento.'])[0];
                $norm=embedding_dot($vec,$vec);
                $ok=count($vec)===EMBEDDING_MODELS[$target]['native']&&is_finite($norm)&&abs($norm-1.0)<0.001;
                $detail=count($vec).' dimensiones · norma L2 al cuadrado '.round($norm,6);
            }else{
                $p=ai_provider(array_replace($cfg,['ai_provider'=>'ollama','model'=>$target,'api_key'=>'']));
                $base=substr($p['url'],0,-strlen('/v1/chat/completions'));
                $payload=['model'=>$target,'messages'=>[['role'=>'user','content'=>'Responde solamente OK']],'stream'=>false,'think'=>false,'keep_alive'=>OLLAMA_DEFAULT_KEEP_ALIVE,'options'=>['num_ctx'=>2048,'num_predict'=>8,'temperature'=>0]];
                $ok=true;$parts=[];
                for($i=1;$i<=$runs;$i++){
                    $res=ollama_native_request($base.'/api/chat',$p['key'],$payload,$runs===2?300:180);
                    $response=$res['body'];$answer=$response['message']['content']??null;
                    $valid=$res['status']===200&&is_string($answer)&&strtoupper(trim($answer))==='OK'&&($response['done']??false)===true;
                    $passed=$valid&&$res['timing']['wall_seconds']<=180;
                    $timings[]=$res['timing']+['passed'=>$passed,'attempt'=>$i];
                    $parts[]='Prueba '.$i.' · HTTP '.$res['status'].' · '.($passed?'respuesta correcta':($valid?'respuesta correcta fuera del plazo operativo':'respuesta no válida')).' · '.json_encode($res['timing'],JSON_THROW_ON_ERROR);
                    $ok=$ok&&$passed;
                    // If the server returned a valid but slow answer, measure the warm run as well.
                    if(!$valid)break;
                }
                $detail=implode(' | ',$parts);
            }
            $detail.=' · total '.round(microtime(true)-$t,1).' s';
        }catch(Throwable $e){
            $ok=false;
            $detail='Inferencia no completada; comprueba los registros del servicio y la memoria disponible.';
            error_log('Ollama acceptance failed for '.$target.' ('.get_class($e).')');
        }
        $db->prepare('INSERT INTO model_evaluations(model_key,task,metric,value,unit,passed,detail,evaluated_by) VALUES(?,?,?,?,?,?,?,?)')->execute([$key,$task,'technical_inference_v1',(int)$ok,'ratio',(int)$ok,json_encode(['scope'=>'Inferencia técnica sintética; no certifica calidad creativa ni visión','detail'=>$detail,'timing'=>$timings],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$actor]);
        return ['ok'=>$ok,'detail'=>$detail,'timing'=>$timings];
    }finally{
        $q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);$q->fetchColumn();
    }
}
