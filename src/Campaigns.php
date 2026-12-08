<?php
declare(strict_types=1);
function campaign_items(array $r): array {
 $out=[]; foreach(($r['strategy']['calendar']??[]) as $i=>$p){if(!is_array($p))continue;$out[(int)$i]=['title'=>(string)($p['title']??'Contenido'),'type'=>(string)($p['type']??'feed'),'date'=>str_replace(['‑','–','−'],'-',(string)($p['date']??'')),'caption'=>(string)($p['caption']??''),'script'=>(string)($p['script']??''),'visuals'=>is_string($p['visuals']??null)?$p['visuals']:'','slides'=>is_array($p['slides']??null)?$p['slides']:[],'platforms'=>is_array($p['platforms']??null)?$p['platforms']:[]];}return $out;
}
function campaign_status(string $s):string{return ['queued'=>'En cola','review'=>'Para revisión','failed'=>'Incidencia','cancelled'=>'Cancelada','published'=>'Publicada','authorization'=>'Pendiente de autorización de coste','manual'=>'Proyecto manual'][$s]??$s;}

function campaign_edit_items(PDO $db,int $tenant,int $job,array $results):array {
 $items=campaign_items($results);$q=$db->prepare('SELECT piece,document FROM campaign_art_edits WHERE tenant_id=? AND job_id=?');$q->execute([$tenant,$job]);foreach($q as $row){$i=(int)$row['piece'];$d=json_decode($row['document'],true);if(isset($items[$i])&&is_array($d))$items[$i]=array_replace($items[$i],$d);} $q=$db->prepare("SELECT l.piece,i.status,i.result_resource_id FROM campaign_image_links l JOIN image_jobs i ON i.id=l.image_job_id AND i.tenant_id=l.tenant_id JOIN jobs j ON j.id=l.job_id AND j.tenant_id=l.tenant_id AND j.brand_id=i.brand_id LEFT JOIN brand_resources b ON b.id=i.result_resource_id AND b.tenant_id=j.tenant_id AND b.brand_id=j.brand_id WHERE l.tenant_id=? AND l.job_id=? AND (i.result_resource_id IS NULL OR b.id IS NOT NULL)");$q->execute([$tenant,$job]);foreach($q as $row){$i=(int)$row['piece'];if(!isset($items[$i])||array_key_exists('image_id',$items[$i]))continue;$items[$i]['image_status']=$row['status'];if($row['status']==='completed'&&$row['result_resource_id'])$items[$i]['image_id']=(int)$row['result_resource_id'];}return $items;
}
function campaign_edit_validate(array $p):array {
 $d=[];foreach(['title'=>240,'caption'=>4000,'visuals'=>1000,'script'=>10000] as $k=>$max){$v=$p[$k]??'';if(!is_string($v)||strlen($v)>$max||!preg_match('//u',$v))throw new InvalidArgumentException('Campo inválido: '.$k);$d[$k]=trim($v);}if($d['title']==='')throw new InvalidArgumentException('Introduce un titular');$d['art_style']=in_array($p['art_style']??'', ['editorial','collage','minimal','poster'],true)?$p['art_style']:'editorial';$d['image_id']=max(0,(int)($p['image_id']??0));return $d;
}
