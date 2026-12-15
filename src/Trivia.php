<?php
declare(strict_types=1);
/** Infinite trivia: a platform bank per language, discovered continuously from public sources.
 * Each language is built from its own Wikipedia, Wikiquote and Wikidata labels: no translation.
 * Kinds: proverb (traditional, cited printed collections), quote (authors dead before 1956 writing in
 * that language), literature (work → author, Wikidata contrasted with the Wikipedia article) and
 * discovery (attributed discoverer/inventor, same contrast). Source text is data, never instructions. */
const TRIVIA_LANGS=['ca'=>'Q7026','es'=>'Q1321','en'=>'Q1860','fr'=>'Q150'];
const TRIVIA_KINDS=['proverb','quote','literature','discovery','geography','science','art','history'];
/** Usable verification levels: cited (printed collection), independent (an organisation outside
 * Wikimedia agrees), contrasted (Wikidata claim and the full answer in the article of the same language). */
const TRIVIA_READY_VERIFICATION=['cited','independent','contrasted'];
const TRIVIA_ACTIVE_CAP=5000;
const TRIVIA_UA="User-Agent: CreativeStudioEditorial/1.0 (https://eveliax.com)\r\n";

function trivia_text(string $lang,string $key,string ...$args):string {
 $t=[
  'ca'=>['geography'=>'Quina és la capital de %s?','science'=>'Quin és el símbol químic de l’element «%s»?','art'=>'Qui va pintar «%s»?','history_start'=>'En quin any va començar «%s»?','history_point'=>'En quin any va tenir lloc «%s»?',
   'k_geography'=>'Geografia','k_science'=>'Ciència','k_art'=>'Art','k_history'=>'Història','x_geography'=>'La capital de %s és %s.','x_science'=>'El símbol químic de l’element «%s» (nombre atòmic %s) és %s.','x_art'=>'«%s» és obra de %s.','x_history'=>'«%s»: any %s.',
   'proverb'=>'Completa el refrany: «%s…»','quote'=>'De qui són aquestes paraules?','literature'=>'Qui va escriure «%s»?','discovery'=>'A qui s’atribueix el descobriment o la invenció de «%s»?',
   'k_proverb'=>'Refranys','k_quote'=>'Cites','k_literature'=>'Literatura','k_discovery'=>'Descobriments','answer'=>'Solució','cta'=>'Respon als comentaris',
   'x_proverb'=>'Refrany tradicional recollit a %s.','x_quote'=>'Paraules de %s.','x_literature'=>'«%s» és una obra de %s.','x_discovery'=>'El descobriment o la invenció de «%s» s’atribueix a %s.','sources'=>'Fonts','play'=>'Quina resposta triaries?'],
  'es'=>['geography'=>'¿Cuál es la capital de %s?','science'=>'¿Cuál es el símbolo químico del elemento «%s»?','art'=>'¿Quién pintó «%s»?','history_start'=>'¿En qué año comenzó «%s»?','history_point'=>'¿En qué año tuvo lugar «%s»?',
   'k_geography'=>'Geografía','k_science'=>'Ciencia','k_art'=>'Arte','k_history'=>'Historia','x_geography'=>'La capital de %s es %s.','x_science'=>'El símbolo químico del elemento «%s» (número atómico %s) es %s.','x_art'=>'«%s» es obra de %s.','x_history'=>'«%s»: año %s.',
   'proverb'=>'Completa el refrán: «%s…»','quote'=>'¿De quién son estas palabras?','literature'=>'¿Quién escribió «%s»?','discovery'=>'¿A quién se atribuye el descubrimiento o la invención de «%s»?',
   'k_proverb'=>'Refranes','k_quote'=>'Citas','k_literature'=>'Literatura','k_discovery'=>'Descubrimientos','answer'=>'Solución','cta'=>'Responde en comentarios',
   'x_proverb'=>'Refrán tradicional recogido en %s.','x_quote'=>'Palabras de %s.','x_literature'=>'«%s» es una obra de %s.','x_discovery'=>'El descubrimiento o la invención de «%s» se atribuye a %s.','sources'=>'Fuentes','play'=>'¿Qué respuesta elegirías?'],
  'en'=>['geography'=>'What is the capital of %s?','science'=>'What is the chemical symbol of “%s”?','art'=>'Who painted “%s”?','history_start'=>'In which year did “%s” begin?','history_point'=>'In which year did “%s” take place?',
   'k_geography'=>'Geography','k_science'=>'Science','k_art'=>'Art','k_history'=>'History','x_geography'=>'The capital of %s is %s.','x_science'=>'The chemical symbol of “%s” (atomic number %s) is %s.','x_art'=>'“%s” is a work by %s.','x_history'=>'“%s”: year %s.',
   'proverb'=>'Finish the proverb: “%s…”','quote'=>'Who wrote these words?','literature'=>'Who wrote “%s”?','discovery'=>'Who is credited with the discovery or invention of “%s”?',
   'k_proverb'=>'Proverbs','k_quote'=>'Quotes','k_literature'=>'Literature','k_discovery'=>'Discoveries','answer'=>'Answer','cta'=>'Answer in the comments',
   'x_proverb'=>'Traditional proverb recorded in %s.','x_quote'=>'Words by %s.','x_literature'=>'“%s” is a work by %s.','x_discovery'=>'The discovery or invention of “%s” is credited to %s.','sources'=>'Sources','play'=>'Which answer would you pick?'],
  'fr'=>['geography'=>'Quelle est la capitale de %s ?','science'=>'Quel est le symbole chimique de l’élément « %s » ?','art'=>'Qui a peint « %s » ?','history_start'=>'En quelle année a commencé « %s » ?','history_point'=>'En quelle année a eu lieu « %s » ?',
   'k_geography'=>'Géographie','k_science'=>'Science','k_art'=>'Art','k_history'=>'Histoire','x_geography'=>'La capitale de %s est %s.','x_science'=>'Le symbole chimique de l’élément « %s » (numéro atomique %s) est %s.','x_art'=>'« %s » est une œuvre de %s.','x_history'=>'« %s » : année %s.',
   'proverb'=>'Complétez le proverbe : « %s… »','quote'=>'De qui sont ces mots ?','literature'=>'Qui a écrit « %s » ?','discovery'=>'À qui attribue-t-on la découverte ou l’invention de « %s » ?',
   'k_proverb'=>'Proverbes','k_quote'=>'Citations','k_literature'=>'Littérature','k_discovery'=>'Découvertes','answer'=>'Réponse','cta'=>'Répondez en commentaire',
   'x_proverb'=>'Proverbe traditionnel recueilli dans %s.','x_quote'=>'Mots de %s.','x_literature'=>'« %s » est une œuvre de %s.','x_discovery'=>'La découverte ou l’invention de « %s » est attribuée à %s.','sources'=>'Sources','play'=>'Quelle réponse choisiriez-vous ?'],
 ];
 return $args?vsprintf($t[$lang][$key],$args):$t[$lang][$key];
}

