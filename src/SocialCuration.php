<?php
declare(strict_types=1);
/** Store canonical public post links only; never fetch URLs, download media or grant rights. */
function curation_post(string $url):array {
 $url=trim($url);if(strlen($url)>500||preg_match('/[\x00-\x20\x7f\\\\]/',$url))throw new InvalidArgumentException('Enlace no válido.');
 $p=parse_url($url);if(!$p||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['port']))throw new InvalidArgumentException('Utiliza un enlace HTTPS original de la publicación.');
 $host=strtolower($p['host']??'');$path=rtrim($p['path']??'','/');
 $rules=[
 'instagram'=>[['instagram.com','www.instagram.com'],'~^/(?:p|reel|tv)/[A-Za-z0-9_-]+$~D','www.instagram.com'],
 'tiktok'=>[['tiktok.com','www.tiktok.com'],'~^/@[A-Za-z0-9_.-]+/(?:video|photo)/[0-9]+$~D','www.tiktok.com'],
 'linkedin'=>[['linkedin.com','www.linkedin.com'],'~^/(?:posts|feed/update)/[A-Za-z0-9_:%.-]+$~D','www.linkedin.com'],
 'facebook'=>[['facebook.com','www.facebook.com','m.facebook.com'],'~^/(?:[A-Za-z0-9_.-]+/posts/[A-Za-z0-9_.-]+|reel/[0-9]+|share/[rvp]/[A-Za-z0-9]+)$~D','www.facebook.com']
 ];
 foreach($rules as $net=>[$hosts,$re,$canonical])if(in_array($host,$hosts,true)&&preg_match($re,$path))return ['platform'=>$net,'url'=>'https://'.$canonical.$path];
 throw new InvalidArgumentException('Copia el enlace completo de una publicación de Instagram, TikTok, LinkedIn o Facebook. Los enlaces acortados no se resuelven.');
}
function curation_rows(PDO $db,int $tenant,int $brand,bool $approved=false):array{
 $s=$db->prepare("SELECT * FROM social_curation WHERE tenant_id=? AND brand_id=?".($approved?" AND status='inspiration'":"")." ORDER BY id DESC LIMIT ".($approved?5:100));$s->execute([$tenant,$brand]);return $s->fetchAll(PDO::FETCH_ASSOC);
}
function curation_add(PDO $db,int $tenant,int $brand,int $actor,string $url,string $author,string $notes):void{
 $p=curation_post($url);$author=trim($author);$notes=trim($notes);
 if($tenant<1||$brand<1||!preg_match('//u',$author.$notes)||$author===''||mb_strlen($author)>120||$notes===''||mb_strlen($notes)>600)throw new InvalidArgumentException('Indica autor y una observación editorial propia.');
 $db->beginTransaction();try{
 $s=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$s->execute([$brand,$tenant]);if(!$s->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
 $s=$db->prepare('SELECT COUNT(*) FROM social_curation WHERE tenant_id=? AND brand_id=?');$s->execute([$tenant,$brand]);if($s->fetchColumn()>=100)throw new InvalidArgumentException('Límite de 100 referencias por marca.');
 $db->prepare('INSERT INTO social_curation(tenant_id,brand_id,platform,url,url_hash,author,notes,created_by) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id')->execute([$tenant,$brand,$p['platform'],$p['url'],hash('sha256',$p['url']),$author,$notes,$actor]);
 $db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function curation_review(PDO $db,int $tenant,int $brand,int $id,string $status):void{
 if(!in_array($status,['pending','inspiration','native_share','rejected'],true))throw new InvalidArgumentException('Estado no válido.');
 $db->prepare('UPDATE social_curation SET status=? WHERE id=? AND tenant_id=? AND brand_id=?')->execute([$status,$id,$tenant,$brand]);
}
function curation_agent_notes(PDO $db,int $tenant,int $brand):array{
 return array_map(static fn($r)=>['platform'=>$r['platform'],'observation'=>$r['notes'],'provenance'=>'human editorial observation; unverified; inspiration only'],curation_rows($db,$tenant,$brand,true));
}
