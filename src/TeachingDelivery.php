<?php
declare(strict_types=1);
require_once __DIR__.'/TeachingBoard.php';
require_once __DIR__.'/LicenseRegistry.php';
require_once __DIR__.'/MediaTools.php';
require_once __DIR__.'/NetworkProfiles.php';
function teaching_audio_library(PDO $db,int $tenant,int $brand):array {
 $q=$db->prepare("SELECT id,original_name,filename,source_provider,source_license,source_author,source_url,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND mime LIKE 'audio/%' ORDER BY id DESC LIMIT 200");$q->execute([$tenant,$brand]);$out=[];
 foreach($q->fetchAll() as $r){$s=studio_license_resource($r);if($s['state']!=='blocked'&&preg_match('/^[a-f0-9]{48}$/D',$r['filename'])&&is_file(asset_root().'/'.$r['filename']))$out[]=$s;}return $out;
}
function teaching_delivery_sources(PDO $db,int $tenant,int $brand,array $ids):array {
 $q=$db->prepare("SELECT id,original_name,filename,source_provider,source_license,source_author,source_url,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id=? AND mime LIKE 'audio/%'");$out=[];
 foreach(array_unique(array_filter($ids)) as $id){$q->execute([$tenant,$brand,$id]);$r=$q->fetch();if(!$r||!preg_match('/^[a-f0-9]{48}$/D',$r['filename'])||!is_file(asset_root().'/'.$r['filename']))throw new InvalidArgumentException('Pista no disponible para esta marca.');$out[]=studio_license_resource($r);}studio_license_assert_sources($out);return $out;
}
function teaching_delivery_caption(array $input,string $network):string {
 $caption=trim($input['title'])."\n\n".implode("\n\n",$input['steps']);$footer=trim((string)($input['design']['footer']??''));if($footer!=='')$caption.="\n\n".$footer;
 if(studio_text_length($caption)>studio_network_caption_limit($network))throw new InvalidArgumentException('El texto supera el límite de la red.');return $caption;
}

/** Small original procedural sound pack, no third-party recordings or model calls. */
function teaching_sound_catalog():array {
 return [
 'soft-pad'=>['name'=>'Bruma · fondo ambiental','kind'=>'music','seconds'=>16],
 'pulse'=>['name'=>'Pulso · ritmo suave','kind'=>'music','seconds'=>16],
 'bell'=>['name'=>'Campana suave','kind'=>'effect','seconds'=>1.2],
 'pop'=>['name'=>'Pop · aparición','kind'=>'effect','seconds'=>.35],
 'sweep'=>['name'=>'Barrido · transición','kind'=>'effect','seconds'=>.7],
 'click'=>['name'=>'Clic suave','kind'=>'effect','seconds'=>.15],
 ];
}
function teaching_sound_wav(string $key):string {
 $item=teaching_sound_catalog()[$key]??throw new InvalidArgumentException('Sonido desconocido.');$rate=22050;$n=(int)round($rate*$item['seconds']);$pcm='';$seed=1234567;
 for($i=0;$i<$n;$i++){
  $t=$i/$rate;$seed=(($seed*1664525+1013904223)&0xffffffff);$noise=$seed/4294967295*2-1;
  $v=match($key){
   'bell'=>.25*(sin(2*M_PI*659.255*$t)+.24*sin(2*M_PI*1318.51*$t))*exp(-5*$t),
   'pop'=>.35*sin(2*M_PI*(350*$t-260*$t*$t))*exp(-14*$t),
   'click'=>.20*$noise*exp(-65*$t),
   'sweep'=>.22*$noise*sin(M_PI*$t/$item['seconds'])**2*(.55+.45*sin(2*M_PI*(8*$t+12*$t*$t))),
   'soft-pad'=>.12*(sin(2*M_PI*130.8128*$t)+.55*sin(2*M_PI*196*$t)+.35*sin(2*M_PI*261.6256*$t))*(.75+.25*sin(2*M_PI*.25*$t)),
   'pulse'=>.18*sin(2*M_PI*110*$t)*exp(-5*fmod($t,.5))+.07*sin(2*M_PI*220*$t)*exp(-8*fmod($t,.5))+.045*$noise*exp(-28*fmod($t,.25)),
  };
  $edge=min(1,$t/.012,max(0,($item['seconds']-$t)/.04));$pcm.=pack('v',((int)round(max(-1,min(1,$v*$edge))*32767))&0xffff);
 }
 return 'RIFF'.pack('V',36+strlen($pcm)).'WAVEfmt '.pack('VvvVVvv',16,1,1,$rate,$rate*2,2,16).'data'.pack('V',strlen($pcm)).$pcm;
}
function teaching_sound_import(PDO $db,int $tenant,int $brand,int $actor,string $key):int {
 $item=teaching_sound_catalog()[$key]??throw new InvalidArgumentException('Sonido desconocido.');$ref='teaching-sound-v1:'.$key;$path=null;$db->beginTransaction();
 try{
  $q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=? FOR UPDATE');$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
  $q=$db->prepare("SELECT id,filename,source_license,provenance,original_name FROM brand_resources WHERE tenant_id=? AND brand_id=? AND source_provider='studio-sound' AND source_ref=?");$q->execute([$tenant,$brand,$ref]);foreach($q->fetchAll() as $row){if(studio_license_resource($row)['state']!=='blocked'&&preg_match('/^[a-f0-9]{48}$/D',$row['filename'])&&is_file(asset_root().'/'.$row['filename'])){$db->commit();return (int)$row['id'];}}
  $wav=teaching_sound_wav($key);$root=asset_root();if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Almacenamiento no disponible.');asset_require_space(strlen($wav));$name=bin2hex(random_bytes(24));$path=$root.'/'.$name;if(file_put_contents($path,$wav)!==strlen($wav)||!chmod($path,0600))throw new RuntimeException('No se pudo guardar el audio.');
  $db->prepare('INSERT INTO brand_resources(tenant_id,brand_id,filename,original_name,mime,bytes,source_provider,source_ref,source_license,provenance) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$tenant,$brand,$name,$item['name'].'.wav','audio/wav',strlen($wav),'studio-sound',$ref,'CC0',json_encode(['origin'=>'studio_edit','engine'=>'procedural-synthesis','no_external_samples'=>true,'kind'=>$item['kind'],'rights_review_required'=>false],JSON_THROW_ON_ERROR)]);
  $id=(int)$db->lastInsertId();audit($db,$actor,$tenant,'teaching.sound_import','resource:'.$id,['key'=>$key]);$db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($path&&is_file($path))@unlink($path);throw $e;}
}
