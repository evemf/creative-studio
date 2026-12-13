<?php
declare(strict_types=1);
require_once __DIR__.'/BriefInterpreter.php';

/** Bounded, live brand memory: no credentials, cross-tenant activity or browsing history. */
function proposal_context(PDO $db,int $tenant,int $brand,int $actor):array {
 $q=$db->prepare('SELECT name,context FROM brands WHERE tenant_id=? AND id=?');
 $q->execute([$tenant,$brand]);$b=$q->fetch(PDO::FETCH_ASSOC);
 if(!$b)throw new InvalidArgumentException('Marca no disponible.');
 $description=mb_substr((string)$b['context'],0,5000);
 $q=$db->prepare("SELECT title,caption,kind,network FROM saved_proposals WHERE tenant_id=? AND brand_id=? ORDER BY (saved_by=?) DESC,id DESC LIMIT 8");
 $q->execute([$tenant,$brand,$actor]);$favorites=$q->fetchAll(PDO::FETCH_ASSOC);
 foreach($favorites as &$f)$f['caption']=mb_substr((string)$f['caption'],0,400);unset($f);
 $q=$db->prepare("SELECT caption,format,platform FROM publications WHERE tenant_id=? AND brand_id=? AND status IN ('published','scheduled','draft') ORDER BY updated_at DESC,id DESC LIMIT 8");
 $q->execute([$tenant,$brand]);$recent=$q->fetchAll(PDO::FETCH_ASSOC);
 foreach($recent as &$p)$p['caption']=mb_substr((string)$p['caption'],0,400);unset($p);
 // Previous explicit production language for this user and brand, never a generic auto batch.
 $q=$db->prepare("SELECT o.language FROM production_orders o WHERE o.tenant_id=? AND o.brand_id=? AND o.user_id=? AND NOT EXISTS (SELECT 1 FROM auto_proposal_batches a WHERE a.tenant_id=o.tenant_id AND a.brand_id=o.brand_id AND a.order_id=o.id) ORDER BY o.id DESC LIMIT 1");
 $q->execute([$tenant,$brand,$actor]);$language=(string)$q->fetchColumn();
 if(!in_array($language,['ca','es','en'],true))$language=BriefInterpreter::language(mb_strtolower($description));
 return ['name'=>(string)$b['name'],'description'=>$description,'language'=>$language,'favorites'=>$favorites,'recent_publications'=>$recent];
}

/** Neutral localized fallback, never presenting invented facts about a brand. */
function proposal_brand_hook(string $name,string $language):string {
 $name=mb_substr(trim($name),0,45);
 return match($language){'ca'=>'Descobreix '.$name,'en'=>'Discover '.$name,default=>'Descubre '.$name};
}

/** Only an allowlisted generic subject may reach external stock search. */
function proposal_public_stock_topic(string $description):string {
 $patterns=['coffee'=>'caf[eèé]|coffee','food'=>'restaurant|cocin[aá]|cuina|aliment|food','sport'=>'esport|deporte|billar|billiard|blackball|sport','education'=>'educaci|formaci|escuela|escola|training|education','technology'=>'tecnolog|software|web|programaci|developer','craft'=>'artesan|artesan[ií]a|cer[aàá]mic|ceramic|handmade|costura','nature'=>'naturaleza|natura|forest|bosque|bosc','travel'=>'viaj|viatg|turis|travel','wellness'=>'benestar|bienestar|wellness','sea'=>'ocean|mar[ií]tim|oce[aàá]','work'=>'oficin|office|workspace'];
 foreach($patterns as $key=>$pattern)if(preg_match('/(?:'.$pattern.')/iu',$description))return $key;
 return 'design';
}
