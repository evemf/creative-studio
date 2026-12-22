<?php
declare(strict_types=1);
/** Accent-insensitive, multilingual discovery over authorized gallery entries.
 * Searches never call a model or mutate a collection. */
function creative_discovery_normalize(string $s):string {
 $s=mb_strtolower($s,'UTF-8');
 $s=strtr($s,['á'=>'a','à'=>'a','ä'=>'a','â'=>'a','é'=>'e','è'=>'e','ë'=>'e','ê'=>'e','í'=>'i','ï'=>'i','ì'=>'i','ó'=>'o','ò'=>'o','ö'=>'o','ô'=>'o','ú'=>'u','ü'=>'u','ù'=>'u','ç'=>'c','ñ'=>'n','’'=>"'",'·'=>'']);
 return trim((string)preg_replace('/[^\p{L}\p{N}]+/u',' ',$s));
}
function creative_discovery_brief(mixed $raw):string {
 if(!is_string($raw)||!preg_match('//u',$raw))throw new InvalidArgumentException('Describe el contenido que quieres crear.');
 $s=trim((string)preg_replace('/\s+/u',' ',$raw));
 if(mb_strlen($s)<3||mb_strlen($s)>240||!preg_match('/\p{L}/u',$s))throw new InvalidArgumentException('Escribe entre 3 y 240 caracteres.');
 return $s;
}
function creative_discovery_terms(string $query):array {
 $words=explode(' ',creative_discovery_normalize($query));
 $stop=['de','del','la','las','el','los','un','una','unos','unas','en','con','para','por','y','o','a','al','amb','per','les','els','i','of','the','and','for','to','in','with','about'];
 return array_slice(array_values(array_unique(array_filter($words,static fn($w)=>$w!==''&&!in_array($w,$stop,true)))),0,24);
}
function creative_discovery_groups():array {
 return [
 ['ia','ai','inteligencia artificial','intelligencia artificial','intelligencia','artificial intelligence','robot','robots','robotica','robotics','neural','neuronal'],
 ['tecnologia','tecnologies','technology','tech','informatica','digital','programacion','programacio','software','codigo','code','web','api','automatizacion','automatitzacio','automation'],
 ['dicho','dichos','refran','refranes','dita','dites','proverbi','proverbis','proverb','proverbs','quote','quotes','cita','cites','frases','reflexion','reflexions','reflexiones'],
 ['educacion','educacio','education','formacion','formacio','microclase','microformacion','microformacio','tutorial','guia','consejos','tips'],
 ['fotografia','photo','fotografic','fotografica','photography','cinematic','cinematografico','cinematografic'],
 ['minimalista','minimalist','minimal','minimalisme','minimalismo'],
 ['comida','menjar','food','gastronomia','gastronomy','cocina','cuina','receta','recipe'],
 ['manzana','manzanas','poma','pomes','apple','apples','pomme','pommes'],
 ['pera','peras','peres','pear','pears','poire','poires'],
 ['fruta','frutas','fruita','fruites','fruit','fruits'],
 ['verdura','verduras','verdures','vegetable','vegetables','legume','legumes'],
 ['planta','plantas','plantes','plant','plants','jardineria','gardening','horticultura'],
 ['naturaleza','natura','nature','plantas','plantes','plants','crecimiento','growth','evolucion','evolucio'],
 ['navidad','nadal','christmas','noel','noël'],
 ['humor','meme','memes','comedia','comedy','funny','entretenimiento','entreteniment'],
 ['negocio','negocis','business','empresa','marketing','marca','branding'],
 ['carrusel','carousel','carrousel','secuencia','sequencia'],
 ['video','videos','reel','reels','audiovisual','motion']
 ];
}
function creative_discovery_score(array $entry,string $query):int {
 $terms=creative_discovery_terms($query);if(!$terms)return 0;
 $flat=static function($value):string {if(is_string($value)||is_numeric($value))return (string)$value;if(!is_array($value))return '';return implode(' ',array_filter($value,'is_string'));};
 $primary=creative_discovery_normalize($flat($entry['title']??'').' '.$flat($entry['search_keywords']??''));
 $secondary=creative_discovery_normalize(implode(' ',array_map($flat,[$entry['caption']??'',$entry['editorial_body']??'',$entry['topic']??'',$entry['tags']??[],$entry['editorial_tags']??[],$entry['style']??'',$entry['goal']??'',$entry['kind']??'',$entry['design_name']??'',$entry['art_concept']??'',$entry['brand']??''])));
 $match=static fn(string $s,string $word):bool=>str_contains(' '.$s.' ',' '.$word.' ');
 $score=0;$hits=0;$full=creative_discovery_normalize($query);
 if($full!==''&&$match($primary,$full))$score+=40;
 foreach($terms as $word){
  if($match($primary,$word)){$score+=12;$hits++;continue;}
  if($match($secondary,$word)){$score+=6;$hits++;continue;}
  // Prefix matching only for reasonably long terms, to handle common plurals.
  if(mb_strlen($word)>=5&&preg_match('/(?:^| )'.preg_quote($word,'/').'[\p{L}]{0,3}(?: |$)/u',$primary.' '.$secondary)){$score+=4;$hits++;continue;}
  foreach(creative_discovery_groups() as $group){$related=false;foreach($group as $syn)if(in_array($word,explode(' ',$syn),true)){$related=true;break;}
   if(!$related)continue;foreach($group as $syn)if($match($primary,$syn)||$match($secondary,$syn)){$score+=3;$hits++;break 2;}
  }
 }
 return $hits?$score+3*$hits+($hits===count($terms)?12:0):0;
}
/** Validate actual editorial copy, never the search tags assigned by the request.
 * A specific product is not interchangeable with another member of its category.
 * Broad categories may intentionally match specific products in that category.
 */
