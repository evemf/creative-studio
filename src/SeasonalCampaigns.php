<?php
declare(strict_types=1);
require_once __DIR__.'/CreativeBrief.php';
require_once __DIR__.'/Billing.php';
require_once __DIR__.'/WorkspaceScope.php';
require_once __DIR__.'/SeasonalEditorial.php';
require_once __DIR__.'/BrandEditorialFit.php';
require_once __DIR__.'/EditorialSaga.php';

function seasonal_templates():array {
 $base=[
 'black_friday'=>['title'=>'Black Friday','month'=>11,'description'=>'Una pieza diaria desde el 1 de noviembre hasta Black Friday, con anticipación, utilidad y cierre.'],
 'christmas'=>['title'=>'Navidad y fin de año','month'=>12,'description'=>'Lunes, miércoles y viernes de diciembre; también fechas festivas y celebraciones destacadas.'],
 'halloween'=>['title'=>'Halloween y Castañada','month'=>10,'description'=>'Una campaña de octubre que combina humor, tradición, participación y las fechas del 31 de octubre y 1 de noviembre.'],
 'summer'=>['title'=>'Verano','month'=>6,'description'=>'Tres publicaciones semanales de junio a agosto, con contenidos útiles, experiencias y comunidad.'],
 ];
 foreach($base as $key=>&$t){$t['category']=$key==='black_friday'?'commercial':($key==='halloween'?'culture':'seasonal');$t['objective']=match($key){'black_friday'=>'Decisión informada y conversión','christmas'=>'Vínculos y comunidad','halloween'=>'Humor, cultura y participación',default=>'Inspiración y utilidad'};}unset($t);
 foreach(seasonal_editorial_catalogue() as $key=>$t)$base[$key]=['title'=>$t['title'],'month'=>$t['month'],'description'=>$t['objective'].' · '.count($t['pieces']).' propuestas con texto y dirección visual.','category'=>$t['category'],'objective'=>$t['objective'],'editorial_tags'=>$t['editorial_tags']??[]];
 $base['january_quiz']=['title'=>'Cultura general diaria · enero','month'=>1,'description'=>'31 preguntas verificadas: pregunta a las 07:00, respuesta a las 22:00 y explicación a las 22:01.','category'=>'education','objective'=>'Aprendizaje y participación'];
 uasort($base,static fn($a,$b)=>$a['month']<=>$b['month']?:strcmp($a['title'],$b['title']));
 return $base;
}
function seasonal_local_time(string $raw):DateTimeImmutable {
 $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,new DateTimeZone('Europe/Madrid'));
 if(!$d||$d->format('Y-m-d\TH:i')!==$raw)throw new InvalidArgumentException('Fecha u hora no válida.');
 return $d;
}
/** Dates are local editorial suggestions, not actual delivery orders. */
function seasonal_slots(string $key,int $year):array {
 if(!isset(seasonal_templates()[$key])||$year<2025||$year>2100)throw new InvalidArgumentException('Campaña o año no válido.');
 if($key==='january_quiz')return editorial_quiz_slots($year);
 if(isset(seasonal_editorial_catalogue()[$key]))return seasonal_event_slots($key,$year);
 $tz=new DateTimeZone('Europe/Madrid');$make=static fn($md)=>new DateTimeImmutable($year.'-'.$md,$tz);
 $start=$make(match($key){'black_friday'=>'11-01','christmas'=>'12-01','halloween'=>'10-01',default=>'06-01'});
 $end=match($key){'black_friday'=>$start->modify('fourth thursday of this month')->modify('+1 day'),'christmas'=>$make('12-31'),'halloween'=>$make('11-01'),default=>$make('08-31')};
 $special=match($key){
 'black_friday'=>[$end->format('m-d')=>'Black Friday: condiciones reales y cierre de campaña'],
 'christmas'=>['12-06'=>'Puente de diciembre','12-08'=>'Festividad de diciembre','12-24'=>'Nochebuena','12-25'=>'Navidad','12-26'=>'Sant Esteve / San Esteban','12-31'=>'Fin de año'],
 'halloween'=>['10-31'=>'Halloween y Castañada','11-01'=>'Todos los Santos'],
 default=>['06-23'=>'Víspera de Sant Joan','06-24'=>'Sant Joan','08-15'=>'Festividad de verano']};
 $days=[];
 for($day=$start;$day<=$end;$day=$day->modify('+1 day')){
  $event=$special[$day->format('m-d')]??null;
  if($key==='black_friday'||$event||in_array((int)$day->format('N'),[1,3,5],true))$days[]=[$day,$event];
 }
 $out=[];$regular=0;$bank=seasonal_long_pieces($key);$t=seasonal_templates()[$key];
 foreach($days as $i=>[$day,$event]){
  if($event){$title=$event;[$copy,$visual,$cta]=seasonal_long_event($event);$format='feed';$phase='Fecha clave';}
  else{
   [$title,$copy,$format,$visual]=$bank[$regular++]??throw new LogicException('Falta una propuesta editorial para esta fecha.');
   $cta=match($format){'carousel'=>'Guarda esta idea.','reel'=>'¿Te identificas? Comparte tu versión.','story'=>'Responde a la pregunta.',default=>'Cuéntanos tu experiencia.'};
   $phase=$i<max(1,(int)(count($days)*.25))?'Anticipación':($i>=(int)(count($days)*.8)?'Cierre':'Desarrollo');
  }
  $brief=seasonal_editorial_brief($t['title'],$t['objective'],$copy,$visual,$cta,$format,$phase);
  $out[]=['position'=>$i+1,'when'=>$day->format('Y-m-d').'T'.($event?'10:00':($i%2?'19:00':'12:00')),'title'=>$title,'brief'=>$brief,'format'=>$format];
 }
 return $out;
}
function seasonal_plan(PDO $db,int $tenant,int $id,bool $lock=false):array {
 $q=$db->prepare('SELECT * FROM seasonal_campaigns WHERE tenant_id=? AND id=?'.($lock?' FOR UPDATE':''));$q->execute([$tenant,$id]);return $q->fetch()?:throw new InvalidArgumentException('Campaña no disponible.');
}
function seasonal_create(PDO $db,int $tenant,string $key,int $year):int {
 $slots=seasonal_slots($key,$year);$title=seasonal_templates()[$key]['title'].' '.$year;
 $db->beginTransaction();try{
  $db->prepare("INSERT INTO seasonal_campaigns(tenant_id,template_key,campaign_year,title,platforms) VALUES(?,?,?,?,?)")->execute([$tenant,$key,$year,$title,'["instagram"]']);
  $id=(int)$db->lastInsertId();$q=$db->prepare('INSERT INTO seasonal_campaign_slots(campaign_id,position,planned_at,title,brief,format) VALUES(?,?,?,?,?,?)');
  foreach($slots as $s)$q->execute([$id,$s['position'],seasonal_local_time($s['when'])->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),$s['title'],$s['brief'],$s['format']]);
  $db->commit();return $id;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function seasonal_configure(PDO $db,int $tenant,int $id,array $in):void {
 $title=trim((string)($in['title']??''));$brand=(int)($in['brand']??0);$lang=$in['language']??'';$net=$in['platforms']??[];
 if($title===''||mb_strlen($title)>150||!in_array($lang,['es','ca','en'],true)||!is_array($net)||!$net||array_filter($net,fn($v)=>!is_string($v)||!in_array($v,['instagram','facebook','tiktok','linkedin'],true)))throw new InvalidArgumentException('Revisa el nombre, idioma y redes.');
 $db->beginTransaction();try{
  $plan=seasonal_plan($db,$tenant,$id,true);
  if($plan['template_key']==='custom_saga'){$c=editorial_saga_load($db,$id);if(!$c||array_diff($net,editorial_saga_networks($c['format'])))throw new InvalidArgumentException('Red incompatible con el formato de la saga.');}
  if($plan['template_key']==='january_quiz'&&array_diff($net,['instagram','facebook']))throw new InvalidArgumentException('Esta saga utiliza Stories: selecciona Instagram o Facebook.');
  if($brand){$q=$db->prepare('SELECT id FROM brands WHERE tenant_id=? AND id=? AND '.workspace_public_brand_sql());$q->execute([$tenant,$brand]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible.');}
  $q=$db->prepare('SELECT 1 FROM seasonal_campaign_slots WHERE campaign_id=? AND job_id IS NOT NULL LIMIT 1');$q->execute([$id]);
  if($q->fetchColumn()&&((int)$plan['brand_id']!==$brand||(in_array($plan['template_key'],['january_quiz','custom_saga'],true)&&$plan['language']!==$lang)))throw new InvalidArgumentException('No puedes cambiar la marca de una campaña que ya tiene encargos.');
  $db->prepare('UPDATE seasonal_campaigns SET title=?,brand_id=?,language=?,platforms=?,active=IF(?=0,0,active) WHERE id=? AND tenant_id=?')->execute([$title,$brand?:null,$lang,json_encode(array_values(array_unique($net)),JSON_THROW_ON_ERROR),$brand,$id,$tenant]);
  $db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function seasonal_activate(PDO $db,int $tenant,int $id,bool $active):void {
 $db->beginTransaction();try{
  $p=seasonal_plan($db,$tenant,$id,true);
  if($active){if(!$p['brand_id'])throw new InvalidArgumentException('Asigna una marca antes de activar la producción.');
   $q=$db->prepare('SELECT 1 FROM seasonal_campaign_slots WHERE campaign_id=? AND job_id IS NULL AND planned_at>UTC_TIMESTAMP() LIMIT 1');$q->execute([$id]);if(!$q->fetchColumn())throw new InvalidArgumentException('No hay piezas futuras pendientes. Ajusta las fechas.');
  }
  $db->prepare('UPDATE seasonal_campaigns SET active=? WHERE tenant_id=? AND id=?')->execute([$active?1:0,$tenant,$id]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function seasonal_update_slot(PDO $db,int $tenant,int $id,int $slot,array $in):void {
 $date=seasonal_local_time((string)($in['when']??''))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
 $title=trim((string)($in['title']??''));$brief=trim((string)($in['brief']??''));$format=$in['format']??'';
 if($title===''||mb_strlen($title)>180||$brief===''||strlen($brief)>6000||!in_array($format,['feed','carousel','story','reel'],true))throw new InvalidArgumentException('Revisa el contenido de la pieza.');
 $db->beginTransaction();try{
  $plan=seasonal_plan($db,$tenant,$id,true);
  $q=$db->prepare('SELECT * FROM seasonal_campaign_slots WHERE campaign_id=? AND id=? FOR UPDATE');$q->execute([$id,$slot]);$s=$q->fetch();if(!$s)throw new InvalidArgumentException('Pieza no disponible.');
  if($plan['template_key']==='custom_saga'&&$format!==$s['format'])throw new InvalidArgumentException('El formato pertenece a la configuración común de la saga.');
  if(editorial_saga_phase($db,$plan,(int)$s['position'])&&($format!==$s['format']||$brief!==$s['brief']))throw new InvalidArgumentException('Las piezas vinculadas conservan su formato y su fuente común; puedes editar la fecha y el título.');
  if($s['job_id']){
   $q=$db->prepare("SELECT 1 FROM campaign_piece_publications m JOIN publications p ON p.id=m.publication_id AND p.tenant_id=m.tenant_id WHERE m.tenant_id=? AND m.job_id=? AND p.status NOT IN ('cancelled','purged') LIMIT 1");$q->execute([$tenant,$s['job_id']]);if($q->fetchColumn())throw new InvalidArgumentException('La pieza ya tiene un borrador: cambia su fecha desde el calendario o la publicación.');
   if($title!==$s['title']||$brief!==$s['brief']||$format!==$s['format'])throw new InvalidArgumentException('El encargo ya existe. Edita el contenido desde el encargo.');
  }
  if($phase=editorial_saga_phase($db,$plan,(int)$s['position'])){
   $related=$db->prepare("SELECT position,planned_at FROM seasonal_campaign_slots WHERE campaign_id=? AND position BETWEEN ? AND ? AND id<>?");
   $related->execute([$id,max(1,(int)$s['position']-2),(int)$s['position']+2,$slot]);
   foreach($related as $other){$peer=editorial_saga_phase($db,$plan,(int)$other['position']);if(!$peer||$peer['day']!=$phase['day'])continue;if(((int)$other['position']<(int)$s['position']&&$other['planned_at']>=$date)||((int)$other['position']>(int)$s['position']&&$other['planned_at']<=$date))throw new InvalidArgumentException('Mantén la pregunta antes de la solución y la explicación.');}
  }
  $db->prepare('UPDATE seasonal_campaign_slots SET planned_at=?,title=?,brief=?,format=?,last_error=NULL,retry_after=NULL WHERE campaign_id=? AND id=?')->execute([$date,$title,$brief,$format,$id,$slot]);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
/** Bounded dispatch through the existing campaign system and billing entitlement. */
function seasonal_dispatch(PDO $db,array $config,int $id):?int {
 $db->beginTransaction();$slot=null;
 try{
  $q=$db->prepare('SELECT c.* FROM seasonal_campaigns c JOIN tenants t ON t.id=c.tenant_id AND t.active=1 JOIN brands b ON b.id=c.brand_id AND b.tenant_id=c.tenant_id WHERE c.id=? AND c.active=1 AND '.workspace_public_brand_sql('b').' FOR UPDATE');$q->execute([$id]);$p=$q->fetch();if(!$p){$db->commit();return null;}
  $q=$db->prepare("SELECT 1 FROM seasonal_campaign_slots s JOIN jobs j ON j.id=s.job_id AND j.tenant_id=? AND j.brand_id=? WHERE s.campaign_id=? AND j.status IN ('queued','authorization') LIMIT 1");$q->execute([$p['tenant_id'],$p['brand_id'],$id]);if($q->fetchColumn()){$db->commit();return null;}
  $q=$db->prepare('SELECT * FROM seasonal_campaign_slots WHERE campaign_id=? AND job_id IS NULL AND planned_at>UTC_TIMESTAMP() AND planned_at<=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 7 DAY) AND (retry_after IS NULL OR retry_after<=UTC_TIMESTAMP()) ORDER BY planned_at,id LIMIT 1 FOR UPDATE');$q->execute([$id]);$slot=$q->fetch();if(!$slot){$db->commit();return null;}
  $date=(new DateTimeImmutable($slot['planned_at'],new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Madrid'))->format('Y-m-d H:i');
  $platforms=json_decode($p['platforms'],true)?:[];
  // A story in the existing publisher requires Instagram; TikTok requires video.
  $format=$slot['format'];
  if($format==='story'&&!in_array('instagram',$platforms,true))$format='feed';
  if($platforms===['tiktok'])$format='reel';
  if($p['template_key']==='custom_saga'||$p['template_key']==='january_quiz'){
   $format=$slot['format'];if(array_diff($platforms,editorial_saga_networks($format)))throw new RuntimeException('Red incompatible con la saga.');
  }
  $saga=$p['template_key']==='custom_saga'?editorial_saga_load($db,(int)$p['id']):null;
  if($phase=editorial_saga_phase($db,$p,(int)$slot['position'])){$snapshot=editorial_quiz_snapshot($db,$p,(int)$phase['day'],(string)($saga['topic']??''));
   $material=editorial_quiz_material($snapshot,$phase['phase']);
   $slot['brief'].="\nFondo temático compartido por las piezas del grupo ".$phase['day'].". ".editorial_quiz_background_prompt($snapshot)." Reutiliza el mismo fondo autorizado para pregunta, respuesta y explicación. Mantén el texto como capas editables y no reveles la solución mediante la imagen.";
   $slot['brief'].="\nSaga vinculada: día ".$phase['day']."; fase ".$phase['phase'].". Conserva literalmente pregunta y opciones en el mismo orden. No inventes datos ni traduzcas. ".match($phase['phase']){'question'=>'No reveles ni deduzcas la solución.','answer'=>'Marca exclusivamente la respuesta proporcionada.','explanation'=>'Explica con la fuente proporcionada.'}."\nDatos documentales: ".json_encode($material,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  }
  if($p['template_key']==='custom_saga'){
   if(in_array($saga['source']??'',['education','curiosity','carousel','intensive'],true)){
    $q=$db->prepare('SELECT group_number FROM editorial_saga_slots WHERE campaign_id=? AND position=?');$q->execute([$p['id'],$slot['position']]);$episode=(int)$q->fetchColumn();if(!$episode)throw new RuntimeException('Falta el episodio editorial.');
    $snapshot=editorial_learning_snapshot($db,$p,$episode,$saga['topic']);
    $material=editorial_learning_material($snapshot,$saga['source'],$episode);
    $slot['brief'].="\nEvidencia reservada para este episodio (no repetir ni sustituir por datos inventados): ".json_encode($material,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n".($saga['source']==='curiosity'?'Presenta el hecho sorprendente y explica por qué, con su fuente.':'Explica un único concepto, incluye un ejemplo ilustrativo claramente identificado y una conclusión práctica. No inventes pasos técnicos ni afirmaciones fuera de la evidencia.');
   }
  }
  if($saga||$p['template_key']==='january_quiz')$slot['brief'].="\nIdentidad editorial estructurada: ".json_encode(editorial_saga_direction($p,$slot,$saga,$phase?:null),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  $profile=brand_editorial_profile($db,(int)$p['tenant_id'],(int)$p['brand_id']);
  $brief=CreativeBrief::build(['brief'=>$slot['brief'].brand_editorial_campaign_context($profile,(int)$slot['position'])."\nCampaña: ".$p['title'].". Pieza: ".$slot['title'].". Fecha editorial: $date (Madrid). Redes permitidas: ".$p['platforms'].". Genera UNA sola pieza independiente para revisar. No publiques automáticamente.",'language'=>$p['language'],'formats'=>[$format]]);
  (new Billing($db,$config))->consume((int)$p['tenant_id'],'campaigns_per_month');
  $db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results) VALUES(?,?,?,'{}')")->execute([$p['tenant_id'],$p['brand_id'],$brief]);$job=(int)$db->lastInsertId();
  $db->prepare('UPDATE seasonal_campaign_slots SET job_id=?,last_error=NULL,retry_after=NULL WHERE id=? AND job_id IS NULL')->execute([$job,$slot['id']]);$db->commit();return $job;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($slot){$db->prepare('UPDATE seasonal_campaign_slots SET last_error=?,retry_after=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 HOUR) WHERE id=? AND job_id IS NULL')->execute([$e instanceof EntitlementExceeded?'Límite del plan alcanzado.':'No se pudo preparar el encargo.', $slot['id']]);}throw $e;}
}
function seasonal_tick(PDO $db,array $config):void {
 $ids=$db->query("SELECT c.id FROM seasonal_campaigns c WHERE c.active=1 AND EXISTS(SELECT 1 FROM seasonal_campaign_slots s WHERE s.campaign_id=c.id AND s.job_id IS NULL AND s.planned_at>UTC_TIMESTAMP() AND s.planned_at<=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 7 DAY) AND (s.retry_after IS NULL OR s.retry_after<=UTC_TIMESTAMP())) AND NOT EXISTS(SELECT 1 FROM seasonal_campaign_slots s JOIN jobs j ON j.id=s.job_id AND j.tenant_id=c.tenant_id AND j.brand_id=c.brand_id WHERE s.campaign_id=c.id AND j.status IN ('queued','authorization')) ORDER BY c.id LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
 foreach($ids as $id){try{seasonal_dispatch($db,$config,(int)$id);}catch(Throwable $e){error_log('seasonal campaign: '.get_class($e));}}
}
