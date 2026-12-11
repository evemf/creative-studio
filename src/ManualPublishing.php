<?php
declare(strict_types=1);
/** A human attestation is not an API receipt and must never be used for automatic metrics. */
function manual_publication_url(string $platform,string $url):string {
 $url=trim($url);$p=parse_url($url);
 $hosts=['instagram'=>['www.instagram.com','instagram.com'],'facebook'=>['www.facebook.com','facebook.com','m.facebook.com','fb.watch'],'tiktok'=>['www.tiktok.com','tiktok.com','vm.tiktok.com','vt.tiktok.com'],'linkedin'=>['www.linkedin.com','linkedin.com']];
 if(strlen($url)>2000||!filter_var($url,FILTER_VALIDATE_URL)||!is_array($p)||($p['scheme']??'')!=='https'||!in_array(strtolower($p['host']??''),$hosts[$platform]??[],true)||isset($p['user'])||isset($p['pass'])||(isset($p['port'])&&$p['port']!==443)||in_array($p['path']??'',['','/'],true))throw new InvalidArgumentException('Introduce un enlace HTTPS de la publicación en la red seleccionada.');
 return $url;
}
function manual_publication_record(PDO $db,int $tenant,int $id,int $actor,string $url):void {
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT platform,status FROM publications WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$id,$tenant]);$p=$q->fetch();
  if(!$p||!in_array($p['status'],['draft','blocked','uncertain'],true))throw new InvalidArgumentException('Solo puedes registrar un borrador o un envío bloqueado o sin confirmar. Cancela antes cualquier programación activa.');
  $url=manual_publication_url($p['platform'],$url);
  $q=$db->prepare('SELECT 1 FROM publication_receipts WHERE publication_id=?');$q->execute([$id]);if($q->fetchColumn())throw new InvalidArgumentException('Ya existe una confirmación API.');
  $q=$db->prepare("UPDATE publications SET status='published',published_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=?");$q->execute([$id,$tenant]);
  audit($db,$actor,$tenant,'publication.manual_record','publication:'.$id,['url'=>$url,'platform'=>$p['platform'],'previous_status'=>$p['status'],'verification'=>'user_attested']);
  $db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function manual_publication_evidence(PDO $db,int $tenant,int $id):?array {
 $q=$db->prepare("SELECT detail FROM audit_log WHERE tenant_id=? AND action='publication.manual_record' AND target=? ORDER BY id DESC LIMIT 1");$q->execute([$tenant,'publication:'.$id]);$r=json_decode((string)$q->fetchColumn(),true);return is_array($r)?$r:null;
}
