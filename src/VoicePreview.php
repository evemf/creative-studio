<?php
declare(strict_types=1);
require_once __DIR__.'/PersonalVoice.php';
require_once __DIR__.'/Assets.php';

function voice_preview_revision(array $sample):string {
 return hash('sha256',json_encode([$sample['id'],$sample['filename'],$sample['sha256'],$sample['transcript'],$sample['register']],JSON_THROW_ON_ERROR));
}
function voice_preview_owner(PDO $db,int $tenant,int $actor):bool {
 $q=$db->prepare('SELECT u.id FROM users u JOIN tenants t ON t.id=u.tenant_id AND t.active=1 WHERE u.id=? AND u.tenant_id=? AND u.active=1 AND u.platform_admin=1');
 $q->execute([$actor,$tenant]);return (bool)$q->fetchColumn()&&catalan_voice_owner_id($db)===$actor;
}
/** Select from the whole requested register, respecting the inference service's actual duration limit. */
function voice_preview_candidates(array $samples,string $register):array {
 $out=[];
 foreach($samples as $s){
  if($register!==''&&$s['register']!==$register)continue;
  $duration=(int)$s['duration_ms']/1000;
  if($duration<1||$duration>25||trim((string)$s['transcript'])==='')continue;
  $m=$s['metrics']??null;if(is_string($m))$m=json_decode($m,true);
  $snr=(float)($m['original']['snr_db']??0);
  $s['preview_score']=min(50,$snr)-abs($duration-10)*.65-($snr<25?20:0);
  $out[]=$s;
 }
 usort($out,static fn($a,$b)=>$b['preview_score']<=>$a['preview_score']?:$b['id']<=>$a['id']);
 return $out;
}
function voice_preview_enqueue(PDO $db,int $tenant,int $brand,int $actor,string $text,int $sampleId,string $register):int {
 if(!voice_preview_owner($db,$tenant,$actor))throw new InvalidArgumentException('Només la titular pot provar la veu.');
 if(!catalan_voice_service())throw new InvalidArgumentException('Servei privat ZipVoice-CA no configurat.');
 $text=trim($text);
 if(!preg_match('//u',$text)||mb_strlen($text)<3||mb_strlen($text)>500||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text))throw new InvalidArgumentException('Escriu entre 3 i 500 caràcters.');
 if($register!==''&&!isset(CATALAN_REGISTERS[$register]))throw new InvalidArgumentException('Registre no vàlid.');
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espai no disponible.');
  $q=$db->prepare("SELECT id FROM voice_preview_requests WHERE tenant_id=? AND status IN ('queued','running') ORDER BY id DESC LIMIT 1");$q->execute([$tenant]);if($q->fetchColumn())throw new InvalidArgumentException('Ja tens una prova pendent. Consulta’n l’estat.');
  $q=$db->prepare('SELECT COUNT(*) FROM voice_preview_requests WHERE tenant_id=? AND created_at>=UTC_TIMESTAMP()-INTERVAL 24 HOUR');$q->execute([$tenant]);if((int)$q->fetchColumn()>=20)throw new InvalidArgumentException('Límit de 20 proves al dia.');
  $samples=catalan_samples($db,$tenant,$brand);
  $candidates=voice_preview_candidates($samples,$sampleId>0?'':$register);
  if($sampleId>0)$candidates=array_values(array_filter($candidates,static fn($s)=>(int)$s['id']===$sampleId));
  $s=$candidates[0]??throw new InvalidArgumentException('No hi ha cap presa compatible (1–25 segons) en aquest registre.');
  $db->prepare('INSERT INTO voice_preview_requests(tenant_id,brand_id,requester_id,sample_id,sample_revision,script) VALUES(?,?,?,?,?,?)')->execute([$tenant,$brand,$actor,$s['id'],voice_preview_revision($s),$text]);
  $id=(int)$db->lastInsertId();$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function voice_preview_list(PDO $db,int $tenant,int $brand,int $actor):array {
 $q=$db->prepare("SELECT v.id,v.sample_id,v.script,v.status,v.error,v.resource_id,v.created_at,v.started_at,v.finished_at,r.original_name FROM voice_preview_requests v LEFT JOIN brand_resources r ON r.id=v.resource_id AND r.tenant_id=v.tenant_id AND r.brand_id=v.brand_id WHERE v.tenant_id=? AND v.brand_id=? AND v.requester_id=? ORDER BY v.id DESC LIMIT 5");
 $q->execute([$tenant,$brand,$actor]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function voice_preview_error(Throwable $e):string {
 if($e instanceof InvalidArgumentException)return $e->getMessage();
 if(preg_match('/HTTP (\d{1,3})/',$e->getMessage(),$m))return match((int)$m[1]){
  0=>'No hi ha resposta de ZipVoice-CA (connexió o temps d’espera).',
  401,403=>'ZipVoice-CA ha rebutjat l’autenticació.',
  422=>'ZipVoice-CA ha rebutjat el text o la durada de la referència.',
  502=>'Ha fallat la inferència de ZipVoice-CA. Cal revisar el contenidor.',
  504=>'ZipVoice-CA ha superat el temps màxim d’inferència.',
  default=>'ZipVoice-CA: error HTTP '.$m[1].'.'};
 if(str_contains($e->getMessage(),'ocupado'))return 'ZipVoice-CA està ocupat o no té els models disponibles.';
 return 'No s’ha pogut generar o desar l’àudio. No s’ha utilitzat cap altra veu.';
}
function voice_preview_tick(PDO $db,?callable $clone=null):void {
 if(!$db->query("SELECT GET_LOCK('studio_voice_preview_worker',0)")->fetchColumn())return;
 try{
  $db->exec("UPDATE voice_preview_requests SET status='failed',error='Prova interrompuda. Torna-la a sol·licitar.',finished_at=UTC_TIMESTAMP() WHERE status='running'");
  $j=$db->query("SELECT * FROM voice_preview_requests WHERE status='queued' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);if(!$j)return;
  // Do not fail a waiting preview simply because a reel is using the engine.
  if(!$db->query("SELECT GET_LOCK('studio_zipvoice',0)")->fetchColumn())return;
  $path=null;
  try{
   $q=$db->prepare("UPDATE voice_preview_requests SET status='running',started_at=UTC_TIMESTAMP() WHERE id=? AND status='queued'");$q->execute([$j['id']]);if(!$q->rowCount())return;
   $tenant=(int)$j['tenant_id'];$brand=(int)$j['brand_id'];$actor=(int)$j['requester_id'];
   $check=static function()use($db,$tenant,$brand,$actor,$j):array{
    if(!voice_preview_owner($db,$tenant,$actor))throw new InvalidArgumentException('Autorització de veu revocada.');
    $s=catalan_sample_get($db,$tenant,$brand,(int)$j['sample_id']);
    if(!hash_equals($j['sample_revision'],voice_preview_revision($s)))throw new InvalidArgumentException('La presa ha canviat. Torna a preparar la prova.');
    if(!preg_match('/^[a-f0-9]{48}$/D',$s['filename'])||!is_file($file=voice_root().'/'.$s['filename'])||!hash_equals((string)$s['sha256'],hash_file('sha256',$file)))throw new InvalidArgumentException('Fitxer de referència no disponible o alterat.');
    return $s;
   };
   $s=$check();$svc=catalan_voice_service();
   if(!$clone&&!$svc)throw new InvalidArgumentException('Servei privat ZipVoice-CA no configurat.');
   $resolve=static function()use($check,$tenant,$brand):array{
    $s=$check();return ['id'=>(int)$s['id'],'tenant_id'=>$tenant,'brand_id'=>$brand,'kind'=>'reference','ref_file'=>$s['filename'],'ref_text'=>$s['transcript']];
   };
   // Same segmentation, pauses, audio validation and revocation checks as the production voice.
   $result=voice_synthesize_reference($db,$tenant,$actor,$j['script'],['chunk_chars'=>140],$resolve,PERSONAL_VOICE_ID,$clone);
   $wav=$result['wav'];
   if(!is_string($wav)||strlen($wav)<100||strlen($wav)>20*1024*1024||substr($wav,0,4)!=='RIFF'||substr($wav,8,4)!=='WAVE')throw new RuntimeException('Àudio invàlid.');
   $root=asset_root();asset_require_space(strlen($wav));if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Emmagatzematge no disponible.');
   $name=bin2hex(random_bytes(24));$path=$root.'/'.$name;
   if(file_put_contents($path,$wav)!==strlen($wav)||!chmod($path,0600))throw new RuntimeException('No s’ha pogut desar.');
   $probe=media_streams('/usr/bin/ffprobe',$path);if(empty($probe['audio'])||($probe['duration']??0)<=0)throw new RuntimeException('Àudio invàlid.');
   $db->beginTransaction();$check();
   $prov=['generated'=>true,'ai_generated'=>true,'model'=>'ebellob/ZipVoice-CA','engine'=>'ZipVoice-CA','license'=>'Apache-2.0','reference_sample'=>(int)$s['id'],'text'=>$j['script'],'duration'=>$probe['duration'],'voice_preview'=>(int)$j['id'],'chunks'=>$result['chunks'],'segments'=>$result['segments'],'srt'=>$result['srt']];
   $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,provenance) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,'Locució ca ZipVoice '.gmdate('Y-m-d H-i-s').'.wav','audio/wav',strlen($wav),json_encode($prov,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
   $id=(int)$db->lastInsertId();
   $db->prepare("UPDATE voice_preview_requests SET status='done',resource_id=?,finished_at=UTC_TIMESTAMP() WHERE id=? AND status='running'")->execute([$id,$j['id']]);
   $db->commit();$path=null;
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('Voice preview: '.get_class($e));$db->prepare("UPDATE voice_preview_requests SET status='failed',error=?,finished_at=UTC_TIMESTAMP() WHERE id=? AND status='running'")->execute([mb_substr(voice_preview_error($e),0,300),$j['id']]);}
  finally{if($path&&is_file($path))@unlink($path);$db->query("SELECT RELEASE_LOCK('studio_zipvoice')");}
 }finally{$db->query("SELECT RELEASE_LOCK('studio_voice_preview_worker')");}
}
