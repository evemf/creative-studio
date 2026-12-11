<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CampaignImages.php';
require_once __DIR__.'/../src/RuntimeHealth.php';
$db=db();$c=studio_config();
echo 'Generación automática: '.(!empty($c['campaign_auto_images'])?'activada':'desactivada').PHP_EOL;
echo 'Worker: '.runtime_health_status('worker')['detail'].PHP_EOL;
echo 'Rutas propias autorizadas (configuración, no prueba de inferencia): '.implode(', ',array_keys(media_generation_routes($c))).PHP_EOL;
foreach(image_engine_catalog() as $id=>$engine){if($id==='local')continue;try{$why=image_engine_blocker($db,$c,$id);echo $id.': '.($why??'configurado y autorizado; inferencia no verificada').PHP_EOL;}catch(Throwable){echo $id.': diagnóstico no disponible'.PHP_EOL;}}
foreach(['generate','reference'] as $op){try{$r=image_engine_route($db,$c,$op,$op==='reference'?1:0);echo 'Imagen '.$op.': '.$r['label'].' / '.$r['model'].PHP_EOL;}catch(Throwable $e){echo 'Imagen '.$op.': no disponible; revisar configuración y cuota.'.PHP_EOL;}}
$q=$db->query("SELECT id,tenant_id,brand_id,results,status FROM jobs WHERE stage>=1 AND status IN ('queued','review','done','authorization') ORDER BY id DESC LIMIT 50");
foreach($q->fetchAll() as $j){
 $items=campaign_edit_items($db,(int)$j['tenant_id'],(int)$j['id'],json_decode($j['results'],true)?:[],false);
 foreach($items as $i=>$p){$video=campaign_video_type($p['type']);if($video&&!empty($p['reel_scenes']))echo '  Planos listos: '.count(array_filter($p['reel_scenes'],fn($s)=>!empty($s['resource']))).'/'.count($p['reel_scenes']).PHP_EOL;echo '#'.$j['id'].'/'.$i.' '.$p['type'].' '.($video?(!empty($p['video_id'])?'vídeo disponible':($p['video_status']??$p['creative_state']??'sin producir')):(!empty($p['image_id'])?'imagen disponible':($p['image_status']??$p['creative_state']??'sin producir'))).PHP_EOL;}
}
