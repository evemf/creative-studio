<?php
declare(strict_types=1);
// Diagnostics only: no submission, cancellation or GPU start.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';
$db=db();$cfg=studio_config();
echo "Configuración: ".studio_config_path().PHP_EOL;
echo "Imágenes automáticas: ".(!empty($cfg['campaign_auto_images'])?'activadas':'desactivadas').PHP_EOL;
echo "Solo generación gratuita: ".(studio_free_only($cfg)?'sí':'no (requiere autorización)').PHP_EOL;
$key=service_key($db,$cfg,'runpod');
echo "Clave RunPod: ".($key!==''?'configurada':'ausente').PHP_EOL;
$rows=$db->query("SELECT id,capability,model,endpoint_ref FROM ai_models WHERE kind='gpu' AND enabled=1 ORDER BY id")->fetchAll();
foreach($rows as $r){
 echo 'Motor #'.$r['id'].' '.$r['capability'].' · '.$r['model'].': ';
 if($key===''){echo "sin clave\n";continue;}
 try{$response=(new RunPod($key))->health((string)$r['endpoint_ref']);$status=(int)$response['status'];echo 'HTTP '.$status.' '.match($status){200=>'endpoint accesible (no garantiza que pueda generar)',401,403=>'credenciales o permisos rechazados',404=>'endpoint no encontrado o no accesible',0=>'sin conexión',default=>'respuesta no válida'}."\n";}catch(Throwable){echo "no se pudo consultar\n";}
}
if(!$rows)echo "No hay endpoints GPU activos.\n";
foreach(['neural_jobs','voice_jobs','audio_jobs','image_jobs'] as $table){echo $table.': ';foreach($db->query("SELECT status,COUNT(*) n FROM $table GROUP BY status") as $r)echo $r['status'].'='.$r['n'].' ';echo PHP_EOL;}
