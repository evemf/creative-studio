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