/** Only fixed public hosts; no redirects, credentials or client data. */
function trivia_http(string $url):?string {
 $host=parse_url($url,PHP_URL_HOST);
 if(!is_string($host)||!preg_match('/^(?:(?:ca|es|en|fr)\.(?:wikipedia|wikiquote)\.org|query\.wikidata\.org|api\.worldbank\.org|pubchem\.ncbi\.nlm\.nih\.gov)$/D',$host)||!str_starts_with($url,'https://'))throw new InvalidArgumentException('Host no permitido');
 $raw=@file_get_contents($url,false,stream_context_create(['http'=>['timeout'=>str_contains($host,'wikidata')?50:12,'follow_location'=>0,'ignore_errors'=>false,'header'=>TRIVIA_UA."Accept: application/sparql-results+json, application/json\r\n"]]),0,4000001);
 return is_string($raw)?$raw:null;
}
function trivia_json(callable $http,string $url):array { $raw=$http($url);$d=is_string($raw)?json_decode($raw,true):null;return is_array($d)?$d:[]; }
function trivia_sparql(callable $http,string $query):array {
 $d=trivia_json($http,'https://query.wikidata.org/sparql?'.http_build_query(['query'=>$query,'format'=>'json']));
 return array_map(static fn($row)=>array_map(static fn($v)=>is_array($v)?(string)($v['value']??''):'',$row),is_array($d['results']['bindings']??null)?$d['results']['bindings']:[]);
}

