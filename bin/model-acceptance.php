<?php
declare(strict_types=1);
/** Explicit acceptance of configured free/owned engines. Never submits GPU jobs. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ModelRegistry.php';
require_once __DIR__.'/../src/ImageAcceptance.php';
require_once __DIR__.'/../src/Embeddings.php';

$targets = ['cloudflare-klein','cloudflare-schnell','image-worker','zipvoice','qwen3.5:4b','qwen3.5:9b','qwen3-embedding:0.6b','qwen3-embedding:4b'];
foreach (array_keys(SPEECH_VOICES) as $voice) $targets[] = 'speech:'.$voice;
$options = getopt('', ['run:','actor:','probe-runpod','help']);
if (isset($options['help'])) {
    echo "php bin/model-acceptance.php [--probe-runpod] [--run=TARGET,TARGET --actor=ADMIN_ID]\n";
    echo "Without --run: read-only configuration/health diagnostic.\n";
    echo "Targets: ".implode(', ', $targets)."\n";
    exit(0);
}
$run = $options['run'] ?? '';
if (!is_string($run)) { fwrite(STDERR,"Indica una sola lista de motores.\n"); exit(2); }
$requested = $run === '' ? [] : array_values(array_unique(explode(',', $run)));
if (array_diff($requested, $targets)) { fwrite(STDERR,"Motor no admitido; consulta --help.\n"); exit(2); }
try {
    $db = db();
    $cfg = studio_config();
    $failed = false;
    $actor = 0;
    if ($requested) {
        $rawActor = $options['actor'] ?? '';
        if (!is_string($rawActor) || !ctype_digit($rawActor) || (int)$rawActor < 1) throw new InvalidArgumentException('Indica --actor=ID de superadministración activa.');
        $q = $db->prepare('SELECT id FROM users WHERE id=? AND active=1 AND platform_admin=1');
        $q->execute([(int)$rawActor]);
        $actor = (int)$q->fetchColumn();
        if (!$actor) throw new InvalidArgumentException('Superadministración no válida.');
    }
    foreach (model_runtime_health($db,$cfg) as $name=>$row) {
        printf("%-23s %-15s %s\n",$name,model_health_label($row),$row['detail']);
    }
    if (isset($options['probe-runpod'])) {
        foreach (model_runpod_probe($db,$cfg) as $row) {
            printf("RunPod %-15s HTTP %d · %s\n",$row['capability'],$row['http'],$row['detail']);
            if ($row['enabled'] && $row['http'] !== 200) $failed = true;
        }
    }
    foreach ($requested as $target) {
        try {
            $ok = false;
            $detail = '';
            if (in_array($target,['cloudflare-klein','cloudflare-schnell','image-worker'],true)) {
                $engine = $target==='image-worker'?'worker':'cloudflare';
                $model = $engine==='worker'?null:($target==='cloudflare-klein'?CF_KLEIN:CF_SCHNELL);
                $r = image_engine_test($db,$cfg,$engine,$actor,$model);
                $ok = $r['ok']; $detail = $r['detail'];
            } elseif ($target==='zipvoice') {
                $r = model_evaluate_zipvoice($db,$cfg,$actor);
                $ok = $r['passed']; $detail = 'Referencia sintética · WER '.round($r['wer']*100,1).'%';
            } elseif (str_starts_with($target,'speech:')) {
                $voice = substr($target,7);
                $lang = SPEECH_VOICES[$voice][0];
                $r = model_evaluate_speech($db,$cfg,$actor,null,$lang,$voice)[$lang];
                $ok = $r['wer']<=0.05; $detail = 'WER '.round($r['wer']*100,1).'%';
            } elseif (str_starts_with($target,'qwen3-embedding:')) {
                $probe = $cfg;
                $probe['embedding_model'] = $target;
                $probe['embedding_dimensions'] = EMBEDDING_MODELS[$target]['native'];
                $embedder = Embedder::fromConfig($probe);
                $vec = $embedder->embed(['Creative Studio: prueba sintética de recuperación de conocimiento.'])[0];
                $norm = embedding_dot($vec,$vec);
                $ok = is_finite($norm) && abs($norm-1.0)<0.001;
                $detail = count($vec).' dimensiones · norma L2 al cuadrado '.round($norm,6);
                $key = $target==='qwen3-embedding:0.6b'?'qwen3-embedding-0.6b':'qwen3-embedding-4b';
                $db->prepare('INSERT INTO model_evaluations(model_key,task,metric,value,unit,passed,detail,evaluated_by) VALUES(?,?,?,?,?,?,?,?)')->execute([$key,'embedding','technical_inference_v1',$ok?1:0,'ratio',(int)$ok,json_encode(['scope'=>'Vector sintético, dimensión y norma; no mide recuperación','detail'=>$detail],JSON_THROW_ON_ERROR),$actor]);
            } else {
                // ai_provider applies the owned-compute safety gate and validates the endpoint.
                $probe = array_replace($cfg,['ai_provider'=>'ollama','model'=>$target,'api_key'=>'']);
                $p = ai_provider($probe);
                $base = substr($p['url'],0,-strlen('/v1/chat/completions'));
                $payload = ['model'=>$target,'messages'=>[['role'=>'user','content'=>'Responde únicamente con la palabra ESTUDIO.']],'stream'=>false,'think'=>false,'keep_alive'=>0,'options'=>['num_predict'=>32,'temperature'=>0]];
                $headers = ['Content-Type: application/json'];
                if ($p['key']!=='') $headers[]='Authorization: Bearer '.$p['key'];
                [$status,$raw] = speech_http()('POST',$base.'/api/chat',$headers,json_encode($payload,JSON_THROW_ON_ERROR),180);
                $response = json_decode($raw,true);
                $answer = is_array($response)?($response['message']['content']??null):null;
                $ok = $status===200 && is_string($answer) && trim($answer)!=='' && ($response['done']??false)===true;
                $detail = 'HTTP '.$status.' · '.($ok?'respuesta textual completa':'sin respuesta válida');
                $key = $target==='qwen3.5:4b'?'qwen35-4b':'qwen35-9b';
                $db->prepare('INSERT INTO model_evaluations(model_key,task,metric,value,unit,passed,detail,evaluated_by) VALUES(?,?,?,?,?,?,?,?)')->execute([$key,'language','technical_inference_v1',$ok?1:0,'ratio',(int)$ok,json_encode(['scope'=>'Respuesta sintética; no mide calidad de agentes','detail'=>$detail],JSON_THROW_ON_ERROR),$actor]);
            }
            printf("%s %s · %s\n",$ok?'PASS':'FAIL',$target,$detail);
            if (!$ok) $failed = true;
        } catch (Throwable $e) {
            // Do not print request bodies, credentials or provider responses.
            printf("FAIL %s · %s\n",$target,$e instanceof InvalidArgumentException?'Configuración inválida':'Prueba no completada; revisa servicio y registros del servidor.');
            $failed = true;
        }
    }
    echo "No se han enviado trabajos a RunPod ni se han modificado autorizaciones de gasto.\n";
    exit($failed?1:0);
} catch (Throwable $e) {
    fwrite(STDERR,($e instanceof InvalidArgumentException?$e->getMessage():'No se pudo completar el diagnóstico; revisa configuración, migraciones y registros.')."\n");
    exit(2);
}