function creative_discovery_topic_matches(string $copy,string $topic):bool {
 $terms=creative_discovery_terms($topic);
 $generic=['crear','genera','generar','quiero','vull','create','make','contenido','contingut','content','coleccion','collection','propuesta','propuestas','idea','ideas','post','posts','reel','reels','story','stories','carrusel','carousel','video','videos','imagen','imagenes','foto','fotos','fotografia','estilo','style','formato','format','visual','creativo','creativa','original','profesional','professional','moderno','moderna','minimalista','minimalist','bonito','bonita','tema','topic','sobre','about','consejos','tips','guia','guide','como','how','del','dels','cada','diferentes','distintos','para','marca','brand','redes','social','sociales'];
 $subjects=array_values(array_diff($terms,$generic));
 if(!$subjects)$subjects=$terms;
 if(!$subjects)return false;
 $normalized=creative_discovery_normalize($copy);
 $literal=static fn(string $w):bool=>str_contains(' '.$normalized.' ',' '.$w.' ');
 $categories=[
  'fruta'=>['manzana','manzanas','poma','pomes','apple','apples','pera','peras','peres','pear','pears','platano','platanos','banana','bananas','mandarina','mandarinas','naranja','naranjas','taronja','taronges','fresa','fresas','maduixa','maduixes','strawberry','strawberries'],
  'verdura'=>['tomate','tomates','tomaquet','tomaquets','tomato','tomatoes','lechuga','enciam','lettuce','zanahoria','pastanaga','carrot','carrots','calabacin','carbasso','zucchini'],
 ];
 foreach($subjects as $term){
  if(creative_discovery_score(['title'=>$copy],$term)>0)return true;
  $category=in_array($term,['frutas','fruita','fruites','fruit','fruits'],true)?'fruta':(in_array($term,['verduras','verdures','vegetable','vegetables','legume','legumes'],true)?'verdura':$term);
  foreach($categories[$category]??[] as $alias)if($literal($alias))return true;
 }
 return false;
}
function creative_discovery_rank(array $entries,string $query):array {
 $ranked=[];foreach($entries as $i=>$entry){$score=creative_discovery_score($entry,$query);if($score>0)$ranked[]=['score'=>$score,'position'=>$i,'entry'=>$entry];}
 usort($ranked,static fn($a,$b)=>($b['score']<=>$a['score'])?:($a['position']<=>$b['position']));
 return array_column($ranked,'entry');
}
