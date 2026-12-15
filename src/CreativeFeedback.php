<?php
declare(strict_types=1);
/** Explicit human ratings. No model weights, raw client media or cross-tenant pooling. */
function learning_feedback_score(int $positive,int $negative):array {
 if($positive<0||$negative<0)throw new InvalidArgumentException('Recuento no válido.');
 // Beta(2,2) prior; expose sample count so sparse evidence cannot masquerade as certainty.
 $n=$positive+$negative;
 return ['positive'=>$positive,'negative'=>$negative,'samples'=>$n,'score'=>round(($positive+2)/($n+4),4),'usable'=>$n>=5];
}
function learning_feedback_save(PDO $db,int $tenant,int $brand,int $actor,int $item,string $rating):void {
 if(!in_array($rating,['positive','negative','remove'],true)||min($tenant,$brand,$actor,$item)<1)throw new InvalidArgumentException('Valoración no válida.');
 $db->beginTransaction();try{
 $s=$db->prepare("SELECT i.id FROM production_items i JOIN brands b ON b.id=i.brand_id AND b.tenant_id=i.tenant_id WHERE i.id=? AND i.tenant_id=? AND i.brand_id=? AND i.status IN ('review','approved','published') FOR UPDATE");$s->execute([$item,$tenant,$brand]);
 if(!$s->fetchColumn())throw new InvalidArgumentException('Contenido no disponible para valorar.');
 if($rating==='remove'){$s=$db->prepare('DELETE FROM creative_feedback WHERE tenant_id=? AND brand_id=? AND item_id=? AND actor_id=?');$s->execute([$tenant,$brand,$item,$actor]);}
 else{$s=$db->prepare('INSERT INTO creative_feedback(tenant_id,brand_id,item_id,actor_id,rating) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating),updated_at=UTC_TIMESTAMP()');$s->execute([$tenant,$brand,$item,$actor,$rating]);}
 audit($db,$actor,$tenant,'creative.feedback','item:'.$item,['rating'=>$rating]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
/** A single item is one observation: multiple editors cannot inflate sample size.
 * Mixed opinions cancel out. Only current, last-180-day feedback is considered. */
function learning_feedback_summary(PDO $db,int $tenant,int $brand):array {
 $s=$db->prepare("SELECT x.kind,SUM(x.net>0) positive,SUM(x.net<0) negative FROM (SELECT i.id,i.kind,SUM(CASE f.rating WHEN 'positive' THEN 1 ELSE -1 END) net FROM creative_feedback f JOIN production_items i ON i.id=f.item_id AND i.tenant_id=f.tenant_id AND i.brand_id=f.brand_id WHERE f.tenant_id=? AND f.brand_id=? AND f.updated_at>=UTC_TIMESTAMP()-INTERVAL 180 DAY AND i.status IN ('review','approved','published') GROUP BY i.id,i.kind) x GROUP BY x.kind");
 $s->execute([$tenant,$brand]);$out=[];foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){$out[$row['kind']]=learning_feedback_score((int)$row['positive'],(int)$row['negative']);}ksort($out);return $out;
}
function learning_feedback_context(PDO $db,int $tenant,int $brand):array {
 $summary=array_filter(learning_feedback_summary($db,$tenant,$brand),static fn($r)=>$r['usable']);
 return ['basis'=>'Explicit human preference, not reach, causal evidence or a performance forecast. Respect the requested format; use ratings only as a weak creative signal.','formats'=>$summary];
}
