<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/TeachingDelivery.php';
session_boot();header('Content-Type: application/json');header('Cache-Control: no-store');
function teaching_reply(int $status,array $body):never{http_response_code($status);echo json_encode($body,JSON_UNESCAPED_UNICODE);exit;}
$db=db();$ctx=auth_context($db);
if($_SERVER['REQUEST_METHOD']!=='POST'||!$ctx||empty($_SESSION['csrf'])||!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??''))||(!($ctx['user']['platform_admin']??false)&&(ROLES[$ctx['user']['role']]??0)<ROLES['editor']))teaching_reply(403,['error'=>'Sesión o permisos no válidos.']);
$tenant=(int)$ctx['tenant'];$actor=(int)$ctx['user']['id'];session_write_close();$out=null;$path=null;$lock=null;
try{
 $brand=(int)($_POST['brand']??0);$q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=?');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
 $platform=(string)($_POST['platform']??'');studio_network($platform);
 $input=['title'=>(string)($_POST['title']??''),'steps'=>array_values(array_filter(array_map('trim',preg_split('/\R/u',trim((string)($_POST['steps']??'')))?:[]),fn($s)=>$s!=='')),'format'=>(string)($_POST['format']??''),'style'=>(string)($_POST['style']??''),'design'=>is_array($_POST['board']??null)?$_POST['board']:[]];teaching_board($input);
 $caption=teaching_delivery_caption($input,$platform);$aspect=match($input['format']){'story'=>'9:16','portrait'=>'4:5','square'=>'1:1','wide'=>'16:9',default=>throw new InvalidArgumentException('Formato no disponible')};
// nosemgrep: php.lang.security.injection.tainted-callable.tainted-callable -- array_map over a fixed list of field names with an int cast; the callable is a literal closure.
 $ids=array_map(fn($k)=>(int)($_POST[$k]??0),['voice_id','music_id','effect_id']);$external=($_POST['external_audio']??'')==='1';$expected=($_POST['audio_expected']??'')==='1';
 if((array_filter($ids)||$external||$expected)&&($_POST['audio_rights']??'')!=='1')throw new InvalidArgumentException('Confirma los derechos de audio.');
 $sources=teaching_delivery_sources($db,$tenant,$brand,$ids);
 if($input['style']==='photo_chalk'){$bg=teaching_photo_resource($db,$tenant,$brand);$q=$db->prepare('SELECT id,original_name,source_provider,source_license,source_author,source_url,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=?');$q->execute([$tenant,$brand,$bg]);$sources[]=studio_license_resource($q->fetch());}studio_license_assert_sources($sources);
 $file=$_FILES['video']??[];$tmp=$file['tmp_name']??'';if(($file['error']??1)!==UPLOAD_ERR_OK||!is_uploaded_file($tmp)||!filesize($tmp)||filesize($tmp)>52428800)throw new InvalidArgumentException('Vídeo inválido o superior a 50 MB. Revisa el límite de subida.');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);if(!in_array($mime,['video/mp4','video/webm'],true))throw new InvalidArgumentException('Formato de vídeo no admitido.');
 $seconds=filter_var($_POST['render_seconds']??null,FILTER_VALIDATE_FLOAT);if($seconds===false||!is_finite($seconds)||$seconds<4||$seconds>180)throw new InvalidArgumentException('Duración no válida.');
 $cfg=studio_config();$ffprobe=$cfg['ffprobe_binary']??'/usr/bin/ffprobe';$root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible.');
 asset_require_space(2*52428800);$lock=fopen($root.'/.convert-'.$tenant,'c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new InvalidArgumentException('Hay otra conversión activa. Conserva el vídeo y vuelve a intentarlo.');
 $before=media_streams($ffprobe,$tmp,false);if(!$before['video']||(is_finite($before['duration'])&&abs($before['duration']-$seconds)>max(1.5,$seconds*.08))||($expected&&!$before['audio'])||$before['video']['width']*$before['video']['height']>9000000)throw new InvalidArgumentException('La grabación está incompleta o no contiene el audio seleccionado.');
 $out=$root.'/'.bin2hex(random_bytes(24)).'.mp4';
 if(!($cfg['allow_media_conversion']??false))throw new InvalidArgumentException('Activa allow_media_conversion y comprueba FFmpeg para preparar MP4.');
 media_convert_mp4($cfg['ffmpeg_binary']??'/usr/bin/ffmpeg',$tmp,$out,$aspect);$info=media_streams($ffprobe,$out);$size=filesize($out);
 if(!$size||$size>52428800||asset_type($out)!=='video/mp4'||($info['video']['codec']??'')!=='h264'||($expected&&($info['audio']['codec']??'')!=='aac')||abs($info['duration']-$seconds)>max(1.5,$seconds*.08))throw new InvalidArgumentException('El MP4 no supera el control de formato, duración o audio.');
 $name=bin2hex(random_bytes(24));$path=$root.'/'.$name;if(!rename($out,$path)||!chmod($path,0600))throw new RuntimeException('No se pudo guardar el vídeo.');
 $db->beginTransaction();$q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Cliente no disponible.');
 $q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=? FOR UPDATE');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
 teaching_delivery_sources($db,$tenant,$brand,$ids);
 $db->prepare("INSERT INTO publications(tenant_id,brand_id,caption,platform,format,status) VALUES(?,?,?,?,'feed','draft')")->execute([$tenant,$brand,$caption,$platform]);$id=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO publication_assets(publication_id,tenant_id,filename,mime,bytes,position) VALUES(?,?,?,'video/mp4',?,1)")->execute([$id,$tenant,$name,$size]);
 audit($db,$actor,$tenant,'publication.delivery_origin','publication:'.$id,['sources'=>$sources,'teaching_board'=>true,'external_audio'=>$external,'audio_rights_confirmed'=>($_POST['audio_rights']??'')==='1','duration'=>$info['duration'],'filter'=>mb_substr((string)($_POST['filter']??'none'),0,32),'export_filename'=>$name]);$db->commit();$path=null;teaching_reply(200,['publication'=>$id]);
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($path&&is_file($path))@unlink($path);if($out&&is_file($out))@unlink($out);error_log('Teaching delivery: '.get_class($e));teaching_reply(422,['error'=>$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo preparar el MP4. Comprueba FFmpeg y almacenamiento.']);}
