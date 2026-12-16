<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/DesignProposals.php';
require_once __DIR__.'/../src/Trivia.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];$uid=(int)$ctx['user']['id'];$root=!empty($ctx['user']['platform_admin']);
$config=studio_config();$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();
$brand=(int)($_GET['brand']??$_POST['brand']??($brands[0]['id']??0));if(!in_array($brand,array_map('intval',array_column($brands,'id')),true))$brand=(int)($brands[0]['id']??0);
$lang=(string)($_GET['lang']??$_POST['lang']??'es');if(!isset(TRIVIA_LANGS[$lang]))$lang='es';
$kind=(string)($_GET['kind']??'');$kind=in_array($kind,TRIVIA_KINDS,true)?$kind:null;
$langNames=['ca'=>'Català','es'=>'Castellano','en'=>'English','fr'=>'Français'];
$kindNames=['proverb'=>'Refranes','quote'=>'Citas','literature'=>'Literatura','discovery'=>'Descubrimientos','geography'=>'Geografía','science'=>'Ciencia','art'=>'Arte','history'=>'Historia'];
$verNames=['contrasted'=>'Contrastada: Wikidata y el artículo citan el nombre o la fecha completos','independent'=>'Independiente: una fuente ajena a Wikimedia coincide','cited'=>'Recogida con referencia impresa','single'=>'Una sola fuente'];
$error='';$notice='';
try{
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf'])){http_response_code(403);throw new InvalidArgumentException('La sesión ha caducado. Recarga la página.');}
  $action=(string)($_POST['action']??'');
  if($action==='design'){
   if(!$brand)throw new InvalidArgumentException('Crea una marca antes de diseñar.');
   $brief=trivia_design($db,$config,$tenant,$brand,$uid,(int)($_POST['item']??0));
   audit($db,$uid,$tenant,'trivia.design','brief:'.$brief,['item'=>(int)$_POST['item']]);
// nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string -- not SQL: a Location redirect to a fixed internal page with an integer id returned by the server.
   header('Location: graphic-create.php?brief='.$brief);exit;
  }
  if(!$root){http_response_code(403);throw new InvalidArgumentException('Solo Superadministración revisa el banco.');}
  if($action==='review'){trivia_review($db,$uid,(int)($_POST['item']??0),($_POST['decision']??'')==='approve');audit($db,$uid,$tenant,'trivia.review','item:'.(int)$_POST['item'],['decision'=>$_POST['decision']??'']);header('Location: trivia.php?lang='.$lang.'&brand='.$brand.'#review');exit;}
  if($action==='discover'){
   $k=(string)($_POST['kind']??'');if(!in_array($k,TRIVIA_KINDS,true))throw new InvalidArgumentException('Tipo no válido.');
   if(time()-(int)($_SESSION['trivia_discover']??0)<30)throw new InvalidArgumentException('Espera unos segundos entre búsquedas.');$_SESSION['trivia_discover']=time();
   $n=trivia_discover($db,$lang,$k,random_int(1,1000000));audit($db,$uid,$tenant,'trivia.discover',$lang.':'.$k,['added'=>$n]);
   $notice=$n?$n.' preguntas nuevas en el banco.':'Ninguna pregunta nueva: la fuente no respondió o ya estaban en el banco. Prueba otro tipo.';
  }
 }
}catch(InvalidArgumentException $e){$error=$e->getMessage();}catch(Throwable $e){error_log('trivia: '.$e->getMessage());$error='No se pudo completar la acción. Comprueba las migraciones.';}
$items=[];$stats=[];$pending=[];
try{
 $items=$brand?trivia_next($db,$tenant,$brand,$lang,$kind,6):[];$stats=trivia_stats($db);
 if($root){$p=$db->prepare("SELECT * FROM trivia_items WHERE language=? AND status='pending' ORDER BY id DESC LIMIT 12");$p->execute([$lang]);$pending=array_map('trivia_row',$p->fetchAll());}
}catch(Throwable $e){error_log('trivia list: '.$e->getMessage());$error=$error?:'El banco de preguntas no está disponible. Comprueba las migraciones.';}
$count=static fn(string $l,?string $k=null,array $st=['ready','approved'])=>array_sum(array_map(static fn($byStatus)=>array_sum(array_intersect_key($byStatus,array_flip($st))),$k?[$stats[$l][$k]??[]]:($stats[$l]??[])));
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Preguntas y curiosidades · Propuestas</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="identity.css?v=11"><link rel="stylesheet" href="trivia.css?v=2"><script src="studio.js?v=20261215nav2" defer></script></head>
<body><main class="trivia-page">
<header class="cw-header"><div><a href="proposals.php?templates=1&amp;origin=all&amp;brand=<?=$brand?>">← Ideas y plantillas</a><h1>Preguntas y curiosidades</h1><p>Preguntas nuevas cada día en cada idioma, a partir de fuentes públicas: refranes recogidos en colecciones impresas, citas de autores de dominio público, literatura, arte, historia, geografía, ciencia y descubrimientos. Cada pregunta lleva sus fuentes y no se repite en la misma marca.</p></div></header>
<form method="get" class="trivia-filters" aria-label="Filtros">
 <label>Marca<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label>
 <label>Idioma<select name="lang"><?php foreach($langNames as $k=>$n):?><option value="<?=$k?>" <?=$lang===$k?'selected':''?>><?=h($n)?> (<?=$count($k)?>)</option><?php endforeach;?></select></label>
 <label>Tipo<select name="kind"><option value="">Todos</option><?php foreach($kindNames as $k=>$n):?><option value="<?=$k?>" <?=$kind===$k?'selected':''?>><?=h($n)?> (<?=$count($lang,$k)?>)</option><?php endforeach;?></select></label>
 <button class="cw-primary">Ver otra tanda</button>
