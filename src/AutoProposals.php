<?php
declare(strict_types=1);
require_once __DIR__.'/DirectProduction.php';
require_once __DIR__.'/AutoStock.php';
require_once __DIR__.'/ProposalFeed.php';
require_once __DIR__.'/ProposalContext.php';

const AUTO_PROPOSAL_CHANNELS=['instagram','facebook','tiktok','linkedin'];
/** Queue an editorial batch, not a publication or paid GPU authorization. */
function auto_proposal_enqueue(PDO $db,int $tenant,int $brand,int $user,string $platform,string $topic,string $mode='auto',bool $shared=false):int {
 if(!in_array($platform,AUTO_PROPOSAL_CHANNELS,true)||!isset(AUTO_STOCK_TOPICS[$topic])||!in_array($mode,['auto','neural'],true))throw new InvalidArgumentException('Canal, tema o modo no válido');
 $q=$db->prepare('SELECT u.tenant_id,u.role,u.platform_admin FROM users u JOIN tenants t ON t.id=u.tenant_id WHERE u.id=? AND u.active=1 AND t.active=1');$q->execute([$user]);$actor=$q->fetch();
 if(!$actor||($shared&&!$actor['platform_admin'])||(!$actor['platform_admin']&&((int)$actor['tenant_id']!==$tenant||(ROLES[$actor['role']]??0)<ROLES['editor'])))throw new InvalidArgumentException('No autorizado');
 $q=$db->prepare('SELECT b.id,b.name,b.context FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?');$q->execute([$brand,$tenant]);$brandRow=$q->fetch(PDO::FETCH_ASSOC);if(!$brandRow||workspace_is_catalogue($brandRow)!==$shared)throw new InvalidArgumentException('Marca no disponible para este tipo de encargo');
 // Same channel and workspace: at most one batch per UTC day. Shared assets must be original generations.
 if($shared)$mode='neural';
 $q=$db->prepare("INSERT INTO auto_proposal_batches(tenant_id,brand_id,user_id,day_key,platform,topic,mode,shared) VALUES(?,?,?,UTC_DATE(),?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)");
 $q->execute([$tenant,$brand,$user,$platform,$topic,$mode,(int)$shared]);return (int)$db->lastInsertId();
}
/** Internal generic catalogue workspace; never use a client's brand for shared media. */
require_once __DIR__.'/WorkspaceScope.php';
function auto_catalogue_bootstrap(PDO $db,int $operator):array {
 $q=$db->prepare('SELECT tenant_id FROM users WHERE id=? AND active=1 AND platform_admin=1');$q->execute([$operator]);$tenant=(int)$q->fetchColumn();
 if(!$tenant)throw new InvalidArgumentException('Solo la administración puede iniciar el catálogo');
 $db->beginTransaction();
 try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio interno no disponible');
  $q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND name=? AND context=? LIMIT 1');$q->execute([$tenant,AUTO_CATALOGUE_NAME,AUTO_CATALOGUE_CONTEXT]);$brand=(int)$q->fetchColumn();
  if(!$brand){$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$tenant,AUTO_CATALOGUE_NAME,AUTO_CATALOGUE_CONTEXT]);$brand=(int)$db->lastInsertId();}
  $db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 $ids=[];$topics=['instagram'=>'coffee','facebook'=>'nature','tiktok'=>'craft','linkedin'=>'work'];
 foreach($topics as $platform=>$topic)$ids[]=auto_proposal_enqueue($db,$tenant,$brand,$operator,$platform,$topic,'neural',true);
 return $ids;
}
function auto_catalogue_operator_rows(PDO $db,int $operator):array {
 $q=$db->prepare("SELECT a.id batch_id,a.platform,a.topic,a.status batch_status,a.error batch_error,i.id item_id,i.kind,i.status,i.error,i.result_resource_id,s.item_id shared_id FROM auto_proposal_batches a JOIN brands b ON b.id=a.brand_id AND b.tenant_id=a.tenant_id LEFT JOIN production_items i ON i.order_id=a.order_id AND i.tenant_id=a.tenant_id AND i.brand_id=a.brand_id LEFT JOIN shared_proposal_media s ON s.item_id=i.id WHERE a.shared=1 AND a.user_id=? AND b.context=? ORDER BY a.id DESC,i.position LIMIT 32");
 $q->execute([$operator,AUTO_CATALOGUE_CONTEXT]);return $q->fetchAll();
}
/** Original, topic-specific opening lines. No invented numbers, claims or offers. */
function auto_visual_hook(string $topic,string $platform):string {
 $hooks=[
  'nature'=>['Mira más allá del primer plano','La naturaleza, en detalle'],
  'coffee'=>['Antes del primer sorbo','El café empieza aquí'],
  'food'=>['El color también cuenta','De la tierra a la mesa'],
  'work'=>['Así empieza una buena idea','Detrás de cada proyecto'],
  'travel'=>['Otra forma de mirar el paisaje','El camino empieza aquí'],
  'sport'=>['Todo empieza con un paso','El esfuerzo que no se ve'],
  'education'=>['Una idea puede cambiar tu perspectiva','Aprender es mirar de nuevo'],
  'craft'=>['Lo que hay detrás del acabado','El valor de cada detalle'],
  'technology'=>['Más allá de la pantalla','El detalle detrás de la tecnología'],
  'wellness'=>['Un momento para ti','Vuelve a lo esencial'],
  'design'=>['El diseño empieza con una decisión','Una idea, muchas formas'],
  'sea'=>['Detente y mira el movimiento','El ritmo del mar']
 ];
 $h=$hooks[$topic]??throw new InvalidArgumentException('Tema no válido');
 return $h[in_array($platform,['linkedin','facebook'],true)?1:0];
}
/** Stable on retries, different across batches and formats. Art direction, not a random style label. */
function auto_proposal_art_direction(int $batchId,string $kind):string {
 $directions=[
  'documentary editorial photography, candid observational composition, natural window light, subtle grain, believable imperfections',
  'high-end commercial still life, sculptural arrangement, controlled soft directional light, refined material detail',
  'cinematic wide-to-close visual storytelling, layered depth, restrained color palette, atmospheric practical light',
  'contemporary illustrated editorial, expressive hand-crafted shapes, tactile paper texture, deliberate limited palette',
  'modern graphic editorial, bold geometric crop, striking silhouette, clean contrasting planes, purposeful empty space',
  'fine-art photographic detail, macro textures, shallow depth of field, intimate perspective, nuanced tonal contrast'
 ];
 $offset=match($kind){'story_image'=>2,'reel_video'=>1,default=>0};
 return $directions[(($batchId%count($directions))+count($directions)+$offset)%count($directions)];
}
function auto_proposal_plan(array $batch,array $cfg):array {
 $topic=AUTO_STOCK_TOPICS[$batch['topic']];$platform=$batch['platform'];
 // No brand data in the shared editorial workspace. The generated images have no text or logos.
 $request='Colección creativa multicanal · '.$topic;
 require_once __DIR__.'/ProposalComposition.php';
 $items=[];
 $types=$platform==='tiktok'?['reel_video','post']:['post','reel_video'];
 if(in_array($platform,['instagram','facebook'],true))$types[]='story_image';
 if(!empty($batch['shared']))$types=['post','story_image','reel_video'];else{$requested=$batch['requested_kind']??'all';$types=match($requested){'post'=>['post'],'reel'=>['reel_video'],'story'=>['story_image'],default=>$types};}
 foreach($types as $kind){
  $video=$kind==='reel_video';$vertical=$video||$kind==='story_image'||$platform==='tiktok';
  $subject=($video?'Descubre el proceso · ':($kind==='story_image'?'Una novedad visual · ':'Una mirada creativa a ')).$topic;
  $direction=match($batch['topic']){
   'coffee'=>'macro still life of coffee beans and ceramic espresso cup, warm side light, tactile surface, authentic café editorial',
   'nature'=>'layered forest landscape, morning mist, atmospheric depth, sun filtering through trees',
   'craft'=>'close-up of handmade ceramic objects on a workshop bench, natural material textures, editorial product photography',
   'work'=>'minimal modern workspace with notebook and laptop, elegant architectural lighting, professional lifestyle photography',
   default=>'editorial photograph of '.$topic.', intentional lighting, realistic textures and a clear visual focal point',
  };
  if($kind==='story_image')$direction.=', asymmetrical composition, generous negative space at the top for typography';
  if($video)$direction.=', immediate visually distinctive action, cinematic establishing shot, subject suitable for continuous natural motion';
  $art=auto_proposal_art_direction((int)$batch['id'],$kind);
  // Motion and image-to-video keep a coherent physical scene; stills can explore illustration.
  if($video)$art='cinematic observational footage, consistent subject and environment, clear foreground and background depth';
  $direction.=', final art direction (takes precedence over photographic medium): '.$art.', one unmistakable focal point readable on a phone, deliberate edge-to-edge framing, uncluttered negative space for an editable headline, no invented text';
  $i=['kind'=>$kind,'platform'=>$platform,'subject'=>$subject,'title'=>$subject,'width'=>1080,'height'=>$vertical?1920:1350,
   'image_prompt'=>"$direction. Consistent visual style, intentional color harmony, convincing materials, no watermark, no text, no logos, no recognizable people. ".($vertical?'Vertical framing.':'Portrait framing.'),
   'auto_proposal'=>true,'editorial_multichannel'=>true,'stock_topic'=>$batch['mode']==='auto'?$batch['topic']:null,
   'shared_editorial'=>(bool)$batch['shared'],'visual_hook'=>auto_visual_hook($batch['topic'],$platform),'social_caption'=>auto_visual_hook($batch['topic'],$platform).'.'];
  $i['editorial_layout']=proposal_editorial_layout((int)$batch['id'],$kind);
  $i['image_prompt'].=' '.proposal_editorial_direction($i['editorial_layout']);
  if($video){$i['seconds']=8;$i['motion']='neural';$i['video_route']=production_video_route($cfg);$i['video_prompt']="A single coherent shot about $topic with a clear subject action and natural secondary movement; controlled camera motion, consistent identity, lighting and geometry throughout, no abrupt cuts, morphing, flicker, added text or logos.";}
  $items[]=$i;
 }
 return ['request'=>$request,'language'=>'es','subject'=>$topic,'items'=>$items,'unsupported'=>[],'notes'=>[],'auto_batch_id'=>(int)$batch['id']];
}
/** Refill from persisted brands when the queue is empty, independent of browser timers.
 * No synthetic tenant, no impersonated global admin and no work for inactive clients.
 * Rotate bounded scans so one fully stocked tenant cannot starve the next.
 */
