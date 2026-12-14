<?php
declare(strict_types=1);
require_once __DIR__.'/ImageEngine.php';
/** Evidence only for models actually invoked by the synthetic acceptance. */
function image_acceptance_model_keys(string $engine,string $model):array {
 return match($engine){'cloudflare'=>[$model===CF_SCHNELL?'flux1-schnell':'flux2-klein-4b'],'worker'=>['isnet','realesrgan'],default=>[]};
}
/** Real acceptance test of an engine (one tiny call). Result stored for the dashboard. */
function image_engine_test(PDO $db, array $config, string $engine, int $actor=0, ?string $model=null): array {
    if(!isset(image_engine_catalog()[$engine]))throw new InvalidArgumentException('Motor desconocido');
    if($model!==null&&($engine!=='cloudflare'||!in_array($model,[CF_KLEIN,CF_SCHNELL],true)))throw new InvalidArgumentException('Modelo de prueba desconocido');
    $model??=CF_KLEIN;
    $start = microtime(true);
    $tmp = null;
    try {
        $why = image_engine_blocker($db, $config, $engine);
        if ($why !== null) throw new RuntimeException($why);
        $st = image_engine_state($db, $engine);
        $tmp = tempnam(sys_get_temp_dir(), 'imgt');
        if ($tmp === false) throw new RuntimeException('No se pudo crear el archivo temporal');
        $im = imagecreatetruecolor(256, 256); imagefilledrectangle($im, 0, 0, 255, 255, imagecolorallocate($im, 250, 250, 250)); imagefilledellipse($im, 128, 128, 120, 120, imagecolorallocate($im, 200, 60, 40)); imagepng($im, $tmp);
        if ($engine === 'cloudflare') {
            if (!image_engine_reserve($db, 'cloudflare', image_engine_units('cloudflare', $model, 1024, 1024), (int)$st['settings']['daily_cap'])) throw new RuntimeException('Tope diario alcanzado');
            $bytes = image_cf_execute($st['settings'] + ['base_url' => $config['cloudflare_api_base'] ?? null], image_engine_secret($db, $config, 'cloudflare'), $model, 'generate', 'a ceramic coffee cup on a marble table, morning light, editorial photograph', ['width' => 512, 'height' => 512, 'seed' => 7], null, [], null);
        } elseif ($engine === 'worker') {
            $secret = image_engine_secret($db, $config, 'worker');
            $reserve = static function () use ($db, $st): void {
                if (!image_engine_reserve($db, 'worker', 1, (int)($st['settings']['daily_cap'] ?? 0))) throw new RuntimeException('Tope diario del worker alcanzado');
            };
            $reserve();
            $bytes = image_worker_execute($st['settings'], $secret, 'remove_bg', [], $tmp, null);
            $cut = @getimagesizefromstring($bytes);
            if (!$cut || $cut['mime'] !== 'image/png' || $cut[0] !== 256 || $cut[1] !== 256) throw new RuntimeException('Recorte neuronal: formato o dimensiones incorrectos');
            $reserve();
            $up = @getimagesizefromstring(image_worker_execute($st['settings'], $secret, 'upscale', ['scale' => 2], $tmp, null));
            if (!$up || $up['mime'] !== 'image/png' || $up[0] !== 512 || $up[1] !== 512) throw new RuntimeException('Superresolución: formato o dimensiones incorrectos');
            if (!empty($st['settings']['advanced_retouch'])) {
                $reserve();
                $ret = @getimagesizefromstring(image_worker_execute($st['settings'], $secret, 'retouch', [], $tmp, null));
                if (!$ret || $ret['mime'] !== 'image/png' || $ret[0] !== 256 || $ret[1] !== 256) throw new RuntimeException('Retoque OpenCV: formato o dimensiones incorrectos');
            }
        } else {
            $bytes = image_local_execute('retouch', [], $tmp);
        }
        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($info['mime'],['image/png','image/jpeg','image/webp'],true) || $info[0]<256 || $info[1]<256) throw new RuntimeException('La respuesta no es una imagen válida');
        $r = ['ok' => true, 'detail' => ($engine === 'worker' ? 'Recorte + ampliación x2'.(!empty($st['settings']['advanced_retouch']) ? ' + retoque OpenCV' : '').' · ' : '').sprintf('%s %dx%d en %.1f s', $info['mime'], $info[0], $info[1], microtime(true) - $start), 'at' => gmdate('c'), 'model_keys' => image_acceptance_model_keys($engine,$model), 'sample' => 'data:'.$info['mime'].';base64,'.base64_encode($bytes)];
    } catch (Throwable $e) {
        $r = ['ok' => false, 'detail' => $e->getMessage(), 'at' => gmdate('c'), 'model_keys' => image_acceptance_model_keys($engine,$model)];
    } finally {
        if (is_string($tmp) && is_file($tmp)) unlink($tmp);
    }
    $db->prepare("INSERT INTO image_engines(id,enabled,settings,last_test) VALUES(?,0,'{}',?) ON DUPLICATE KEY UPDATE last_test=VALUES(last_test)")->execute([$engine, json_encode(array_diff_key($r, ['sample' => 1]))]);
    {
        $ids=image_acceptance_model_keys($engine,$model);
        $ins=$db->prepare('INSERT INTO model_evaluations(model_key,task,metric,value,unit,passed,detail,evaluated_by) VALUES(?,?,?,?,?,?,?,?)');
        foreach($ids as $key)$ins->execute([$key,'image:'.$engine,'technical_inference_v1',(int)$r['ok'],'ratio',(int)$r['ok'],json_encode(['scope'=>'Inferencia real y formato/dimensiones; no acredita calidad artística','at'=>$r['at'],'detail'=>$r['detail']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$actor]);
    }
    return $r;
}