</form>
<?php if($error):?><p role="alert" class="trivia-alert"><?=h($error)?></p><?php endif;?><?php if($notice):?><p role="status" class="trivia-notice"><?=h($notice)?></p><?php endif;?>
<?php if(!$brands):?><p class="trivia-empty">Crea una marca para diseñar preguntas con su identidad.</p>
<?php elseif(!$items&&!$error):?><p class="trivia-empty">No quedan preguntas nuevas de este tipo para esta marca en <?=h($langNames[$lang])?>. El banco se amplía automáticamente cada pocos minutos; vuelve más tarde o elige otro tipo.</p><?php endif;?>
<section class="trivia-grid" aria-label="Preguntas disponibles"><?php foreach($items as $it):[$head,$quote]=array_pad(explode("\n",$it['question'],2),2,'');?>
<article class="trivia-card" lang="<?=h($it['language'])?>">
 <p class="trivia-kind"><?=h($kindNames[$it['kind']])?> · <span title="<?=h($verNames[$it['verification']]??'')?>"><?=h(['contrasted'=>'Contrastada','independent'=>'Fuente independiente','cited'=>'Con referencia','single'=>'Revisada'][$it['verification']]??'')?></span></p>
 <h2><?=h($head)?></h2><?php if($quote!==''):?><blockquote><?=h($quote)?></blockquote><?php endif;?>
 <ol class="trivia-options" type="A"><?php foreach($it['options'] as $o):?><li<?=$o===$it['answer']?' class="is-answer"':''?>><?=h($o)?><?php if($o===$it['answer']):?> <span class="trivia-badge">Solución</span><?php endif;?></li><?php endforeach;?></ol>
 <details><summary>Explicación y fuentes</summary><p><?=h($it['explanation'])?></p><ul><?php foreach($it['sources'] as $s):?><li><a href="<?=h($s['url'])?>" rel="noopener noreferrer" target="_blank"><?=h($s['name'])?></a> · <?=h($s['license'])?></li><?php endforeach;?></ul></details>
 <form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="design"><input type="hidden" name="item" value="<?=(int)$it['id']?>"><input type="hidden" name="brand" value="<?=$brand?>"><input type="hidden" name="lang" value="<?=h($lang)?>"><button class="cw-primary">Diseñar carrusel</button></form>
</article><?php endforeach;?></section>
<?php if($root):?>
<section class="trivia-admin" id="review" aria-labelledby="trivia-admin-title">
 <h2 id="trivia-admin-title">Banco de preguntas · Superadministración</h2>
 <table class="trivia-stats"><thead><tr><th>Idioma</th><?php foreach($kindNames as $n):?><th><?=h($n)?></th><?php endforeach;?><th>Pendientes</th></tr></thead><tbody>
 <?php foreach($langNames as $l=>$n):?><tr><th><?=h($n)?></th><?php foreach($kindNames as $k=>$_):?><td><?=$count($l,$k)?></td><?php endforeach;?><td><?=$count($l,null,['pending'])?></td></tr><?php endforeach;?></tbody></table>
 <form method="post" class="trivia-discover"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="discover"><input type="hidden" name="brand" value="<?=$brand?>"><input type="hidden" name="lang" value="<?=h($lang)?>">
  <label>Buscar ahora en <?=h($langNames[$lang])?><select name="kind"><?php foreach($kindNames as $k=>$n):?><option value="<?=$k?>"><?=h($n)?></option><?php endforeach;?></select></label><button class="cw-secondary">Buscar en las fuentes</button></form>
 <p class="trivia-help">El worker amplía el banco solo: un idioma y un tipo en cada pasada, cada idioma como máximo cada 20 minutos. Las preguntas con una sola fuente esperan revisión aquí antes de mostrarse a los clientes.</p>
 <?php if(!$pending):?><p>No hay preguntas pendientes de revisión en <?=h($langNames[$lang])?>.</p><?php endif;?>
 <?php foreach($pending as $it):?><article class="trivia-review"><p><strong><?=h(str_replace("\n",' ',$it['question']))?></strong> → <?=h($it['answer'])?></p><p><?=h($it['explanation'])?> <?php foreach($it['sources'] as $s):?><a href="<?=h($s['url'])?>" rel="noopener noreferrer" target="_blank"><?=h($s['name'])?></a> <?php endforeach;?></p>
  <form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="review"><input type="hidden" name="item" value="<?=(int)$it['id']?>"><input type="hidden" name="lang" value="<?=h($lang)?>"><input type="hidden" name="brand" value="<?=$brand?>"><button class="cw-primary" name="decision" value="approve">Aprobar</button> <button class="cw-secondary" name="decision" value="reject">Descartar</button></form></article><?php endforeach;?>
</section><?php endif;?>
</main></body></html>
