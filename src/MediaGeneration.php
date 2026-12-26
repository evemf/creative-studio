<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/ReferenceMedia.php';
require_once __DIR__.'/ComputeSafety.php';
require_once __DIR__.'/OpenImageRoutes.php';
require_once __DIR__.'/CreativeRouting.php';
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/NeuralQuality.php';
/** Validate a configured neural workflow against the actual ComfyUI node catalog.
 * Read-only; never queues a generation. Model files still require a real acceptance run.
 */
function media_neural_catalog_check(array $graph,array $catalog):array {
 $missing=[];$models=[];$unknown=[];
 $loaders=['CheckpointLoaderSimple'=>['ckpt_name'],'UNETLoader'=>['unet_name'],'CLIPLoader'=>['clip_name'],'VAELoader'=>['vae_name'],'CLIPVisionLoader'=>['clip_name'],'DualCLIPLoader'=>['clip_name1','clip_name2'],'UpscaleModelLoader'=>['model_name']];
 foreach($graph as $node){
  $class=$node['class_type']??null;
  if(!is_string($class)||!isset($catalog[$class])){$missing[]=is_string($class)?$class:'class_type ausente';continue;}
  foreach($loaders[$class]??[] as $key){
   $value=$node['inputs'][$key]??null;
   $spec=$catalog[$class]['input']['required'][$key]??$catalog[$class]['input']['optional'][$key]??[];
   $options=$spec[0]??null;
   if($options==='COMBO')$options=$spec[1]['options']??null;
   if(is_array($options)&&array_is_list($options)){
    if(!is_string($value)||!in_array($value,$options,true))$models[]=$class.': '.(is_string($value)?$value:$key);
   }else $unknown[]=$class.': '.$key;
  }
 }
 return ['missing_nodes'=>array_values(array_unique($missing)),'missing_models'=>array_values(array_unique($models)),'unverified_model_inputs'=>array_values(array_unique($unknown))];
}
function media_neural_preflight(array $config,string $kind,string $route,?callable $fetch=null):array {
 $r=media_generation_config($config,$kind,$route);
 compute_require_zero_charge($r);
 $graph=media_generation_graph($r['workflow']??[],'Neural engine acceptance sample',1);
 $fetch??=static fn(string $path)=>media_generation_http($r,$path);
 $catalog=[];
 // Query only required node classes; avoid downloading enormous full catalogs.
 foreach(array_unique(array_column($graph,'class_type')) as $class){
  if(!is_string($class)||!preg_match('/^[A-Za-z0-9_]{1,120}$/D',$class))throw new RuntimeException('Nombre de nodo inválido');
  $info=$fetch('/object_info/'.rawurlencode($class));
  if(is_array($info)&&isset($info[$class]))$catalog[$class]=$info[$class];
 }
 $check=media_neural_catalog_check($graph,$catalog);
 return ['ready_for_test'=>!$check['missing_nodes']&&!$check['missing_models']&&!$check['unverified_model_inputs'],'route'=>$route,'kind'=>$kind,'generation_verified'=>false,'output'=>['width'=>$r['width']??null,'height'=>$r['height']??null,'frames'=>$r['frames']??null,'fps'=>$r['fps']??null],'reference_supported'=>!empty($r['reference_image'])]+$check;
}