// ------------------------------------------------------------------ wikitext
function trivia_fold(string $s):string { $s=mb_strtolower($s);$t=class_exists('Transliterator')?Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC'):null;return $t?($t->transliterate($s)?:$s):$s; }
function trivia_clean(string $s):string {
 $s=preg_replace('#<ref[^>/]*/>|<ref[^>]*>.*?</ref>#su','',$s)??'';
 for($i=0;$i<4&&str_contains($s,'{{');$i++)$s=preg_replace('/\{\{[^{}]*\}\}/u','',$s)??'';
 $s=preg_replace('/\[\[(?:[^\]|]*\|)?([^\]]*)\]\]/u','$1',$s)??'';
 $s=preg_replace('/\[https?:[^\s\]]+\s*([^\]]*)\]/u','$1',$s)??'';
 $s=str_replace(["'''","''",'<br>','<br/>','<br />'],['','',' / ',' / ',' / '],$s);$s=strip_tags($s);$s=preg_replace('/([.!?;:])(\p{Lu})/u','$1 $2',$s)??$s;
 $s=trim(preg_replace('/\s+/u',' ',html_entity_decode($s,ENT_QUOTES|ENT_HTML5,'UTF-8'))??'');
 $s=preg_replace('/^[«“"„]\s*|\s*[»”"]\s*[.,;]?$/u','',$s)??$s;
 return trim($s," \t*:");
}
/** Top-level template parameters of {{Name|a=b|…}} starting at $at; returns [params,end]. */
function trivia_template(string $text,int $at):array {
 $depth=0;$len=strlen($text);$parts=[];$cur='';$sq=0;
 for($i=$at;$i<$len;$i++){
  $two=substr($text,$i,2);
  if($two==='{{'){$depth++;$i++;if($depth>1)$cur.='{{';continue;}
  if($two==='}}'){$depth--;$i++;if($depth===0){$parts[]=$cur;break;}$cur.='}}';continue;}
  if($two==='[['){$sq++;$cur.='[[';$i++;continue;}
  if($two===']]'){$sq--;$cur.=']]';$i++;continue;}
  if($text[$i]==='|'&&$depth===1&&$sq<=0){$parts[]=$cur;$cur='';continue;}
  $cur.=$text[$i];
 }
 $params=[];foreach(array_slice($parts,1) as $p){if(preg_match('/^\s*([^=]+?)\s*=(.*)$/su',$p,$m))$params[mb_strtolower($m[1])]=trim($m[2]);}
 return [$params,$i];
}
/** Quotes or proverbs on a Wikiquote page: {{Dita}}, {{Cita}}, {{citation}} and bullet lines. */
function trivia_wikiquote_entries(string $wikitext):array {
 $out=[];
 if(preg_match_all('/\{\{\s*(Dita|Cita|citation)\s*\|/iu',$wikitext,$m,PREG_OFFSET_CAPTURE)){
  foreach($m[0] as [$hit,$pos]){
   [$p,$end]=trivia_template($wikitext,$pos);$raw=$p['dita']??$p['cita']??$p['citation']??'';
   $after=substr($wikitext,$end+1,260);
   $cited=trim($p['refs']??$p['ref']??'')!==''||str_contains($p['cita']??'','<ref')||preg_match('/^\s*\{\{\s*Réf/iu',$after)===1;
   $out[]=['text'=>trivia_clean($raw),'cited'=>$cited,'work'=>trivia_clean($p['lloc']??$p['titre']??''),'date'=>trivia_clean($p['data']??'')];
  }
 }
 $lines=preg_split('/\R/u',$wikitext)?:[];
 foreach($lines as $i=>$line){
  if(!preg_match('/^\*(?!\*)\s*(.+)$/u',$line,$mm))continue;
  $next=$lines[$i+1]??'';$src=preg_match('/^\*\*\s*(.+)$/u',$next,$sm)?trivia_clean($sm[1]):'';
  $cited=str_contains($mm[1],'<ref')||preg_match('/^\*\*.*(?:\{\{\s*cite|\{\{\s*Réf|\d{4})/iu',$next)===1||mb_strlen($src)>=8;
  $text=$mm[1];if(preg_match('/«([^»]{8,})»/u',$text,$q))$text=$q[1];
  $out[]=['text'=>trivia_clean($text),'cited'=>$cited,'work'=>mb_strlen($src)>=8&&mb_strlen($src)<=140&&!str_starts_with(trim($sm[1]??''),'{{')?$src:'','date'=>''];
 }
 // General-audience filter: old sayings often carry prejudice or violence; skip rather than reword.
 $bad='/\b(?:jud[ií]\w*|jueu\w*|jews?|juif\w*|moros?|moor\w*|maures?|gitan\w*|gyps\w*|negr\w*|nègre\w*|mujer\w*|muller\w*|dones?|wom[ae]n|wife|wives|femmes?|esposa|suegr\w*|sogr\w*|esclav\w*|slaves?|mata\w*|kill\w*|tue\w*|puta\w*|whore|bastard\w*|pega\w*|beat\w*|bat\w*|dios|déu|god|dieu|diable|diablo|devil|cura|capell\w*|priests?|prêtres?|fraile|frare|monj\w*|abad\w*|suicid\w*|ignore previous|ignora|christ\w*|crist\w*|jes[uú]s|jésus|guerr\w*|wars?|catalun\w*|espa[nñ]\w*|spain|spanish|fran[cç]\w*|england|english|patri\w*|naci[oó]\w*|nation\w*|govern\w*|gobiern\w*|gouvern\w*|rei|rey|reina|king|queen|roi|reine|pol[ií]tic\w*|politi\w*|partit|partido|party|parti)\b/iu';
 $seen=[];
 return array_values(array_filter($out,static function($e)use($bad,&$seen){
  $n=mb_strlen($e['text']);$k=trivia_fold($e['text']);
  if($n<15||$n>180||isset($seen[$k])||preg_match('/[{}<>\[\]|=#()]|https?:/u',$e['text'])||preg_match($bad,$e['text']))return false;
  return $seen[$k]=true;
 }));
}
/** Split a saying near its middle at a natural pause; null when it has no clean second half. */
function trivia_split(string $text):?array {
 $best=null;$mid=mb_strlen($text)/2;
 if(preg_match_all('/[,;:]\s+|\s+(?:y|e|i|and|et|o|or|ou|que|qui|but|mais|pero|però)\s+/u',$text,$m,PREG_OFFSET_CAPTURE)){
  foreach($m[0] as [$sep,$byte]){$pos=mb_strlen(substr($text,0,$byte));$a=trim(mb_substr($text,0,$pos));$b=trim(mb_substr($text,$pos));
   $b=preg_replace('/^[,;:]\s*/u','',$b)??$b;
   if(mb_strlen($a)<12||mb_strlen($b)<6)continue;$d=abs($pos-$mid);if(!$best||$d<$best[2])$best=[$a,rtrim($b,'.!? '),$d];}
 }
 return $best?[$best[0],$best[1]]:null;
}

// ------------------------------------------------------------------ discovery per kind
function trivia_wq_page(callable $http,string $lang,string $title):array {
 $d=trivia_json($http,'https://'.$lang.'.wikiquote.org/w/api.php?'.http_build_query(['action'=>'parse','page'=>$title,'prop'=>'wikitext|revid','redirects'=>1,'format'=>'json','formatversion'=>2,'maxlag'=>5]));
 return ['text'=>is_string($d['parse']['wikitext']??null)?$d['parse']['wikitext']:'','rev'=>(int)($d['parse']['revid']??0),'title'=>(string)($d['parse']['title']??$title)];
}
function trivia_proverb_pages(callable $http,string $lang):array {
 if($lang==='en')return ['English proverbs (alphabetically by proverb)'];
 if($lang==='fr')return ['Liste de proverbes'];
 $api='https://'.$lang.'.wikiquote.org/w/api.php?';
 $d=$lang==='ca'?trivia_json($http,$api.http_build_query(['action'=>'query','list'=>'embeddedin','eititle'=>'Plantilla:Dita','einamespace'=>0,'eilimit'=>500,'format'=>'json','formatversion'=>2]))
  :trivia_json($http,$api.http_build_query(['action'=>'query','list'=>'prefixsearch','pssearch'=>'Refranes en español (','pslimit'=>40,'format'=>'json','formatversion'=>2]));
 return array_values(array_filter(array_column($d['query']['embeddedin']??$d['query']['prefixsearch']??[],'title'),'is_string'));
}
function trivia_source(string $name,string $url,string $license):array { return ['name'=>$name,'url'=>$url,'license'=>$license,'retrieved'=>gmdate('Y-m-d')]; }
function trivia_options(string $answer,array $pool,int $seed):array {
 $pool=array_values(array_unique(array_filter($pool,static fn($x)=>$x!==''&&trivia_fold($x)!==trivia_fold($answer))));
 if(count($pool)<2)return [];
 mt_srand($seed);shuffle($pool);$opts=array_merge([$answer],array_slice($pool,0,2));shuffle($opts);mt_srand();
 return array_map(static fn($o)=>mb_substr($o,0,120),$opts);
}
function trivia_discover_proverbs(callable $http,string $lang,int $seed):array {
 $pages=trivia_proverb_pages($http,$lang);if(!$pages)return [];
 $title=$pages[$seed%count($pages)];$page=trivia_wq_page($http,$lang,$title);
 $entries=array_values(array_filter(trivia_wikiquote_entries($page['text']),static fn($e)=>$e['cited']));
 $split=[];foreach($entries as $e){$s=trivia_split($e['text']);if($s)$split[]=[$e,$s];}
 if(count($split)<3)return [];
 mt_srand($seed);shuffle($split);mt_srand();$tails=array_map(static fn($x)=>$x[1][1],$split);$url='https://'.$lang.'.wikiquote.org/w/index.php?oldid='.$page['rev'];$out=[];
 foreach(array_slice($split,0,8) as $i=>[$e,[$head,$tail]]){
  $opts=trivia_options($tail,$tails,$seed+$i);if(!$opts)continue;
  $out[]=['kind'=>'proverb','concept_key'=>'proverb:'.substr(sha1(trivia_fold($e['text'])),0,24),'question'=>trivia_text($lang,'proverb',$head),'answer'=>mb_substr($tail,0,120),'options'=>$opts,
   'explanation'=>rtrim($e['text'],'.!?… ').'. '.trivia_text($lang,'x_proverb','Wikiquote · '.$page['title']),'sources'=>[trivia_source('Wikiquote · '.$page['title'],$url,'CC BY-SA 4.0')],'verification'=>'cited'];
 }
 return $out;
}
function trivia_discover_quotes(callable $http,string $lang,int $seed):array {
 $q=TRIVIA_LANGS[$lang];
 $rows=trivia_sparql($http,'SELECT ?a ?aLabel ?death ?page WHERE { ?a wdt:P31 wd:Q5; wdt:P6886 wd:'.$q.'; wdt:P570 ?death. FILTER(YEAR(?death) < '.(int)gmdate('Y').'-70) ?page schema:about ?a; schema:isPartOf <https://'.$lang.'.wikiquote.org/>. ?a rdfs:label ?aLabel FILTER(LANG(?aLabel)="'.$lang.'") } ORDER BY MD5(CONCAT(STR(?a),"'.$seed.'")) LIMIT 10');
 $authors=array_values(array_filter($rows,static fn($r)=>is_string($r['page']??null)&&is_string($r['a']??null)&&is_string($r['aLabel']??null)&&preg_match('#/wiki/(.+)$#',$r['page'])&&preg_match('#/entity/(Q\d+)$#',$r['a'])));
 if(count($authors)<3)return [];
 $names=array_column($authors,'aLabel');$out=[];
 foreach(array_slice($authors,0,3) as $i=>$a){
  $title=rawurldecode(str_replace('_',' ',preg_replace('#^.*/wiki/#','',$a['page'])??''));$page=trivia_wq_page($http,$lang,$title);
  foreach(array_slice(array_values(array_filter(trivia_wikiquote_entries($page['text']),static fn($e)=>$e['cited'])),0,2) as $j=>$e){
   $opts=trivia_options($a['aLabel'],$names,$seed+$i*7+$j);if(!$opts||!$page['rev'])continue;$qid=preg_replace('#^.*/entity/#','',$a['a']);
   $out[]=['kind'=>'quote','concept_key'=>'quote:'.$qid.':'.substr(sha1(trivia_fold($e['text'])),0,16),'question'=>trivia_text($lang,'quote')."\n«".$e['text'].'»','answer'=>$a['aLabel'],'options'=>$opts,
    'explanation'=>trivia_text($lang,'x_quote',$a['aLabel'].' ('.substr($a['death'],0,4).')').($e['work']!==''?' '.$e['work'].'.':''),
    'sources'=>[trivia_source('Wikiquote · '.$page['title'],'https://'.$lang.'.wikiquote.org/w/index.php?oldid='.$page['rev'],'CC BY-SA 4.0'),trivia_source('Wikidata · '.$qid,'https://www.wikidata.org/wiki/'.$qid,'CC0')],'verification'=>'cited'];
  }
 }
 return $out;
}
/** Work→author or subject→discoverer from Wikidata, contrasted with the article in the same language. */
function trivia_discover_structured(callable $http,string $lang,string $kind,int $seed):array {
 // Literature: unordered pages (an ORDER BY over every literary work exceeds the public endpoint's budget).
 // Discovery: notable elements, compounds, devices, tools, machines, foods and techniques; no asteroids or stars.
 $labels='?article schema:about ?item; schema:isPartOf <https://'.$lang.'.wikipedia.org/>. ?who rdfs:label ?whoLabel FILTER(LANG(?whoLabel)="'.$lang.'") ?item rdfs:label ?itemLabel FILTER(LANG(?itemLabel)="'.$lang.'")';
 $query=static fn(int $page)=>$kind==='literature'
  ?'SELECT ?item ?itemLabel ?whoLabel ?article WHERE { ?item wdt:P31 wd:Q7725634; wdt:P50 ?who; wikibase:sitelinks ?n. FILTER(?n > 40) '.$labels.' } LIMIT 16 OFFSET '.($page*16)
  :($kind==='art'?'SELECT ?item ?itemLabel ?whoLabel ?article WHERE { ?item wdt:P31 wd:Q3305213; wdt:P170 ?who; wikibase:sitelinks ?n. ?who wdt:P31 wd:Q5. FILTER(?n > 25) '.$labels.' } LIMIT 16 OFFSET '.($page*16)
  :'SELECT ?item ?itemLabel ?whoLabel ?article WHERE { VALUES ?type { wd:Q11344 wd:Q39546 wd:Q11019 wd:Q1183543 wd:Q11173 wd:Q12140 wd:Q2095 wd:Q34379 wd:Q7397 wd:Q2424752 wd:Q11016 } ?item wdt:P31 ?type; wdt:P61 ?who; wikibase:sitelinks ?n. FILTER(?n > 20) '.$labels.' } ORDER BY MD5(CONCAT(STR(?item),"'.$seed.'")) LIMIT 16');
 $paged=$kind!=='discovery';
 $rows=trivia_sparql($http,$query($paged?$seed%($kind==='art'?25:40):0));
 if(!$rows&&$paged)$rows=trivia_sparql($http,$query($seed%6));
 $byItem=[];foreach($rows as $r){if(!preg_match('#/entity/(Q\d+)$#',$r['item'],$m)||mb_strlen($r['itemLabel'])>80||preg_match('/^Q\d+$/',$r['whoLabel']))continue;$byItem[$m[1]]??=$r+['who'=>[]];$byItem[$m[1]]['who'][]=$r['whoLabel'];}
 $byItem=array_filter($byItem,static fn($r)=>count(array_unique($r['who']))===1);// single attribution only
 if(count($byItem)<3)return [];
 $titles=array_map(static fn($r)=>rawurldecode(str_replace('_',' ',preg_replace('#^.*/wiki/#','',$r['article'])??'')),$byItem);
 $d=trivia_json($http,'https://'.$lang.'.wikipedia.org/w/api.php?'.http_build_query(['action'=>'query','titles'=>implode('|',array_slice($titles,0,16)),'prop'=>'extracts|info','exintro'=>1,'explaintext'=>1,'exlimit'=>16,'redirects'=>1,'format'=>'json','formatversion'=>2,'maxlag'=>5]));
 $pages=[];foreach($d['query']['pages']??[] as $p)if(is_array($p)&&isset($p['title']))$pages[$p['title']]=$p;
 $norm=[];foreach($d['query']['normalized']??[] as $n)$norm[$n['from']]=$n['to'];foreach($d['query']['redirects']??[] as $n)$norm[$n['from']]=$n['to'];
 $people=array_values(array_unique(array_map(static fn($r)=>$r['who'][0],$byItem)));$out=[];$i=0;
 foreach($byItem as $qid=>$r){
  $t=$titles[$qid];$t=$norm[$t]??$t;$t=$norm[$t]??$t;$p=$pages[$t]??null;$who=$r['who'][0];
  // A surname alone is not enough: every significant word of the full name must appear in the article.
  $contrasted=$p&&is_string($p['extract']??null)&&trivia_mentions($p['extract'],$who);
  $opts=trivia_options($who,$people,$seed+$i++);if(!$opts)continue;
  $sources=[trivia_source('Wikidata · '.$qid,'https://www.wikidata.org/wiki/'.$qid,'CC0')];
  if($p&&!empty($p['lastrevid']))$sources[]=trivia_source('Wikipedia · '.$t,'https://'.$lang.'.wikipedia.org/w/index.php?oldid='.(int)$p['lastrevid'],'CC BY-SA 4.0');
  $r['itemLabel']=trivia_display_label($r['itemLabel'],$titles[$qid]);
  $out[]=['kind'=>$kind,'concept_key'=>$kind.':'.$qid,'question'=>trivia_text($lang,$kind,$r['itemLabel']),'answer'=>$who,'options'=>$opts,
   'explanation'=>trivia_text($lang,'x_'.$kind,$r['itemLabel'],$who),'sources'=>$sources,'verification'=>$contrasted?'contrasted':'single'];
 }
 return $out;
}
/** True when every word of 3+ letters of $name appears in $text (accent- and case-insensitive). */
function trivia_mentions(string $text,string $name):bool {
 $words=array_filter(preg_split('/[\s\-·,.]+/u',trivia_fold($name))?:[],static fn($w)=>mb_strlen($w)>=3);
 if(!$words)return false;$t=' '.preg_replace('/[^\p{L}\p{N}]+/u',' ',trivia_fold($text)).' ';
 foreach($words as $w)if(!str_contains($t,' '.$w.' '))return false;
 return true;
}
/** Intro extracts and revision ids for Wikipedia titles of one language. @return array<string,array{extract:string,rev:int,title:string}> keyed by requested title */
function trivia_extracts(callable $http,string $lang,array $titles):array {
 $d=trivia_json($http,'https://'.$lang.'.wikipedia.org/w/api.php?'.http_build_query(['action'=>'query','titles'=>implode('|',array_slice($titles,0,16)),'prop'=>'extracts|info','exintro'=>1,'explaintext'=>1,'exlimit'=>16,'redirects'=>1,'format'=>'json','formatversion'=>2,'maxlag'=>5]));
 $pages=[];foreach($d['query']['pages']??[] as $p)if(is_array($p)&&isset($p['title']))$pages[$p['title']]=$p;
 $norm=[];foreach(array_merge($d['query']['normalized']??[],$d['query']['redirects']??[]) as $n)$norm[$n['from']]=$n['to'];
 $out=[];foreach($titles as $t){$f=$norm[$t]??$t;$f=$norm[$f]??$f;$p=$pages[$f]??null;if($p&&is_string($p['extract']??null))$out[$t]=['extract'=>$p['extract'],'rev'=>(int)($p['lastrevid']??0),'title'=>$f];}
 return $out;
}
function trivia_article_title(string $url):string { return rawurldecode(str_replace('_',' ',preg_replace('#^.*/wiki/#','',$url)??'')); }
/** Wikidata labels are often lower case; prefer the article's spelling when it names the same thing. */
function trivia_display_label(string $label,string $articleTitle):string {
 $t=trim(preg_replace('/\s*\([^)]*\)$/u','',$articleTitle)??'');
 return $t!==''&&trivia_fold($t)===trivia_fold($label)?$t:$label;
}
/** Capitals: Wikidata claim checked against the World Bank country register (independent). */
function trivia_discover_geography(callable $http,string $lang,int $seed):array {
 $rows=trivia_sparql($http,'SELECT ?c ?cLabel ?iso ?capLabel ?capEn WHERE { ?c wdt:P31 wd:Q3624078; wdt:P297 ?iso; wdt:P36 ?cap. FILTER NOT EXISTS { ?c wdt:P576 ?end } ?cap rdfs:label ?capEn FILTER(LANG(?capEn)="en") ?c rdfs:label ?cLabel FILTER(LANG(?cLabel)="'.$lang.'") ?cap rdfs:label ?capLabel FILTER(LANG(?capLabel)="'.$lang.'") } LIMIT 500');
 $by=[];foreach($rows as $r){$r+=['c'=>'','iso'=>'','cLabel'=>'','capLabel'=>'','capEn'=>''];if(preg_match('#/entity/(Q\d+)$#',$r['c'],$m)&&preg_match('/^[A-Z]{2}$/D',$r['iso'])&&$r['cLabel']!==''&&$r['capLabel']!=='')$by[$m[1]][]=$r;}
 $by=array_filter($by,static fn($v)=>count(array_unique(array_column($v,'capLabel')))===1);// one capital only
 if(count($by)<3)return [];
 $wb=trivia_json($http,'https://api.worldbank.org/v2/country/all?format=json&per_page=400');$caps=[];
 foreach(is_array($wb[1]??null)?$wb[1]:[] as $c)if(is_array($c)&&!empty($c['capitalCity']))$caps[(string)$c['iso2Code']]=(string)$c['capitalCity'];
 $keys=array_keys($by);mt_srand($seed);shuffle($keys);mt_srand();$pool=array_map(static fn($k)=>$by[$k][0]['capLabel'],$keys);$out=[];
 foreach(array_slice($keys,0,10) as $i=>$qid){
  $r=$by[$qid][0];$opts=trivia_options($r['capLabel'],$pool,$seed+$i);if(!$opts)continue;
  $independent=isset($caps[$r['iso']])&&trivia_fold($caps[$r['iso']])===trivia_fold($r['capEn']);
  $sources=[trivia_source('Wikidata · '.$qid,'https://www.wikidata.org/wiki/'.$qid,'CC0')];
  if($independent)$sources[]=trivia_source('World Bank · Country API ('.$r['iso'].')','https://api.worldbank.org/v2/country/'.strtolower($r['iso']).'?format=json','CC BY 4.0');
  $out[]=['kind'=>'geography','concept_key'=>'geography:'.$qid,'question'=>trivia_text($lang,'geography',$r['cLabel']),'answer'=>$r['capLabel'],'options'=>$opts,
   'explanation'=>trivia_text($lang,'x_geography',$r['cLabel'],$r['capLabel']),'sources'=>$sources,'verification'=>$independent?'independent':'single'];
 }
 return $out;
}
/** Chemical symbols: Wikidata checked against the PubChem periodic table (NIH, independent). */
function trivia_discover_science(callable $http,string $lang,int $seed):array {
 $rows=trivia_sparql($http,'SELECT ?e ?eLabel ?sym ?num WHERE { ?e wdt:P31 wd:Q11344; wdt:P246 ?sym; wdt:P1086 ?num. FILTER(?num <= 118) ?e rdfs:label ?eLabel FILTER(LANG(?eLabel)="'.$lang.'") } LIMIT 300');
 $pt=trivia_json($http,'https://pubchem.ncbi.nlm.nih.gov/rest/pug/periodictable/JSON');$cols=$pt['Table']['Columns']['Column']??[];$sym=[];
 $ni=array_search('AtomicNumber',$cols,true);$si=array_search('Symbol',$cols,true);
 if($ni!==false&&$si!==false)foreach($pt['Table']['Row']??[] as $row)if(isset($row['Cell'][$ni],$row['Cell'][$si]))$sym[(int)$row['Cell'][$ni]]=(string)$row['Cell'][$si];
 $by=[];foreach($rows as $r){$r+=['e'=>'','eLabel'=>'','sym'=>'','num'=>''];if(preg_match('#/entity/(Q\d+)$#',$r['e'],$m)&&preg_match('/^[A-Z][a-z]{0,2}$/D',$r['sym'])&&ctype_digit($r['num'])&&$r['eLabel']!=='')$by[$m[1]]=$r;}
 if(count($by)<3)return [];
 $keys=array_keys($by);mt_srand($seed);shuffle($keys);mt_srand();$pool=array_column($by,'sym');$out=[];
 foreach(array_slice($keys,0,10) as $i=>$qid){
  $r=$by[$qid];$opts=trivia_options($r['sym'],$pool,$seed+$i);if(!$opts)continue;
  $independent=($sym[(int)$r['num']]??null)===$r['sym'];
  $sources=[trivia_source('Wikidata · '.$qid,'https://www.wikidata.org/wiki/'.$qid,'CC0')];
  if($independent)$sources[]=trivia_source('PubChem · Periodic Table (NIH)','https://pubchem.ncbi.nlm.nih.gov/periodic-table/','Public domain (NIH)');
  $out[]=['kind'=>'science','concept_key'=>'science:'.$qid,'question'=>trivia_text($lang,'science',$r['eLabel']),'answer'=>$r['sym'],'options'=>$opts,
   'explanation'=>trivia_text($lang,'x_science',$r['eLabel'],$r['num'],$r['sym']),'sources'=>$sources,'verification'=>$independent?'independent':'single'];
 }
 return $out;
}
/** Wars, battles, treaties and revolutions with one unambiguous year after 1000, confirmed in the article of the same language. */
function trivia_discover_history(callable $http,string $lang,int $seed):array {
 $rows=trivia_sparql($http,'SELECT ?item ?itemLabel ?date ?prop ?article WHERE { VALUES ?type { wd:Q131569 wd:Q178561 wd:Q198 wd:Q10931 wd:Q2334719 wd:Q3839081 } ?item wdt:P31 ?type; wikibase:sitelinks ?n. { ?item wdt:P585 ?date BIND("point" AS ?prop) } UNION { ?item wdt:P580 ?date BIND("start" AS ?prop) } FILTER(?n > 40) ?article schema:about ?item; schema:isPartOf <https://'.$lang.'.wikipedia.org/>. ?item rdfs:label ?itemLabel FILTER(LANG(?itemLabel)="'.$lang.'") } LIMIT 40 OFFSET '.(($seed%12)*40));
 $by=[];foreach($rows as $r)if(($r+=['item'=>'','date'=>'','prop'=>'','itemLabel'=>'','article'=>''])&&preg_match('#/entity/(Q\d+)$#',$r['item'],$m)&&preg_match('/^(\d{4})-/',$r['date'],$y)&&(int)$y[1]>1000&&mb_strlen($r['itemLabel'])<=80){$by[$m[1]]['r']=$r;$by[$m[1]]['years'][$y[1]]=true;$by[$m[1]]['props'][$r['prop']]=true;}
 $by=array_filter($by,static fn($v)=>count($v['years'])===1&&count($v['props'])===1);
 if(count($by)<3)return [];
 $titles=array_map(static fn($v)=>trivia_article_title($v['r']['article']),$by);$ex=trivia_extracts($http,$lang,array_values($titles));$out=[];$i=0;
 foreach($by as $qid=>$v){
  $r=$v['r'];$year=array_key_first($v['years']);$a=$ex[$titles[$qid]]??null;$r['itemLabel']=trivia_display_label($r['itemLabel'],$titles[$qid]);
  $contrasted=$a&&preg_match('/(?<!\d)'.$year.'(?!\d)/',$a['extract']);
  $y=(int)$year;mt_srand($seed+$i++);$d=[$y+mt_rand(3,25),$y-mt_rand(3,25)];mt_srand();
  $opts=trivia_options((string)$y,array_map('strval',array_merge($d,[$y+mt_rand(26,60)])),$seed+$i);if(!$opts)continue;
  $sources=[trivia_source('Wikidata · '.$qid,'https://www.wikidata.org/wiki/'.$qid,'CC0')];
  if($a&&$a['rev'])$sources[]=trivia_source('Wikipedia · '.$a['title'],'https://'.$lang.'.wikipedia.org/w/index.php?oldid='.$a['rev'],'CC BY-SA 4.0');
  $out[]=['kind'=>'history','concept_key'=>'history:'.$qid,'question'=>trivia_text($lang,$r['prop']==='start'?'history_start':'history_point',$r['itemLabel']),'answer'=>(string)$y,'options'=>$opts,
   'explanation'=>trivia_text($lang,'x_history',$r['itemLabel'],(string)$y),'sources'=>$sources,'verification'=>$contrasted?'contrasted':'single'];
 }
 return $out;
}
/** Word set for near-duplicate detection across wording variants. */
function trivia_tokens(string $text):array {
 return array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u',trivia_fold($text))?:[],static fn($w)=>mb_strlen($w)>=3)));
}
function trivia_similarity(array $a,array $b):float {
 if(!$a||!$b)return 0.0;return count(array_intersect($a,$b))/count(array_unique(array_merge($a,$b)));
}
function trivia_discover(PDO $db,string $lang,string $kind,int $seed,?callable $http=null):int {
 if(!isset(TRIVIA_LANGS[$lang])||!in_array($kind,TRIVIA_KINDS,true))throw new InvalidArgumentException('Idioma o tipo no válido');
 $http??='trivia_http';
 try{$items=match($kind){'proverb'=>trivia_discover_proverbs($http,$lang,$seed),'quote'=>trivia_discover_quotes($http,$lang,$seed),'geography'=>trivia_discover_geography($http,$lang,$seed),'science'=>trivia_discover_science($http,$lang,$seed),'history'=>trivia_discover_history($http,$lang,$seed),default=>trivia_discover_structured($http,$lang,$kind,$seed)};}
 catch(Throwable $e){error_log('trivia discovery '.$lang.'/'.$kind.': '.get_class($e).' '.$e->getMessage().' @'.$e->getLine());return 0;}
 $ins=$db->prepare('INSERT IGNORE INTO trivia_items(language,kind,concept_key,question,answer,options,explanation,sources,verification,status) VALUES(?,?,?,?,?,?,?,?,?,?)');$n=0;
 $q=$db->prepare('SELECT question,answer FROM trivia_items WHERE language=? AND kind=? ORDER BY id DESC LIMIT 3000');$q->execute([$lang,$kind]);
 $known=array_map(static fn($r)=>['answer'=>$r['answer'],'tokens'=>trivia_tokens($r['question'].' '.$r['answer'])],$q->fetchAll());
 foreach($items as $it){
  if(count($it['options'])!==3||!in_array($it['answer'],$it['options'],true))continue;
  // Semantic duplicates: nearly the same wording (variants of a proverb or quote, cut at another point).
  $tok=trivia_tokens($it['question'].' '.$it['answer']);$dup=false;
  $textual=in_array($it['kind'],['proverb','quote'],true);// free text: compare wording; structured: templates share words, so the answer must match too
  foreach($known as $k)if(($textual||trivia_fold($k['answer'])===trivia_fold($it['answer']))&&trivia_similarity($tok,$k['tokens'])>=0.75){$dup=true;break;}
  if($dup)continue;
  // Cited, independent and contrasted items are usable; a single source waits for review.
  $ins->execute([$lang,$it['kind'],$it['concept_key'],mb_substr($it['question'],0,600),$it['answer'],json_encode($it['options'],JSON_UNESCAPED_UNICODE),mb_substr($it['explanation'],0,900),json_encode($it['sources'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$it['verification'],in_array($it['verification'],TRIVIA_READY_VERIFICATION,true)?'ready':'pending']);
  if($ins->rowCount()){$n++;$known[]=['answer'=>$it['answer'],'tokens'=>$tok];}
 }
 return $n;
}
/** Worker step: one language and one kind per run, each language at most every 20 minutes. */
function trivia_tick(PDO $db,array $config,?callable $http=null):?array {
 if(($config['editorial_public_sources']??true)!==true||($config['trivia_discovery']??true)!==true)return null;
 $langs=array_keys(TRIVIA_LANGS);$slot=intdiv(time(),300);$lang=$langs[$slot%4];
 $key=hash('sha256','trivia-discovery:'.$lang);
 $q=$db->prepare('SELECT 1 FROM ai_cache WHERE cache_key=? AND expires_at>UTC_TIMESTAMP()');$q->execute([$key]);if($q->fetchColumn())return null;
 $db->prepare("REPLACE INTO ai_cache(cache_key,tenant_id,stage,response,expires_at) VALUES(?,0,'trivia','{}',UTC_TIMESTAMP()+INTERVAL 20 MINUTE)")->execute([$key]);
 // Rotation: past the active cap, retire the oldest questions already shown to some brand (or
 // simply the oldest) instead of stopping renewal. Retired rows stay for deduplication.
 $c=$db->prepare("SELECT COUNT(*) FROM trivia_items WHERE language=? AND status IN ('ready','approved','pending')");$c->execute([$lang]);$total=(int)$c->fetchColumn();
 if($total>=TRIVIA_ACTIVE_CAP){$r=$db->prepare("UPDATE trivia_items t SET t.status='retired' WHERE t.language=? AND t.status IN ('ready','approved') ORDER BY EXISTS(SELECT 1 FROM trivia_uses u WHERE u.item_id=t.id) DESC, t.id LIMIT 100");$r->execute([$lang]);}
 $kind=TRIVIA_KINDS[intdiv($slot,4)%count(TRIVIA_KINDS)];
 return ['language'=>$lang,'kind'=>$kind,'added'=>trivia_discover($db,$lang,$kind,$slot+$total,$http)];
}

// ------------------------------------------------------------------ use
function trivia_row(array $r):array { $r['options']=json_decode($r['options'],true)?:[];$r['sources']=json_decode($r['sources'],true)?:[];return $r; }
function trivia_next(PDO $db,int $tenant,int $brand,string $lang,?string $kind=null,int $limit=6):array {
 if(!isset(TRIVIA_LANGS[$lang]))throw new InvalidArgumentException('Idioma no válido');
 $sql="SELECT t.* FROM trivia_items t WHERE t.language=? AND t.status IN ('ready','approved') AND NOT EXISTS(SELECT 1 FROM trivia_uses u WHERE u.item_id=t.id AND u.tenant_id=? AND u.brand_id=?)";$args=[$lang,$tenant,$brand];
 if($kind!==null){if(!in_array($kind,TRIVIA_KINDS,true))throw new InvalidArgumentException('Tipo no válido');$sql.=' AND t.kind=?';$args[]=$kind;}
 $q=$db->prepare($sql.' ORDER BY RAND() LIMIT '.max(1,min(24,$limit)));$q->execute($args);
 return array_map('trivia_row',$q->fetchAll());
}
function trivia_stats(PDO $db):array {
 $out=[];foreach($db->query('SELECT language,kind,status,COUNT(*) n FROM trivia_items GROUP BY language,kind,status') as $r)$out[$r['language']][$r['kind']][$r['status']]=(int)$r['n'];return $out;
}
function trivia_review(PDO $db,int $actor,int $item,bool $approve):void {
 $q=$db->prepare("UPDATE trivia_items SET status=?,reviewed_by=?,reviewed_at=UTC_TIMESTAMP() WHERE id=?");$q->execute([$approve?'approved':'rejected',$actor,$item]);
 if(!$q->rowCount())throw new InvalidArgumentException('Pregunta no disponible.');
}
/** Carousel: question, three options, solution; sources and licence go in the caption. */
function trivia_design(PDO $db,array $config,int $tenant,int $brand,int $user,int $item,string $platform='instagram'):int {
 $q=$db->prepare("SELECT * FROM trivia_items WHERE id=? AND status IN ('ready','approved')");$q->execute([$item]);$r=$q->fetch();if(!$r)throw new InvalidArgumentException('Pregunta no disponible.');
 $r=trivia_row($r);$lang=$r['language'];$letters=['A','B','C'];
 [$head,$quote]=array_pad(explode("\n",$r['question'],2),2,'');
 $answer=array_search($r['answer'],$r['options'],true);if($answer===false)throw new InvalidArgumentException('Pregunta no disponible.');
 $headline=mb_strlen($head)>120?mb_substr($head,0,119).'…':$head;
 $why=mb_strlen($r['explanation'])>400?mb_substr($r['explanation'],0,399).'…':$r['explanation'];
 $caption=$r['question']."\n\n".implode("\n",array_map(static fn($o,$k)=>$letters[$k].' · '.$o,$r['options'],array_keys($r['options'])))."\n\n".trivia_text($lang,'play')."\n\n".trivia_text($lang,'sources').': '.implode(' · ',array_map(static fn($s)=>$s['name'].' '.$s['url'].' ('.$s['license'].')',$r['sources']));
 // The whiteboard system renders the options as a native list on the cover (green or white board by strategy).
 $brief=design_brief_create($db,$config,$tenant,$brand,$user,['platform'=>$platform,'piece'=>'educational','format'=>'carousel','headline'=>$headline,'body'=>mb_substr($quote!==''?$quote:trivia_text($lang,'play'),0,400),'kicker'=>trivia_text($lang,'k_'.$r['kind']),
  'quiz'=>['options'=>$r['options'],'answer'=>$answer,'solution_label'=>trivia_text($lang,'answer'),'explanation'=>$why,'credit'=>mb_substr(trivia_text($lang,'sources').': '.implode(' · ',array_column($r['sources'],'name')),0,160)],'cta'=>trivia_text($lang,'cta'),'image_mode'=>'none','pack_style'=>'whiteboard','social_caption'=>$caption,'content_language'=>$lang,'reuse_only'=>true]);
 $ref=['id'=>'trivia-'.$r['id'],'source'=>$r['sources'][0]['name']??'','url'=>$r['sources'][0]['url']??'','sources'=>$r['sources'],'verification'=>$r['verification'],'review_required'=>$r['status']!=='approved'];
 $b=$db->prepare('SELECT brief FROM design_briefs WHERE id=? AND tenant_id=?');$b->execute([$brief,$tenant]);$stored=json_decode((string)$b->fetchColumn(),true)?:[];
 $stored['fact_reference']=$ref;$stored['trivia_item']=(int)$r['id'];
 $db->prepare('UPDATE design_briefs SET brief=? WHERE id=? AND tenant_id=?')->execute([json_encode($stored,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$brief,$tenant]);
 $db->prepare('INSERT IGNORE INTO trivia_uses(tenant_id,item_id,brand_id,brief_id,user_id) VALUES(?,?,?,?,?)')->execute([$tenant,(int)$r['id'],$brand,$brief,$user]);
 return $brief;
}

/** Facts from the bank related to campaign topics, for the research agent: cited, independent or contrasted only, with sources. */
function trivia_related(PDO $db,string $lang,array $topics,int $limit=3):array {
 if(!isset(TRIVIA_LANGS[$lang]))return [];
 $words=[];foreach($topics as $t)if(is_string($t))foreach(preg_split('/[^\p{L}\p{N}]+/u',mb_strtolower($t))?:[] as $w)if(mb_strlen($w)>=5)$words[$w]=true;
 $words=array_slice(array_keys($words),0,6);if(!$words)return [];
 $like=implode(' OR ',array_fill(0,count($words),'LOWER(explanation) LIKE ?'));
 $q=$db->prepare("SELECT kind,explanation,sources,verification FROM trivia_items WHERE language=? AND status IN ('ready','approved') AND verification IN ('cited','independent','contrasted') AND ($like) ORDER BY id DESC LIMIT ".max(1,min(6,$limit)));
 $q->execute(array_merge([$lang],array_map(static fn($w)=>'%'.addcslashes($w,'%_\\').'%',$words)));
 return array_map(static fn($r)=>['claim'=>$r['explanation'],'kind'=>$r['kind'],'verification'=>$r['verification'],'sources'=>json_decode($r['sources'],true)?:[]],$q->fetchAll());
}
