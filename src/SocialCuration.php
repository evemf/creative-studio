<?php
declare(strict_types=1);
/** Store canonical public post links only; never fetch URLs, download media or grant rights. */
function curation_post(string $url):array {
 $url=trim($url);if(strlen($url)>500||preg_match('/[\x00-\x20\x7f\\\\]/',$url))throw new InvalidArgumentException('Enlace no válido.');
 $p=parse_url($url);if(!$p||($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['port']))throw new InvalidArgumentException('Utiliza un enlace HTTPS original de la publicación.');
 $host=strtolower($p['host']??'');$path=rtrim($p['path']??'','/');
 $rules=[
 'instagram'=>[['instagram.com','www.instagram.com'],'~^/(?:(?:p|reel|tv)/[A-Za-z0-9_-]+|stories/[A-Za-z0-9_.-]+/[0-9]+)$~D','www.instagram.com'],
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
function curation_add(PDO $db,int $tenant,int $brand,int $actor,string $url,string $author,string $notes,string $format='post'):void{
 $p=curation_post($url);if(!in_array($format,['post','reel','carousel','story'],true))throw new InvalidArgumentException('Formato no válido.');$author=trim($author);$notes=trim($notes);
 if($tenant<1||$brand<1||!preg_match('//u',$author.$notes)||$author===''||mb_strlen($author)>120||$notes===''||mb_strlen($notes)>600)throw new InvalidArgumentException('Indica autor y una observación editorial propia.');
 $db->beginTransaction();try{
 $s=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$s->execute([$brand,$tenant]);if(!$s->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
 $s=$db->prepare('SELECT COUNT(*) FROM social_curation WHERE tenant_id=? AND brand_id=?');$s->execute([$tenant,$brand]);if($s->fetchColumn()>=100)throw new InvalidArgumentException('Límite de 100 referencias por marca.');
 $db->prepare('INSERT INTO social_curation(tenant_id,brand_id,platform,url,url_hash,author,notes,created_by,content_format) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id')->execute([$tenant,$brand,$p['platform'],$p['url'],hash('sha256',$p['url']),$author,$notes,$actor,$format]);
 $db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function curation_review(PDO $db,int $tenant,int $brand,int $id,string $status):void{
 if(!in_array($status,['pending','inspiration','native_share','rejected'],true))throw new InvalidArgumentException('Estado no válido.');
 $db->prepare("UPDATE social_curation SET status=?,scheduled_at=CASE WHEN ?='native_share' THEN scheduled_at ELSE NULL END WHERE id=? AND tenant_id=? AND brand_id=? AND completed_at IS NULL")->execute([$status,$status,$id,$tenant,$brand]);
}
function curation_agent_notes(PDO $db,int $tenant,int $brand):array{
 return array_map(static fn($r)=>['platform'=>$r['platform'],'observation'=>$r['notes'],'provenance'=>'human editorial observation; unverified; inspiration only'],curation_rows($db,$tenant,$brand,true));
}

// Native sharing remains a manual calendar task, never an automated publisher job.
function curation_schedule(PDO $db,int $tenant,int $brand,int $id,string $local,bool $confirmed):void {
 $tz=new DateTimeZone('Europe/Madrid');$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$local,$tz);
 if(!$confirmed||!$d||$d->format('Y-m-d\TH:i')!==$local||$d<=new DateTimeImmutable('now',$tz))throw new InvalidArgumentException('Confirma que la red permite compartir y selecciona una fecha futura.');
 $s=$db->prepare("UPDATE social_curation SET scheduled_at=? WHERE id=? AND tenant_id=? AND brand_id=? AND status='native_share' AND completed_at IS NULL");
 $s->execute([$d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),$id,$tenant,$brand]);
 if(!$s->rowCount())throw new InvalidArgumentException('Aprueba la propuesta para compartir antes de programarla o cambia la fecha.');
}
function curation_complete(PDO $db,int $tenant,int $brand,int $id,int $actor,bool $confirmed):void {
 if(!$confirmed)throw new InvalidArgumentException('Confirma que ya compartiste la publicación en la red.');
 $s=$db->prepare("UPDATE social_curation SET completed_at=UTC_TIMESTAMP(),completed_by=? WHERE id=? AND tenant_id=? AND brand_id=? AND status='native_share' AND scheduled_at IS NOT NULL AND completed_at IS NULL");
 $s->execute([$actor,$id,$tenant,$brand]);if(!$s->rowCount())throw new InvalidArgumentException('Tarea no disponible.');
}
function curation_calendar(PDO $db,int $tenant,string $start,string $end):array {
 $s=$db->prepare("SELECT c.id,c.brand_id,c.platform,c.author,c.content_format,c.scheduled_at,c.completed_at,b.name FROM social_curation c JOIN brands b ON b.id=c.brand_id AND b.tenant_id=c.tenant_id WHERE c.tenant_id=? AND c.status='native_share' AND c.scheduled_at>=? AND c.scheduled_at<? ORDER BY c.scheduled_at,c.id");
 $s->execute([$tenant,$start,$end]);return $s->fetchAll(PDO::FETCH_ASSOC);
}