function media_generation_config(array $c,string $kind,string $route="legacy"):array {
 $c=studio_open_image_config($c);
 if(!in_array($kind,['image','video'],true))throw new InvalidArgumentException('Formato inválido');
 $r=$route==='legacy'?($c['media_generation'][$kind]??[]):($c['media_routes'][$route]??[]);
 if($route!=='legacy'&&($r['kind']??'')!==$kind)throw new RuntimeException('Ruta incompatible');
 if(empty($r['enabled'])||($r['cost_class']??'')!=='self_hosted'||empty($r['operator_confirmed'])||empty($r['commercial_license_confirmed']))throw new RuntimeException('Motor propio no autorizado o licencia pendiente');
 $url=rtrim((string)($r['url']??''),'/');
 if(!preg_match('~^https?://(?:localhost|127\.0\.0\.1)(?::[0-9]{1,5})?$~D',$url)){
  if(!preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$~D',$url)||empty($r['remote_authorized'])||!is_string($r['gateway_token']??null)||!preg_match('/^[A-Za-z0-9._~-]{32,256}$/D',$r['gateway_token']))throw new RuntimeException('Gateway remoto HTTPS no autorizado');
 }
 if(($r['workflow_builder']??'')==='wan_i2v'){
  if($kind!=='video')throw new RuntimeException('Wan I2V requiere una ruta de vídeo');
  require_once __DIR__.'/NeuralVideoWorkflow.php';
  $m=$r['models']??[];
  // Single-stage Wan 2.1 I2V weights; not the dual-stage Wan 2.2 architecture.
  $g=NeuralVideoWorkflow::wan((string)($m['unet']??''),(string)($m['encoder']??''),(string)($m['vae']??''),(int)($r['width']??480),(int)($r['height']??832),(int)($r['frames']??81),(int)($r['fps']??16));
  $vision=(string)($m['clip_vision']??'');
  if(!preg_match('/^[A-Za-z0-9_.-]+\\.safetensors$/D',$vision))throw new InvalidArgumentException('Modelo CLIP Vision requerido');
  $g['12']=['class_type'=>'LoadImage','inputs'=>['image'=>'__REFERENCE_IMAGE__']];
  $g['13']=['class_type'=>'CLIPVisionLoader','inputs'=>['clip_name'=>$vision]];
  $dims=$g['6']['inputs'];
  // Use one deliberate crop for both conditioning inputs, so subject framing stays aligned.
  $g['15']=['class_type'=>'ImageScale','inputs'=>['image'=>['12',0],'upscale_method'=>'lanczos','width'=>$dims['width'],'height'=>$dims['height'],'crop'=>'center']];
  $g['14']=['class_type'=>'CLIPVisionEncode','inputs'=>['clip_vision'=>['13',0],'image'=>['15',0],'crop'=>'center']];
  $g['6']=['class_type'=>'WanImageToVideo','inputs'=>['positive'=>['4',0],'negative'=>['5',0],'vae'=>['3',0],'width'=>$dims['width'],'height'=>$dims['height'],'length'=>$dims['length'],'batch_size'=>1,'start_image'=>['15',0],'clip_vision_output'=>['14',0]]];
  $g['8']['inputs']['positive']=['6',0];
  $g['8']['inputs']['negative']=['6',1];
  $g['8']['inputs']['latent_image']=['6',2];
  $r['workflow']=$g;
  $r['reference_image']=true;
 }
 if(($r['workflow_builder']??'')==='wan_t2v'){
  if($kind!=='video')throw new RuntimeException('Wan requiere una ruta de vídeo');
  require_once __DIR__.'/NeuralVideoWorkflow.php';
  $m=$r['models']??[];
  $r['workflow']=NeuralVideoWorkflow::wan((string)($m['unet']??''),(string)($m['encoder']??''),(string)($m['vae']??''),(int)($r['width']??480),(int)($r['height']??832),(int)($r['frames']??81),(int)($r['fps']??16));
 }
 if(in_array($r['workflow_builder']??'',['wan22_t2v','wan22_i2v'],true)){
  if($kind!=='video')throw new RuntimeException('Wan 2.2 requiere una ruta de vídeo');
  require_once __DIR__.'/NeuralVideoWorkflow.php';
  $ref=$r['workflow_builder']==='wan22_i2v';
  $r['workflow']=NeuralVideoWorkflow::wan22($r['models']??[],(int)($r['width']??704),(int)($r['height']??1280),(int)($r['frames']??121),(int)($r['fps']??24),(int)($r['steps']??30),$ref);
  $r['reference_image']=$ref;
 }
 if(in_array($r['workflow_builder']??'',['wan22_a14b_i2v','wan22_a14b_t2v'],true)){
  if($kind!=='video')throw new RuntimeException('Wan A14B requiere vídeo');
  require_once __DIR__.'/NeuralVideoWorkflow.php';
  $ref=$r['workflow_builder']==='wan22_a14b_i2v';
  $r['workflow']=NeuralVideoWorkflow::wan22A14B($r['models']??[],(int)($r['width']??720),(int)($r['height']??1280),(int)($r['frames']??81),(int)($r['fps']??16),(int)($r['steps']??30),$ref);
  $r['reference_image']=$ref;
 }
 if(($r['workflow_builder']??'')==='wan_vace'){
  if($kind!=='video'||empty($r['mask_conditioned']))throw new RuntimeException('Ruta VACE no válida');
  require_once __DIR__.'/NeuralVideoWorkflow.php';
  $r['workflow']=NeuralVideoWorkflow::vace($r['models']??[],(int)$r['width'],(int)$r['height'],(int)($r['frames']??49),(int)($r['fps']??16));
  $r['reference_image']=true;
 }
 if(($r['workflow_builder']??'')==='flux_schnell'){
  if($kind!=='image')throw new RuntimeException('FLUX requiere una ruta de imagen');
  require_once __DIR__.'/NeuralImageWorkflow.php';
  $r['workflow']=NeuralImageWorkflow::fluxSchnell($r['models']??[],(int)($r['width']??1024),(int)($r['height']??1024));
  $r['reference_image']=false;
 }
 if(($r['workflow_builder']??'')==='qwen_edit_2511'){
  if($kind!=='image')throw new RuntimeException('Qwen requiere imagen');
  require_once __DIR__.'/NeuralImageWorkflow.php';
  $r['workflow']=NeuralImageWorkflow::qwenEdit($r['models']??[],(int)($r['steps']??40));
  $r['reference_image']=true;
 }
 $r['url']=$url;return $r;
}
function media_generation_routes(array $c):array {
 $c=studio_open_image_config($c);
 $out=[];foreach(['image','video'] as $kind){try{$r=media_generation_config($c,$kind);compute_require_zero_charge($r);$out[$kind.':legacy']=['label'=>$r['label']??'Motor propio','kind'=>$kind,'authorized'=>true,'available'=>true,'cost_class'=>'self_hosted','reference'=>!empty($r['reference_image'])];}catch(Throwable $e){}}
 foreach($c['media_routes']??[] as $id=>$r){if(!empty($r['mask_conditioned']))continue;if(!preg_match('/^[a-z0-9_-]{1,48}$/D',(string)$id)||$id==='legacy')continue;try{$kind=$r['kind']??'';$r=media_generation_config($c,$kind,$id);compute_require_zero_charge($r);$out[$kind.':'.$id]=['label'=>$r['label']??$id,'kind'=>$kind,'authorized'=>true,'available'=>true,'cost_class'=>'self_hosted','reference'=>!empty($r['reference_image']),'quality'=>$r['quality_score']??50,'speed'=>$r['speed_score']??50];}catch(Throwable $e){}}
 return $out;
}
/** Pick the best explicitly authorized owned image workflow for the actual output aspect ratio.
 * Routes with unknown dimensions are eligible but cannot beat an equally capable measured match. */
function media_owned_image_route(array $config,int $width,int $height,string $profile='quality'):?string {
 if($width<1||$height<1||!in_array($profile,['quality','balanced','economy'],true))throw new InvalidArgumentException('Perfil de imagen no válido');
 $scores=[];
 foreach(media_generation_routes($config) as $key=>$info){
  if($info['kind']!=='image'||!empty($info['reference']))continue;
  $id=substr($key,6);
  try{$r=media_generation_config($config,'image',$id);compute_require_zero_charge($r);}catch(Throwable){continue;}
  $w=(int)($r['width']??0);$h=(int)($r['height']??0);
  $crop=$w>0&&$h>0?abs(log(($w/$h)/($width/$height))):0.7;
  $detail=$w>0&&$h>0?max(0,log(max(1,($width*$height)/($w*$h)))):0.7;
  $q=max(0,min(100,(int)($info['quality']??50)));$s=max(0,min(100,(int)($info['speed']??50)));
  $scores[$id]=match($profile){'quality'=>3*$q+$s,'economy'=>$q+2*$s,default=>2*$q+$s}-100*$crop-($profile==='quality'?35:15)*$detail;
 }
 if(!$scores)return null;ksort($scores);arsort($scores,SORT_NUMERIC);return (string)array_key_first($scores);
}
function media_owned_job(PDO $db,int $tenant,int $brand,int $id,string $kind):?array {
 $s=$db->prepare('SELECT id,status,resource_id,engine_route,created_at,updated_at FROM media_generation WHERE tenant_id=? AND brand_id=? AND id=? AND kind=?');
 $s->execute([$tenant,$brand,$id,$kind]);$r=$s->fetch();
 return $r?['id'=>(int)$r['id'],'status'=>$r['status'],'resource'=>$r['resource_id']?(int)$r['resource_id']:null,'engine'=>$r['engine_route'],'model'=>$r['engine_route'],'error'=>in_array($r['status'],['failed','uncertain'],true)?'El motor propio no completó la generación':null]:null;
}
function media_generation_graph(array $graph,string $prompt,int $seed):array {
 if($seed<0||$seed>2147483647)throw new InvalidArgumentException('Semilla neuronal no válida');
 if(!preg_match('//u',$prompt)||strlen(trim($prompt))<3||strlen($prompt)>4000)throw new InvalidArgumentException('Describe el contenido (3–4000 bytes)');
 $count=0;foreach($graph as &$node){if(!is_array($node)||!is_array($node['inputs']??null))throw new InvalidArgumentException('Workflow API inválido');foreach($node['inputs'] as &$v){if($v==='__PROMPT__'){$v=$prompt;$count++;}elseif($v==='__SEED__')$v=$seed;}unset($v);}unset($node);
 if(!$count)throw new InvalidArgumentException('Workflow sin entrada __PROMPT__');return $graph;
}
function media_gateway_headers(array $r):array {return empty($r['gateway_token'])?[]:['Authorization: Bearer '.$r['gateway_token']];}
function media_generation_http(array $r,string $path,?array $body=null,bool $binary=false):mixed {
 $ch=curl_init($r['url'].$path);$data='';$limit=$binary?52428800:2097152;
 curl_setopt_array($ch,[CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>30,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$data,$limit){if(strlen($data)+strlen($chunk)>$limit)return 0;$data.=$chunk;return strlen($chunk);}]);
 curl_setopt($ch,CURLOPT_HTTPHEADER,media_gateway_headers($r));
 if($body!==null)curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>array_merge(media_gateway_headers($r),['Content-Type: application/json']),CURLOPT_POSTFIELDS=>json_encode($body,JSON_THROW_ON_ERROR)]);
 $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);if(!$ok||$status!==200)throw new RuntimeException('Motor multimedia no disponible');return $binary?$data:json_decode($data,true,512,JSON_THROW_ON_ERROR);
}
function media_generation_enqueue(PDO $db,int $tenant,int $brand,string $kind,string $prompt,array $c,string $route="legacy",?int $reference=null,bool $withinTransaction=false):int {
 $r=media_generation_config($c,$kind,$route);compute_require_zero_charge($r);if($reference!==null){if(empty($r['reference_image']))throw new RuntimeException('Modelo sin soporte de referencia');reference_media_path($db,$tenant,$brand,$reference);reference_media_graph($r['workflow']??[],'studio-'.str_repeat('a',32).'.png');}elseif(!empty($r['reference_image']))throw new RuntimeException('Selecciona una imagen de referencia');if(strlen(trim($prompt))<3||strlen($prompt)>4000)throw new InvalidArgumentException('Describe el contenido (3–4000 bytes)');
 media_generation_graph($r['workflow']??[],$prompt,1);
 if($withinTransaction&&!$db->inTransaction())throw new LogicException('Transaction required');if(!$withinTransaction)$db->beginTransaction();try{$s=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new RuntimeException('Cliente no disponible');$s=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=?');$s->execute([$brand,$tenant]);if(!$s->fetchColumn())throw new RuntimeException('Marca no disponible');$s=$db->prepare("SELECT COUNT(*) FROM media_generation WHERE tenant_id=? AND (status IN ('queued','submitting','running') OR created_at>UTC_TIMESTAMP()-INTERVAL 1 DAY)");$s->execute([$tenant]);if($s->fetchColumn()>=10)throw new RuntimeException('Límite de 10 encargos diarios o activos');$db->prepare('INSERT INTO media_generation(tenant_id,brand_id,kind,prompt,engine_route,reference_resource_id) VALUES(?,?,?,?,?,?)')->execute([$tenant,$brand,$kind,$prompt,$route,$reference]);$id=(int)$db->lastInsertId();if(!$withinTransaction)$db->commit();return $id;}catch(Throwable $e){if(!$withinTransaction&&$db->inTransaction())$db->rollBack();throw $e;}
}
function media_generation_work(PDO $db,array $c,bool $campaignOnly=false,bool $proposalOnly=false):void {
 if(!$db->query("SELECT GET_LOCK('studio_media_generation',0)")->fetchColumn())return;
 try{$db->exec("UPDATE media_generation SET status='uncertain' WHERE status='submitting' AND updated_at<UTC_TIMESTAMP()-INTERVAL 5 MINUTE");$scope=$campaignOnly?" AND EXISTS (SELECT 1 FROM campaign_art_edits a JOIN jobs c ON c.id=a.job_id AND c.tenant_id=a.tenant_id AND c.brand_id=j.brand_id WHERE a.tenant_id=j.tenant_id AND (JSON_UNQUOTE(JSON_EXTRACT(a.document,'$.media_job_id'))=CAST(j.id AS CHAR) OR JSON_UNQUOTE(JSON_EXTRACT(a.document,'$.video_media_job_id'))=CAST(j.id AS CHAR) OR JSON_CONTAINS(JSON_EXTRACT(a.document,'$.reel_scenes'),JSON_OBJECT('video_job_id',j.id)) OR JSON_CONTAINS(JSON_EXTRACT(a.document,'$.reel_scenes'),JSON_OBJECT('owned_image_job_id',j.id))))":'';if($proposalOnly)$scope.=" AND EXISTS (SELECT 1 FROM production_items i JOIN auto_proposal_batches a ON a.order_id=i.order_id AND a.tenant_id=i.tenant_id AND a.brand_id=i.brand_id AND a.status='dispatched' WHERE i.tenant_id=j.tenant_id AND i.brand_id=j.brand_id AND (i.owned_image_job_id=j.id OR i.video_job_id=j.id))";$j=$db->query("SELECT j.* FROM media_generation j JOIN tenants t ON t.id=j.tenant_id AND t.active=1 WHERE j.engine_route<>'runway-gen45' AND j.status IN ('queued','running')$scope ORDER BY j.updated_at,j.id LIMIT 1")->fetch();if(!$j)return;$id=(int)$j['id'];try{$r=media_generation_config($c,$j['kind'],$j['engine_route']??'legacy');}catch(Throwable $e){$db->prepare("UPDATE media_generation SET status='failed' WHERE id=? AND status='queued'")->execute([$id]);$db->prepare('UPDATE media_generation SET updated_at=UTC_TIMESTAMP() WHERE id=?')->execute([$id]);return;}
 if($j['status']==='queued'){try{compute_require_zero_charge($r);$seed=$j['generation_seed']!==null?(int)$j['generation_seed']:random_int(1,2147483647);$graph=media_generation_graph($r['workflow']??[],$j['prompt'],$seed);$workflowHash=hash('sha256',json_encode($r['workflow']??[],JSON_THROW_ON_ERROR));$db->prepare('UPDATE media_generation SET generation_seed=?,workflow_sha256=? WHERE id=?')->execute([$seed,$workflowHash,$id]);if(!empty($j['reference_resource_id'])){if(empty($r['reference_image']))throw new RuntimeException('Ruta modificada');$path=reference_media_path($db,(int)$j['tenant_id'],(int)$j['brand_id'],(int)$j['reference_resource_id']);$graph=reference_media_graph($graph,reference_media_upload($r,$path));}}catch(Throwable $e){$db->prepare("UPDATE media_generation SET status='failed' WHERE id=?")->execute([$id]);return;}$db->prepare("UPDATE media_generation SET status='submitting' WHERE id=?")->execute([$id]);try{$out=media_generation_http($r,'/prompt',['prompt'=>$graph]);$remote=$out['prompt_id']??'';if(!is_string($remote)||!preg_match('/^[a-zA-Z0-9-]{1,80}$/D',$remote))throw new RuntimeException('Respuesta inválida');$db->prepare("UPDATE media_generation SET status='running',remote_id=? WHERE id=?")->execute([$remote,$id]);}catch(Throwable $e){$db->prepare("UPDATE media_generation SET status='uncertain' WHERE id=?")->execute([$id]);throw $e;}return;}
 $db->prepare('UPDATE media_generation SET updated_at=UTC_TIMESTAMP() WHERE id=?')->execute([$id]);$history=media_generation_http($r,'/history/'.rawurlencode($j['remote_id']));$result=$history[$j['remote_id']]??null;if(!$result){if(strtotime($j['created_at'].' UTC')<time()-86400){$db->prepare("UPDATE media_generation SET status='uncertain' WHERE id=?")->execute([$id]);return;}$db->prepare('UPDATE media_generation SET updated_at=UTC_TIMESTAMP() WHERE id=?')->execute([$id]);return;}if(($result['status']['status_str']??'')!=='success'){$db->prepare("UPDATE media_generation SET status='failed' WHERE id=?")->execute([$id]);return;}
 $file=null;foreach($result['outputs']??[] as $o)foreach(['images','gifs','videos'] as $k)foreach($o[$k]??[] as $f){if(($f['type']??'')==='output'&&preg_match($j['kind']==='image'?'/\.(png|jpe?g)$/i':'/\.mp4$/i',$f['filename']??'')){$file=$f;break 3;}}
 if(!$file){$db->prepare("UPDATE media_generation SET status='failed' WHERE id=?")->execute([$id]);return;}
 $bytes=media_generation_http($r,'/view?'.http_build_query(['filename'=>$file['filename'],'subfolder'=>$file['subfolder']??'','type'=>'output']),null,true);if($j['kind']==='image'){ $info=@getimagesizefromstring($bytes);if(!$info||!in_array($info['mime'],['image/png','image/jpeg'],true)||$info[0]<1||$info[1]<1||$info[0]*$info[1]>40000000){$db->prepare("UPDATE media_generation SET status='failed' WHERE id=?")->execute([$id]);return;} }asset_require_space(strlen($bytes));$root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible');$name=bin2hex(random_bytes(24));$path=$root.'/'.$name;if(file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes)||!chmod($path,0600)){@unlink($path);throw new RuntimeException('Escritura incompleta');}
 try{$mime=asset_type($path);if(!str_starts_with($mime,$j['kind'].'/'))throw new RuntimeException('Formato incorrecto');$quality=neural_quality_inspect($c,$path,$j['kind'],$j['kind']==='video'?array_replace($r,['camera_motion_check'=>true]):$r);$db->beginTransaction();$s=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$s->execute([$j['tenant_id']]);if(!$s->fetchColumn())throw new RuntimeException('Cliente inactivo');$s=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=?');$s->execute([$j['brand_id'],$j['tenant_id']]);if(!$s->fetchColumn())throw new RuntimeException('Marca no disponible');$db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$j['tenant_id'],$j['brand_id'],$name,'IA-'.$id.($mime==='image/png'?'.png':($mime==='image/jpeg'?'.jpg':'.mp4')),$mime,strlen($bytes),json_encode(['origin'=>'media_generation:'.$id,'generated'=>true,'engine'=>'ComfyUI','route'=>$j['engine_route'],'seed'=>$j['generation_seed']!==null?(int)$j['generation_seed']:null,'workflow_sha256'=>$j['workflow_sha256']??null,'neural_quality'=>$quality,'reference_resource_id'=>$j['reference_resource_id']??null,'rights_review_required'=>true],JSON_THROW_ON_ERROR)]);$resource=$db->lastInsertId();$db->prepare("UPDATE media_generation SET status='completed',resource_id=? WHERE id=?")->execute([$resource,$id]);$db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();@unlink($path);$db->prepare("UPDATE media_generation SET status='failed' WHERE id=?")->execute([$id]);throw $e;}
 }finally{$db->query("SELECT RELEASE_LOCK('studio_media_generation')");}
}
