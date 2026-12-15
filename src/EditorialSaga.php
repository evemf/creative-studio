<?php
declare(strict_types=1);
require_once __DIR__.'/Trivia.php';
require_once __DIR__.'/SeasonalEditorial.php';
require_once __DIR__.'/NetworkProfiles.php';
require_once __DIR__.'/StudioRecipes.php';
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
function editorial_quiz_snapshot(PDO $db,array $plan,int $day,string $topic=''):array {
 $tenant=(int)$plan['tenant_id'];$brand=(int)$plan['brand_id'];$campaign=(int)$plan['id'];$lang=$plan['language'];
 if($day<1||$day>366||!$tenant||!$brand||!$campaign)throw new InvalidArgumentException('Grupo editorial no válido.');
 $q=$db->prepare('SELECT snapshot FROM editorial_quiz_days WHERE campaign_id=? AND day_number=? AND tenant_id=? AND brand_id=?');$q->execute([$campaign,$day,$tenant,$brand]);
 if($raw=$q->fetchColumn())return json_decode($raw,true,32,JSON_THROW_ON_ERROR);
 // Lock the brand to serialize reservations across campaigns.
 $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new RuntimeException('Marca no disponible.');
 $terms=[];foreach(preg_split('/[^\\p{L}\\p{N}]+/u',mb_strtolower($topic))?:[] as $word)if(mb_strlen($word)>=4)$terms[$word]=true;$terms=array_slice(array_keys($terms),0,8);
 $filter=$terms?' AND ('.implode(' OR ',array_fill(0,count($terms),'LOCATE(?,LOWER(CONCAT(t.question,\' \',t.answer,\' \',t.explanation)))>0')).')':'';
 if(trim($topic)!==''&&!$terms)throw new InvalidArgumentException('Indica un tema más específico para buscar evidencia.');
 $q=$db->prepare("SELECT t.* FROM trivia_items t WHERE t.language=? AND t.status IN ('ready','approved') AND t.verification IN ('cited','independent','contrasted') AND NOT EXISTS(SELECT 1 FROM trivia_uses u WHERE u.item_id=t.id AND u.tenant_id=? AND u.brand_id=?)".$filter." ORDER BY t.id LIMIT 40");$q->execute(array_merge([$lang,$tenant,$brand],$terms));
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
 $r=trivia_row($row);if(count(array_unique($r['options']))!==3||count($r['options'])!==3||!in_array($r['answer'],$r['options'],true)||!$r['sources']||!trim($r['explanation']))continue;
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

/** A reusable finite editorial schedule; every occurrence has stable sequence identity. */
function editorial_saga_config(array $in):array {
 $source=$in['source']??'quiz';$recipes=studio_recipes();
 if(!is_string($source)||!isset($recipes[$source]))throw new InvalidArgumentException('Tipo de contenido no válido.');
 $start=$in['start']??'';$end=$in['end']??'';$format=$in['format']??'story';
 if(!is_string($start)||!is_string($end)||!is_string($format)||!in_array($format,['feed','carousel','story','reel'],true))throw new InvalidArgumentException('Revisa fechas y formato.');
 $tz=new DateTimeZone('Europe/Madrid');$first=DateTimeImmutable::createFromFormat('!Y-m-d',$start,$tz);$last=DateTimeImmutable::createFromFormat('!Y-m-d',$end,$tz);
 if(!$first||!$last||$first->format('Y-m-d')!==$start||$last->format('Y-m-d')!==$end||$last<$first||$first->diff($last)->days>365||(int)$first->format('Y')<2025||(int)$last->format('Y')>2100)throw new InvalidArgumentException('Elige un periodo de hasta 366 días.');
 $days=$in['days']??(isset($in['days_submitted'])?[]:range(1,7));if(!is_array($days)||!$days)throw new InvalidArgumentException('Selecciona días de la semana.');
 foreach($days as $d)if(!in_array((string)$d,['1','2','3','4','5','6','7'],true))throw new InvalidArgumentException('Día no válido.');
 $days=array_values(array_unique(array_map('intval',$days)));sort($days);
 $times=[$in['time']??'07:00'];$phases=['piece'];
 if($source==='quiz'){$phases=['question','answer'];$times[]=$in['answer_time']??'22:00';if(!empty($in['explanation'])){$times[]=$in['explanation_time']??'22:01';$phases[]='explanation';}}
 foreach($times as $i=>$time){if(!is_string($time)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$time)||($i&&$time<=$times[$i-1]))throw new InvalidArgumentException('Los horarios deben ser válidos y estar en orden.');
 }
 $topic=$in['topic']??'';if(!is_string($topic)||!preg_match('//u',$topic)||mb_strlen($topic)>600)throw new InvalidArgumentException('Tema demasiado largo.');
 return compact('source','start','end','format','days','times','phases','topic');
}
function editorial_saga_slots(array $c):array {
 $out=[];$tz=new DateTimeZone('Europe/Madrid');$group=0;$recipe=studio_recipe($c['source']);$last=new DateTimeImmutable($c['end'],$tz);
 for($d=new DateTimeImmutable($c['start'],$tz);$d<=$last;$d=$d->modify('+1 day')){
 if(!in_array((int)$d->format('N'),$c['days'],true))continue;$group++;
 foreach($c['phases'] as $i=>$phase){
 $when=$d->format('Y-m-d').'T'.$c['times'][$i];$check=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$when,$tz);if(!$check||$check->format('Y-m-d\TH:i')!==$when)throw new InvalidArgumentException('Una hora seleccionada no existe por el cambio horario.');
 $label=match($phase){'question'=>'Pregunta','answer'=>'Respuesta','explanation'=>'Explicación',default=>in_array($c['source'],['education','curiosity','carousel','intensive'],true)?$recipe['title'].' · '.$group:$recipe['title']};
 $brief=seasonal_editorial_brief($recipe['title'],'Contenido de valor',$recipe['brief'].($c['topic']!==''?"\nTema editorial: ".$c['topic']:''),'Identidad visual común, recursos de marca autorizados y composición nativa del formato.','Invita a participar o aprender.',$c['format'],$label);
 if(in_array($c['source'],['education','curiosity','carousel','intensive'],true))$brief.="\nEpisodio número $group. Un concepto distinto por episodio; conserva la continuidad editorial.";
 $out[]=['position'=>count($out)+1,'when'=>$when,'title'=>$label.' · '.$d->format('d/m/Y'),'format'=>$c['format'],'brief'=>$brief,'group'=>$group,'phase'=>$phase];
 }}
 if(!$out||count($out)>1100)throw new InvalidArgumentException('El plan no contiene fechas válidas o es demasiado grande.');
 return $out;
}
function editorial_saga_load(PDO $db,int $id):?array {
 $q=$db->prepare('SELECT configuration FROM editorial_saga_config WHERE campaign_id=?');$q->execute([$id]);$raw=$q->fetchColumn();return $raw?json_decode($raw,true,32,JSON_THROW_ON_ERROR):null;
}
function editorial_saga_networks(string $format):array{return studio_proposal_networks(match($format){'feed'=>'post',default=>$format});}
function editorial_saga_create(PDO $db,int $tenant,array $in):int {
 $c=editorial_saga_config($in);$slots=editorial_saga_slots($c);$title=studio_recipe($c['source'])['title'].' · '.$c['start'];
 $db->beginTransaction();try{
 $db->prepare("INSERT INTO seasonal_campaigns(tenant_id,template_key,campaign_year,title,platforms) VALUES(?,'custom_saga',?,?,?)")->execute([$tenant,(int)substr($c['start'],0,4),$title,'["instagram"]']);
 $id=(int)$db->lastInsertId();$db->prepare('INSERT INTO editorial_saga_config(campaign_id,configuration) VALUES(?,?)')->execute([$id,json_encode($c,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
 $q=$db->prepare('INSERT INTO seasonal_campaign_slots(campaign_id,position,planned_at,title,brief,format) VALUES(?,?,?,?,?,?)');
 $link=$db->prepare('INSERT INTO editorial_saga_slots(campaign_id,position,group_number,phase) VALUES(?,?,?,?)');
 foreach($slots as $slot){$q->execute([$id,$slot['position'],seasonal_local_time($slot['when'])->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),$slot['title'],$slot['brief'],$slot['format']]);$link->execute([$id,$slot['position'],$slot['group'],$slot['phase']]);}
 $db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function editorial_saga_phase(PDO $db,array $plan,int $position):?array {
 if($plan['template_key']==='january_quiz')return editorial_quiz_phase($position);
 if($plan['template_key']!=='custom_saga')return null;
 $c=editorial_saga_load($db,(int)$plan['id']);if(!$c)throw new RuntimeException('Falta configuración de saga.');
 if($c['source']!=='quiz')return null;
 $q=$db->prepare('SELECT group_number AS day,phase FROM editorial_saga_slots WHERE campaign_id=? AND position=?');$q->execute([$plan['id'],$position]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)throw new RuntimeException('Falta vínculo editorial.');return $r;
}

/** Documented educational material, selected once per occurrence from the existing verified bank.
 * A topic supplied by the editor is never silently replaced with unrelated evidence. */
function editorial_learning_material(array $snapshot,string $source,int $episode):array {
 if(!in_array($source,['education','curiosity','carousel','intensive'],true)||$episode<1||empty($snapshot['sources'])||!is_string($snapshot['explanation']??null)||trim($snapshot['explanation'])==='')throw new InvalidArgumentException('Evidencia editorial incompleta.');
 return ['episode'=>$episode,'source_type'=>$source,'question'=>$snapshot['question'],'verified_answer'=>$snapshot['answer'],'fact'=>$snapshot['explanation'],'sources'=>$snapshot['sources'],'verification'=>$snapshot['verification']??''];
}
function editorial_learning_snapshot(PDO $db,array $plan,int $episode,string $topic):array {
 return editorial_quiz_snapshot($db,$plan,$episode,$topic);
}

/** Stable editorial identity travels with the production request, not the model's memory. */
function editorial_saga_direction(array $plan,array $slot,?array $config,?array $phase):array {
 $source=$config['source']??($plan['template_key']==='january_quiz'?'quiz':'seasonal');
 $language=$plan['language'];$format=$slot['format'];
 return ['campaign'=>(int)$plan['id'],'group'=>(int)($phase['day']??$slot['position']),'phase'=>$phase['phase']??'piece','source'=>$source,'language'=>$language,'format'=>$format,
 'visual_system'=>['key'=>'saga:'.(int)$plan['id'],'concept'=>$source==='quiz'?'statement_card':($source==='education'?'editorial_series':'brand_editorial'),'rules'=>'Use the same brand typography, palette, margins, grid, headline anchor and signature in every linked piece. Keep the question and all options in fixed positions; reveal only by highlighting the correct option. Never generate letters inside photographs.']];
}

/** Deterministic editable quiz artwork: question and answer use exactly the same geometry. */
function editorial_quiz_document(array $snapshot,string $phase,array $kit,string $format='story',int $backgroundResource=0):array {
 require_once __DIR__.'/CreativeDirector.php';
 if(!in_array($phase,['question','answer','explanation'],true)||count($snapshot['options']??[])!==3||!in_array($snapshot['answer']??null,$snapshot['options'],true))throw new InvalidArgumentException('Datos de pregunta no válidos.');
 $f=cd_frame($format);$pal=cd_palette(cd_brand_roles($kit),'paper');$fonts=cd_fonts($kit,'statement_card','clean');
 $m=$f['m'];$w=$f['W']-2*$m;$top=$f['top'];$h=$f['bottom']-$top;
 $labels=match($snapshot['language']??'es'){'ca'=>['CULTURA GENERAL','EXPLICACIÓ'],'en'=>['GENERAL KNOWLEDGE','EXPLANATION'],default=>['CULTURA GENERAL','EXPLICACIÓN']};
 $layers=[cd_text('series-label',$labels[0],$m,$top,$w,48,$fonts['accent'],600,$pal['ink'],['size'=>30]),cd_rect('series-rule',$m,$top+58,$w,4,$pal['accent'])];
 if($backgroundResource>0){
  $layers=array_merge([
   ['type'=>'image','name'=>'thematic-background','resource'=>$backgroundResource,'x'=>0,'y'=>0,'w'=>$f['W'],'h'=>$f['H'],'fit'=>'cover'],
   cd_rect('background-scrim',0,0,$f['W'],$f['H'],'#111111',['opacity'=>.48]),
   cd_rect('question-panel',$m-22,$top-24,$w+44,$h+48,$pal['bg'],['radius'=>28,'opacity'=>.97])
  ],$layers);
 }else{
  $layers=array_merge([
   cd_circle('accent-orbit',-$f['W']*.20,-$f['W']*.24,$f['W']*.72,$pal['accent'],['opacity'=>.19]),
   cd_circle('accent-orbit-2',$f['W']*.73,$f['H']-$f['W']*.36,$f['W']*.52,$pal['accent'],['opacity'=>.15]),
   cd_circle('soft-orbit',$f['W']*.82,$top*.22,$f['W']*.16,$pal['soft'],['opacity'=>.9])
  ],$layers);
 }
 $layers[]=cd_fit(cd_text('question',$snapshot['question'],$m,$top+$h*.10,$w,$h*.27,$fonts['head'],800,$pal['ink']),32,82);
 if($phase==='explanation'){
  $layers[]=cd_fit(cd_text('explanation-label',$labels[1],$m,$top+$h*.40,$w,40,$fonts['accent'],600,$pal['ink']),24,30);
  $layers[]=cd_fit(cd_text('explanation',$snapshot['explanation'],$m,$top+$h*.46,$w,$h*.38,$fonts['body'],400,$pal['ink']),24,42);
 }else{
  foreach(array_values($snapshot['options']) as $i=>$option){
   $y=$top+$h*.42+$i*$h*.16;$rh=$h*.135;
   $correct=$phase==='answer'&&$option===$snapshot['answer'];
   $bg=$correct?$pal['accent']:$pal['soft'];$ink=cd_ensure_contrast(cd_best_ink($bg),$bg,4.5);
   $layers[]=cd_rect('option-bg-'.$i,$m,$y,$w,$rh,$bg,['radius'=>18]);
   $layers[]=cd_fit(cd_text('option-'.$i,chr(65+$i).' · '.$option,$m+24,$y+12,$w-90,$rh-24,$fonts['body'],600,$ink),24,44);
   if($correct)$layers[]=cd_text('solution-mark','✓',$m+$w-54,$y+12,44,$rh-24,$fonts['body'],800,$ink,['size'=>32]);
  }
 }
 if(!empty($kit['handle']))$layers[]=cd_fit(cd_text('signature',$kit['handle'],$m,$f['bottom']-42,$w,40,$fonts['body'],600,$pal['ink'],['align'=>'center']),20,28);
 return studio_document(['format'=>$f['format'],'pages'=>[['background'=>$pal['bg'],'layers'=>$layers]]]);
}

/** Describe only the subject of the question, never include the solution in the artwork prompt. */
function editorial_quiz_background_prompt(array $snapshot):string {
 $question=trim((string)($snapshot['question']??''));
 if($question==='')throw new InvalidArgumentException('Pregunta sin temática.');
 return 'Create a lively editorial background illustration for a general knowledge quiz. Depict the broad subject area of this question, not its answer: '.mb_substr($question,0,500).'. Avoid depicting any of the candidate answers as identifiable focal subjects. Use atmospheric textures, depth, interesting peripheral details, and generous uncluttered central negative space. No lettering, numbers, logos, diagrams identifying the answer, or answer hints. Portrait composition for mobile.';
}