function auto_proposal_refill(PDO $db,array $cfg):int {
 if(array_key_exists('proposals_auto_refill',$cfg)&&!$cfg['proposals_auto_refill'])return 0;
 $q=$db->prepare("SELECT b.id,b.tenant_id,
   (SELECT u.id FROM users u WHERE u.tenant_id=b.tenant_id AND u.active=1 AND u.must_change_password=0 AND (u.role IN ('owner','admin','editor') OR u.platform_admin=1) ORDER BY FIELD(u.role,'owner','admin','editor','viewer'),u.id LIMIT 1) actor
   FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1
   WHERE b.context<>? AND b.name<>?
   AND NOT EXISTS (SELECT 1 FROM auto_proposal_batches a LEFT JOIN production_orders o ON o.id=a.order_id AND o.tenant_id=a.tenant_id AND o.brand_id=a.brand_id WHERE a.tenant_id=b.tenant_id AND a.brand_id=b.id AND a.shared=0 AND (a.created_at>=UTC_TIMESTAMP()-INTERVAL 30 MINUTE OR a.status='queued' OR (a.status='dispatched' AND o.status IN ('planned','producing'))))
   AND (SELECT COUNT(*) FROM auto_proposal_batches a WHERE a.tenant_id=b.tenant_id AND a.brand_id=b.id AND a.shared=0 AND a.day_key=UTC_DATE() AND a.sequence>0)<4
   HAVING actor IS NOT NULL ORDER BY CRC32(CONCAT(b.id,':',FLOOR(UNIX_TIMESTAMP()/60))),b.id LIMIT 16");
 $q->execute([AUTO_CATALOGUE_CONTEXT,AUTO_CATALOGUE_NAME]);$brands=$q->fetchAll(PDO::FETCH_ASSOC);
 foreach($brands as $b){
  try{
   // Use the same transaction, authorization checks and quotas as the gallery.
   $r=auto_proposal_more($db,(int)$b['tenant_id'],(int)$b['id'],(int)$b['actor'],'all','auto','all',true);
   if(!empty($r['batch']))return (int)$r['batch'];
  }catch(Throwable $e){error_log('Proposal refill for brand '.(int)$b['id'].': '.$e->getMessage());}
 }
 return 0;
}
/** A single batch per tick. Recover a committed order after interruption; do not duplicate jobs. */
function auto_proposals_tick(PDO $db,array $cfg,bool $includeShared=true):int {
 if(!$db->query("SELECT GET_LOCK('studio_auto_proposals',0)")->fetchColumn())return 0;
 try{
  // Optional daily shared catalogue refresh from a dedicated operator workspace, never from a client.
  $tenant=(int)getenv('STUDIO_SHARED_PROPOSALS_TENANT');$brand=(int)getenv('STUDIO_SHARED_PROPOSALS_BRAND');$user=(int)getenv('STUDIO_SHARED_PROPOSALS_USER');
  if($includeShared&&$tenant&&$brand&&$user&&getenv('STUDIO_SHARED_PROPOSALS_ENABLED')==='1'){
   $n=(int)floor(time()/86400);$topics=array_keys(AUTO_STOCK_TOPICS);
   auto_proposal_enqueue($db,$tenant,$brand,$user,AUTO_PROPOSAL_CHANNELS[$n%4],$topics[$n%count($topics)],'neural',true);
  }
  $select="SELECT a.* FROM auto_proposal_batches a JOIN brands b ON b.id=a.brand_id AND b.tenant_id=a.tenant_id JOIN tenants t ON t.id=a.tenant_id AND t.active=1 JOIN users u ON u.id=a.user_id AND u.active=1 WHERE a.status='queued'";
  $row=$db->query($select." AND a.shared=0 ORDER BY a.id LIMIT 1")->fetch();
  if(!$row&&$includeShared)$row=$db->query($select." AND a.shared=1 ORDER BY a.id LIMIT 1")->fetch();
  if(!$row&&auto_proposal_refill($db,$cfg))$row=$db->query($select." AND a.shared=0 ORDER BY a.id LIMIT 1")->fetch();
  if(!$row)return 0;
  $id=(int)$row['id'];$t=(int)$row['tenant_id'];$b=(int)$row['brand_id'];$u=(int)$row['user_id'];
  try{
   $q=$db->prepare("SELECT id FROM production_orders WHERE tenant_id=? AND brand_id=? AND JSON_UNQUOTE(JSON_EXTRACT(plan,'$.auto_batch_id'))=? ORDER BY id LIMIT 1");$q->execute([$t,$b,(string)$id]);$order=(int)$q->fetchColumn();
   if(!$order){
    $auth=$db->prepare('SELECT tenant_id,role,platform_admin FROM users WHERE id=? AND active=1');$auth->execute([$u]);$actor=$auth->fetch();
    if(!$actor||($row['shared']&&!$actor['platform_admin'])||(!$actor['platform_admin']&&((int)$actor['tenant_id']!==$t||(ROLES[$actor['role']]??0)<ROLES['editor'])))throw new InvalidArgumentException('Solicitante ya no autorizado');
    if($row['mode']==='ideas'){require_once __DIR__.'/ExplorationIdeas.php';exploration_idea_batch($db,$cfg,$row);return 1;}
    $plan=auto_proposal_plan($row,$cfg);
    if(!$row['shared']){
     // Use the current brand and real interactions rather than a random stock topic.
     $memory=proposal_context($db,$t,$b,$u);$plan['language']=$memory['language'];
     if((int)($row['sequence']??0)>0)$plan['request']='Propuestas editoriales originales para '.$memory['name'].'. Desarrolla temas relevantes para esta marca y el formato solicitado.';
     $plan['proposal_preferences']=['favorites'=>$memory['favorites'],'recent_publications'=>$memory['recent_publications'],'recent_proposals'=>$memory['recent_proposals']];
     $contextual=(int)($row['sequence']??0)>0;$accepted=[];$seen=$memory['recent_proposals'];foreach($memory['recent_publications'] as $prior)$seen[]=['caption'=>$prior['caption']];
     // Keep explicitly requested catalogue themes (sequence zero) intact.
     if($contextual){$hook=$memory['name'];$plan['subject']=$hook;
     foreach($plan['items'] as &$item){$item['contextual_auto']=true;$item['stock_topic']=null;$item['public_stock_topic']=null;$item['subject']=$hook;$item['title']=$hook;$item['visual_hook']='';$item['social_caption']='';$item['image_prompt']='Neutral editorial composition, abstract visual storytelling, deliberate light and texture, mobile-first framing, no logos or text, no claim of a real place or person. Art direction: '.auto_proposal_art_direction($id,$item['kind']).'. '.proposal_editorial_direction($item['editorial_layout']??'lower');if(isset($item['video_prompt']))$item['video_prompt']='One purposeful moving shot with an immediately readable action, physical continuity and a deliberate camera angle. Clear subject above the lower third, stable lighting, no text or logos.';}unset($item);}
     // Use the configured text policy (self-hosted by default); stock never receives private context.
     try{
      $llmCfg=$cfg;$llmCfg['ai_execution_policy']=$cfg['ai_execution_policy']??'self_hosted';
      $refine=production_llm($db,$t,$llmCfg,$b);$refined=$refine($plan);
      foreach($plan['items'] as $i=>&$p){
       $candidate=$refined['items'][$i]??[];
       $prompt=$candidate['image_prompt']??null;
       $title=is_string($candidate['title']??null)?trim($candidate['title']):'';
       $caption=is_string($candidate['social_caption']??null)?trim($candidate['social_caption']):'';
       if($contextual){
        if(!is_string($prompt)||mb_strlen(trim($prompt))<40||!proposal_fresh_copy($title,$caption,$memory['name'],$seen))continue;
        $choice=$candidate['editorial_layout']??null;
        if(in_array($choice,['photo','upper','lower','paper'],true))$p['editorial_layout']=$choice;
        if($p['kind']==='reel_video')$p['editorial_layout']='photo'; // Motion-first, no uninspected baked overlay.
        $stock=$candidate['stock_topic']??null;
        if($row['mode']==='auto'&&is_string($stock)&&isset(AUTO_STOCK_TOPICS[$stock]))$p['public_stock_topic']=$stock;
       }
       if(is_string($prompt)&&mb_strlen(trim($prompt))>=10&&mb_strlen($prompt)<=1900){
        $art=$p['kind']==='reel_video'?'cinematic observational footage, stable identity and physical geometry':auto_proposal_art_direction($id,$p['kind']);
        $p['image_prompt']=mb_substr(trim($prompt),0,1300).'. Final art direction: '.$art.'. Mobile-first visual hierarchy, no watermark, text or logos. '.proposal_editorial_direction($p['editorial_layout']??'lower');
       }
       $motion=$refined['items'][$i]['video_prompt']??null;if(isset($p['video_prompt'])&&is_string($motion)&&mb_strlen(trim($motion))>=20&&mb_strlen($motion)<=1200)$p['video_prompt']=trim($motion);
       $caption=$refined['items'][$i]['social_caption']??null;
       if(is_string($caption)&&mb_strlen(trim($caption))>=10&&mb_strlen($caption)<=2200)$p['social_caption']=trim($caption);
       if(proposal_headline_useful($title,$memory['name'])){$p['title']=$p['subject']=$p['visual_hook']=$title;if(is_string($caption)&&mb_strlen(trim($caption))>=10&&mb_strlen($caption)<=2200)$p['localized_copy']=true;}
       if($contextual){$p['editorial_revision']=2;$accepted[]=$p;$seen[]=['title'=>$title,'caption'=>$caption];}
      }unset($p);
     }catch(Throwable $e){error_log('Auto proposals: local brand refinement unavailable');$plan['notes'][]='Modelo de texto no disponible: propuesta base pendiente de personalización.';}
     if(!$contextual&&$plan['language']!=='es'){foreach($plan['items'] as $candidate)if(!isset($candidate['localized_copy']))throw new RuntimeException('Falta texto localizado de la propuesta.');}
     if($contextual){if(!$accepted)throw new RuntimeException('No se obtuvo una propuesta editorial original y completa del modelo de texto.');$plan['items']=$accepted;}
     unset($plan['proposal_preferences']);
    }
    $order=production_create($db,$t,$b,$u,$plan);
   }
   $db->prepare("UPDATE auto_proposal_batches SET status='dispatched',order_id=?,error=NULL WHERE id=?")->execute([$order,$id]);
  }catch(Throwable $e){$db->prepare("UPDATE auto_proposal_batches SET status='failed',error=? WHERE id=?")->execute([mb_substr($e instanceof InvalidArgumentException||$e instanceof RuntimeException?$e->getMessage():'Error interno de propuestas',0,300),$id]);}
  return 1;
 }finally{$db->query("SELECT RELEASE_LOCK('studio_auto_proposals')");}
}
/** Publish to the internal shared inspiration catalogue only after operator review of actual bytes. */
function auto_proposal_share(PDO $db,int $item,int $operator):void {
 $q=$db->prepare('SELECT 1 FROM users WHERE id=? AND active=1 AND platform_admin=1');$q->execute([$operator]);if(!$q->fetchColumn())throw new InvalidArgumentException('Solo el operador puede compartir muestras');
 $q=$db->prepare("SELECT a.id batch_id,i.*,r.filename,r.mime,r.bytes FROM auto_proposal_batches a JOIN production_items i ON i.order_id=a.order_id AND i.tenant_id=a.tenant_id AND i.brand_id=a.brand_id JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id WHERE a.shared=1 AND i.id=? AND i.status IN ('review','approved')");
 $q->execute([$item]);$i=$q->fetch();if(!$i)throw new InvalidArgumentException('Solo muestras generadas en un lote compartido');
 $spec=json_decode($i['spec'],true)?:[];
 if(empty($spec['shared_editorial'])||(empty($i['image_job_id'])&&empty($i['owned_image_job_id']))||!empty($i['source_resource_id'])||!empty($i['audio_job_id']))throw new InvalidArgumentException('La muestra no es una generación original aislada');
 if($i['kind']==='reel_video'&&empty($i['video_job_id'])&&empty($i['neural_job_id']))throw new InvalidArgumentException('El vídeo no es neuronal');
 if(!in_array($i['mime'],['image/jpeg','video/mp4'],true)||!preg_match('/^[a-f0-9]{48}$/D',$i['filename'])||!is_file($path=asset_root().'/'.$i['filename'])||!hash_equals((string)$i['result_sha256'],hash_file('sha256',$path)))throw new InvalidArgumentException('Archivo no válido');
 $db->prepare('INSERT INTO shared_proposal_media(item_id,batch_id,approved_by,sha256) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE approved_by=VALUES(approved_by),sha256=VALUES(sha256)')->execute([$item,$i['batch_id'],$operator,$i['result_sha256']]);
 audit($db,$operator,(int)$i['tenant_id'],'proposal.share','item:'.$item);
}
function shared_proposal_rows(PDO $db,?int $id=null):array {
 $q=$db->prepare("SELECT i.id,i.spec,i.kind,i.updated_at,i.result_sha256,r.filename,r.mime,r.bytes,a.platform FROM shared_proposal_media s JOIN auto_proposal_batches a ON a.id=s.batch_id AND a.shared=1 JOIN production_items i ON i.id=s.item_id AND i.order_id=a.order_id AND i.tenant_id=a.tenant_id AND i.brand_id=a.brand_id AND i.result_sha256=s.sha256 JOIN brand_resources r ON r.id=i.result_resource_id AND r.tenant_id=i.tenant_id AND r.brand_id=i.brand_id WHERE i.status IN ('review','approved') AND r.mime IN ('image/jpeg','video/mp4')".($id!==null?' AND i.id=?':'')." ORDER BY s.created_at DESC LIMIT ".($id!==null?1:24));
 $q->execute($id!==null?[$id]:[]);return $q->fetchAll();
}
function shared_proposal_entries(PDO $db):array {
 $out=[];foreach(shared_proposal_rows($db) as $r){
  $spec=json_decode($r['spec'],true)?:[];$kind=$r['mime']==='video/mp4'?'reel':($r['kind']==='story_image'?'story':'post');
  $out[]=['source'=>'shared_neural','id'=>(int)$r['id'],'kind'=>$kind,'platform'=>$r['platform'],'title'=>(string)($spec['subject']??'Inspiración neuronal'),'caption'=>'Muestra original del estudio. Adapta el concepto a tu negocio.','brand'=>'Inspiración general','brand_id'=>0,'updated'=>$r['updated_at'],'preview'=>'shared-proposal.php?id='.(int)$r['id'],'mime'=>$r['mime'],'pages'=>1,'pending'=>0,'publication'=>0,'edit'=>'assistant.php?shared='.(int)$r['id'].'&start='.$kind.'#creative-composer','status'=>'Muestra neuronal revisada'];
 }
 return $out;
}

/** Bounded replenishment; no paid engines or publication authorization. */
function auto_proposal_more(PDO $db,int $tenant,int $brand,int $actor,string $network,string $mode='auto',string $kind='all',bool $automatic=false):array {
 if(!in_array($mode,['auto','ideas'],true)||!in_array($kind,['all','post','reel','story','carousel'],true))throw new InvalidArgumentException('Tipo de solicitud no válido.');
 if($network!=='all'&&!in_array($network,AUTO_PROPOSAL_CHANNELS,true))throw new InvalidArgumentException('Destino no válido.');
 $db->beginTransaction();try{
 $q=$db->prepare('SELECT b.id,b.name,b.context FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.tenant_id=? AND b.id=? FOR UPDATE');$q->execute([$tenant,$brand]);$brandRow=$q->fetch(PDO::FETCH_ASSOC);if(!$brandRow)throw new InvalidArgumentException('Marca no disponible.');
 if(workspace_is_catalogue($brandRow)){if(!$automatic)throw new InvalidArgumentException('El catálogo interno no es una marca de cliente.');$db->commit();return ['batch'=>0,'message'=>'','refresh'=>false];}
 $q=$db->prepare('SELECT tenant_id,role,platform_admin FROM users WHERE id=? AND active=1');$q->execute([$actor]);$u=$q->fetch();if(!$u||(!$u['platform_admin']&&((int)$u['tenant_id']!==$tenant||(ROLES[$u['role']]??0)<ROLES['editor'])))throw new InvalidArgumentException('No autorizado.');
 $q=$db->prepare("SELECT a.id FROM auto_proposal_batches a LEFT JOIN production_orders o ON o.id=a.order_id AND o.tenant_id=a.tenant_id AND o.brand_id=a.brand_id WHERE a.tenant_id=? AND a.brand_id=? AND a.shared=0 AND (a.status='queued' OR (a.status='dispatched' AND o.status IN ('planned','producing'))) ORDER BY a.id DESC LIMIT 1");$q->execute([$tenant,$brand]);$existing=(int)$q->fetchColumn();
 if($existing){$db->commit();return ['batch'=>$existing,'message'=>'El equipo ya está preparando nuevas piezas. Comprueba el progreso sin duplicar el encargo.','refresh'=>false];}
 $q=$db->prepare('SELECT COUNT(*),COALESCE(MAX(sequence),0) FROM auto_proposal_batches WHERE tenant_id=? AND brand_id=? AND shared=0 AND day_key=UTC_DATE() AND sequence>0');$q->execute([$tenant,$brand]);[$count,$max]=$q->fetch(PDO::FETCH_NUM);
 if($automatic){
  $q=$db->prepare("SELECT 1 FROM auto_proposal_batches WHERE tenant_id=? AND brand_id=? AND shared=0 AND created_at>=UTC_TIMESTAMP()-INTERVAL 30 MINUTE LIMIT 1");$q->execute([$tenant,$brand]);$recent=(bool)$q->fetchColumn();
  $inventory=proposal_feed_inventory($db,$tenant,$brand,$mode,$kind);
  if($mode==='auto'&&$kind==='all'&&$inventory>=3&&proposal_feed_inventory($db,$tenant,$brand,'auto','reel')===0){$kind='reel';$inventory=0;}
  if(($mode==='auto'&&$kind==='carousel')||!proposal_feed_needed($inventory,(int)$count,$recent)){$db->commit();return ['batch'=>0,'message'=>'','refresh'=>false];}
 }
 if((int)$count>=4)throw new InvalidArgumentException('Límite de cuatro lotes adicionales por día alcanzado. Puedes crear un encargo específico.');
 if($mode==='auto'&&$kind==='carousel')throw new InvalidArgumentException('Para crear un carrusel completo, explora una idea y ábrela en el estudio gráfico. Selecciona Ideas y plantillas para generar nuevos conceptos de carrusel.');
 $seq=(int)$max+1;$topics=array_keys(AUTO_STOCK_TOPICS);$seed=(int)floor(time()/86400)+$brand+$seq;$topic=$topics[$seed%count($topics)];if($network==='all'){
  $preferred=[];if($automatic){$q=$db->prepare('SELECT platform FROM social_connections WHERE tenant_id=? AND brand_id=?');$q->execute([$tenant,$brand]);$preferred=$q->fetchAll(PDO::FETCH_COLUMN);require_once __DIR__.'/BrandKit.php';$profile=brand_profile($db,$tenant,$brand);$preferred=array_merge($preferred,array_column($profile['accounts']??[],'platform'));}
  $channels=proposal_feed_channels($preferred,$kind);$network=$channels[$seed%count($channels)];
 }if($kind==='story'&&!in_array($network,['instagram','facebook'],true))throw new InvalidArgumentException('Elige Instagram o Facebook para historias.');
 $db->prepare("INSERT INTO auto_proposal_batches(tenant_id,brand_id,user_id,day_key,platform,topic,mode,shared,sequence,requested_kind) VALUES(?,?,?,UTC_DATE(),?,?,?,0,?,?)")->execute([$tenant,$brand,$actor,$network,$topic,$mode,$seq,$kind]);$id=(int)$db->lastInsertId();
 $db->commit();return ['batch'=>$id,'message'=>'El equipo está preparando nuevas propuestas para tu marca.','refresh'=>false];
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function auto_proposal_progress(PDO $db,int $tenant,int $brand,int $batch):array {
 $q=$db->prepare('SELECT a.status,a.order_id,a.error,a.mode,o.status order_status FROM auto_proposal_batches a LEFT JOIN production_orders o ON o.id=a.order_id AND o.tenant_id=a.tenant_id AND o.brand_id=a.brand_id WHERE a.tenant_id=? AND a.brand_id=? AND a.id=? AND a.shared=0');$q->execute([$tenant,$brand,$batch]);$r=$q->fetch();if(!$r)throw new InvalidArgumentException('Encargo no disponible.');
 if($r['status']==='failed')return ['batch'=>0,'message'=>'El encargo no pudo iniciarse. Revisa los encargos recientes y la configuración del worker.','refresh'=>false];
 if($r['mode']==='ideas'&&$r['status']==='completed')return ['batch'=>0,'message'=>'Nuevas ideas disponibles.','refresh'=>true,'ideas'=>true];
 if($r['status']==='queued'||!$r['order_id'])return ['batch'=>$batch,'message'=>'En cola. El worker todavía no ha iniciado este lote.','refresh'=>false];
 $q=$db->prepare("SELECT COUNT(*) total,SUM(status IN ('review','approved','published')) ready,SUM(status IN ('pending','waiting')) pending FROM production_items WHERE tenant_id=? AND brand_id=? AND order_id=?");$q->execute([$tenant,$brand,$r['order_id']]);$n=$q->fetch();$ready=(int)$n['ready'];$pending=(int)$n['pending'];
 if($pending)return ['batch'=>$batch,'message'=>$ready.' de '.(int)$n['total'].' piezas disponibles. El resto sigue en producción.','refresh'=>false];
 return ['batch'=>0,'message'=>$ready?$ready.' nuevas piezas listas para explorar.':'No se han podido completar las piezas. Revisa motores y recursos en los encargos recientes.','refresh'=>$ready>0];
}
