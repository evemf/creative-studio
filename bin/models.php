<?php
declare(strict_types=1);
/**
 * Model centre from the command line.
 *   php bin/models.php list              registry with status and licence
 *   php bin/models.php health            live runtime health (read-only)
 *   php bin/models.php check-updates     compare pinned revisions with Hugging Face (read-only)
 *   php bin/models.php evaluate speech   real Piper + Whisper evaluation, stored in model_evaluations
 */
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ModelRegistry.php';
require_once __DIR__.'/../src/ImageEngine.php';
if (PHP_SAPI !== 'cli') exit(1);
$db = db(); $config = studio_config();
switch ($argv[1] ?? 'list') {
    case 'list':
        foreach (model_registry() as $k => $m) printf("%-16s %-10s %-14s %-34s %s\n", $k, $m['status'], $m['task'], mb_strimwidth($m['weights'], 0, 34, '…'), $m['label']);
        break;
    case 'health':
        foreach (model_runtime_health($db, $config) as $k => $h) printf("%-6s %-16s %s\n", model_health_label($h), $k, $h['detail']);
        if(in_array('--runpod',$argv,true)){
            echo "RunPod: consulta de solo lectura (no envía trabajos)\n";
            $rows=model_runpod_probe($db,$config);
            if(!$rows)echo "No hay endpoints registrados\n";
            foreach($rows as $r)echo json_encode($r,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;
        }
        break;
    case 'check-updates':
        foreach (model_check_updates($db) as $k => $r) echo $k.': '.(isset($r['error']) ? 'error '.$r['error'] : ($r['update'] ? 'NUEVA revisión '.$r['latest'] : 'al día').' · '.$r['license'])."\n";
        break;
    case 'evaluate':
        if(($argv[2]??'')==='zipvoice'){
            $r=model_evaluate_zipvoice($db,$config,0);echo json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;exit($r['passed']?0:1);
        }
        if(($argv[2]??'')==='image'){
            require_once __DIR__.'/../src/ImageAcceptance.php';
            $engine=$argv[3]??'';
            if(!in_array($engine,['cloudflare','worker','local'],true)||!in_array('--confirm-quota',$argv,true)){fwrite(STDERR,"Uso: php bin/models.php evaluate image cloudflare|worker|local --confirm-quota [--schnell]\n");exit(2);}
            $r=image_engine_test($db,$config,$engine,0,in_array('--schnell',$argv,true)?CF_SCHNELL:null);
            unset($r['sample']);echo json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;exit($r['ok']?0:1);
        }
        if (($argv[2] ?? '') !== 'speech') { fwrite(STDERR, "Evaluaciones disponibles: speech\n"); exit(2); }
        echo "Evaluación real de Piper y Whisper (ca/es/en); se mostrará el resultado al completar cada evaluación conjunta.\n";
        foreach (model_evaluate_speech($db,$config,0,null,$argv[3]??null,$argv[4]??null) as $lang=>$r){printf("%s WER=%.1f%% rtf=%s\n",$lang,100*$r['wer'],$r['rtf']??'-');foreach($r['samples'] as $s)echo "  REF: ".$s['reference']."\n  ASR: ".$s['heard']."\n  Ediciones: ".$s['edits']."/".$s['words']."\n";}
        break;
    default:
        fwrite(STDERR, "Uso: php bin/models.php list|health|check-updates|evaluate speech\n"); exit(2);
}
