<?php
declare(strict_types=1);

/** Historical research, not live trends or causal evidence. Only abstract
 * techniques are used to direct new original assets. */
function creative_evidence_library():array {
 $metricool='https://metricool.com/press-release-instagram-study-2026/';
 $adant='https://adant.ai/guides/viral-content-formats';
 $outfame='https://www.outfame.com/reels-report';
 return [
 'ig-discovery'=>['platform'=>'instagram','kinds'=>['reel_video'],'date'=>'2026-06-16','source'=>$metricool,'type'=>'aggregate_study','metric'=>'Reach and discovery; 24.3M posts across formats','goal'=>'discovery','direction'=>'Open with a visible action or specific benefit; make the reveal meaningful and keep text short, readable and in safe areas.'],
 'ig-save'=>['platform'=>'instagram','kinds'=>['carousel'],'date'=>'2026-06-16','source'=>$metricool,'type'=>'aggregate_study','metric'=>'Carousel saves exceed single-image saves in the sample','goal'=>'saves','direction'=>'Cover with one clear promise, one concrete idea per slide, visual progression and a useful summary worth saving.'],
 'ig-dialogue'=>['platform'=>'instagram','kinds'=>['story_image','story_video'],'date'=>'2026-06-16','source'=>$metricool,'type'=>'aggregate_study','metric'=>'Stories support direct audience connection','goal'=>'conversation','direction'=>'One authentic moment or focused question; leave unobstructed space for native interactive stickers.'],
 'tt-build'=>['platform'=>'tiktok','kinds'=>['reel_video'],'date'=>'2026-10-19','source'=>$adant,'type'=>'third_party_example','metric'=>'1457621 reported views; @makewithmiles','goal'=>'discovery','direction'=>'Concrete initial goal, visible progression from plan to finished result; show an original process and payoff. Do not invent a real customer project.'],
 'ig-checklist'=>['platform'=>'instagram','kinds'=>['reel_video'],'date'=>'2026-10-19','source'=>$adant,'type'=>'third_party_example','metric'=>'10500555 reported views; @karantransforms','goal'=>'saves','direction'=>'A concise practical checklist with readable text and a coherent visual loop; avoid overcrowding or forcing replays by making text unreadable.'],
 'ig-relatable'=>['platform'=>'instagram','kinds'=>['reel_video'],'date'=>'2026-10-31','source'=>$outfame,'type'=>'third_party_example','metric'=>'10M reported views, 6.74 times usual; @lionfieldmusic','goal'=>'shares','direction'=>'A familiar audience problem, unexpected contrast and a clear comic payoff; invent an original scenario without copying performers or dialogue.'],
 'tt-native'=>['platform'=>'tiktok','kinds'=>['reel_video'],'date'=>'2026-12-14','source'=>'https://ads.tiktok.com/business/en/blog/creative-best-practices-top-performing-ads','type'=>'ad_guidance','metric'=>'Platform guidance for ads, not organic performance','goal'=>'discovery','direction'=>'Vertical composition and safe zones; establish the value early, then give a concrete payoff. Treat as a testable hypothesis for organic content.'],
 'fb-native'=>['platform'=>'facebook','kinds'=>['reel_video'],'date'=>'2026-12-14','source'=>'https://www.facebook.com/business/learn/lessons/create-fb-ig-reels','type'=>'platform_guidance','metric'=>'Platform creative guidance, not measured post performance','goal'=>'discovery','direction'=>'Vertical video with audio and safe zones; establish and reward attention with a relevant original story.'],
 ];
}

/** Rotate only applicable references. Keep historical evidence explicitly dated.
 * No private brand data is sent to research providers. */
function creative_evidence_for_slot(string $platform,string $kind,int $variant):array {
 $rows=array_filter(creative_evidence_library(),static fn($r)=>($r['platform']===$platform||$platform==='all')&&in_array($kind,$r['kinds'],true));
 if(!$rows)return [];
 $ids=array_keys($rows);$id=$ids[abs($variant)%count($ids)];
 return ['id'=>$id]+$rows[$id];
}

/** Compare same brand, channel, format, metric and observation age (day 7).
 * At least three posts with observations are required. No cross-tenant baselines. */
function creative_evidence_rank(array $rows):array {
 $groups=[];
 foreach($rows as $r){
  if(!isset($r['platform'],$r['format'],$r['metric'],$r['value'],$r['id'])||!is_numeric($r['value'])||(float)$r['value']<0)continue;
  if(!in_array($r['metric'],['views','saved','shares'],true))continue;
  $key=$r['platform'].'|'.$r['format'].'|'.$r['metric'];
  $groups[$key][]=$r;
 }
 $out=[];
 foreach($groups as $g){
  $n=count($g);if($n<3)continue;
  $values=array_map(static fn($r)=>(float)$r['value'],$g);sort($values,SORT_NUMERIC);
  $median=($values[intdiv($n-1,2)]+$values[intdiv($n,2)])/2;if($median<=0)continue;
  usort($g,static fn($a,$b)=>((float)$b['value']<=>(float)$a['value'])?:((int)$b['id']<=>(int)$a['id']));
  $top=$g[0];$lift=(float)$top['value']/$median;if($lift<1.2)continue;
  $out[]=['publication_id'=>(int)$top['id'],'platform'=>$top['platform'],'format'=>$top['format'],'metric'=>$top['metric'],'day'=>7,'value'=>(int)$top['value'],'median'=>$median,'relative_to_median'=>round($lift,2),'sample'=>$n,'caption'=>mb_substr((string)($top['caption']??''),0,240)];
 }
 usort($out,static fn($a,$b)=>$b['relative_to_median']<=>$a['relative_to_median']);
 return array_slice($out,0,6);
}
function creative_evidence_brand(PDO $db,int $tenant,int $brand):array {
 $q=$db->prepare("SELECT p.id,p.platform,p.format,p.caption,m.metric,m.value FROM publications p JOIN metric_snapshots m ON m.publication_id=p.id AND m.day=DATE(p.published_at)+INTERVAL 7 DAY WHERE p.tenant_id=? AND p.brand_id=? AND p.status='published' AND p.published_at>=UTC_TIMESTAMP()-INTERVAL 90 DAY AND m.metric IN ('views','saved','shares') ORDER BY p.published_at DESC,p.id DESC,m.metric LIMIT 450");
 $q->execute([$tenant,$brand]);return creative_evidence_rank($q->fetchAll(PDO::FETCH_ASSOC));
}
