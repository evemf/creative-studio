<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../src/core.php';
$mode=$argv[1]??'status';
if(!in_array($mode,['on','off','status'],true)){fwrite(STDERR,"Uso: php bin/campaign-images.php [on|off|status]\n");exit(1);}
try {
 $path=studio_config_path();
 if(!is_file($path))throw new RuntimeException('No se encuentra la configuración activa: '.$path);
 $file=studio_campaign_settings_path();
 if($mode!=='status'){
  $tmp=tempnam(dirname($file),'.campaign-images.json.');
  if($tmp===false)throw new RuntimeException('No se puede escribir en el directorio privado');
  try {
   if(!chmod($tmp,0640)||file_put_contents($tmp,json_encode(['campaign_auto_images'=>$mode==='on'],JSON_THROW_ON_ERROR).PHP_EOL)===false)throw new RuntimeException('No se pudo guardar');
   $group=filegroup(dirname($file)); if($group!==false && filegroup($tmp)!==$group && !chgrp($tmp,$group))throw new RuntimeException('No se pudo conservar el grupo de lectura');
   if(!rename($tmp,$file))throw new RuntimeException('No se pudo activar la configuración');
  } finally {if(is_file($tmp))unlink($tmp);}
 }
 $c=studio_config();
 echo 'Imágenes automáticas: '.(!empty($c['campaign_auto_images'])?'ACTIVADAS':'DESACTIVADAS').PHP_EOL;
 echo 'No se han solicitado imágenes ni contratado servicios. Se mantienen los controles de coste existentes. Requiere motor y worker operativos.'.PHP_EOL;
} catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
