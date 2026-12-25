<?php
declare(strict_types=1);
require_once __DIR__.'/Assets.php';
require_once __DIR__.'/MediaTools.php';

function youtube_video_id(string $url):string {
 $u=parse_url(trim($url));
 if(!$u||strtolower($u['scheme']??'')!=='https'||isset($u['user'])||isset($u['pass'])||isset($u['port']))throw new InvalidArgumentException('Introduce un enlace HTTPS de YouTube.');
 $host=strtolower($u['host']??'');$path=$u['path']??'';$id='';
 if($host==='youtu.be'){$id=ltrim($path,'/');}
 elseif(in_array($host,['youtube.com','www.youtube.com','m.youtube.com','music.youtube.com'],true)){
  if($path==='/watch'){parse_str($u['query']??'',$query);$id=$query['v']??'';}
  elseif(preg_match('~^/(?:shorts|live|embed)/([A-Za-z0-9_-]{11})/?$~D',$path,$m))$id=$m[1];
 }
 if(!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{11}$/D',$id))throw new InvalidArgumentException('Solo se admite un vídeo individual de YouTube.');
 return $id;
}
function youtube_import_enabled():bool {
 return getenv('STUDIO_YOUTUBE_IMPORT_ENABLED')==='1'&&is_executable('/opt/studio-ytdlp/bin/yt-dlp')&&is_executable('/usr/bin/ffmpeg')&&is_executable('/usr/bin/ffprobe')&&is_executable('/usr/bin/prlimit')&&function_exists('proc_open');
}
function youtube_import_args(string $id,string $format,string $quality,string $dir):array {
 if(!preg_match('/^[A-Za-z0-9_-]{11}$/D',$id)||!in_array($format,['mp3','mp4'],true)||!in_array($quality,['360','720','1080'],true))throw new InvalidArgumentException('Formato o calidad no válidos.');
 $args=['/usr/bin/prlimit','--fsize=67108864','--cpu=90','--','/opt/studio-ytdlp/bin/yt-dlp','--ignore-config','--no-plugin-dirs','--no-cache-dir','--no-playlist','--no-progress','--no-warnings','--no-update','--socket-timeout','10','--retries','1','--fragment-retries','1','--concurrent-fragments','1','--max-filesize','50M','--match-filter','duration <= 600 & !is_live','--js-runtimes','node:/usr/local/bin/node','--ffmpeg-location','/usr/bin','--output',$dir.'/source.%(ext)s'];
 if($format==='mp3')array_push($args,'-f','bestaudio[filesize<=50M]/bestaudio','-x','--audio-format','mp3','--audio-quality','192K');
 else array_push($args,'-f','bestvideo[ext=mp4][vcodec^=avc1][height<='.$quality.']+bestaudio[ext=m4a]/best[ext=mp4][vcodec^=avc1][height<='.$quality.']','--merge-output-format','mp4');
 $args[]='--';$args[]='https://www.youtube.com/watch?v='.$id;return $args;
}
function youtube_import_execute(array $args,string $dir):void {
 // No request-derived shell strings, cookies, user configuration, credentials or proxy settings.
 $proc=proc_open($args,[0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,$dir,['PATH'=>'/usr/local/bin:/usr/bin:/bin','HOME'=>$dir,'LANG'=>'C.UTF-8']);
 if(!is_resource($proc))throw new RuntimeException('No se pudo iniciar el importador.');
 $deadline=hrtime(true)/1e9+85;$exit=-1;
 try{do{
  $st=proc_get_status($proc);if(!$st['running']){$exit=$st['exitcode'];break;}
  $total=0;foreach(glob($dir.'/*')?:[] as $f){clearstatcache(true,$f);if(is_file($f))$total+=(int)filesize($f);}
  if($total>120*1024*1024||hrtime(true)/1e9>$deadline)throw new RuntimeException('La descarga supera los límites de tiempo o tamaño.');
  usleep(200000);
 }while(true);}catch(Throwable $e){proc_terminate($proc,9);throw $e;}
 finally{$closed=proc_close($proc);}
 if(($exit>=0?$exit:$closed)!==0)throw new RuntimeException('No se pudo obtener el archivo. Prueba otra calidad o importa el original autorizado.');
}
function youtube_import_resource(PDO $db,int $tenant,int $brand,int $actor,string $url,string $format,string $quality,string $evidence):int {
 if(!youtube_import_enabled())throw new InvalidArgumentException('El importador directo no está habilitado en este servidor.');
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no disponible.');
 $id=youtube_video_id($url);$evidence=trim($evidence);
 if(mb_strlen($evidence)<10||mb_strlen($evidence)>500)throw new InvalidArgumentException('Documenta la autorización de descarga y reutilización (10–500 caracteres).');
 $q=$db->prepare('SELECT b.id FROM brands b JOIN tenants t ON t.id=b.tenant_id AND t.active=1 WHERE b.id=? AND b.tenant_id=?');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
 $lock=$db->query("SELECT GET_LOCK('studio_youtube_import_cpu',0)");if((int)$lock->fetchColumn()!==1)throw new InvalidArgumentException('Hay otra importación en curso. Inténtalo más tarde.');
 $dir=null;$target=null;$committed=false;
 try{
  asset_require_space(180*1024*1024);
  $dir=sys_get_temp_dir().'/studio-youtube-'.bin2hex(random_bytes(16));if(!mkdir($dir,0700))throw new RuntimeException('Almacenamiento temporal no disponible.');
  youtube_import_execute(youtube_import_args($id,$format,$quality,$dir),$dir);
  $file=$dir.'/source.'.$format;clearstatcache(true,$file);
  if(!is_file($file)||is_link($file)||!($size=filesize($file))||$size>52428800)throw new InvalidArgumentException('El resultado no está disponible o supera 50 MB.');
  $mime=library_asset_type($file);$streams=media_streams('/usr/bin/ffprobe',$file);
  if(!is_finite($streams['duration'])||$streams['duration']<=0||$streams['duration']>601)throw new InvalidArgumentException('Duración no admitida (máximo 10 minutos).');
  if($format==='mp3'&&($mime!=='audio/mpeg'||!$streams['audio']||$streams['audio']['codec']!=='mp3'||$streams['video']))throw new InvalidArgumentException('El resultado no es MP3 válido.');
  if($format==='mp4'&&($mime!=='video/mp4'||!$streams['video']||$streams['video']['codec']!=='h264'||$streams['video']['height']>(int)$quality))throw new InvalidArgumentException('El resultado no es MP4 H.264 válido.');
  $db->beginTransaction();$q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible.');
  $name=bin2hex(random_bytes(24));$target=asset_root().'/'.$name;
  if(!copy($file,$target)||!chmod($target,0600))throw new RuntimeException('No se pudo guardar el archivo.');
  $source='https://www.youtube.com/watch?v='.$id;
  $prov=['origin'=>'youtube_import','library_keep'=>true,'rights_review_required'=>true,'authorization_note'=>$evidence,'imported_by'=>$actor,'imported_at'=>gmdate('c'),'youtube_id'=>$id,'duration'=>$streams['duration'],'format'=>$format,'quality'=>$quality];
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,source_provider,source_url,provenance) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,'youtube-'.$id.'.'.$format,$mime,$size,'youtube',$source,json_encode($prov,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  $resource=(int)$db->lastInsertId();audit($db,$actor,$tenant,'resource.youtube_import','resource:'.$resource,['video_id'=>$id,'format'=>$format,'bytes'=>$size]);$db->commit();$committed=true;return $resource;
 }finally{
  if($db->inTransaction())$db->rollBack();
  if(!$committed&&$target&&is_file($target))unlink($target);
  if($dir&&is_dir($dir)){foreach(glob($dir.'/*')?:[] as $f){if(is_file($f)||is_link($f))unlink($f);}rmdir($dir);}
  $db->query("SELECT RELEASE_LOCK('studio_youtube_import_cpu')");
 }
}
