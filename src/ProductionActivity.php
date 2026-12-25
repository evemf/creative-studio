<?php
declare(strict_types=1);
require_once __DIR__.'/AudioGeneration.php';
require_once __DIR__.'/ImageEngine.php';
require_once __DIR__.'/BrandAccess.php';

/**
 * Real production activity of one tenant, read from the engine queues
 * (nothing is synthesised): image, music/effects, neural video and voice jobs,
 * plus autonomous stock selections. Costs are the reserved maximum and the
 * settled amount reported by the provider; engines are the ones that ran.
 * Each item names the team role that owns that kind of work.
 */
function production_activity(PDO $db, int $tenant, int $limit = 20, int $brand = 0, bool $activeFirst = false): array {
    $items = []; $warnings = []; $activeStatuses=['running','queued','authorization','pending','review','blocked','uncertain'];
    $add = static function (array $rows, callable $map) use (&$items) { foreach ($rows as $r) $items[] = $map($r); };
    $q = static function (string $sql) use ($db, $tenant, $limit, $brand, $activeFirst, &$warnings): array {
        try { if($activeFirst && str_contains($sql,'ORDER BY j.updated_at DESC'))$sql=str_replace('ORDER BY j.updated_at DESC',"ORDER BY CASE WHEN j.status IN ('running','queued','authorization','pending','review','blocked','uncertain') THEN 0 ELSE 1 END,j.updated_at DESC",$sql); $scope=brand_access_sql('b'); if($scope!==''){if(str_contains($sql,'FROM audit_log'))return []; $sql=str_replace('WHERE j.tenant_id=?','WHERE j.tenant_id=?'.$scope,$sql);} if($brand){if(str_contains($sql,'FROM audit_log'))return []; $sql=str_replace('WHERE j.tenant_id=?','WHERE j.tenant_id=? AND j.brand_id=?',$sql);} $args=$brand?[$tenant,$brand]:[$tenant]; $s = $db->prepare($sql.' LIMIT '.(int)$limit); $s->execute($args); return $s->fetchAll(); } catch (PDOException $e) { if($activeFirst){error_log('Production activity source: '.$e->getMessage());$warnings[]='Una fuente de producción no está disponible.';} return []; }
    };
    $label = ['queued' => 'En cola', 'running' => 'En curso', 'completed' => 'Terminado', 'done' => 'Terminado', 'failed' => 'Error', 'authorization' => 'Por aprobar', 'uncertain' => 'Pendiente de conciliar', 'cancelled' => 'Cancelado'];
    $add($q("SELECT j.id,j.operation,j.engine,j.model,j.status,j.error,j.units_est,j.result_resource_id,j.updated_at,b.name brand,j.brand_id FROM image_jobs j JOIN brands b ON b.id=j.brand_id AND b.tenant_id=j.tenant_id WHERE j.tenant_id=? ORDER BY j.updated_at DESC"),
        fn($r) => ['kind' => 'image', 'role' => 'creative', 'id' => 'img'.$r['id'], 'title' => (IMAGE_OPERATIONS[$r['operation']] ?? $r['operation']), 'engine' => $r['engine'], 'model' => $r['model'], 'status' => $r['status'], 'status_label' => $label[$r['status']] ?? $r['status'],
            'error' => $r['error'] ?: null, 'units' => (int)$r['units_est'], 'unit' => $r['engine'] === 'cloudflare' ? 'neuronas (cuota gratuita)' : null, 'cost_micros' => 0, 'estimated_micros' => 0, 'resource' => $r['result_resource_id'] ? (int)$r['result_resource_id'] : null, 'brand' => $r['brand'], 'brand_id'=>(int)$r['brand_id'], 'updated_at' => $r['updated_at']]);
    $add($q("SELECT j.id,j.engine,j.seconds,j.status,j.error,j.estimated_micros,j.cost_micros,j.result_resource_id,j.updated_at,b.name brand,j.brand_id FROM audio_jobs j JOIN brands b ON b.id=j.brand_id AND b.tenant_id=j.tenant_id WHERE j.tenant_id=? ORDER BY j.updated_at DESC"),
        fn($r) => ['kind' => $r['engine'] === 'music' ? 'music' : 'sfx', 'role' => 'media', 'id' => 'aud'.$r['id'], 'title' => ($r['engine'] === 'music' ? 'Música original ' : 'Efecto de sonido ').rtrim(rtrim((string)$r['seconds'], '0'), '.').' s', 'engine' => 'RunPod', 'model' => AUDIO_ENGINES[$r['engine']]['model'] ?? $r['engine'],
            'status' => $r['status'], 'status_label' => $label[$r['status']] ?? $r['status'], 'error' => $r['error'] ?: null, 'estimated_micros' => $r['estimated_micros'] === null ? null : (int)$r['estimated_micros'], 'cost_micros' => $r['cost_micros'] === null ? null : (int)$r['cost_micros'],
            'resource' => $r['result_resource_id'] ? (int)$r['result_resource_id'] : null, 'brand' => $r['brand'], 'brand_id'=>(int)$r['brand_id'], 'updated_at' => $r['updated_at']]);
    $add($q("SELECT j.id,j.preset,j.status,j.error,j.estimated_micros,j.cost_micros,j.result_resource_id,j.updated_at,b.name brand,j.brand_id FROM neural_jobs j JOIN brands b ON b.id=j.brand_id AND b.tenant_id=j.tenant_id WHERE j.tenant_id=? ORDER BY j.updated_at DESC"),
        fn($r) => ['kind' => 'video', 'role' => 'media', 'id' => 'vid'.$r['id'], 'title' => 'Vídeo neuronal ('.$r['preset'].')', 'engine' => 'RunPod · ComfyUI', 'model' => 'Wan 2.2 TI2V 5B', 'status' => $r['status'], 'status_label' => $label[$r['status']] ?? $r['status'],
            'error' => $r['error'] ?: null, 'estimated_micros' => $r['estimated_micros'] === null ? null : (int)$r['estimated_micros'], 'cost_micros' => $r['cost_micros'] === null ? null : (int)$r['cost_micros'], 'resource' => $r['result_resource_id'] ? (int)$r['result_resource_id'] : null, 'brand' => $r['brand'], 'brand_id'=>(int)$r['brand_id'], 'updated_at' => $r['updated_at']]);
    $add($q("SELECT j.id,j.engine,j.voice,j.language,j.status,j.error,j.estimated_micros,j.cost_micros,j.updated_at,b.name brand,j.brand_id FROM voice_jobs j JOIN brands b ON b.id=j.brand_id AND b.tenant_id=j.tenant_id WHERE j.tenant_id=? ORDER BY j.updated_at DESC"),
        fn($r) => ['kind' => 'voice', 'role' => 'voice', 'id' => 'voz'.$r['id'], 'title' => 'Locución '.$r['language'].($r['voice'] ? ' · '.$r['voice'] : ''), 'engine' => 'RunPod', 'model' => $r['engine'] === 'kokoro' ? 'Kokoro-82M' : 'Chatterbox Multilingual',
            'status' => $r['status'], 'status_label' => $label[$r['status']] ?? $r['status'], 'error' => $r['error'] ?: null, 'estimated_micros' => $r['estimated_micros'] === null ? null : (int)$r['estimated_micros'], 'cost_micros' => $r['cost_micros'] === null ? null : (int)$r['cost_micros'],
            'resource' => null, 'brand' => $r['brand'], 'brand_id'=>(int)$r['brand_id'], 'updated_at' => $r['updated_at']]);
    $add($q("SELECT id,action,target,detail,created_at FROM audit_log WHERE tenant_id=? AND action IN ('stock.auto_selected','starter.adapted','starter.imported') ORDER BY id DESC"),
        function ($r) {
            $d = json_decode((string)$r['detail'], true) ?: [];
            return ['kind' => 'selection', 'role' => 'creative', 'id' => 'log'.$r['id'], 'title' => match ($r['action']) { 'stock.auto_selected' => 'Recurso con licencia abierta seleccionado ('.($d['provider'] ?? '').', puntuación '.($d['score'] ?? '—').')', 'starter.adapted' => 'Propuesta inicial adaptada a la marca', default => 'Recurso de la biblioteca inicial incorporado' },
                'engine' => 'Studio', 'model' => $r['action'] === 'stock.auto_selected' ? VISION_CF_MODEL_LABEL : '', 'status' => 'done', 'status_label' => 'Terminado', 'error' => null, 'estimated_micros' => 0, 'cost_micros' => 0,
                'resource' => preg_match('/^resource:(\d+)$/', (string)$r['target'], $m) ? (int)$m[1] : null, 'brand' => null, 'updated_at' => $r['created_at']];
        });
    usort($items, fn($a, $b) => ($activeFirst ? ((int)in_array($b['status'],$activeStatuses,true)<=>(int)in_array($a['status'],$activeStatuses,true)) : 0) ?: strcmp((string)$b['updated_at'], (string)$a['updated_at']));
    $items = array_slice($items, 0, $limit);
    $spent = 0; $reserved = 0;
    foreach ($items as $i) { if (in_array($i['status'], ['completed', 'done'], true)) $spent += (int)($i['cost_micros'] ?? 0); elseif (in_array($i['status'], ['running', 'queued'], true)) $reserved += (int)($i['estimated_micros'] ?? 0); }
    return ['items' => $items, 'spent_micros' => $spent, 'reserved_micros' => $reserved, 'warnings'=>array_values(array_unique($warnings))];
}
const VISION_CF_MODEL_LABEL = 'Mistral Small 3.1 (visión)';
