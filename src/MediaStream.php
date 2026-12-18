<?php
declare(strict_types=1);

/** Single byte ranges for authenticated media. Call only after access and file checks. */
function media_byte_range(int $size, ?string $range): ?array {
    if ($size <= 0) return null;
    if ($range === null) return [0, $size - 1];
    if (!preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $m) || ($m[1] === '' && $m[2] === '')) return null;
    if ($m[1] === '') {
        $suffix = (int)$m[2];
        return $suffix > 0 ? [max(0, $size - $suffix), $size - 1] : null;
    }
    $start = (int)$m[1];
    $end = $m[2] === '' ? $size - 1 : min($size - 1, (int)$m[2]);
    return $start < $size && $end >= $start ? [$start, $end] : null;
}

/** Stream bounded chunks without buffering the entire video or holding the session lock. */
function media_stream_file(string $path): void {
    $size = filesize($path);
    if (!$size) { http_response_code(404); return; }
    $range = $_SERVER['HTTP_RANGE'] ?? null;
    $bounds = media_byte_range($size, $range);
    header('Accept-Ranges: bytes');
    if ($bounds === null) {
        http_response_code(416);
        header('Content-Range: bytes */'.$size);
        header('Content-Length: 0');
        return;
    }
    [$start,$end] = $bounds;
    if ($range !== null) {
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    $left = $end - $start + 1;
    header('Content-Length: '.$left);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') return;
    $f = fopen($path, 'rb');
    if (!$f) return;
    try {
        if (fseek($f, $start) !== 0) return;
        while ($left > 0 && !feof($f) && !connection_aborted()) {
            $chunk = fread($f, min($left, 65536));
            if ($chunk === false || $chunk === '') break;
            echo $chunk;
            $left -= strlen($chunk);
        }
    } finally { fclose($f); }
}

/** A small, actual frame, never a placeholder. Cache is private and access must be checked first. */
function media_video_poster_path(string $path,string $digest,string $ffmpeg): string {
    if(!preg_match('/^[a-f0-9]{64}$/D',$digest)||!is_file($path)){throw new RuntimeException('Vídeo no disponible');}
    require_once __DIR__.'/MediaTools.php';
    $dir=asset_root().'/.video-posters-v2';
    if(!is_dir($dir)&&!@mkdir($dir,0700)&&!is_dir($dir)){throw new RuntimeException('Almacenamiento de portadas no disponible');}
    $cached=$dir.'/'.$digest.'.jpg';
    if(!is_file($cached)){
        // Keep only one extraction in flight per web container. No GPU or new media generation.
        $lock=@fopen($dir.'/.lock','c');
        if(!$lock){throw new RuntimeException('No se pudo acceder a las portadas');}
        $tmp=null;
        try{
            if(!flock($lock,LOCK_EX)){throw new RuntimeException('No se pudo bloquear la portada');}
            if(!is_file($cached)){
                $tmp=tempnam($dir,'frame-');
                if($tmp===false)throw new RuntimeException('Temporal no disponible');
                media_ffmpeg($ffmpeg,['-ss','0.2','-threads','1','-i',$path,'-map','0:v:0','-frames:v','1','-filter_threads','1','-vf','scale=360:640:force_original_aspect_ratio=decrease:force_divisible_by=2','-an','-threads','1','-c:v','mjpeg','-q:v','4','-f','image2','-update','1',$tmp],15);
                $info=@getimagesize($tmp);
                if(!$info||$info['mime']!=='image/jpeg'||filesize($tmp)>512*1024)throw new RuntimeException('Portada no válida');
                if(!@rename($tmp,$cached))throw new RuntimeException('No se pudo conservar la portada');
                // Bound disposable cache, never remove original files.
                $files=glob($dir.'/*.jpg')?:[];
                if(count($files)>256){
                    usort($files,static fn($a,$b)=>filemtime($a)<=>filemtime($b));
                    foreach(array_slice($files,0,count($files)-256) as $old)if($old!==$cached)@unlink($old);
                }
            }
        }catch(Throwable $e){throw new RuntimeException('No se pudo generar la portada del vídeo',0,$e);}
        finally{if(is_string($tmp)&&is_file($tmp))@unlink($tmp);flock($lock,LOCK_UN);fclose($lock);}
    }
    return $cached;
}
function media_video_poster(string $path,string $digest,string $ffmpeg): void {
    try{$cached=media_video_poster_path($path,$digest,$ffmpeg);}catch(Throwable $e){http_response_code(422);error_log('Video poster: '.$e->getMessage());return;}
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    media_stream_file($cached);
}

/** The browser's native Save video as… needs a filename even for inline playback.
 * Only call for known video/mp4 bytes; this never renames storage or converts a different format.
 */
function media_mp4_disposition(string $name,bool $download=false):string {
    $name=basename(str_replace('\\\\','/',$name));
    $name=preg_replace('/[\\x00-\\x1f\\x7f]/','',$name)??'';
    $name=preg_replace('/\\.(?:mp4|m4v|mov|webm|mkv|avi)$/iD','',$name)??'';
    $name=trim(mb_strcut($name,0,180,'UTF-8')," .");if($name==='')$name='video';
    $fallback=trim(preg_replace('/[^A-Za-z0-9._-]+/','-',$name)??'','.-_');if($fallback==='')$fallback='video';
    return ($download?'attachment':'inline').'; filename="'.$fallback.'.mp4"; filename*=UTF-8\'\''.rawurlencode($name.'.mp4');
}
