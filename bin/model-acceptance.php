<?php
declare(strict_types=1);
/** Explicit acceptance of configured free/owned engines. Never submits GPU jobs. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ModelRegistry.php';
require_once __DIR__.'/../src/ImageAcceptance.php';
require_once __DIR__.'/../src/OllamaAcceptance.php';
require_once __DIR__.'/../src/MediaGeneration.php';

$targets = ['cloudflare-klein','cloudflare-schnell','image-worker','zipvoice',...ollama_acceptance_targets()];
foreach (array_keys(SPEECH_VOICES) as $voice) $targets[] = 'speech:'.$voice;
$groups=[
    'image'=>['cloudflare-klein','cloudflare-schnell','image-worker'],
    'catalan'=>['speech:ca-ona','speech:ca-pau','zipvoice'],
    'voice'=>[...array_map(static fn($v)=>'speech:'.$v,array_keys(SPEECH_VOICES)),'zipvoice'],
    'text'=>['qwen3.5:9b','qwen3-embedding:0.6b','qwen3-embedding:4b'],
    'text-fallback'=>['qwen3.5:2b','qwen3.5:0.8b'],
];
$groups['core']=array_merge($groups['image'],$groups['voice'],$groups['text']);
$options = getopt('', ['run:','group:','actor:','probe-runpod','repair-runpod','probe-neural','benchmark','help']);
if (isset($options['help'])) {
    echo "php bin/model-acceptance.php [--probe-runpod] [--repair-runpod] [--probe-neural] [--run=TARGET,TARGET --actor=ADMIN_ID] [--benchmark] [--group=image|voice|catalan|text|text-fallback|core]\n";
    echo "--repair-runpod: refresh already authorized balance and synchronize existing verified tariffs; no paid jobs or new grants.\n";
    echo "Without --run: read-only configuration/health diagnostic.\n";
    echo "--benchmark: two consecutive chat inferences, no forced unload, with detailed timing.\n";
    echo "Groups: ".implode(', ',array_keys($groups))." (sequential, no paid jobs; 4B chat is an explicit retest).\n";
    echo "Targets: ".implode(', ', $targets)."\n";
    exit(0);
}
$run = $options['run'] ?? '';
if (!is_string($run)) { fwrite(STDERR,"Indica una sola lista de motores.\n"); exit(2); }
$requested = $run === '' ? [] : array_values(array_unique(explode(',', $run)));
if(isset($options['group'])){
    $group=$options['group'];
    if($requested||!is_string($group)||!isset($groups[$group])){fwrite(STDERR,"Grupo no válido o combinado con --run. Consulta --help.\n");exit(2);}
    $requested=$groups[$group];
}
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
    if(isset($options['repair-runpod'])){
        require_once __DIR__.'/../src/RuntimeRepair.php';
        $report=runtime_runpod_repair($db,$cfg,true);
        echo "\n=== RUNPOD: REPARACIÓN SEGURA ===\n";
        printf("Saldo actualizado: %s · precios sincronizados: %d\n",$report['balance_refreshed']?'sí':'no',$report['catalogue_synced']);
        foreach(['account_error','remote_error'] as $field)if($report[$field])echo $report[$field].PHP_EOL;
        foreach($report['routes'] as $cap=>$r){
            printf("%s · %s\n",$cap,$r['blockers']?'BLOQUEADO':'PREPARADO ECONÓMICA Y TÉCNICAMENTE (inferencia pendiente)');
            foreach($r['blockers'] as $why)echo '  - '.$why.PHP_EOL;
            if($r['remote'])printf("  GPU %s · workers %d–%d · idle %d s\n",implode(', ',$r['remote']['pools']),$r['remote']['workers_min'],$r['remote']['workers_max'],$r['remote']['idle_timeout']);
            if($r['health_http']!==null)printf("  Health HTTP %d · workers %s\n",$r['health_http'],json_encode($r['workers'],JSON_UNESCAPED_UNICODE));
            if(!$r['quote']&&!empty($r['tariff_suggestion']))printf("  Referencia de tarifa (no verificada): %.6f USD/s · idle %d s. Completa bin/runpod-tariffs.php --template.\n",$r['tariff_suggestion']['overhead_micros_per_second']/1000000,$r['tariff_suggestion']['idle_seconds']??0);
            if($r['quote'])printf("  Máximo de prueba: %.6f %s\n",$r['quote']['max_micros']/1000000,$r['quote']['currency']);
            if($r['blockers'])$failed=true;
        }
    }
    if (isset($options['probe-runpod'])) {
        foreach (model_runpod_probe($db,$cfg) as $row) {
            printf("RunPod %-15s HTTP %d · %s\n",$row['capability'],$row['http'],$row['detail']);
            if ($row['enabled'] && $row['http'] !== 200) $failed = true;
        }
    }
    if(isset($options['probe-neural'])){
        $routes=media_generation_routes($cfg);
        if(!$routes){
            require_once __DIR__.'/../src/ReleaseHealth.php';
            $report=release_neural_report($db,$cfg);
            echo "ComfyUI propio: opcional, sin gateway. RunPod usa un worker independiente.\n";
            echo "ComfyUI RunPod: ".$report['runpod_comfyui']['state'].PHP_EOL;
            foreach($report['runpod_comfyui']['blockers'] as $why)echo "  - ".$why.PHP_EOL;
            if(!$report['ready_for_test'])$failed=true;
        }
        foreach($routes as $key=>$route){
            [$kind,$id]=explode(':',$key,2);
            try{
                $r=media_neural_preflight($cfg,$kind,$id);
                printf("ComfyUI %-25s %s\n",$id,$r['ready_for_test']?'PREPARADO PARA PRUEBA (inferencia pendiente)':'FALTAN NODOS O PESOS');
                foreach(['missing_nodes','missing_models','unverified_model_inputs'] as $field)foreach($r[$field] as $entry)echo "  ".$field.": ".$entry."\n";
                if(!$r['ready_for_test'])$failed=true;
            }catch(Throwable){printf("ComfyUI %-25s SIN RESPUESTA O CONFIGURACIÓN INVÁLIDA\n",$id);$failed=true;}
        }
    }
    $results=[];
    foreach ($requested as $target) {
        printf("\n=== %s ===\n",$target);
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
                $ok = $r['passed']??($r['wer']<=0.05); $detail = 'WER '.round($r['wer']*100,1).'%';
            } else {
                $r=model_evaluate_ollama($db,$cfg,$actor,$target,isset($options['benchmark'])&&!str_starts_with($target,'qwen3-embedding:')?2:1);
                $ok=$r['ok'];$detail=$r['detail'];
            }
            printf("%s %s · %s\n",$ok?'PASS':'FAIL',$target,$detail);
            if(!$ok&&str_starts_with($target,'speech:'))foreach($r['samples']??[] as $sample){if($sample['edits']>0)printf("  %d/%d palabras · esperado: %s · reconocido: %s\n",$sample['edits'],$sample['words'],$sample['reference'],$sample['heard']);}
            if(!$ok&&$target==='zipvoice')printf("  Texto reconocido: %s\n",$r['heard']??'');
            $results[$target]=$ok?'PASS':'FAIL';
            if (!$ok) $failed = true;
        } catch (Throwable $e) {
            // Do not print request bodies, credentials or provider responses.
            printf("FAIL %s · %s\n",$target,$e instanceof InvalidArgumentException?'Configuración inválida':($target==='zipvoice'&&preg_match('/^ZipVoice-CA: (reference|clone|transcription) · (.+)$/D',$e->getMessage(),$reason)&&speech_safe_recorded_failure($reason[2])?$e->getMessage():($e instanceof SpeechRuntimeException?speech_safe_failure($e):'Prueba no completada; revisa servicio y registros del servidor.')));
            $results[$target]='FAIL';
            $failed = true;
        }
    }
    if($requested){
        echo "\n=== RESUMEN DE PRUEBAS ===\n";
        foreach($results as $target=>$state)printf("%-26s %s\n",$target,$state);
        echo "\n=== ESTADO DESPUÉS DE LAS PRUEBAS ===\n";
        foreach(model_runtime_health($db,$cfg) as $name=>$row)printf("%-23s %-15s %s\n",$name,model_health_label($row),$row['detail']);
    }
    echo "No se han enviado trabajos a RunPod ni se han modificado autorizaciones de gasto.\n";
    exit($failed?1:0);
} catch (Throwable $e) {
    fwrite(STDERR,($e instanceof InvalidArgumentException?$e->getMessage():'No se pudo completar el diagnóstico; revisa configuración, migraciones y registros.')."\n");
    exit(2);
}
