<?php
declare(strict_types=1);
/** Policy classification of declared license text, not legal certification. Unknown is never "approved". */
function studio_license_state(?string $license):string {
 $s=mb_strtolower(trim((string)$license));
 if($s==='')return 'review';
 if(preg_match('~(?:non[ -]?commercial|no comercial|cc[ -]?by[ -]?nc|creativecommons\.org/licenses/by-nc|research.only|uso exclusivamente personal)~iu',$s))return 'blocked';
 if(preg_match('~(?:apache[ -]?2\.0|bsd[ -]?3[ -]?clause|\bmit\b|\bcc0\b|creativecommons\.org/publicdomain/zero/1\.0|sil ofl)~iu',$s))return 'declared';
 return 'review';
}
function studio_license_resource(array $r):array {
 $prov=json_decode((string)($r['provenance']??''),true);if(!is_array($prov))$prov=[];
 $license=trim((string)($r['source_license']??''));if($license==='')$license=is_string($prov['license']??null)?$prov['license']:'';
 $source=(string)($r['source_provider']??'');if($source==='')$source=is_string($prov['engine']??null)?$prov['engine']:'No documentado';
 $state=studio_license_state($license);
 if(!empty($prov['rights_review_required'])&&$state!=='blocked')$state='review';
 return ['id'=>(int)$r['id'],'name'=>(string)$r['original_name'],'provider'=>$source,'license'=>$license,'state'=>$state,'author'=>(string)($r['source_author']??''),'url'=>(string)($r['source_url']??'')];
}
function studio_license_rows(PDO $db,int $tenant,int $brand=0,int $page=1):array {
 $page=max(1,min(1000,$page));$offset=($page-1)*50;
 $q=$db->prepare('SELECT r.id,r.original_name,r.source_provider,r.source_license,r.source_author,r.source_url,r.provenance,b.name brand FROM brand_resources r JOIN brands b ON b.id=r.brand_id AND b.tenant_id=r.tenant_id WHERE r.tenant_id=? AND (?=0 OR r.brand_id=?) ORDER BY r.id DESC LIMIT 51 OFFSET '.$offset);
 $q->execute([$tenant,$brand,$brand]);$rows=$q->fetchAll();$more=count($rows)>50;$rows=array_slice($rows,0,50);
 return ['rows'=>array_map(fn($r)=>studio_license_resource($r)+['brand'=>$r['brand']],$rows),'more'=>$more];
}
/** Collect direct library matches and current design inputs. This is intentionally a partial provenance report. */
function studio_publication_sources(PDO $db,int $tenant,int $id):array {
 $q=$db->prepare('SELECT brand_id FROM publications WHERE id=? AND tenant_id=?');$q->execute([$id,$tenant]);$brand=(int)$q->fetchColumn();if(!$brand)throw new InvalidArgumentException('Publicación no disponible');
 $q=$db->prepare('SELECT DISTINCT r.id,r.original_name,r.source_provider,r.source_license,r.source_author,r.source_url,r.provenance FROM publication_assets a JOIN brand_resources r ON r.filename=a.filename AND r.tenant_id=a.tenant_id AND r.brand_id=? WHERE a.publication_id=? AND a.tenant_id=?');$q->execute([$brand,$id,$tenant]);$rows=$q->fetchAll();
 $q=$db->prepare('SELECT document FROM studio_documents WHERE publication_id=? AND tenant_id=?');$q->execute([$id,$tenant]);$doc=json_decode((string)$q->fetchColumn(),true);$ids=[];
 foreach(($doc['pages']??[]) as $page)foreach(($page['layers']??[]) as $layer)if(($layer['type']??'')==='image'&&(int)($layer['resource']??0)>0)$ids[]=(int)$layer['resource'];
 $ids=array_slice(array_values(array_unique($ids)),0,200);
 if($ids){$q=$db->prepare('SELECT id,original_name,source_provider,source_license,source_author,source_url,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')');$q->execute([$tenant,$brand,...$ids]);$rows=array_merge($rows,$q->fetchAll());}
 $out=[];foreach($rows as $r)$out[(int)$r['id']]=studio_license_resource($r);
 $q=$db->prepare("SELECT detail FROM audit_log WHERE tenant_id=? AND action='publication.delivery_origin' AND target=? ORDER BY id DESC LIMIT 1");$q->execute([$tenant,'publication:'.$id]);$origin=json_decode((string)$q->fetchColumn(),true);
 foreach(($origin['sources']??[]) as $r)if(is_array($r)&&isset($r['id'],$r['name'],$r['license'],$r['state']))$out[(int)$r['id']]??=$r;
 // A later restriction on a source must also reach derivative drafts.
 $originIds=array_slice(array_values(array_unique(array_filter(array_map(fn($r)=>(int)($r['id']??0),$origin['sources']??[])))),0,200);
 if($originIds){$q=$db->prepare('SELECT id,original_name,source_provider,source_license,source_author,source_url,provenance FROM brand_resources WHERE tenant_id=? AND brand_id=? AND id IN ('.implode(',',array_fill(0,count($originIds),'?')).')');$q->execute([$tenant,$brand,...$originIds]);foreach($q->fetchAll() as $r){$current=studio_license_resource($r);if(($out[(int)$r['id']]['state']??'review')!=='blocked')$out[(int)$r['id']]=$current;}}
 return array_values($out);
}
function studio_license_assert_sources(array $sources):void {
 foreach($sources as $s)if(($s['state']??'')==='blocked')throw new InvalidArgumentException('Se ha detectado una licencia no comercial o restringida. Sustituye el recurso antes de publicar.');
}
