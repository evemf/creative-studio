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
/** Publications (of $ids) with a manual publication record, in one query: [id => true]. */
function manual_publication_evidence_ids(PDO $db,int $tenant,array $ids):array {
 $targets=array_map(static fn($id)=>'publication:'.(int)$id,array_values(array_unique(array_filter(array_map('intval',$ids),static fn($v)=>$v>0))));if(!$targets)return [];
 $q=$db->prepare("SELECT a.target,a.detail FROM audit_log a JOIN (SELECT target,MAX(id) id FROM audit_log WHERE tenant_id=? AND action='publication.manual_record' AND target IN (".implode(',',array_fill(0,count($targets),'?')).") GROUP BY target) m ON m.id=a.id");$q->execute(array_merge([$tenant],$targets));
 // Same rule as manual_publication_evidence(): the latest record counts only when its detail is valid.
 $out=[];foreach($q->fetchAll() as $r)if(is_array(json_decode((string)$r['detail'],true)))$out[(int)substr((string)$r['target'],12)]=true;return $out;
}
function manual_publication_evidence(PDO $db,int $tenant,int $id):?array {
 $q=$db->prepare("SELECT detail FROM audit_log WHERE tenant_id=? AND action='publication.manual_record' AND target=? ORDER BY id DESC LIMIT 1");$q->execute([$tenant,'publication:'.$id]);$r=json_decode((string)$q->fetchColumn(),true);return is_array($r)?$r:null;
}
