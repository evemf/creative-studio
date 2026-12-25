<?php
declare(strict_types=1);
require_once __DIR__.'/WorkspaceScope.php';
require_once __DIR__.'/BrandAccess.php';
require_once __DIR__.'/OpenResearch.php';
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
 if(!brand_access_allows($brand))return [];
 $s=$db->prepare("SELECT * FROM social_curation WHERE tenant_id=? AND brand_id=?".($approved?" AND status='inspiration'":"")." ORDER BY id DESC LIMIT ".($approved?5:100));$s->execute([$tenant,$brand]);return $s->fetchAll(PDO::FETCH_ASSOC);
}
function curation_add(PDO $db,int $tenant,int $brand,int $actor,string $url,string $author,string $notes,string $format='post'):void{
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no autorizada.');
 $p=curation_post($url);if(!in_array($format,['post','reel','carousel','story'],true))throw new InvalidArgumentException('Formato no válido.');$author=trim($author);$notes=trim($notes);
 if($tenant<1||$brand<1||!preg_match('//u',$author.$notes)||$author===''||mb_strlen($author)>120||$notes===''||mb_strlen($notes)>600)throw new InvalidArgumentException('Indica autor y una observación editorial propia.');
 $db->beginTransaction();try{
 $s=$db->prepare("SELECT id FROM brands WHERE id=? AND tenant_id=? AND ".workspace_public_brand_sql()." FOR UPDATE");$s->execute([$brand,$tenant]);if(!$s->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');
 // Canonical unique key prevents duplicates without a fixed collection size.
 $db->prepare('INSERT INTO social_curation(tenant_id,brand_id,platform,url,url_hash,author,notes,created_by,content_format) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id')->execute([$tenant,$brand,$p['platform'],$p['url'],hash('sha256',$p['url']),$author,$notes,$actor,$format]);
 $db->commit();}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function curation_review(PDO $db,int $tenant,int $brand,int $id,string $status):void{
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no autorizada.');
 if(!in_array($status,['pending','inspiration','native_share','rejected'],true))throw new InvalidArgumentException('Estado no válido.');
 $db->prepare("UPDATE social_curation SET status=?,scheduled_at=CASE WHEN ?='native_share' THEN scheduled_at ELSE NULL END WHERE id=? AND tenant_id=? AND brand_id=? AND completed_at IS NULL")->execute([$status,$status,$id,$tenant,$brand]);
}
function curation_agent_notes(PDO $db,int $tenant,int $brand):array{
 return array_map(static fn($r)=>['platform'=>$r['platform'],'observation'=>$r['notes'],'provenance'=>'human editorial observation; unverified; inspiration only'],curation_rows($db,$tenant,$brand,true));
}

// Native sharing remains a manual calendar task, never an automated publisher job.
function curation_schedule(PDO $db,int $tenant,int $brand,int $id,string $local,bool $confirmed):void {
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no autorizada.');
 $tz=new DateTimeZone('Europe/Madrid');$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$local,$tz);
 if(!$confirmed||!$d||$d->format('Y-m-d\TH:i')!==$local||$d<=new DateTimeImmutable('now',$tz))throw new InvalidArgumentException('Confirma que la red permite compartir y selecciona una fecha futura.');
 $s=$db->prepare("UPDATE social_curation SET scheduled_at=? WHERE id=? AND tenant_id=? AND brand_id=? AND status='native_share' AND completed_at IS NULL");
 $s->execute([$d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),$id,$tenant,$brand]);
 if(!$s->rowCount())throw new InvalidArgumentException('Aprueba la propuesta para compartir antes de programarla o cambia la fecha.');
}
function curation_complete(PDO $db,int $tenant,int $brand,int $id,int $actor,bool $confirmed):void {
 if(!brand_access_allows($brand,'editor'))throw new InvalidArgumentException('Marca no autorizada.');
 if(!$confirmed)throw new InvalidArgumentException('Confirma que ya compartiste la publicación en la red.');
 $s=$db->prepare("UPDATE social_curation SET completed_at=UTC_TIMESTAMP(),completed_by=? WHERE id=? AND tenant_id=? AND brand_id=? AND status='native_share' AND scheduled_at IS NOT NULL AND completed_at IS NULL");
 $s->execute([$actor,$id,$tenant,$brand]);if(!$s->rowCount())throw new InvalidArgumentException('Tarea no disponible.');
}
function curation_calendar(PDO $db,int $tenant,string $start,string $end):array {
 $s=$db->prepare("SELECT c.id,c.brand_id,c.platform,c.author,c.content_format,c.share_mode,c.scheduled_at,c.completed_at,b.name FROM social_curation c JOIN brands b ON b.id=c.brand_id AND b.tenant_id=c.tenant_id WHERE c.tenant_id=? AND c.status='native_share' AND c.scheduled_at>=? AND c.scheduled_at<? AND ".workspace_public_brand_sql('b')." ORDER BY c.scheduled_at,c.id");
 $s->execute([$tenant,$start,$end]);return $s->fetchAll(PDO::FETCH_ASSOC);
}

