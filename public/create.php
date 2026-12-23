<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CustomerWorkspace.php';
require_once __DIR__.'/../src/WorkspaceScope.php';
session_boot();$db=db();$ctx=auth_require_role($db,'editor');$tenant=(int)$ctx['tenant'];
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql().brand_access_sql().' ORDER BY name');
$q->execute([$tenant]);$brands=array_values(array_filter($q->fetchAll(),static fn($b)=>brand_access_allows((int)$b['id'],'editor')));
$brand=customer_workspace_brand($brands,$_GET['brand']??$_SESSION['brand_selection'][$tenant]??($brands[0]['id']??0));
if(!$brand&&count($brands)===1)$brand=(int)$brands[0]['id'];
$link=static fn($url)=>h(customer_workspace_link($url,$brand));
$groups=[
 'Identidad audiovisual'=>[
 ['Crear mi avatar o personaje','Fotografías, cámara e identidad digital','avatar.php#personal'],
 ['Clonar mi voz en catalán','Graba, revisa y prueba una voz privada','private-voice.php'],
 ['Crear mi doble digital','Combina tu imagen con una locución','digital-double.php'],
 ['Interpretar con cámara','Expresiones faciales, cuerpo y manos de un personaje 3D','avatar-live.php']],
 'Vídeo, animación y sonido'=>[
 ['Generar vídeo con IA','Planifica y genera planos','video-director.php'],
 ['Animar una imagen','Movimiento por elementos y capas','scene-motion.php'],
 ['Montar un reel','Combina escenas, audio y títulos','reel.php'],
 ['Crear una locución','Texto a voz, voces y narración','voice.php'],
 ['Crear un pódcast','Conversación a dos voces a partir de tus documentos','podcasts.php'],
 ['Transcribir y subtitular','Convierte audio o vídeo en texto','subtitles.php']],
 'Imagen, diseño y formación'=>[
 ['Post o carrusel','Composiciones gráficas para redes','graphic-create.php'],
 ['Story','Diseña historias verticales','story-create.php'],
 ['Diseño manual','Composiciones editables','design.php'],
 ['Microformación','Explicaciones visuales paso a paso','teaching.php'],
 ['Presentación','Diapositivas con tu marca','presentations.php']],
 'Publicación'=>[['Usar un archivo existente','Prepara un borrador sin generar nuevos recursos','quick.php']]];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Estudios de creación · Creative Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="identity.css?v=10"><link rel="stylesheet" href="navigation-v2.css"><link rel="stylesheet" href="tools.css?v=1"><script src="studio.js?v=20261223studios" defer></script><script src="tools.js?v=2" defer></script></head><body><main class="tools-workspace" data-workspace-brand="<?=$brand?>"><?=auth_banner($db)?><header class="tools-header"><div><h1>Estudios de creación</h1><p>Elige lo que quieres crear. El asistente puede hacerlo por ti, o puedes trabajar directamente en cada estudio.</p><a href="<?=$link('assistant.php')?>">Crear con el asistente →</a></div><label>Buscar un estudio<input id="tool-search" type="search" autocomplete="off" placeholder="Avatar, voz, vídeo…"></label></header>
<?php if($brands):?><form method="get" class="plain-form"><label>Marca de trabajo<select name="brand" required><option value="">Selecciona una marca</option><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=((int)$b['id']===$brand)?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><button>Seleccionar</button></form>
<?php if($brand):?><nav class="tool-tabs" aria-label="Categorías de creación"><button type="button" data-category="all" aria-pressed="true">Todos</button><?php foreach(array_keys($groups) as $i=>$group):?><button type="button" data-category="<?=$i?>" aria-pressed="false"><?=h($group)?></button><?php endforeach;?></nav><p id="tool-empty" hidden role="status">No hay resultados para esta búsqueda.</p>
<?php $i=0;foreach($groups as $group=>$cards):?><section class="tool-group" data-group="<?=$i++?>"><h2><?=h($group)?></h2><div class="tool-grid"><?php foreach($cards as [$title,$desc,$url]):?><a class="tool-card" href="<?=$link($url)?>"><span class="tool-copy"><strong><?=h($title)?></strong><span><?=h($desc)?></span></span><b aria-hidden="true">›</b></a><?php endforeach;?></div></section><?php endforeach;?>
<?php else:?><p>Selecciona la marca para que tus nuevos recursos se guarden en el espacio correcto.</p><?php endif;?>
<?php else:?><p>No tienes una marca disponible para editar. <a href="brand.php">Consulta tus marcas</a>.</p><?php endif;?>
<section class="tool-group"><a href="<?=$link('tools.php')?>">Explorar todas las herramientas, investigación y análisis →</a></section></main></body></html>
