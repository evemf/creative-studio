<?php
require_once __DIR__.'/../OpenResearch.php';
function research_agent(array $context, ?callable $fetch=null,array $config=[]):array {
 $lang=$context['language']??'es';if(!in_array($lang,['ca','es','en','fr'],true))$lang='es';
 $sources=$context['sources']??[]; $out=[];
 foreach($sources as $s){if(!is_array($s)||!is_string($s['url']??null)||!filter_var($s['url'],FILTER_VALIDATE_URL)||parse_url($s['url'],PHP_URL_SCHEME)!=='https')continue; $out[]=['url'=>$s['url'],'note'=>substr((string)($s['note']??''),0,2000),'verified'=>false];}
 $topics=array_slice($context['previous']['strategy']['pillars']??[],0,3);
 $fetch??=static function(string $url){return @file_get_contents($url,false,stream_context_create(['http'=>['timeout'=>4,'follow_location'=>0,'header'=>"User-Agent: StudioEveliax/1.0\r\nAccept: application/json\r\n"]]),0,500000);};
 foreach($topics as $topic){if(!is_string($topic))continue; $search=open_research_url($config,$topic); if($search!==null){$raw=$fetch($search);if(is_string($raw))$out=array_merge($out,open_research_results($raw));}$url='https://'.$lang.'.wikipedia.org/w/api.php?'.http_build_query(['action'=>'query','list'=>'search','srsearch'=>substr($topic,0,180),'srlimit'=>2,'format'=>'json']);$raw=$fetch($url);$data=is_string($raw)?json_decode($raw,true):null;foreach($data['query']['search']??[] as $hit){if(!isset($hit['pageid'],$hit['title']))continue;$out[]=['url'=>'https://'.$lang.'.wikipedia.org/?curid='.(int)$hit['pageid'],'note'=>html_entity_decode(strip_tags($hit['snippet']??''),ENT_QUOTES,'UTF-8'),'title'=>$hit['title'],'verified'=>false];}}
 // Facts from the platform bank: each one cites a printed collection, matches a source outside Wikimedia, or was contrasted between Wikidata and the article.
 $facts=[];foreach(array_slice(is_array($context['verified_facts']??null)?$context['verified_facts']:[],0,3) as $f){$src=$f['sources'][0]['url']??'';if(!is_string($f['claim']??null)||!is_string($src)||!str_starts_with($src,'https://'))continue;$facts[]=['claim'=>mb_substr($f['claim'],0,400),'url'=>$src,'verification'=>(string)($f['verification']??''),'sources'=>$f['sources']];$out[]=['url'=>$src,'note'=>mb_substr($f['claim'],0,400),'verified'=>true];}
 return ['status'=>$out?'sources_found':'unverified','sources'=>$out,'verified_facts'=>$facts,'note'=>$facts?'Los hechos marcados como verificados proceden del banco contrastado con sus fuentes; el resto son resultados de búsqueda que hay que contrastar antes de publicar.':'Resultados de búsqueda, no verificación factual. Contrastar las afirmaciones antes de publicar.'];
}
