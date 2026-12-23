<?php
declare(strict_types=1);
require_once __DIR__.'/BriefInterpreter.php';
require_once __DIR__.'/BrandKit.php';
require_once __DIR__.'/ContentLanguage.php';
require_once __DIR__.'/LanguageDetect.php';
require_once __DIR__.'/CreativeEvidence.php';
require_once __DIR__.'/SocialCuration.php';
require_once __DIR__.'/EditorialInterests.php';
require_once __DIR__.'/BrandSemantics.php';
require_once __DIR__.'/ProposalEditorial.php';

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
 // Include unpublished proposals too, so agents do not repeat the queue.
 $q=$db->prepare("SELECT i.spec FROM production_items i WHERE i.tenant_id=? AND i.brand_id=? AND i.status IN ('pending','waiting','review','approved','published') ORDER BY i.id DESC LIMIT 24");
 $q->execute([$tenant,$brand]);$ideas=[];
 foreach($q->fetchAll(PDO::FETCH_COLUMN) as $raw){$spec=json_decode((string)$raw,true)?:[];if(empty($spec['auto_proposal']))continue;$ideas[]=proposal_editorial_history_entry($spec);}
 // Brand preference is durable; one translated post does not change it.
 $profile=brand_profile($db,$tenant,$brand);$language=content_language_resolve($profile);
 $kit=brand_kit($db,$tenant,$brand);
 $interests=editorial_interests_normalize($profile['editorial_interests']??[]);
 // Without declared interests, read the themes the description itself names (never invented ones).
 $interestsDerived=false;if(!$interests){$interests=editorial_interests_from_description($description,$language);$interestsDerived=(bool)$interests;}
 $semantic=brand_semantic($profile);
 $signature=brand_editorial_signature($b,$profile,$kit);
 // Secondary keywords extend declared interests (bounded) so ranking and prompts use them.
 if(!$interestsDerived)$interests=array_slice(array_values(array_unique(array_merge($interests,brand_semantic_query_terms($semantic,24)))),0,24);
 return ['signature'=>$signature,'semantic'=>$semantic,'editorial_profile'=>brand_semantic_editor_context($semantic),'semantic_visual'=>brand_semantic_digest($semantic,'visual',2500),'semantic_video'=>brand_semantic_digest($semantic,'video',2500),'name'=>(string)$b['name'],'description'=>$description,'interests'=>$interests,'interests_derived'=>$interestsDerived,'preferred_hashtags'=>editorial_hashtags_normalize($profile['editorial_hashtags']??[]),'exclusions'=>editorial_interests_normalize($profile['editorial_exclusions']??[]),'language'=>$language,'identity'=>['palette'=>$kit['configured']?$kit['colors']:[],'heading_font'=>$kit['heading_font'],'body_font'=>$kit['body_font'],'has_logo'=>!empty($kit['logo']),'scene_logo_allowed'=>!empty($profile['brand_scene_logo']),'logo_variants'=>array_column((array)($profile['logos']??[]),'usage'),'creative_sources'=>$profile['creative_sources']??[],'narration_preference'=>$profile['proposal_narration']??null,'handle'=>$kit['handle'],'slogans'=>$profile['slogans']??[],'creative_dna'=>$profile['creative_dna']??[],'accounts'=>$profile['accounts']??[]],'favorites'=>$favorites,'recent_publications'=>$recent,'recent_proposals'=>$ideas,'performance_evidence'=>creative_evidence_brand($db,$tenant,$brand),'curated_observations'=>curation_agent_notes($db,$tenant,$brand)];
}

/** Neutral localized fallback, never presenting invented facts about a brand. */
function proposal_brand_hook(string $name,string $language):string {
 $name=mb_substr(trim($name),0,45);
 return match($language){'ca'=>'Descobreix '.$name,'en'=>'Discover '.$name,'fr'=>'Découvrez '.$name,default=>'Descubre '.$name};
}

/** Only an allowlisted generic subject may reach external stock search. */
function proposal_public_stock_topic(string $description):string {
 $patterns=['coffee'=>'caf[eèé]|coffee','food'=>'restaurant|cocin[aá]|cuina|aliment|food|frut[ae]|fruit|vegan|verdura|vegetal|manzana|\\bpom[ae]s?\\b|\\bapples?\\b|\\bperas?\\b|\\bpears?\\b|hortaliza','sport'=>'esport|deporte|billar|billiard|blackball|sport','education'=>'educaci|formaci|escuela|escola|training|education','technology'=>'tecnolog|software|web|programaci|developer','craft'=>'artesan|artesan[ií]a|cer[aàá]mic|ceramic|handmade|costura','nature'=>'naturaleza|natura|forest|bosque|bosc|plantas|plantes|\\bplants?\\b|jardiner|gardening','travel'=>'viaj|viatg|turis|travel','wellness'=>'benestar|bienestar|wellness','sea'=>'ocean|mar[ií]tim|oce[aàá]','work'=>'oficin|office|workspace'];
 foreach($patterns as $key=>$pattern)if(preg_match('/(?:'.$pattern.')/iu',$description))return $key;
 return 'design';
}
/** Public stock categories follow the current primary themes, not the previous
 * description or secondary business attributes when explicit keywords exist. */
function proposal_brand_stock_topic(array $brand,array $profile):string {
 $semantic=brand_semantic($profile);
 $primary=brand_editorial_seed_terms(['semantic'=>$semantic]);
 if($primary)return proposal_public_stock_topic(implode(' ',$primary));
 return proposal_public_stock_topic(trim((string)($brand['context']??'').' '.implode(' ',brand_semantic_query_terms($semantic,24))));
}
