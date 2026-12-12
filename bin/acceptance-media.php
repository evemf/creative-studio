<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/MediaGeneration.php';
if(($argv[1]??'')!=='--local-only'){
 echo "PLAN: no se enviará ninguna generación. Uso: --local-only image sdxl-portrait | video wan21-t2v | video wan21-i2v --synthetic-reference\n";
 exit(0);
}
$remote=null;$tmp=null;$ref=null;
try{
 $c=studio_config();$kind=$argv[2]??'image';$route=$argv[3]??'legacy';
 $r=media_generation_config($c,$kind,$route);compute_require_zero_charge($r);
 $report=media_neural_preflight($c,$kind,$route);
 if(!$report['ready_for_test'])throw new RuntimeException('Faltan nodos o pesos. Ejecuta bin/neural-preflight.php.');
 $g=media_generation_graph($r['workflow']??[],'A blue ceramic cup on a white table, natural daylight, slow camera movement, no text',42);
 if(!empty($r['reference_image'])){
  if(!in_array('--synthetic-reference',$argv,true))throw new RuntimeException('La prueba de referencia exige --synthetic-reference; no se utiliza material de clientes.');
  $ref=tempnam(sys_get_temp_dir(),'studio-test-ref-');if(!$ref)throw new RuntimeException('Temporal no disponible');
  $im=imagecreatetruecolor(480,832);
  imagefill($im,0,0,imagecolorallocate($im,235,230,218));$blue=imagecolorallocate($im,30,95,160);
  imagefilledrectangle($im,140,330,340,540,$blue);imagefilledellipse($im,240,330,200,65,$blue);
  imageellipse($im,340,420,100,100,$blue);imagepng($im,$ref);imagedestroy($im);
  $g=reference_media_graph($g,reference_media_upload($r,$ref));
 }
 $out=media_generation_http($r,'/prompt',['prompt'=>$g]);$id=$out['prompt_id']??'';
 if(!is_string($id)||!preg_match('/^[a-zA-Z0-9-]{1,80}$/D',$id))throw new RuntimeException('Respuesta inválida; comprueba el motor antes de repetir.');
 $remote=$id;echo "Encargo real: $remote\n";
 $deadline=hrtime(true)/1e9+900;
 do{sleep(5);$h=media_generation_http($r,'/history/'.rawurlencode($remote));$result=$h[$remote]??null;}while(!$result&&hrtime(true)/1e9<$deadline);
 if(($result['status']['status_str']??'')!=='success')throw new RuntimeException('Inferencia no confirmada; no repetir automáticamente.');
 foreach($result['outputs']??[] as $o)foreach(['images','gifs','videos'] as $k)foreach($o[$k]??[] as $file){
  if(($file['type']??'')!=='output'||!is_string($file['filename']??null))continue;
  $bytes=media_generation_http($r,'/view?'.http_build_query(['filename'=>$file['filename'],'subfolder'=>$file['subfolder']??'','type'=>'output']),null,true);
  $tmp=tempnam(sys_get_temp_dir(),'studio-accept-');if(!$tmp)throw new RuntimeException('Temporal no disponible');
  try{
   if(file_put_contents($tmp,$bytes)!==strlen($bytes))throw new RuntimeException('Escritura incompleta');
   if($kind==='image'){
    $info=@getimagesize($tmp);if(!$info||!in_array($info['mime'],['image/png','image/jpeg'],true))continue;
    $detail=['width'=>$info[0],'height'=>$info[1],'mime'=>$info['mime']];
   }else{
    if(asset_type($tmp)!=='video/mp4')continue;
    require_once __DIR__.'/../src/ProductionRender.php';
    $detail=media_probe((string)($c['ffprobe_binary']??'/usr/bin/ffprobe'),$tmp);
    if($detail['codec']!=='h264'||!is_finite($detail['duration'])||$detail['duration']<1)continue;
   }
   if((isset($r['width'])&&$detail['width']!==(int)$r['width'])||(isset($r['height'])&&$detail['height']!==(int)$r['height']))throw new RuntimeException('Dimensiones distintas del workflow');
   echo json_encode(['generation_verified'=>true,'route'=>$route,'kind'=>$kind,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'media'=>$detail],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE).PHP_EOL;
   if(is_file($tmp))unlink($tmp);if(is_string($ref)&&is_file($ref))unlink($ref);
   exit(0);
  }finally{if(is_file($tmp))unlink($tmp);}
 }
 throw new RuntimeException('No hay archivo válido en la salida del motor.');
}catch(Throwable $e){fwrite(STDERR,"FAIL: ".$e->getMessage().($remote?" (encargo $remote)":"").PHP_EOL);foreach([$tmp,$ref] as $path)if(is_string($path)&&is_file($path))unlink($path);exit(1);}
finally{foreach([$tmp,$ref] as $path)if(is_string($path)&&is_file($path))unlink($path);}
