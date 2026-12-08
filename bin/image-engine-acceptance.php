<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/MediaGeneration.php';
try {
 if(($argv[1]??'')!=='--generate')throw new RuntimeException('Uso: php bin/image-engine-acceptance.php --generate (solo hardware propio autorizado)');
 $c=require __DIR__.'/../config.php';$r=media_generation_config($c,'image','sdxl-portrait');compute_require_zero_charge($r);
 $graph=media_generation_graph($r['workflow'],'Editorial photograph of a ceramic cup on a wooden table, natural daylight, no text',12345);
 $response=media_generation_http($r,'/prompt',['prompt'=>$graph]);$id=$response['prompt_id']??'';
 if(!is_string($id)||!preg_match('/^[a-zA-Z0-9-]{1,80}$/D',$id))throw new RuntimeException('Respuesta inválida');
 echo "Encargo remoto: $id\n";
 $deadline=time()+600;
 do {sleep(5);$history=media_generation_http($r,'/history/'.rawurlencode($id));$result=$history[$id]??null;}while(!$result&&time()<$deadline);
 if(($result['status']['status_str']??'')!=='success')throw new RuntimeException('Inferencia no completada; comprobar encargo remoto antes de repetir');
 foreach($result['outputs']??[] as $o)foreach($o['images']??[] as $f){
 if(($f['type']??'')!=='output')continue;
 $bytes=media_generation_http($r,'/view?'.http_build_query(['filename'=>$f['filename'],'subfolder'=>$f['subfolder']??'','type'=>'output']),null,true);
 $info=getimagesizefromstring($bytes);if(!$info||$info[0]!==832||$info[1]!==1216||$info['mime']!=='image/png')throw new RuntimeException('Imagen inválida');
 echo 'PASS inferencia SDXL real, PNG 832x1216, SHA256 '.hash('sha256',$bytes).PHP_EOL;exit(0);
 }
 throw new RuntimeException('No hay imagen de salida');
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
