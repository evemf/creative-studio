<?php
declare(strict_types=1);
require_once __DIR__.'/Trivia.php';
require_once __DIR__.'/SeasonalEditorial.php';
function editorial_quiz_phase(int $position):array {
 if($position<1||$position>93)throw new InvalidArgumentException('Posición de saga no válida.');
 return ['day'=>intdiv($position-1,3)+1,'phase'=>['question','answer','explanation'][($position-1)%3]];
}
function editorial_quiz_slots(int $year):array {
 $out=[];for($day=1;$day<=31;$day++)foreach(['07:00','22:00','22:01'] as $i=>$time){
 $phase=['Pregunta','Respuesta','Explicación'][$i];$title=$phase.' · '.sprintf('%02d/01',$day);
 $out[]=['position'=>count($out)+1,'when'=>sprintf('%04d-01-%02dT%s',$year,$day,$time),'title'=>$title,'format'=>'story','brief'=>seasonal_editorial_brief('Cultura general diaria','Aprender y participar','Contenido vinculado a una pregunta verificada reservada al preparar la saga.','Plantilla vertical común, opciones A/B/C en orden fijo, identidad de marca y zonas seguras.','Descubre la respuesta o explicación en la siguiente pieza.','story',$phase)];
 }return $out;
}
/** Called inside the existing campaign transaction. One immutable question per group. */
function editorial_quiz_snapshot(PDO $db,array $plan,int $day):array {
 $tenant=(int)$plan['tenant_id'];$brand=(int)$plan['brand_id'];$campaign=(int)$plan['id'];$lang=$plan['language'];
 $q=$db->prepare('SELECT snapshot FROM editorial_quiz_days WHERE campaign_id=? AND day_number=? AND tenant_id=? AND brand_id=?');$q->execute([$campaign,$day,$tenant,$brand]);
 if($raw=$q->fetchColumn())return json_decode($raw,true,32,JSON_THROW_ON_ERROR);
 // Lock the brand to serialize reservations across campaigns.
 $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new RuntimeException('Marca no disponible.');
 $q=$db->prepare("SELECT t.* FROM trivia_items t WHERE t.language=? AND t.status IN ('ready','approved') AND t.verification IN ('cited','independent','contrasted') AND NOT EXISTS(SELECT 1 FROM trivia_uses u WHERE u.item_id=t.id AND u.tenant_id=? AND u.brand_id=?) ORDER BY t.id LIMIT 40");$q->execute([$lang,$tenant,$brand]);
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
 $r=trivia_row($row);if(count($r['options'])!==3||!in_array($r['answer'],$r['options'],true)||!$r['sources']||!trim($r['explanation']))continue;
 $reserve=$db->prepare('INSERT IGNORE INTO trivia_uses(tenant_id,item_id,brand_id,brief_id,user_id) VALUES(?,?,?,NULL,0)');$reserve->execute([$tenant,$r['id'],$brand]);if(!$reserve->rowCount())continue;
 $snapshot=array_intersect_key($r,array_flip(['id','language','kind','question','options','answer','explanation','sources','verification']));
 $db->prepare('INSERT INTO editorial_quiz_days(campaign_id,day_number,tenant_id,brand_id,item_id,snapshot) VALUES(?,?,?,?,?,?)')->execute([$campaign,$day,$tenant,$brand,$r['id'],json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
 return $snapshot;
 }throw new RuntimeException('No hay preguntas verificadas nuevas en el idioma seleccionado.');
}
function editorial_quiz_material(array $snapshot,string $phase):array {
 $base=['question'=>$snapshot['question'],'options'=>array_values($snapshot['options']),'phase'=>$phase];
 if($phase==='question')return $base;
 if(!in_array($phase,['answer','explanation'],true))throw new InvalidArgumentException('Fase no válida.');
 $base['answer']=$snapshot['answer'];if($phase==='explanation'){$base['explanation']=$snapshot['explanation'];$base['sources']=$snapshot['sources'];}
 return $base;
}
