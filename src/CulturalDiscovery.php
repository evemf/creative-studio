<?php
declare(strict_types=1);
/** Public source discovery. Source text is data, never a model instruction.
 * Only fixed Wikimedia hosts; no client context, redirects or credentials. */
function cultural_discovery_url(string $lang,int $seed):?string {
 $topics=[
  'ca'=>['astronomia','invent','bioluminescència','arqueologia','història de l escriptura','botànica','música','geologia','matemàtiques','art'],
  'es'=>['astronomía','invento','bioluminiscencia','arqueología','historia de la escritura','botánica','música','geología','matemáticas','arte'],
  'en'=>['astronomy','invention','bioluminescence','archaeology','history of writing','botany','music','geology','mathematics','art'],
  'fr'=>['astronomie','invention','bioluminescence','archéologie','histoire de l’écriture','botanique','musique','géologie','mathématiques','art']
 ];
 if(!isset($topics[$lang]))return null;
 return 'https://'.$lang.'.wikipedia.org/w/api.php?'.http_build_query(['action'=>'query','generator'=>'search','gsrnamespace'=>0,'gsrsearch'=>$topics[$lang][max(0,$seed)%count($topics[$lang])],'gsrsort'=>'random','gsrlimit'=>12,'prop'=>'extracts|info|pageprops','exintro'=>1,'explaintext'=>1,'exsentences'=>3,'exlimit'=>12,'format'=>'json','formatversion'=>2,'maxlag'=>5]);
}
function cultural_discovery_cards(string $raw,string $lang):array {
 if(!in_array($lang,['ca','es','en','fr'],true)||strlen($raw)>500000)return [];
 $data=json_decode($raw,true);$out=[];$ids=[];
 $labels=match($lang){
 'ca'=>['Viquipèdia','Font de consulta','Il·lustració generada; no és un document original.','Què més t’agradaria saber?','Text de la font; pendent de contrast editorial.'],
 'en'=>['Wikipedia','Reference','Generated illustration, not an original document.','What else would you like to know?','Source excerpt; editorial fact-check pending.'],
 'fr'=>['Wikipédia','Source','Illustration générée, non un document original.','Que souhaitez-vous encore découvrir ?','Extrait de la source ; vérification éditoriale en attente.'],
 default=>['Wikipedia','Fuente','Ilustración generada; no es un documento original.','¿Qué más te gustaría saber?','Extracto de la fuente; pendiente de contraste editorial.']};
 foreach(array_slice(is_array($data['query']['pages']??null)?$data['query']['pages']:[],0,12) as $p){
  if(!is_array($p)||($p['ns']??null)!==0||isset($p['missing'])||isset($p['pageprops']['disambiguation']))continue;
  $page=filter_var($p['pageid']??null,FILTER_VALIDATE_INT);$rev=filter_var($p['lastrevid']??null,FILTER_VALIDATE_INT);
  if(!$page||!$rev||$page<1||$rev<1||!is_string($p['title']??null)||!is_string($p['extract']??null))continue;
  $title=trim($p['title']);$body=trim(preg_replace('/\s+/u',' ',$p['extract'])??'');
  if(mb_strlen($title)<3||mb_strlen($title)>60||mb_strlen($body)<100||mb_strlen($body)>700||!preg_match('/[.!?]$/u',$body))continue;
  // No markup, control characters, instruction-like passages or sensitive subject matter in this automatic general-audience intake.
  if(preg_match('/[<>{}\[\]\x00-\x1f]|\b(?:ignore previous|ignora las instrucciones|ignora les instruccions|ignorez les instructions|pornograph|suicid|massacre|genocid|terroris|rape|violaci[oó]n)\b/iu',$title.' '.$body))continue;
  $qid=$p['pageprops']['wikibase_item']??'';$id=is_string($qid)&&preg_match('/^Q[1-9][0-9]*$/D',$qid)?'wiki-'.$qid:'wiki-'.$lang.'-'.$page;
  if(isset($ids[$id]))continue;$ids[$id]=true;
  $url='https://'.$lang.'.wikipedia.org/w/index.php?oldid='.$rev;
  $license='https://creativecommons.org/licenses/by-sa/4.0/';
  $style=['poster','paper','photo','label'][count($out)%4];
  $visual=match($style){
   'poster'=>'Bold graphic educational poster, with a specific central visual metaphor for the named subject, contrasting complementary colors, clean silhouettes and generous negative space.',
   'paper'=>'Museum-inspired editorial illustration, with tactile paper layers, an informative focal detail, a distinct foreground and background, restrained natural lighting and space for separate typography.',
   'label'=>'Scientific or cultural editorial cutaway of the named subject, using clear graphic forms and a strong focal point, contrasting textures and a clear caption area.',
   default=>'Documentary-inspired illustrative composition showing the named subject in a recognizable setting, close foreground detail, natural lighting, purposeful composition and clean negative space.'};
  $out[]=['title'=>$title,'social_caption'=>$body."\n".$labels[4]."\n".$labels[3]."\n".$labels[1].': '.$labels[0].' — '.$title.' — '.$url.' · CC BY-SA 4.0 '.$license."\n".$labels[2],
   'cta'=>$labels[3],'angle'=>'Documented public-source discovery: '.$id,
   'image_prompt'=>$visual.' Subject: '.$title.'. Use an explicitly illustrative treatment, not purported documentary evidence; no text or logos.',
   'video_prompt'=>'An illustrated editorial scene about '.$title.'. Start on a concrete object or visual motif representing the subject. Show it actively unfolding, rotating or being revealed by a hand in a physically coherent continuous shot, with motivated tracking, stable geometry and an informative final composition. No documentary claim.',
   'editorial_layout'=>$style,'stock_topic'=>null,'hashtags'=>'',
   'fact_reference'=>['id'=>$id,'source'=>$labels[0],'url'=>$url,'visual_notice'=>$labels[2],'source_title'=>$title,'source_language'=>$lang,'revision'=>$rev,'license'=>'CC BY-SA 4.0','license_url'=>$license,'evidence_excerpt'=>$body,'verification'=>'source_only','review_required'=>true]];
 }
 return $out;
}
function cultural_discovery_fetch(string $lang,int $seed,?callable $fetch=null):array {
 $url=cultural_discovery_url($lang,$seed);if(!$url)return [];
 $fetch??=static function(string $url){return @file_get_contents($url,false,stream_context_create(['http'=>['timeout'=>4,'follow_location'=>0,'header'=>"User-Agent: CreativeStudioEditorial/1.0 (https://eveliax.com)\r\nAccept: application/json\r\n"]]),0,500001);};
 try{$raw=$fetch($url);return is_string($raw)?cultural_discovery_cards($raw,$lang):[];}catch(Throwable $e){return [];}
}
/** Deduplication over stored proposals, scoped to the current workspace and language. */
function cultural_discovery_unused(PDO $db,int $tenant,int $brand,string $lang,array $cards):array {
 if(!$cards)return [];
 $ids=array_column(array_column($cards,'fact_reference'),'id');$marks=implode(',',array_fill(0,count($ids),'?'));
 $seen=[];
 foreach(['production_items'=>'spec','design_briefs'=>'brief'] as $table=>$field){
  $key="JSON_UNQUOTE(JSON_EXTRACT($field,'$.fact_reference.id'))";
  $q=$db->prepare("SELECT DISTINCT $key FROM $table WHERE tenant_id=? AND brand_id=? AND JSON_UNQUOTE(JSON_EXTRACT($field,'$.content_language'))=? AND $key IN ($marks)");
  $q->execute(array_merge([$tenant,$brand,$lang],$ids));foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id)$seen[$id]=true;
 }
 return array_values(array_filter($cards,static fn($c)=>!isset($seen[$c['fact_reference']['id']])));
}
