<?php
declare(strict_types=1);
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/EducationalRender.php';
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/LocalNarration.php';
require_once __DIR__.'/ReelMotion.php';
require_once __DIR__.'/Subtitles.php';
/** Assemble approved, already available clips. No synthetic placeholders. */
function production_render(string $ffmpeg,array $clips,string $output,string $fit='contain'):void {
 if(!in_array($fit,['contain','cover'],true))throw new InvalidArgumentException('Invalid framing');
 $framing=$fit==='cover'?'scale=720:1280:force_original_aspect_ratio=increase:force_divisible_by=2,crop=720:1280':'scale=720:1280:force_original_aspect_ratio=decrease:force_divisible_by=2,pad=720:1280:(ow-iw)/2:(oh-ih)/2';
 if(!$clips||count($clips)>30)throw new InvalidArgumentException('Invalid clip count');
 $args=[];$filters=[];$labels=[];$total=0;
 foreach(array_values($clips) as $i=>$clip){$path=$clip['path']??'';$seconds=$clip['seconds']??0;if(!is_file($path)||!is_numeric($seconds)||!is_finite((float)$seconds)||$seconds<1||$seconds>30||($total+=$seconds)>180)throw new InvalidArgumentException('Invalid clip');$mime=library_asset_type($path);if(!in_array($mime,['image/jpeg','image/png','image/webp','video/mp4'],true))throw new InvalidArgumentException('Invalid visual clip');$args=array_merge($args,str_starts_with($mime,'image/')?['-loop','1','-framerate','25','-i',$path]:['-stream_loop','-1','-i',$path]);$filters[]="[$i:v]trim=duration=$seconds,setpts=PTS-STARTPTS,$framing,setsar=1,fps=25,format=yuv420p[v$i]";$labels[]="[v$i]";}
 $filters[]=implode('',$labels).'concat=n='.count($labels).':v=1:a=0[out]';
 media_ffmpeg($ffmpeg,array_merge($args,['-filter_complex_threads','1','-filter_complex',implode(';',$filters),'-map','[out]','-an','-c:v','libx264','-threads','2','-preset','veryfast','-movflags','+faststart','-f','mp4',$output]));
 if(!is_file($output)||filesize($output)<1024)throw new RuntimeException('Invalid render');
}

/**
 * Reads the real properties of a rendered file with ffprobe (bounded in time).
 * @return array{duration:float,codec:string,width:int,height:int}
 */
