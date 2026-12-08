<?php
declare(strict_types=1);
require_once __DIR__.'/Billing.php';
final class ContentSeries {
 public const FREQUENCIES=['daily'=>7,'three'=>3,'intensive'=>50];
 public const STYLES=['mixed','presenter','motion','cinema','carousel'];
 public static function fields(array $in): array {
  foreach (['title','brief','language','style','frequency','next_date'] as $key) { if (isset($in[$key]) && !is_string($in[$key])) throw new InvalidArgumentException('Datos de serie inválidos.'); }
  $title=trim((string)($in['title']??'')); $brief=trim((string)($in['brief']??''));
  $lang=$in['language']??'es'; $style=$in['style']??'mixed'; $frequency=$in['frequency']??'daily'; $date=$in['next_date']??'';
  $platforms=$in['platforms']??[];
  if (!preg_match('//u',$title)||!preg_match('//u',$brief)||!$title || strlen($title)>150 || !$brief || strlen($brief)>12000 || !in_array($lang,['es','ca','en'],true) || !in_array($style,self::STYLES,true) || !isset(self::FREQUENCIES[$frequency]) || !is_array($platforms) || !$platforms || count(array_filter($platforms,'is_string'))!==count($platforms) || array_diff($platforms,['instagram','facebook','tiktok','linkedin'])) throw new InvalidArgumentException('Revisa los datos de la serie.');
  $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Europe/Madrid'));
  if (!$d || $d->format('Y-m-d')!==$date) throw new InvalidArgumentException('Fecha no válida.');
  return [$title,$brief,$lang,$style,json_encode(array_values(array_unique($platforms)),JSON_THROW_ON_ERROR),$frequency,$date];
 }
 public static function brief(array $s): string {
  return $s['brief']."\nSerie: ".$s['title'].". Idioma: ".$s['language'].". Estilo: ".$s['style'].". Redes: ".$s['platforms'].". Planifica ".self::FREQUENCIES[$s['frequency']]." piezas distintas para la semana que comienza el ".$s['next_date'].". No inventes fuentes ni resultados. Prioriza recursos propios y composición sin GPU. Entrega para revisión humana; no publiques automáticamente.";
 }
 public static function slots(string $frequency,string $date): array {
  if(!isset(self::FREQUENCIES[$frequency]))throw new InvalidArgumentException('Frecuencia no válida');
  $start=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Europe/Madrid'));
  if(!$start||$start->format('Y-m-d')!==$date)throw new InvalidArgumentException('Fecha no válida');
  $count=self::FREQUENCIES[$frequency];$slots=[];
  for($i=0;$i<$count;$i++){
   $offset=match($frequency){'three'=>$i*2,'intensive'=>intdiv($i,10),default=>$i};
   $slots[]=['position'=>$i+1,'date'=>$start->modify('+'.$offset.' days')->format('Y-m-d')];
  }
  return $slots;
 }
 public static function pieceBrief(array $s,array $slot): string {
  $angles=['concepto fundamental','ejemplo práctico','error frecuente','pregunta y respuesta','demostración','comparación','ejercicio guiado','caso hipotético identificado','lista de comprobación','resumen aplicado'];
  return $s['brief']."\nSerie: ".$s['title'].". Idioma: ".$s['language'].". Estilo: ".$s['style'].". Redes: ".$s['platforms'].". Produce UNA sola pieza independiente para revisión, número ".$slot['position']." de ".self::FREQUENCIES[$s['frequency']]."; fecha editorial ".$slot['date'].". Enfoque: ".$angles[($slot['position']-1)%count($angles)].". Variante temática ".(1+intdiv($slot['position']-1,count($angles)))."; evita repetir ejemplos, titulares y llamadas a la acción de otras piezas. Guion, diseño y recursos propios de esta pieza. Si el estilo es motion, cada escena debe contener una explicación autónoma en on_screen_text (máximo 160 caracteres, palabras de máximo 18 caracteres), comprensible sin audio. No inventes fuentes ni resultados. No publiques automáticamente.";
 }
 public static function update(PDO $db,int $tenant,int $id,array $in): void {
  $fields=self::fields($in);
  $q=$db->prepare('UPDATE content_series SET title=?,brief=?,language=?,style=?,platforms=?,frequency=?,next_date=?,last_error=NULL WHERE id=? AND tenant_id=?');
  $q->execute([...$fields,$id,$tenant]);
 }
 public static function create(PDO $db,int $tenant,int $brand,array $in): int {
  $fields=self::fields($in);
  $q=$db->prepare('INSERT INTO content_series(tenant_id,brand_id,title,brief,language,style,platforms,frequency,next_date) SELECT tenant_id,id,?,?,?,?,?,?,? FROM brands WHERE id=? AND tenant_id=?');
  $q->execute([...$fields,$brand,$tenant]); if($q->rowCount()!==1)throw new InvalidArgumentException('Marca no disponible.'); return (int)$db->lastInsertId();
 }
 public static function enqueue(PDO $db,array $config,int $id,string $today): ?int {
  $db->beginTransaction();
  try {
   $q=$db->prepare('SELECT s.* FROM content_series s JOIN tenants t ON t.id=s.tenant_id AND t.active=1 JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id WHERE s.id=? AND s.active=1 AND s.next_date<=? FOR UPDATE');$q->execute([$id,$today]);$s=$q->fetch();
   if(!$s){$db->commit();return null;}
   // Skip missed weeks rather than flooding the queue after downtime.
   $s['next_date']=max($s['next_date'],$today);
   $existing=$db->prepare('SELECT job_id FROM content_series_batches WHERE series_id=? AND batch_date=?');$existing->execute([$id,$s['next_date']]);
   if($existing->fetchColumn()){
    $next=(new DateTimeImmutable($s['next_date'],new DateTimeZone('Europe/Madrid')))->modify('+7 days')->format('Y-m-d');
    $db->prepare('UPDATE content_series SET next_date=?,last_error=NULL WHERE id=?')->execute([$next,$id]);
    $db->commit();return null;
   }
   $q=$db->prepare("INSERT INTO jobs(tenant_id,brand_id,brief,results) VALUES(?,?,?,'{}')");
   $piece=$db->prepare('INSERT INTO content_series_pieces(series_id,batch_date,position,planned_date,job_id) VALUES(?,?,?,?,?)');
   $billing=new Billing($db,$config);$job=null;
   foreach(self::slots($s['frequency'],$s['next_date']) as $slot){
    $billing->consume((int)$s['tenant_id'],'campaigns_per_month');
    $q->execute([$s['tenant_id'],$s['brand_id'],self::pieceBrief($s,$slot)]);$pieceJob=(int)$db->lastInsertId();$job??=$pieceJob;
    $piece->execute([$id,$s['next_date'],$slot['position'],$slot['date'],$pieceJob]);
   }
   $db->prepare('INSERT INTO content_series_batches(series_id,batch_date,job_id) VALUES(?,?,?)')->execute([$id,$s['next_date'],$job]);
   $next=(new DateTimeImmutable($s['next_date']))->modify('+7 days')->format('Y-m-d');
   $db->prepare('UPDATE content_series SET next_date=?,last_error=NULL WHERE id=?')->execute([$next,$id]);$db->commit();return $job;
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function tick(PDO $db,array $config): void {
  $today=(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('Y-m-d');
  $q=$db->prepare('SELECT s.id FROM content_series s JOIN tenants t ON t.id=s.tenant_id AND t.active=1 WHERE s.active=1 AND s.next_date<=? ORDER BY s.next_date,s.id LIMIT 20');$q->execute([$today]);
  foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){try{self::enqueue($db,$config,(int)$id,$today);}catch(Throwable $e){$db->prepare('UPDATE content_series SET last_error=? WHERE id=?')->execute([$e instanceof EntitlementExceeded?'Límite del plan alcanzado':'No se pudo preparar la campaña; se reintentará',(int)$id]);error_log('content series: '.$e->getMessage());}}
 }
}
