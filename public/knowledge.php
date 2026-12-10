<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Knowledge.php';
session_boot();header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'");
$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$_SESSION['csrf']??=bin2hex(random_bytes(32));$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){http_response_code(403);exit('Sesión caducada');}
 try{
 if(($_POST['action']??'')==='delete'){
 $db->prepare('DELETE FROM studio_knowledge_documents WHERE tenant_id=? AND id=?')->execute([$tenant,(int)($_POST['id']??0)]);
 }else{
 $body=$_POST['body']??'';$title=$_POST['title']??'';
 if(!is_string($body)||!is_string($title))throw new InvalidArgumentException('Datos inválidos');
 $f=$_FILES['document']??null;
 if($f&&$f['error']!==UPLOAD_ERR_NO_FILE){
 if($f['error']!==UPLOAD_ERR_OK||$f['size']>200000||!is_uploaded_file($f['tmp_name'])||!in_array(strtolower(pathinfo($f['name'],PATHINFO_EXTENSION)),['txt','md'],true))throw new InvalidArgumentException('Solo TXT o Markdown de hasta 200 KB.');
 $body=file_get_contents($f['tmp_name']);if(!is_string($body))throw new InvalidArgumentException('No se pudo leer el archivo.');
 }
 StudioKnowledge::add($db,$tenant,(int)($_POST['brand']??0),$title,$body);
 }
 header('Location: knowledge.php');exit;
 }catch(InvalidArgumentException $e){$error=$e->getMessage();}
}
$s=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? ORDER BY name');$s->execute([$tenant]);$brands=$s->fetchAll();
$s=$db->prepare('SELECT k.id,k.title,k.created_at,b.name FROM studio_knowledge_documents k JOIN brands b ON b.id=k.brand_id AND b.tenant_id=k.tenant_id WHERE k.tenant_id=? ORDER BY k.id DESC LIMIT 100');$s->execute([$tenant]);$docs=$s->fetchAll();
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Conocimiento · Eveliax Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"></head><body><main><?=auth_banner($db)?><h1>Conocimiento de marca</h1><p><a href="index.php">Campañas</a> · <a href="assistant.php">Asistente IA</a></p><p>Documentación privada para fundamentar contenidos. No incluyas información sin autorización.</p><?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><label>Marca<select name="brand" required><?php foreach($brands as $b):?><option value="<?=$b['id']?>"><?=h($b['name'])?></option><?php endforeach;?></select></label><label>Título<input name="title" maxlength="180" required></label><label>Información<textarea name="body" maxlength="200000"></textarea></label><label>O archivo TXT/Markdown<input type="file" name="document" accept=".txt,.md"></label><button name="action" value="add" <?=!$brands?'disabled':''?>>Añadir conocimiento</button></form><h2>Documentos</h2><?php foreach($docs as $d):?><article class="panel"><strong><?=h($d['title'])?></strong><p><?=h($d['name'])?> · <?=h($d['created_at'])?></p><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="id" value="<?=$d['id']?>"><button name="action" value="delete">Eliminar documento</button></form></article><?php endforeach;?></main></body></html>
