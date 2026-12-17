<?php
declare(strict_types=1);
require_once __DIR__.'/LibraryEditorial.php';

/** Select only a complete sequence with the exact number of editorial steps. */
function carousel_sequence_select(array $rows,array $brief,int $count):array {
 if($count<3||$count>8||!empty($brief['quiz']))return [];
 $need=mb_strtolower(implode(' ',array_merge([$brief['headline']??'',$brief['body']??'',$brief['visual']??''],$brief['points']??[])));
 $groups=[];
 foreach($rows as $r){
  $p=json_decode((string)($r['provenance']??''),true)?:[];
  if(($p['category']??'')!=='sequence'||empty($p['transparent'])||$r['mime']!=='image/png')continue;
  $stage=library_editorial_stage((string)($p['display_title']??$r['original_name']??''));if(!$stage)continue;
  [$key,$n]=$stage;$groups[$key][$n][]=$r;
 }
 $best=[];$score=0;
 foreach($groups as $key=>$stages){
  ksort($stages);if(array_keys($stages)!==range(1,$count)||max(array_map('count',$stages))!==1)continue;
  $words=preg_split('/[^\p{L}\p{N}]+/u',$key,-1,PREG_SPLIT_NO_EMPTY)?:[];
  $hits=0;foreach($words as $word)if(mb_strlen($word)>3&&str_contains($need,$word))$hits+=3;
  $progress=preg_match('/crecim|creixement|evoluci|transform|metamorf|desarroll|desenvolup|proceso|procés|growth|change|development|cambi|canvi|aprendiz|aprenent|hábito|hàbit|progreso|progrés|millora|mejora/u',$need);
  $butterfly=preg_match('/mariposa|papallona|butterfly|metamorf/u',$key);
  if($progress){$hits+=1;if($butterfly&&preg_match('/cambi|canvi|transform|metamorf|mariposa|papallona|butterfly/u',$need))$hits+=3;if(preg_match('/semilla|girasol|planta|seed|flower/u',$key)&&preg_match('/crecim|creixement|hábito|hàbit|progreso|progrés/u',$need))$hits+=3;}
  if($hits>$score){$score=$hits;$best=array_map(static fn($v)=>$v[0],array_values($stages));}
 }
 return $best;
}
function carousel_sequence_resources(PDO $db,int $tenant,int $brand,int $actor,array $brief):array {
 if(!in_array($brief['format']??'',['carousel','vertical_carousel'],true)||!in_array('library',creative_sources($db,$tenant,$brand),true))return [];
 $count=count(array_filter(cd_pages_copy($brief),static fn($p)=>$p['role']==='point'));
 $rows=carousel_sequence_select(reusable_background_rows($db),$brief,$count);
 $ids=[];foreach($rows as $r)$ids[]=starter_library_import($db,$tenant,$brand,(int)$r['id'],$actor);return $ids;
}
/** Find a common free decorative rectangle on all point pages, without replacing existing layers. */
function carousel_sequence_decorate(array $doc,array $copies,array $ids):array {
 if(!$ids)return $doc;
 [$W,$H]=DESIGN_FORMATS[$doc['format']];$pointPages=[];
 foreach($copies as $i=>$copy)if($copy['role']==='point')$pointPages[]=$i;
 if(count($pointPages)!==count($ids))return $doc;
 // Use actual rendered text bounds instead of oversized text boxes.
 $occupied=[];
 foreach($pointPages as $i){foreach($doc['pages'][$i]['layers'] as $l){
  if(!empty($l['hidden'])||!in_array($l['type'],['text','image'],true))continue;
  if($l['type']==='text'){if(trim($l['text']??'')==='')continue;$b=DesignRenderer::textBlock($l);$lh=min($l['h'],max(1,$b['height']));}
  else $lh=$l['h'];
  $occupied[$i][]=[$l['x'],$l['y'],$l['w'],$lh];
 }}
 $box=null;$safe=cd_frame($doc['format']);
 foreach([.23,.19,.15] as $factor){$size=$W*$factor;
  foreach([$safe['bottom']-$size-35,$safe['top']+110,$H*.5] as $y)foreach([$W-$safe['m']-$size,$safe['m'],($W-$size)/2] as $x){
   if($y<$safe['top']||$y+$size>$safe['bottom'])continue;$ok=true;
   foreach($occupied as $rects)foreach($rects as [$a,$b,$w,$h])if($x<$a+$w+12&&$x+$size>$a-12&&$y<$b+$h+12&&$y+$size>$b-12){$ok=false;break 2;}
   if($ok){$box=[$x,$y,$size];break 3;}
  }
 }
 if(!$box)return $doc;[$x,$y,$size]=$box;
 foreach($pointPages as $n=>$i)$doc['pages'][$i]['layers'][]=['type'=>'image','name'=>'sequence:'.($n+1),'resource'=>(int)$ids[$n],'x'=>$x,'y'=>$y,'w'=>$size,'h'=>$size,'fit'=>'contain'];
 return studio_document($doc);
}
