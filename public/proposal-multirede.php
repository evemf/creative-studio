<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/ProposalActions.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$actor=(int)$ctx['user']['id'];
$results=[];$error='';$brand=0;
try{
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!is_string($_POST['csrf']??null)||empty($_SESSION['csrf'])||!hash_equals($_SESSION['csrf'],$_POST['csrf']))throw new InvalidArgumentException('Sesión caducada.');
 foreach(['source','id','op','network'] as $k)if(!is_string($_POST[$k]??null))throw new InvalidArgumentException('Datos no válidos.');
 if(!in_array($_POST['op'],['publish','schedule','distribute'],true))throw new InvalidArgumentException('Acción no válida.');
 $targets=$_POST['targets']??[];if(!is_array($targets)||count($targets)>4||array_filter($targets,static fn($n)=>!is_string($n)||!isset(STUDIO_NETWORK_PROFILES[$n])))throw new InvalidArgumentException('Destinos no válidos.');
 $targets=array_values(array_unique($targets));if(count($targets)<2)throw new InvalidArgumentException('Selecciona al menos dos redes.');
 $source=$_POST['source'];$id=$_POST['id'];$owner=proposal_action_owner($db,$tenant,$source,$id);$brand=$owner?:max(0,(int)($_POST['brand']??0));
 if(!$brand||!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Selecciona una marca editable.');
 foreach($targets as $network){
  try{
   $caption=$network===$_POST['network']&&is_string($_POST['caption_override']??null)?$_POST['caption_override']:null;
   $pub=$source==='design'?proposal_prepare_draft($db,$tenant,$actor,$source,$id,$brand,$network):catalogue_prepare_draft($db,$tenant,$brand,$actor,$source,$id,$network,$caption);
   $results[]=['network'=>$network,'publication'=>$pub,'language'=>catalogue_language_mismatch($db,$tenant,$brand,$pub)];
  }catch(Throwable $e){error_log('Multi-network proposal: '.get_class($e));$results[]=['network'=>$network,'error'=>$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo preparar este destino.'];}
 }
}catch(InvalidArgumentException $e){http_response_code(422);$error=$e->getMessage();}
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'self'");
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Preparación multirred · Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css"><link rel="stylesheet" href="publishing-hub.css"></head><body><main class="ph-shell"><?=auth_banner($db)?><header class="ph-heading"><div><h1>Preparación multirred</h1><p>Un mismo concepto, un borrador independiente por destino. No se ha publicado nada.</p></div></header><?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?><?php foreach($results as $r):?><section class="ph-panel"><h2><?=h(studio_network($r['network'])['name'])?></h2><?php if(isset($r['error'])):?><p role="alert"><?=h($r['error'])?></p><?php elseif($r['language']):?><a href="content-variant.php?<?=h(http_build_query(['source'=>'publication','id'=>$r['publication'],'language'=>$r['language'],'then'=>'publish']))?>">Revisar idioma antes de publicar</a><?php else:?><a href="publish-review.php?id=<?=(int)$r['publication']?>">Revisar borrador adaptado</a> · <a href="proposal-edit.php?id=<?=(int)$r['publication']?>">Editar</a><?php endif;?></section><?php endforeach;?><p><a href="batch-publish.php?brand=<?=(int)$brand?>">Programar borradores en conjunto</a> · <a href="proposals.php">Volver a propuestas</a></p></main></body></html>
