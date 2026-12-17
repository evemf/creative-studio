<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Knowledge.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];
header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');header('Cache-Control: no-store');
try{
 if($_SERVER['REQUEST_METHOD']!=='POST'||!is_string($_POST['csrf']??null)||empty($_SESSION['csrf'])||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){http_response_code(403);throw new InvalidArgumentException('Sesión no válida. Recarga la página.');}
 $brand=filter_var($_POST['brand']??null,FILTER_VALIDATE_INT);$q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=?');$q->execute([$brand,$tenant]);if(!$brand||!$q->fetchColumn())throw new InvalidArgumentException('Selecciona una marca de tu espacio.');
 $uid=(int)$ctx['user']['id'];session_write_close();
 $type=$_POST['type']??'';$title='';$body='';$origin='manual';$mime='text/plain';$kind='document';
 if($type==='document'){
  $f=$_FILES['file']??[];if(($f['error']??1)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name']))throw new InvalidArgumentException('No se recibió el documento. Comprueba el límite de subida.');
  $name=basename((string)$f['name']);[$body,$mime]=knowledge_extract($f['tmp_name'],$name);$title=mb_substr(pathinfo($name,PATHINFO_FILENAME),0,190);$origin='upload:'.$name;
 }elseif($type==='text'){
  $body=trim((string)($_POST['body']??''));$title=trim((string)($_POST['title']??''))?:'Información de marca';$kind='document';
 }elseif($type==='link'){
  $url=trim((string)($_POST['url']??''));$parts=parse_url($url);
  if(strlen($url)>2000||!filter_var($url,FILTER_VALIDATE_URL)||!is_array($parts)||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||isset($parts['user'])||isset($parts['pass']))throw new InvalidArgumentException('Introduce una URL HTTP o HTTPS válida, sin credenciales.');
  $title=trim((string)($_POST['title']??''))?:'Referencia: '.($parts['host']??'web');$note=trim((string)($_POST['body']??''));$body="Enlace de referencia aportado por la marca (contenido externo no recuperado ni verificado): ".$url.($note!==''?"\nNotas aportadas: ".$note:'');$origin='reference_url';$kind='resource';
 }else throw new InvalidArgumentException('Tipo de material no admitido.');
 $r=knowledge_add($db,$tenant,$brand,null,$kind,mb_substr($title,0,190),$body,$uid,$origin,$mime);
 studio_json_response(['ok'=>true,'id'=>$r['id'],'duplicate'=>$r['duplicate'],'message'=>$type==='link'?'Enlace guardado como referencia; contenido externo sin importar.':($r['duplicate']?'Ya estaba guardado.':'Fuente guardada para el equipo.')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(Throwable $e){if(http_response_code()<400)http_response_code(422);error_log('Brand intake: '.$e->getMessage());studio_json_response(['ok'=>false,'error'=>$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo guardar la fuente. Comprueba la configuración de documentos.'],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);}
