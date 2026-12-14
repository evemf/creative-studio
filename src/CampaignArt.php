<?php
declare(strict_types=1);
require_once __DIR__.'/Campaigns.php';
require_once __DIR__.'/MediaGeneration.php';
require_once __DIR__.'/CreativeSources.php';
require_once __DIR__.'/CampaignReels.php';

function campaign_video_route_available_for_revision(array $config,array $scenes,int $index):bool {
    $routes=media_generation_routes($config);
    foreach(campaign_reel_revision_indices($scenes,$index) as $i){
        $continuation=($scenes[$i]['continuity']??'cut')==='continue';
        $available=false;
        foreach($continuation?[true]:[false,true] as $ref){
            try{creative_route_select($routes,'video',$ref,'quality','self_hosted');$available=true;break;}catch(RuntimeException){}
        }
        if(!$available)return false;
    }
    return true;
}
function campaign_art_routes(array $config): array {
    return array_filter(media_generation_routes($config),static fn(array $r):bool=>$r['kind']==='image'&&empty($r['reference']));
}

/** Persist the editorial edit and its owned generation request atomically. */
function campaign_art_save(PDO $db,array $config,int $tenant,int $job,int $piece,array $input): void {
    $action=$input['action']??'';
    $sceneIndex=null;if(is_string($action)&&preg_match('/^regenerate_scene:([0-7])$/D',$action,$m)){$sceneIndex=(int)$m[1];$action='regenerate_scene';}
    if(!in_array($action,['save','generate','auto','regenerate_scene'],true))throw new InvalidArgumentException('Acción no válida.');
    $selection=filter_var($input['image_id']??0,FILTER_VALIDATE_INT);
    if($selection===false||$selection< -1)throw new InvalidArgumentException('Selecciona una imagen válida.');
    $doc=campaign_edit_validate($input);
    $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);
        if(!$q->fetchColumn())throw new InvalidArgumentException('Cliente no disponible.');
        $q=$db->prepare('SELECT brand_id,results,status FROM jobs WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$job,$tenant]);$j=$q->fetch();
        $base=$j?campaign_items(json_decode($j['results'],true)?:[]) : [];
        if(!isset($base[$piece])||$j['status']==='cancelled')throw new InvalidArgumentException('Propuesta no disponible.');
        $brand=(int)$j['brand_id'];
        $q=$db->prepare('SELECT document FROM campaign_art_edits WHERE tenant_id=? AND job_id=? AND piece=?');
        $q->execute([$tenant,$job,$piece]);$old=json_decode((string)$q->fetchColumn(),true)?:[];
        if($action==='regenerate_scene'){
            $scenes=$old['reel_scenes']??[];
            if(!is_array($scenes)||!isset($scenes[$sceneIndex]))throw new InvalidArgumentException('Plano no disponible.');
            $revision=$input['storyboard_revision']??null;
            if(!is_string($revision)||!hash_equals(campaign_reel_revision($scenes),$revision))throw new InvalidArgumentException('El montaje ha cambiado. Recarga antes de regenerar.');
            if(!in_array($j['status'],['queued','review','done','authorization'],true))throw new InvalidArgumentException('Esta campaña no admite regeneración.');
            $q=$db->prepare("SELECT p.status FROM campaign_piece_publications m JOIN publications p ON p.id=m.publication_id AND p.tenant_id=m.tenant_id WHERE m.tenant_id=? AND m.job_id=? AND m.piece=? FOR UPDATE");
            $q->execute([$tenant,$job,$piece]);$linked=$q->fetchColumn();
            if($linked!==false&&!in_array($linked,['purged','cancelled'],true))throw new InvalidArgumentException('La pieza ya tiene una publicación vinculada. Conserva el borrador o cancela su vínculo antes de regenerar.');
            if(empty($config['campaign_auto_images'])||!in_array('ai',creative_sources($db,$tenant,$brand),true))throw new InvalidArgumentException('Activa la generación neuronal autorizada para esta marca.');
            if(!campaign_video_route_available_for_revision($config,$scenes,$sceneIndex))throw new InvalidArgumentException('Falta un motor neuronal propio autorizado para este plano y sus continuaciones.');
            foreach(campaign_reel_revision_indices($scenes,$sceneIndex) as $idx){
                foreach(['owned_image_job_id'=>'image','video_job_id'=>'video','image_job_id'=>'legacy'] as $key=>$kind){
                    if(empty($scenes[$idx][$key]))continue;
                    $q=$db->prepare($kind==='legacy'?'SELECT status FROM image_jobs WHERE id=? AND tenant_id=? AND brand_id=? FOR UPDATE':'SELECT status FROM media_generation WHERE id=? AND tenant_id=? AND brand_id=? AND kind=? FOR UPDATE');
                    $q->execute($kind==='legacy'?[$scenes[$idx][$key],$tenant,$brand]:[$scenes[$idx][$key],$tenant,$brand,$kind]);$status=$q->fetchColumn();
                    if($status===false||!in_array($status,['completed','failed','cancelled'],true))throw new InvalidArgumentException('Hay un plano afectado en producción o pendiente de conciliación. No se repite.');
                }
            }
            $visual=$input['scene_visual'][$sceneIndex]??null;$shot=$input['scene_shot'][$sceneIndex]??null;
            if(!is_string($visual)||!is_string($shot))throw new InvalidArgumentException('Completa la dirección visual del plano.');
            $old['reel_scenes']=campaign_reel_revise($scenes,$sceneIndex,$visual,$shot);
            // Old montage remains in the library, never presented as the new revision.
            $old['video_id']=0;$old['media_manual_none']=false;$old['creative_state']='reel_producing';$old['reel_next_at']=0;
            $old['media_retry']=(int)($old['media_retry']??0)+1;
            unset($old['creative_error'],$old['reel_qa'],$old['video_media_job_id']);
            $db->prepare('UPDATE campaign_art_edits SET document=? WHERE tenant_id=? AND job_id=? AND piece=?')->execute([json_encode($old,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$tenant,$job,$piece]);
            $db->commit();return;
        }
        $previous=(int)($old['media_job_id']??0);
        // Text edits do not change the production graph or cancel pending assets.
        if($action==='save'&&(!array_key_exists('image_id',$input)||$selection===-1)){
            $doc=array_replace($old,array_intersect_key($doc,array_flip(['title','caption','visuals','script','art_style'])));
            $db->prepare('INSERT INTO campaign_art_edits(tenant_id,job_id,piece,document) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE document=VALUES(document)')->execute([$tenant,$job,$piece,json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
            $db->commit();return;
        }
        if(!empty($old['reel_scenes'])){
            // Editorial edits preserve the actual production graph.
            if($action==='save'){$doc=array_replace($old,array_intersect_key($doc,array_flip(['title','caption','visuals','script','art_style'])));}
            elseif($action==='auto'){
                if(!empty($old['video_id']))throw new InvalidArgumentException('El montaje ya está disponible. Edítalo sin perder los clips existentes.');
                $doc=array_replace($old,array_intersect_key($doc,array_flip(['title','caption','visuals','script','art_style'])));
                foreach($doc['reel_scenes'] as &$scene){
                    foreach(['owned_image_job_id'=>'image','video_job_id'=>'video','image_job_id'=>'legacy'] as $key=>$kind){
                        if(empty($scene[$key])||!empty($scene['resource']))continue;
                        $q=$db->prepare($kind==='legacy'?'SELECT status FROM image_jobs WHERE id=? AND tenant_id=? AND brand_id=?':'SELECT status FROM media_generation WHERE id=? AND tenant_id=? AND brand_id=? AND kind=?');
                        $q->execute($kind==='legacy'?[$scene[$key],$tenant,$brand]:[$scene[$key],$tenant,$brand,$kind]);$status=$q->fetchColumn();
                        if($status==='uncertain')throw new InvalidArgumentException('Un plano tiene resultado incierto. Reconcílialo antes de reintentar.');
                        if($status===false||in_array($status,['failed','cancelled'],true))unset($scene[$key]);
                    }
                }unset($scene);
                $doc['reel_next_at']=0;$doc['media_retry']=(int)($old['media_retry']??0)+1;$doc['creative_state']='reel_producing';unset($doc['creative_error']);
            }else throw new InvalidArgumentException('El reel tiene un montaje por escenas vinculado. Edita el montaje en lugar de sustituirlo por una imagen.');
            $db->prepare('UPDATE campaign_art_edits SET document=? WHERE tenant_id=? AND job_id=? AND piece=?')->execute([json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$tenant,$job,$piece]);$db->commit();return;
        }
        $previousVideo=(int)($old['video_media_job_id']??0);
        if($previousVideo){$q=$db->prepare('SELECT status FROM media_generation WHERE id=? AND tenant_id=? AND brand_id=? AND kind=\'video\'');$q->execute([$previousVideo,$tenant,$brand]);$videoStatus=$q->fetchColumn();if(in_array($videoStatus,['queued','submitting','running','uncertain'],true))throw new InvalidArgumentException('Hay un vídeo en producción o sin confirmar. Revisa su estado antes de modificar la pieza.');}
        if($action==='auto'){
            if($previous){$q=$db->prepare("SELECT status FROM media_generation WHERE id=? AND tenant_id=? AND brand_id=?");$q->execute([$previous,$tenant,$brand]);if(in_array($q->fetchColumn(),['queued','submitting','running','uncertain'],true))throw new InvalidArgumentException('Ya hay una generación activa o pendiente de confirmar.');}
            $q=$db->prepare("SELECT i.status FROM campaign_image_links l JOIN image_jobs i ON i.id=l.image_job_id AND i.tenant_id=l.tenant_id WHERE l.tenant_id=? AND l.job_id=? AND l.piece=?");$q->execute([$tenant,$job,$piece]);$autoState=$q->fetchColumn();
            if($autoState&&!in_array($autoState,['failed','completed','cancelled'],true))throw new InvalidArgumentException('Ya hay una imagen en producción.');
            $db->prepare('DELETE FROM campaign_image_links WHERE tenant_id=? AND job_id=? AND piece=?')->execute([$tenant,$job,$piece]);
            unset($doc['image_id']);$doc['creative_state']='awaiting_generation';$doc['creative_attempt_at']=0;$doc['media_retry']=(int)($old['media_retry']??0)+1;
        }elseif($action==='generate'){
            if(!in_array('ai',creative_sources($db,$tenant,$brand),true))throw new InvalidArgumentException('La generación con IA está desactivada para esta marca.');
            $expected=filter_var($input['generation_revision']??0,FILTER_VALIDATE_INT);
            if($expected===false||$expected!==$previous){
                if($previous){$db->commit();return;}
                throw new InvalidArgumentException('La propuesta ha cambiado. Recarga antes de generar.');
            }
            if($previous){
                $q=$db->prepare("SELECT status FROM media_generation WHERE id=? AND tenant_id=? AND brand_id=? AND kind='image'");
                $q->execute([$previous,$tenant,$brand]);
                if(in_array($q->fetchColumn(),['queued','submitting','running','uncertain'],true)){$db->commit();return;}
            }
            $route=$input['route']??'';
            if(!is_string($route)||!isset(campaign_art_routes($config)[$route]))throw new InvalidArgumentException('No hay un motor propio de imagen autorizado para esta operación.');
            $style=match($doc['art_style']){
                'collage'=>'Contemporary editorial collage, layered composition',
                'minimal'=>'Minimalist editorial illustration, clean forms and balanced negative space',
                'poster'=>'Bold graphic poster illustration, striking focal point',
                default=>'Professional commercial editorial photography, natural light and realistic detail',
            };
            $format=match(strtolower($base[$piece]['type'])){
                'reel','reels','story','stories','tiktok'=>'Vertical composition for mobile 9:16.',
                'carousel','carrusel'=>'Square editorial composition.',
                default=>'Portrait editorial composition for social media.',
            };
            $prompt=mb_strcut($style.'. '.$format.' No lettering, watermarks or logos. Leave space for separate typography. '.$doc['title'].'. '.$doc['visuals'],0,4000,'UTF-8');
            $doc['image_id']=0;
            $doc['media_job_id']=media_generation_enqueue($db,$tenant,$brand,'image',$prompt,$config,substr($route,6),null,true);
        }elseif($selection===-1){
            if(!$previous)throw new InvalidArgumentException('No hay una generación asociada.');
            $doc['image_id']=0;$doc['media_job_id']=$previous;
        }else{
            if($selection>0)image_resource_path_for_campaign($db,$tenant,$brand,$selection);
            $doc['image_id']=$selection;$doc['media_manual_none']=$selection===0&&empty($old['reel_scenes']);
        }
        $db->prepare('INSERT INTO campaign_art_edits(tenant_id,job_id,piece,document) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE document=VALUES(document)')
            ->execute([$tenant,$job,$piece,json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

function image_resource_path_for_campaign(PDO $db,int $tenant,int $brand,int $resource): void {
    $q=$db->prepare("SELECT filename,source_provider,source_license,source_author,source_url,provenance FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('image/jpeg','image/png')");
    $q->execute([$resource,$tenant,$brand]);$r=$q->fetch();$name=$r['filename']??null;
    if($r&&studio_license_resource($r)['state']==='blocked')throw new InvalidArgumentException('La licencia del recurso no permite su uso.');
    if(!is_string($name)||!preg_match('/^[a-f0-9]{48}$/D',$name)||!is_file(asset_root().'/'.$name))throw new InvalidArgumentException('Imagen no disponible para esta marca.');
}

function campaign_art_image_state(array $piece): array {
    $status=(string)($piece['image_status']??'');
    $id=(int)($piece['image_id']??0);
    $pending=in_array($status,['queued','submitting','running'],true);
    $blocked=$pending||$status==='uncertain';
    $label=match($status){
        'queued'=>'En cola',
        'submitting','running'=>'Generando imagen',
        'failed'=>'No se pudo generar la imagen. Puedes reintentar.',
        'uncertain'=>'Resultado sin confirmar. Revisa el motor antes de volver a generar.',
        'completed'=>$id?'Imagen generada':'Imagen no disponible',
        default=>$id?'Imagen seleccionada':'Sin imagen',
    };
    return ['status'=>$status,'resource'=>$id,'pending'=>$pending,'blocked'=>$blocked,'label'=>$label];
}