/** Results from the configured search service only; do not contact arbitrary social URLs. */
function curation_discovery_query(string $topic,string $network,string $format,string $profile=''):string{
 $topic=trim($topic);$profile=trim($profile);
 if(!preg_match('//u',$topic.$profile)||preg_match('/[\x00-\x1f\x7f]/',$topic.$profile)||mb_strlen($topic)>100||mb_strlen($profile)>60||($topic===''&&$profile===''))throw new InvalidArgumentException('Indica un tema o perfil público válido.');
 $host=match($network){'instagram'=>'instagram.com','facebook'=>'facebook.com','tiktok'=>'tiktok.com','linkedin'=>'linkedin.com',default=>throw new InvalidArgumentException('Selecciona una red.')};
 if(!in_array($format,['all','post','reel','carousel'],true))throw new InvalidArgumentException('Formato no válido.');
 $path=match($network){'instagram'=>$format==='reel'?'/reel/':($format==='post'||$format==='carousel'?'/p/':''),'facebook'=>$format==='reel'?'/reel/':'','linkedin'=>'/posts/','tiktok'=>''};
 // Search words are public queries; do not include private brand documents or customer data.
 return mb_strcut(trim($topic.' '.$profile.' '.($format==='reel'?'video':'')).' site:'.$host.$path,0,180);
}
function curation_discovery_results(string $raw,string $network,string $format):array{
 $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);$out=[];
 foreach(array_slice(is_array($data['results']??null)?$data['results']:[],0,80) as $hit){
  if(!is_array($hit)||!is_string($hit['url']??null))continue;
  try{$post=curation_post($hit['url']);}catch(InvalidArgumentException){continue;}
  if($post['platform']!==$network||isset($out[$post['url']]))continue;
  $path=parse_url($post['url'],PHP_URL_PATH);$kind=preg_match('~/(?:reel|video|tv)/~',$path)?'reel':(str_contains($path,'/stories/')?'story':'post');
  if($format==='reel'&&$kind!=='reel')continue;
  if(in_array($format,['post','carousel'],true)&&$kind!=='post')continue;
  // A post URL does not establish whether the piece is a carousel.
  $out[$post['url']]=$post+['format'=>$kind,'title'=>mb_substr(strip_tags(is_string($hit['title']??null)?$hit['title']:''),0,240),'snippet'=>mb_substr(strip_tags(is_string($hit['content']??null)?$hit['content']:''),0,350)];
  if(count($out)>=24)break;
 }return array_values($out);
}
function curation_discover(array $config,string $topic,string $network,string $format,string $profile=''):array{
 $url=open_research_url($config,curation_discovery_query($topic,$network,$format,$profile));
 if(!$url)throw new RuntimeException('El buscador SearXNG no está configurado.');
 $raw='';$ch=curl_init($url);if(!$ch)throw new RuntimeException('Buscador no disponible.');
 curl_setopt_array($ch,[CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>12,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,CURLOPT_HTTPHEADER=>['Accept: application/json'],CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$raw){if(strlen($raw)+strlen($chunk)>2000000)return 0;$raw.=$chunk;return strlen($chunk);}]);
 try{$ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);}finally{curl_close($ch);}
 if(!$ok||$status!==200)throw new RuntimeException('Buscador no disponible. Puedes guardar un enlace original manualmente.');
 return curation_discovery_results($raw,$network,$format);
}