function media_probe(string $ffprobe, string $path): array {
    if (!is_file($ffprobe) || !is_executable($ffprobe) || !is_file($path)) throw new RuntimeException('ffprobe no disponible');
    $p = proc_open([$ffprobe, '-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=codec_name,width,height:format=duration', '-of', 'json', $path],
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    if (!is_resource($p)) throw new RuntimeException('ffprobe no disponible');
    stream_set_timeout($pipes[1], 30);
    $out = (string)stream_get_contents($pipes[1], 65536);
    fclose($pipes[1]);
    if (proc_close($p) !== 0) throw new RuntimeException('El archivo no es un vídeo válido');
    $j = json_decode($out, true);
    $s = $j['streams'][0] ?? null;
    if (!is_array($s) || !isset($j['format']['duration'])) throw new RuntimeException('El archivo no es un vídeo válido');
    return ['duration' => (float)$j['format']['duration'], 'codec' => (string)($s['codec_name'] ?? ''), 'width' => (int)($s['width'] ?? 0), 'height' => (int)($s['height'] ?? 0)];
}

/**
 * Media stage of a campaign: assembles the clip assigned to every scene, checks the
 * resulting file with ffprobe and stores it in the brand library. Status 'exported'
 * only with a verified file; otherwise an honest status listing what is missing.
 * No placeholder or synthetic clip is ever produced.
 */
function production_render_run(PDO $db, array $config, int $tenant, int $brand, int $runId, array $plan): array {
    $scenes = array_values($plan['scenes'] ?? []);
    if (!$scenes) throw new InvalidArgumentException('Sin escenas');
    if (count($scenes) > 30) return array_replace($plan, ['status' => 'awaiting_assets', 'reason' => 'Más de 30 escenas: divide la pieza.']);
    $ffmpeg = (string)($config['ffmpeg_binary'] ?? '/usr/bin/ffmpeg');
    $ffprobe = (string)($config['ffprobe_binary'] ?? dirname($ffmpeg).'/ffprobe');
    if (empty($config['allow_autonomous_render']) || !is_executable($ffmpeg) || !is_executable($ffprobe)) {
        return array_replace($plan, ['status' => 'awaiting_export', 'reason' => 'Montaje automático desactivado o sin FFmpeg/ffprobe: exporta desde el editor de vídeo.']);
    }
    $q = $db->prepare('SELECT a.scene_index, r.filename, r.mime FROM orch_scene_assets a JOIN brand_resources r ON r.id=a.resource_id AND r.tenant_id=a.tenant_id AND r.brand_id=?
        WHERE a.run_id=? AND a.tenant_id=?');
    $q->execute([$brand, $runId, $tenant]);
    $assigned = [];
    foreach ($q->fetchAll() as $r) $assigned[(int)$r['scene_index']] = $r;
    $clips = []; $missing = []; $stillCount = 0;
    $educational = !empty($config['allow_educational_render']) && ($plan['production_style'] ?? '') === 'motion';
    $generated = [];
    $illustrated = $educational && !empty($config['allow_illustrated_reels']);
    $root = asset_root();
    foreach ($scenes as $i => $scene) {
        $seconds = is_array($scene) && is_numeric($scene['duration_seconds'] ?? null) ? (float)$scene['duration_seconds'] : 0.0;
        if (!is_finite($seconds) || $seconds < 1 || $seconds > 30) return array_replace($plan, ['status'=>'awaiting_assets','reason'=>'Duración inválida en escena '.($i+1)]);
        $a = $assigned[$i] ?? null;
        $path = $a && preg_match('/^[a-f0-9]{48}$/D', (string)$a['filename']) ? $root.'/'.$a['filename'] : '';
        if (!$a || !in_array($a['mime'],['video/mp4','image/png','image/jpeg','image/webp'],true) || !is_file($path)) { $missing[] = $i + 1; continue; }
        if ($seconds < 1 || $seconds > 30) return array_replace($plan, ['status' => 'awaiting_assets', 'reason' => 'La escena '.($i + 1).' debe durar entre 1 y 30 s.']);
        // A still reference is not a generated motion clip. Do not silently export
        // a slideshow when the production contract explicitly requires neural video.
        if (!empty($plan['require_motion_clips']) && $a['mime'] !== 'video/mp4') {
            $missing[]=$i+1;
            continue;
        }
        if (str_starts_with($a['mime'], 'image/')) $stillCount++;
        $clips[] = ['path' => $path, 'seconds' => $seconds];
    }
    if ($missing && !$educational) {
        return array_replace($plan, ['status' => 'awaiting_assets', 'missing_scenes' => $missing,
            'reason' => 'Faltan clips de vídeo para las escenas '.implode(', ', $missing).'. Asígnalos (o genéralos) y pide al productor que vuelva a montar.']);
    }
    if ($educational && $missing) {
        // Never replace an assigned clip or silently substitute another production style.
        foreach ($scenes as $scene) { try { educational_scene_text($scene); } catch (InvalidArgumentException $e) { return array_replace($plan, ['status'=>'awaiting_assets','reason'=>$e->getMessage()]); } }
    }
    $expected = array_sum(array_column($scenes, 'duration_seconds'));
    if ($expected > 180) return array_replace($plan, ['status'=>'awaiting_assets','reason'=>'Duración total superior a 180 segundos']);
    asset_require_space(200 * 1024 * 1024);
    if (!is_dir($root) && !mkdir($root, 0700, true)) throw new RuntimeException('Almacenamiento no disponible');
    $name = bin2hex(random_bytes(24));
    $tmp = $root.'/'.$name.'.part.mp4';
    try {
        if ($educational && $missing) {
            $kit=brand_kit($db,$tenant,$brand);$colors=$kit['colors'];$clips=[];
            foreach($scenes as $i=>$scene){
                $a=$assigned[$i]??null;$path=$a && preg_match('/^[a-f0-9]{48}$/D',(string)$a['filename'])?$root.'/'.$a['filename']:'';
                if(in_array($i+1,$missing,true)){$path=$root.'/'.bin2hex(random_bytes(24)).'.part.mp4';$generated[]=$path;if($illustrated){$image=reel_motion_image($db,$config,$tenant,$brand,$runId,$i,$scene,$kit);reel_motion_clip($ffmpeg,$image,$path,(float)$scene['duration_seconds'],$colors[$i%count($colors)],educational_scene_text($scene));}else{educational_clip($ffmpeg,$scene,$path,$colors[$i%count($colors)],$i);}}
                $clips[]=['path'=>$path,'seconds'=>$scene['duration_seconds']];
            }
        }
        // Assemble ambient audio for every scene, inserting silence for stills and silent clips.
        $originalAudio=false;
        $audioArgs=[];$audioFilters=[];$audioLabels=[];
        if(!$educational){
            foreach($clips as $i=>$clip){
                $hasAudio=false;
                if(library_asset_type($clip['path'])==='video/mp4'){
                    $p=proc_open([$ffprobe,'-v','error','-select_streams','a:0','-show_entries','stream=codec_type','-of','csv=p=0',$clip['path']],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
                    if(is_resource($p)){
                        $kind=trim((string)stream_get_contents($pipes[1],1024));fclose($pipes[1]);
                        $hasAudio=proc_close($p)===0 && $kind==='audio';
                    }
                }
                $seconds=(float)$clip['seconds'];
                $input=$i+1;
                $audioArgs=array_merge($audioArgs,$hasAudio?['-stream_loop','-1','-i',$clip['path']]:['-f','lavfi','-i','anullsrc=r=48000:cl=stereo']);
                $audioFilters[]="[$input:a:0]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,apad,atrim=duration=$seconds,asetpts=PTS-STARTPTS[a$i]";
                $audioLabels[]="[a$i]";
                $originalAudio=$originalAudio||$hasAudio;
            }
        }
        production_render($ffmpeg, $clips, $tmp, $educational ? 'contain' : 'cover');
        if($originalAudio){
            $mux=$tmp.'.ambient.mp4';$generated[]=$mux;
            $audioFilters[]=implode('',$audioLabels).'concat=n='.count($audioLabels).':v=0:a=1[aout]';
            media_ffmpeg($ffmpeg,array_merge(['-i',$tmp],$audioArgs,['-filter_complex_threads','1','-filter_complex',implode(';',$audioFilters),'-map','0:v:0','-map','[aout]','-c:v','copy','-c:a','aac','-b:a','128k','-t',(string)$expected,'-movflags','+faststart',$mux]));
            if(!rename($mux,$tmp))throw new RuntimeException('No se pudo conservar el audio original');
        }
        $narrated = $educational && !empty($config['allow_local_narration']);
        if ($narrated) {
            $audio=$tmp.'.m4a'; $mux=$tmp.'.narrated.mp4'; $generated[]=$audio; $generated[]=$mux;
            local_narration_track($ffmpeg,$ffprobe,local_narration_binary($config['local_narration_binary']??null),(string)($plan['language']??''),$scenes,$audio);
            production_caption_mux($ffmpeg,$tmp,$audio,$scenes,$mux);
            if(abs(narration_duration($ffprobe,$mux)-$expected)>.5)throw new RuntimeException('Duración de audio inválida');
            if(!rename($mux,$tmp))throw new RuntimeException('No se pudo guardar locución');
        }
        $probe = media_probe($ffprobe, $tmp);
        if ($probe['codec'] !== 'h264' || $probe['width'] !== 720 || $probe['height'] !== 1280 || abs($probe['duration'] - $expected) > 0.5) {
            throw new RuntimeException(sprintf('Render no válido: %s %dx%d %.2fs (esperado h264 720x1280 %.2fs)', $probe['codec'], $probe['width'], $probe['height'], $probe['duration'], $expected));
        }
        // Verify that promised audio actually exists in the exported artifact.
        $audioVerified=false;
        if($originalAudio || $narrated){
            $p=proc_open([$ffprobe,'-v','error','-select_streams','a:0','-show_entries','stream=codec_name','-of','csv=p=0',$tmp],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
            if(!is_resource($p))throw new RuntimeException('No se pudo verificar el audio exportado');
            stream_set_timeout($pipes[1],30);
            $codec=trim((string)stream_get_contents($pipes[1],1024));fclose($pipes[1]);
            $audioVerified=proc_close($p)===0 && $codec==='aac';
            if(!$audioVerified)throw new RuntimeException('El vídeo exportado no contiene el audio AAC esperado');
        }
        if (asset_type($tmp) !== 'video/mp4') throw new RuntimeException('El render no es MP4');
        $bytes = (int)filesize($tmp);
        $hash = hash_file('sha256', $tmp);
        if (!chmod($tmp,0600)) throw new RuntimeException('No se pudo proteger el render');
        if (!rename($tmp, $root.'/'.$name)) throw new RuntimeException('No se pudo guardar el render');
    } catch (Throwable $e) {
        @unlink($tmp);
        throw $e;
    } finally { foreach($generated as $file) @unlink($file); }
    try {
        $db->beginTransaction();
        $s = $db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');
        $s->execute([$brand, $tenant]);
        if (!$s->fetchColumn()) throw new RuntimeException('Marca no disponible');
        $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,?,?)')
            ->execute([$tenant, $brand, $name, 'Montaje campaña '.$runId.'.mp4', 'video/mp4', $bytes]);
        $resource = (int)$db->lastInsertId();
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        @unlink($root.'/'.$name);
        throw $e;
    }
    return array_replace($plan, ['status' => 'exported', 'resource_id' => $resource, 'sha256' => $hash, 'bytes' => $bytes,
        'production_mode' => $originalAudio ? 'assigned_scenes_original_audio' : ($narrated ? ($illustrated ? 'illustrated_motion_local_speech' : 'educational_local_speech') : ($educational ? 'educational_text_silent' : ($stillCount === count($scenes) ? 'still_image_slideshow_silent' : ($stillCount > 0 ? 'mixed_stills_and_clips_silent' : 'assigned_clips_silent')))), 'verified' => ['codec' => $probe['codec'], 'width' => $probe['width'], 'height' => $probe['height'], 'duration' => round($probe['duration'], 2), 'audio_verified' => $audioVerified]]);
}

/** Burn scene-timed captions into the actual publication video, not just a sidecar. */
function production_caption_mux(string $ffmpeg,string $video,string $audio,array $scenes,string $output):void {
    $srt=tempnam(sys_get_temp_dir(),'studio-srt-');
    if($srt===false)throw new RuntimeException('Temporal no disponible');
    try {
        $captions=scene_subtitles(array_map(static fn($s)=>['duration_seconds'=>$s['duration_seconds'],'narration'=>$s['narration']??''],$scenes));
        if(trim($captions)==='' || file_put_contents($srt,$captions)===false)throw new RuntimeException('Subtítulos no disponibles');
        // tempnam uses a controlled filename; reject unexpected filter metacharacters.
        if(!preg_match('~^/[a-zA-Z0-9_./-]+$~D',$srt))throw new RuntimeException('Ruta temporal inválida');
        media_ffmpeg($ffmpeg,['-i',$video,'-i',$audio,'-map','0:v:0','-map','1:a:0','-vf',"subtitles=$srt:force_style='FontName=DejaVu Sans,FontSize=17,Outline=2,Alignment=2,MarginV=48'",'-c:v','libx264','-threads','2','-preset','veryfast','-pix_fmt','yuv420p','-c:a','aac','-movflags','+faststart',$output]);
    }finally{@unlink($srt);}
}

/** Assigns (or clears) the clip of one scene. Only video resources of the same tenant and brand. */
function production_assign_scene(PDO $db, int $tenant, int $runId, int $scene, ?int $resource, int $user): void {
    $s = $db->prepare('SELECT brand_id FROM orch_runs WHERE id=? AND tenant_id=?');
    $s->execute([$runId, $tenant]);
    $brand = $s->fetchColumn();
    if ($brand === false || $scene < 0 || $scene > 29) throw new InvalidArgumentException('Campaña o escena no válida');
    if ($resource === null) {
        $db->prepare('DELETE FROM orch_scene_assets WHERE run_id=? AND scene_index=? AND tenant_id=?')->execute([$runId, $scene, $tenant]);
        return;
    }
    $s = $db->prepare("SELECT 1 FROM brand_resources WHERE id=? AND tenant_id=? AND brand_id=? AND mime IN ('video/mp4','image/png','image/jpeg','image/webp')");
    $s->execute([$resource, $tenant, $brand]);
    if (!$s->fetchColumn()) throw new InvalidArgumentException('El recurso debe ser una imagen o MP4 de la misma marca');
    $db->prepare('INSERT INTO orch_scene_assets(run_id,scene_index,tenant_id,resource_id,assigned_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE resource_id=VALUES(resource_id),assigned_by=VALUES(assigned_by)')
        ->execute([$runId, $scene, $tenant, $resource, $user]);
}
