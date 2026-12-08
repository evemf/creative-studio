<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/MediaGeneration.php';
try {
 $c=require __DIR__.'/../config.php';
 $r=media_generation_config($c,'image','sdxl-portrait');
 compute_require_zero_charge($r);
 $stats=media_generation_http($r,'/system_stats');
 if(!is_array($stats['devices']??null)||!$stats['devices'])throw new RuntimeException('No se detectan dispositivos');
 $info=media_generation_http($r,'/object_info/CheckpointLoaderSimple');
 $models=$info['CheckpointLoaderSimple']['input']['required']['ckpt_name'][0]??[];
 if(!in_array('sd_xl_base_1.0.safetensors',$models,true))throw new RuntimeException('Falta el checkpoint SDXL');
 echo "OK conexión, dispositivo y checkpoint SDXL. No se ha generado ninguna imagen.\n";
 foreach($stats['devices'] as $d)echo 'Dispositivo: '.preg_replace('/[\x00-\x1f\x7f]/','',(string)($d['name']??'desconocido')).PHP_EOL;
} catch(Throwable $e){fwrite(STDERR,'Motor no disponible: '.$e->getMessage().PHP_EOL);exit(1);}
