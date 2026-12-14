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
 public static function styleRule(string $style):string {
  return $style==='cinema'?' Requiere vídeo neuronal o clips autorizados con movimiento real; guion de 3–8 planos distintos, continuidad y montaje. No sustituyas el movimiento por fotografías animadas. No autorices ni contrates GPU de pago automáticamente.':' Prioriza recursos propios y composición sin GPU.';
 }
 public static function brief(array $s): string {
  return $s['brief']."\nSerie: ".$s['title'].". Idioma: ".$s['language'].". Estilo: ".$s['style'].". Redes autorizadas para esta serie (lista exclusiva; no propongas otras redes): ".$s['platforms'].". Planifica ".self::FREQUENCIES[$s['frequency']]." piezas distintas para la semana que comienza el ".$s['next_date'].". No inventes fuentes ni resultados.".self::styleRule($s['style'])." Entrega para revisión humana; no publiques automáticamente.";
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
  return $s['brief']."\nSerie: ".$s['title'].". Idioma: ".$s['language'].". Estilo: ".$s['style'].". Redes autorizadas para esta serie (lista exclusiva; no propongas otras redes): ".$s['platforms'].". Produce UNA sola pieza independiente para revisión, número ".$slot['position']." de ".self::FREQUENCIES[$s['frequency']]."; fecha editorial ".$slot['date'].". Enfoque: ".$angles[($slot['position']-1)%count($angles)].". Variante temática ".(1+intdiv($slot['position']-1,count($angles)))."; evita repetir ejemplos, titulares y llamadas a la acción de otras piezas. Guion, diseño y recursos propios de esta pieza. Si el estilo es motion, cada escena debe contener una explicación autónoma en on_screen_text (máximo 160 caracteres, palabras de máximo 18 caracteres), comprensible sin audio. No inventes fuentes ni resultados.".self::styleRule($s['style'])." No publiques automáticamente.";
 }
 /** Bounded retry delay, persisted in the database, independent of worker restarts. */
 public static function retryDelay(int $failures): int {
  return min(3600,60*(2**max(0,min(6,$failures-1))));
 }
 public static function update(PDO $db,int $tenant,int $id,array $in): void {
  $fields=self::fields($in);
  $q=$db->prepare('UPDATE content_series SET title=?,brief=?,language=?,style=?,platforms=?,frequency=?,next_date=?,last_error=NULL,retry_after=NULL,retry_count=0,schedule_revision=schedule_revision+1 WHERE id=? AND tenant_id=?');
  $q->execute([...$fields,$id,$tenant]);
 }
 public static function create(PDO $db,int $tenant,int $brand,array $in): int {
  $fields=self::fields($in);
  $q=$db->prepare('INSERT INTO content_series(tenant_id,brand_id,title,brief,language,style,platforms,frequency,next_date) SELECT tenant_id,id,?,?,?,?,?,?,? FROM brands WHERE id=? AND tenant_id=?');
  $q->execute([...$fields,$brand,$tenant]); if($q->rowCount()!==1)throw new InvalidArgumentException('Marca no disponible.'); return (int)$db->lastInsertId();
 }
 public static function enqueue(PDO $db,array $config,int $id,string $today): ?int {
  $snapshot=null;
  $db->beginTransaction();
  try {
   $q=$db->prepare('SELECT s.* FROM content_series s JOIN tenants t ON t.id=s.tenant_id AND t.active=1 JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id WHERE s.id=? AND s.active=1 AND s.next_date<=? AND (s.retry_after IS NULL OR s.retry_after<=UTC_TIMESTAMP()) FOR UPDATE');$q->execute([$id,$today]);$s=$q->fetch();
   if(!$s){$db->commit();return null;}
   $snapshot=$s;
   // Do not admit another weekly batch while this series has unfinished production.
   // Review-ready drafts do not block the next week. No existing jobs are deleted.
   $pending=$db->prepare("SELECT 1 FROM content_series_pieces p JOIN jobs j ON j.id=p.job_id AND j.tenant_id=? WHERE p.series_id=? AND j.status IN ('queued','authorization') LIMIT 1");
   $pending->execute([$s['tenant_id'],$id]);$busy=(bool)$pending->fetchColumn();
   if(!$busy){
    // Compatibility with old batches that stored a single job.
    $pending=$db->prepare("SELECT 1 FROM content_series_batches b JOIN jobs j ON j.id=b.job_id AND j.tenant_id=? WHERE b.series_id=? AND j.status IN ('queued','authorization') LIMIT 1");
    $pending->execute([$s['tenant_id'],$id]);$busy=(bool)$pending->fetchColumn();
   }
   if($busy){
    $db->prepare("UPDATE content_series SET retry_after=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),last_error=?,schedule_revision=schedule_revision+1 WHERE id=?")
       ->execute(['La tanda anterior sigue en producción o pendiente de autorización. Se conserva la próxima tanda sin duplicarla.',$id]);
    $db->commit();return null;
   }
   // Skip missed weeks rather than flooding the queue after downtime.
   $s['next_date']=max($s['next_date'],$today);
   $existing=$db->prepare('SELECT job_id FROM content_series_batches WHERE series_id=? AND batch_date=?');$existing->execute([$id,$s['next_date']]);
   if($existing->fetchColumn()){
    $next=(new DateTimeImmutable($s['next_date'],new DateTimeZone('Europe/Madrid')))->modify('+7 days')->format('Y-m-d');
    $db->prepare('UPDATE content_series SET next_date=?,last_error=NULL,retry_count=0,retry_after=NULL,schedule_revision=schedule_revision+1 WHERE id=?')->execute([$next,$id]);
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
   $db->prepare('UPDATE content_series SET next_date=?,last_error=NULL,retry_count=0,retry_after=NULL,schedule_revision=schedule_revision+1 WHERE id=?')->execute([$next,$id]);$db->commit();return $job;
  }catch(Throwable $e){
   if($db->inTransaction())$db->rollBack();
   if($snapshot){
    // A concurrent success, edit, pause or deferred batch invalidates this snapshot.
    $attempt=min(32,(int)$snapshot['retry_count']+1);
    $delay=$e instanceof EntitlementExceeded?3600:self::retryDelay($attempt);
    $reason=$e instanceof EntitlementExceeded?'Límite del plan alcanzado. Se reintentará sin crear piezas duplicadas.':'No se pudo preparar la tanda. Se reintentará automáticamente.';
    try{
     $db->prepare("UPDATE content_series SET retry_count=?,retry_after=DATE_ADD(UTC_TIMESTAMP(), INTERVAL ".$delay." SECOND),last_error=?,schedule_revision=schedule_revision+1 WHERE id=? AND tenant_id=? AND active=1 AND schedule_revision=?")
      ->execute([$attempt,$reason,$id,$snapshot['tenant_id'],$snapshot['schedule_revision']]);
    }catch(Throwable $saveError){error_log('content series retry: '.$saveError->getMessage());}
   }
   throw $e;
  }
 }
 public static function tick(PDO $db,array $config): void {
  $today=(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('Y-m-d');
  $q=$db->prepare('SELECT s.id FROM content_series s JOIN tenants t ON t.id=s.tenant_id AND t.active=1 WHERE s.active=1 AND s.next_date<=? AND (s.retry_after IS NULL OR s.retry_after<=UTC_TIMESTAMP()) ORDER BY s.next_date,s.id LIMIT 20');$q->execute([$today]);
  foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){try{self::enqueue($db,$config,(int)$id,$today);}catch(Throwable $e){error_log('content series: '.$e->getMessage());}}
 }
}
