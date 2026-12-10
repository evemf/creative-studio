<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CatalanVoiceAccess.php';
require_once __DIR__.'/../src/Assets.php';
require_once __DIR__.'/../src/SpeechService.php';
session_boot();
$db=db();$ctx=auth_context($db);
if(!$ctx){header('Location: index.php');exit;}
$tenant=(int)$ctx['tenant'];$role=$ctx['user']['platform_admin']?4:(ROLES[$ctx['user']['role']]??0);
if(!catalan_voice_can_manage($db,$ctx)){http_response_code(403);exit('Estudi privat de la titular de la veu.');}
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();
$brand=(int)($_POST['brand']??$_GET['brand']??($brands[0]['id']??0));
if(!in_array($brand,array_map('intval',array_column($brands,'id')),true))$brand=0;
$flash='';$url=rtrim((string)getenv('STUDIO_ZIPVOICE_URL'),'/');$token=(string)getenv('STUDIO_ZIPVOICE_TOKEN');
$configured=$url==='http://eveliax-zipvoice:8000'&&preg_match('/^[a-zA-Z0-9._~-]{32,256}$/D',$token);
header("Content-Security-Policy: default-src 'self'; media-src 'self' blob:; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!$brand||!hash_equals($csrf,(string)($_POST['csrf']??'')))throw new InvalidArgumentException('Sessió o marca no vàlida.');
  if(($_POST['action']??'')==='save'){
   if(empty($_POST['consent']))throw new InvalidArgumentException('Cal autoritzar l’ús de la veu.');
   voice_guided_save($db,$tenant,$brand,(int)($_POST['prompt']??-1),$_FILES['sample']??[]);
   header('Location: catalan-voice.php?brand='.$brand.'&saved=1');exit;
  }
  if(($_POST['action']??'')==='generate'){
   if(!$configured)throw new InvalidArgumentException('Servei ZipVoice-CA no configurat.');
   if(empty($_POST['consent']))throw new InvalidArgumentException('Cal autoritzar la síntesi.');
   $text=trim((string)($_POST['text']??''));
   if(!preg_match('//u',$text)||mb_strlen($text)<3||mb_strlen($text)>500)throw new InvalidArgumentException('Escriu entre 3 i 500 caràcters.');
   $q=$db->prepare("SELECT filename,transcript FROM voice_samples WHERE id=? AND tenant_id=? AND brand_id=? AND language='ca' AND transcript IS NOT NULL");
   $q->execute([(int)($_POST['sample_id']??0),$tenant,$brand]);$r=$q->fetch();
   if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file($ref=voice_root().'/'.$r['filename']))throw new InvalidArgumentException('Mostra no disponible.');
   if(!$db->query("SELECT GET_LOCK('studio_zipvoice',0)")->fetchColumn())throw new InvalidArgumentException('Motor ocupat.');
   $path=null;
   try{
    session_write_close();
    $result=speech_call(['url'=>$url,'token'=>$token],'/clone',['text'=>$text,'prompt_text'=>$r['transcript'],'file'=>new CURLFile($ref,'application/octet-stream','reference')],false,300,null);
    $wav=base64_decode((string)($result['audio_b64']??''),true);
    if(!is_string($wav)||strlen($wav)<100||strlen($wav)>20*1024*1024||substr($wav,0,4)!=='RIFF'||substr($wav,8,4)!=='WAVE')throw new RuntimeException('Àudio invàlid.');
    $root=asset_root();asset_require_space(strlen($wav));
    if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Emmagatzematge no disponible.');
    $name=bin2hex(random_bytes(24));$path=$root.'/'.$name;
    if(file_put_contents($path,$wav)!==strlen($wav)||!chmod($path,0600))throw new RuntimeException('No s’ha pogut desar.');
    $db->beginTransaction();
    $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new RuntimeException('Marca no disponible.');
    $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,?,?)')->execute([$tenant,$brand,$name,'Locució ca ZipVoice '.gmdate('Y-m-d H-i-s').'.wav','audio/wav',strlen($wav)]);
    $id=(int)$db->lastInsertId();$db->commit();$path=null;
    header('Location: catalan-voice.php?brand='.$brand.'&resource='.$id);exit;
   }finally{if($db->inTransaction())$db->rollBack();if($path&&is_file($path))unlink($path);$db->query("SELECT RELEASE_LOCK('studio_zipvoice')");}
  }
  throw new InvalidArgumentException('Acció no vàlida.');
 }catch(InvalidArgumentException $e){$flash=$e->getMessage();}catch(Throwable $e){error_log('Catalan voice: '.$e->getMessage());$flash='No s’ha pogut completar la tasca. Comprova el servei privat i els registres.';}
}
$q=$db->prepare("SELECT id,transcript,created_at FROM voice_samples WHERE tenant_id=? AND brand_id=? AND language='ca' AND transcript IS NOT NULL ORDER BY id DESC");$q->execute([$tenant,$brand]);$samples=$q->fetchAll();
$done=$brand?voice_guided_done($db,$tenant,$brand):[];
$resource=null;
if(isset($_GET['resource'])){$q=$db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime='audio/wav' AND original_name LIKE 'Locució ca ZipVoice %'");$q->execute([$tenant,$brand,(int)$_GET['resource']]);$resource=$q->fetch();}
$t=fn()=>'<input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="brand" value="'.$brand.'">';
?><!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>La meva veu · Creative Studio</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="voice-workspace.css"><link rel="stylesheet" href="catalan-voice.css"><script src="studio.js" defer></script><script src="catalan-voice.js" defer></script></head><body class="voice-page"><main class="voice-studio campaign-workspace"><?=auth_banner($db)?>
<header class="voice-heading"><div><h1>La meva veu en català</h1><p>Enregistrament privat, corpus i clonació neuronal de referència.</p></div><a href="voice.php?brand=<?=$brand?>">← Veus</a></header>
<form method="get" class="plain-form"><label>Marca pròpia (una sola persona per marca)<select name="brand"><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><button>Obre</button></form>
<?php if($flash):?><p role="alert"><?=h($flash)?></p><?php endif;if(isset($_GET['saved'])):?><p role="status">Mostra desada.</p><?php endif;?>
<?php if($brand):?><div class="ca-studio-grid"><section class="panel"><h2>1. Estudi d’enregistrament</h2><p><?=count($done)?> / <?=count(CATALAN_PROMPTS)?> frases enregistrades</p><progress value="<?=count($done)?>" max="<?=count(CATALAN_PROMPTS)?>"></progress>
<form method="post" enctype="multipart/form-data" id="ca-record"><?=$t()?><input type="hidden" name="action" value="save">
<label>Text de referència<select name="prompt" id="ca-prompt"><?php foreach(CATALAN_PROMPTS as $i=>$p):?><option value="<?=$i?>" <?=($i=== (array_values(array_diff(array_keys(CATALAN_PROMPTS),$done))[0]??0))?'selected':''?>><?=in_array($i,$done,true)?'✓ ':''?><?=h($p)?></option><?php endforeach;?></select></label><p class="ca-script" id="ca-script"></p>
<label>Micròfon<select id="ca-mic"><option value="">Predeterminat</option></select></label>
<div class="ca-actions"><button type="button" id="ca-start">● Enregistra</button><button type="button" id="ca-stop" disabled>■ Atura</button><span id="ca-clock">0:00</span></div>
<canvas id="ca-wave" width="800" height="100" aria-label="Forma d’ona"></canvas><meter id="ca-level" min="0" max="1" value="0"></meter>
<label>O importa una presa d’àudio<input type="file" id="ca-file" accept="audio/*,video/webm"></label>
<audio id="ca-preview" controls></audio><p id="ca-info" role="status">Llegeix amb naturalitat, sense música ni soroll.</p>
<div class="ca-trim"><label>Inici (s)<input type="number" id="ca-in" min="0" step=".01" value="0"></label><label>Final (s)<input type="number" id="ca-out" min="0" step=".01" value="0"></label><label>Guany (dB)<input type="number" id="ca-gain" min="-12" max="12" step="1" value="0"></label></div>
<button type="button" id="ca-edit" disabled>Aplica retall i guany</button><button type="button" id="ca-reset" disabled>Recupera original</button>
<label class="check"><input type="checkbox" name="consent" required> És la meva veu o disposo d’autorització expressa. Accepto l’ús privat per a síntesi.</label>
<input type="file" name="sample" id="ca-upload" hidden><button id="ca-save" disabled>Desa la presa revisada</button></form></section>
<section class="panel"><h2>2. Prova la meva veu</h2><p>ZipVoice-CA · Apache 2.0 · clonació per referència, no reentrenament dels pesos.</p><p><?= $configured?'Servei configurat; la síntesi encara s’ha de validar.':'Servei privat pendent de desplegar.'?></p>
<form method="post"><?=$t()?><input type="hidden" name="action" value="generate"><label>Mostra de veu<select name="sample_id" required><?php foreach($samples as $s):?><option value="<?=(int)$s['id']?>">#<?=(int)$s['id']?> · <?=h($s['transcript'])?></option><?php endforeach;?></select></label><label>Text nou<textarea name="text" maxlength="500" required rows="5" placeholder="Avui us explicaré una història..."></textarea></label><label><input type="checkbox" name="consent" required> Autoritzo aquesta síntesi amb la mostra seleccionada.</label><button <?=$configured&&$samples?'':'disabled'?>>Genera i desa a la biblioteca</button></form>
<?php if($resource):?><audio controls src="resources.php?file=<?=(int)$resource['id']?>"></audio><a href="resources.php?file=<?=(int)$resource['id']?>&amp;download=1">Descarrega WAV</a><?php endif;?>
<h2>3. Corpus privat</h2><p>Les preses revisades es poden exportar per a un futur ajust fi. Gravar més frases no modifica automàticament els pesos neuronals.</p><form method="post" action="voice-corpus.php"><?=$t()?><label><input type="checkbox" name="consent" required> Autoritzo l’exportació privada.</label><button <?=$samples?'':'disabled'?>>Exporta corpus</button></form>
<details><summary>Escolta les mostres (<?=count($samples)?>)</summary><?php foreach($samples as $s):?><p><?=h($s['transcript'])?><audio controls preload="none" src="voice.php?audio=<?=(int)$s['id']?>"></audio></p><?php endforeach;?></details></section></div><?php endif;?></main></body></html>
