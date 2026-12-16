<?php
declare(strict_types=1);
require_once __DIR__.'/ReusableBackgrounds.php';

/** Only explicit numbered stages are grouped. A montage is not a set of separate stages. */
function library_editorial_stage(string $title):?array {
 if(!preg_match('/^(.+?)[ _-]+(?:fase[ _-]*|step[ _-]*|paso[ _-]*)?([1-9][0-9]?)$/iu',trim($title),$m))return null;
 return [mb_strtolower(trim($m[1])),(int)$m[2]];
}
function library_editorial_plans(array $rows):array {
 $plans=[];$groups=[];
 foreach($rows as $r){
  if(!in_array($r['mime'],['image/png','image/jpeg'],true))continue;
  $p=json_decode($r['provenance'],true)?:[];$title=trim((string)($p['display_title']??''));if($title==='')continue;
  if(($p['category']??'')==='sequence'){
   $stage=library_editorial_stage($title);
   if($stage){[$group,$n]=$stage;$groups[$group][$n][]=$r;}
   continue;
  }
  if(!empty($p['transparent']))continue;
  foreach(['post','story'] as $kind){
   $key='lib-'.substr(hash('sha256','v1|'.$kind.'|'.$r['sha256']),0,32);
   $plans[$key]=['kind'=>$kind,'title'=>mb_substr($title,0,85),'rows'=>[$r],'tags'=>$p['tags']??[]];
  }
 }
 foreach($groups as $title=>$stages){
  ksort($stages);$n=count($stages);
  if($n<3||$n>8||array_keys($stages)!==range(1,$n)||max(array_map('count',$stages))!==1)continue;
  $images=array_map(static fn($v)=>$v[0],array_values($stages));
  $key='lib-'.substr(hash('sha256','v1|carousel|'.implode('|',array_column($images,'sha256'))),0,32);
  $plans[$key]=['kind'=>'carousel','title'=>mb_substr(ucfirst($title),0,85),'rows'=>$images,'tags'=>[$title,'proceso','evolución']];
 }
 return $plans;
}
function library_editorial_catalogue(PDO $db):array {
 $out=[];
 foreach(library_editorial_plans(reusable_background_rows($db)) as $key=>$p){
  $title=$p['title'];$kind=$p['kind'];
  $out[$key]=['kind'=>$kind,'platform'=>'instagram','title'=>$title,'headline'=>$title,'body'=>$kind==='carousel'?'Observa cómo cambia de una etapa a la siguiente.':'¿Qué detalle te llama más la atención?','cta'=>'','goal'=>$kind==='carousel'?'educativo':'entretenimiento','style'=>'illustration','piece'=>$kind==='carousel'?'educational':'post','format'=>$kind==='story'?'story':($kind==='carousel'?'carousel':'portrait'),'colors'=>['#29251f','#b98b37','#faf6ed'],'tags'=>$p['tags'],'points'=>$kind==='carousel'?array_map(static fn($i)=>'Etapa '.$i,range(1,count($p['rows']))):[]];
 }
 return $out;
}
function library_editorial_document(array $p):array {
 $f=cd_frame($p['kind']==='story'?'story':'portrait');$pages=[];$n=count($p['rows']);$m=$f['m'];$w=$f['W']-2*$m;$top=$f['top'];$bottom=$f['bottom'];
 foreach($p['rows'] as $i=>$r){
  $layers=[cd_fit(cd_text('headline',$p['title'],$m,$top,$w,145,'editorial',800,'#29251f'),30,70)];
  $layers[]=['type'=>'image','name'=>'image:stage-'.($i+1),'resource'=>(int)$r['id'],'x'=>$m,'y'=>$top+165,'w'=>$w,'h'=>$bottom-$top-270,'fit'=>'contain'];
  $layers[]=cd_text('footer',$n>1?'Etapa '.($i+1).' de '.$n:'¿Qué detalle te llama más la atención?',$m,$bottom-80,$w,65,'modern',600,'#29251f',['size'=>32]);
  $pages[]=['background'=>'#faf6ed','layers'=>$layers];
 }
 return studio_document(['format'=>$f['format'],'pages'=>$pages]);
}
function library_editorial_refresh(PDO $db,int $limit=4):int {
 if(!$db->query("SELECT GET_LOCK('studio_library_editorial',0)")->fetchColumn())return 0;
 try{$done=0;$q=$db->prepare("SELECT COUNT(*) FROM starter_assets WHERE concept=? AND role='composite' AND status='accepted'");
 foreach(library_editorial_plans(reusable_background_rows($db)) as $key=>$p){
  if($done>=$limit)break;$q->execute([$key]);if((int)$q->fetchColumn()===count($p['rows']))continue;
  try{$doc=library_editorial_document($p);$resolve=starter_library_resolver($db);[$doc,$changes]=design_autofix($doc,$resolve);$quality=design_quality($doc,$resolve)+['autofix'=>$changes,'concept'=>'editorial_series'];
   if(!empty($quality['errors'])){error_log('Library editorial quality: '.$key);continue;}
   starter_library_render($db,$key,1,$doc,$quality,(int)$p['rows'][0]['id']);$done++;
  }catch(Throwable $e){error_log('Library editorial '.$key.': '.$e->getMessage());}
 }
 return $done;}finally{$db->query("SELECT RELEASE_LOCK('studio_library_editorial')");}
}
