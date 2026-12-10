<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CatalanVoiceAccess.php';
require_once __DIR__.'/../src/Assets.php';
require_once __DIR__.'/../src/SpeechService.php';
session_boot();$db=db();$ctx=auth_context($db);
if(!catalan_voice_can_use($db,$ctx)){http_response_code(403);exit('Veu no autoritzada per a aquest espai.');}
$tenant=(int)$ctx['tenant'];$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
$q=$db->prepare('SELECT id,name FROM brands WHERE tenant_id=? ORDER BY name');$q->execute([$tenant]);$brands=$q->fetchAll();
$brand=(int)($_POST['brand']??$_GET['brand']??($brands[0]['id']??0));if(!in_array($brand,array_map('intval',array_column($brands,'id')),true))$brand=0;
$svc=catalan_voice_service();$reference=catalan_voice_shared_reference($db);$flash='';
header("Content-Security-Policy: default-src 'self'; media-src 'self'; form-action 'self'; frame-ancestors 'none'");header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!$brand||!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new InvalidArgumentException('Sessió o marca no vàlida.');
  if(!$svc||!$reference)throw new InvalidArgumentException('La veu encara no està disponible.');
  if(!is_string($_POST['text']??null))throw new InvalidArgumentException('Text no vàlid.');
  $text=trim($_POST['text']);if(!preg_match('//u',$text)||mb_strlen($text)<3||mb_strlen($text)>500||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text))throw new InvalidArgumentException('Escriu entre 3 i 500 caràcters.');
  if(!$db->query("SELECT GET_LOCK('studio_zipvoice',0)")->fetchColumn())throw new InvalidArgumentException('Motor ocupat. Torna-ho a provar.');
  $path=null;
  try{
   session_write_close();
   $reference=catalan_voice_shared_reference($db);if(!$reference)throw new InvalidArgumentException('La veu no està disponible.');
   $result=speech_call($svc,'/clone',['text'=>$text,'prompt_text'=>$reference['transcript'],'file'=>new CURLFile(voice_root().'/'.$reference['filename'],'application/octet-stream','reference')],false,300,null);
   $wav=base64_decode((string)($result['audio_b64']??''),true);
   if(($result['model']??'')!=='ebellob/ZipVoice-CA'||!is_string($wav)||strlen($wav)<100||strlen($wav)>20*1024*1024||substr($wav,0,4)!=='RIFF'||substr($wav,8,4)!=='WAVE')throw new RuntimeException('Àudio invàlid.');
   $root=asset_root();asset_require_space(strlen($wav));if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Emmagatzematge no disponible.');
   $name=bin2hex(random_bytes(24));$path=$root.'/'.$name;if(file_put_contents($path,$wav)!==strlen($wav)||!chmod($path,0600))throw new RuntimeException('No s’ha pogut desar.');
   $db->beginTransaction();$q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new RuntimeException('Marca no disponible.');
   $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes) VALUES(?,?,?,?,?,?)')->execute([$tenant,$brand,$name,'Locució ca veu autoritzada '.gmdate('Y-m-d H-i-s').'.wav','audio/wav',strlen($wav)]);$id=(int)$db->lastInsertId();
   audit($db,(int)$ctx['user']['id'],$tenant,'voice.catalan_shared_use','brand_resource:'.$id);$db->commit();$path=null;
   header('Location: catalan-voice-use.php?brand='.$brand.'&resource='.$id);exit;
  }finally{if($db->inTransaction())$db->rollBack();if($path&&is_file($path))unlink($path);$db->query("SELECT RELEASE_LOCK('studio_zipvoice')");}
 }catch(InvalidArgumentException $e){$flash=$e->getMessage();}catch(Throwable $e){error_log('Catalan shared synthesis: '.$e->getMessage());$flash='No s’ha pogut generar la locució. Comprova la disponibilitat del motor.';}
}
$resource=null;if(isset($_GET['resource'])){$q=$db->prepare("SELECT id,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime='audio/wav' AND original_name LIKE 'Locució ca veu autoritzada %'");$q->execute([$tenant,$brand,(int)$_GET['resource']]);$resource=$q->fetch();}
?><!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Locució en català</title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="voice-workspace.css"><script src="studio.js" defer></script></head><body class="voice-page"><main class="voice-studio campaign-workspace"><?=auth_banner($db)?><header class="voice-heading"><div><h1>Locució en català</h1><p>Veu d’Evelia · perfil autoritzat, sense accés a les mostres ni a la configuració.</p></div><a href="voice.php?brand=<?=$brand?>">← Veus</a></header>
<?php if($flash):?><p role="alert"><?=h($flash)?></p><?php endif;?>
<section class="panel"><h2>Genera una narració</h2><?php if(!$svc||!$reference):?><p>La veu encara no ha estat habilitada per la titular.</p><?php endif;?>
<form method="post" class="voice-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><label>Marca<select name="brand" required><?php foreach($brands as $b):?><option value="<?=(int)$b['id']?>" <?=$brand===(int)$b['id']?'selected':''?>><?=h($b['name'])?></option><?php endforeach;?></select></label><label class="wide">Text en català<textarea name="text" maxlength="500" required rows="5"></textarea></label><button <?=$svc&&$reference&&$brand?'':'disabled'?>>Genera i desa</button></form>
<?php if($resource):?><audio controls src="resources.php?file=<?=(int)$resource['id']?>"></audio><a href="resources.php?file=<?=(int)$resource['id']?>&amp;download=1">Descarrega WAV</a><?php endif;?></section></main></body></html>
