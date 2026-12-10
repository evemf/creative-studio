<?php
declare(strict_types=1);
final class StudioKnowledge {
 public static function terms(string $q):array {
  preg_match_all('/[\p{L}\p{N}]{3,}/u',mb_strtolower($q),$m);
  return array_slice(array_values(array_diff(array_unique($m[0]),['para','que','con','los','las','del','una','por','the','and','amb','els','les','per','dels'])),0,40);
 }
 public static function retrieve(PDO $db,int $tenant,int $brand,string $query):array {
  $terms=self::terms($query);if(!$terms)return [];
  $s=$db->prepare('SELECT k.id,k.title,k.body FROM studio_knowledge_documents k JOIN brands b ON b.id=k.brand_id AND b.tenant_id=k.tenant_id WHERE k.tenant_id=? AND k.brand_id=? ORDER BY k.id DESC LIMIT 50');
  $s->execute([$tenant,$brand]);$hits=[];
  foreach($s->fetchAll(PDO::FETCH_ASSOC) as $doc){
   $body=$doc['body'];$len=mb_strlen($body);
   for($offset=0;$offset<$len;$offset+=1000){
    $chunk=mb_substr($body,$offset,1200);$lower=mb_strtolower($chunk);$score=0;
    foreach($terms as $term)if(mb_strpos($lower,$term)!==false)$score++;
    if($score)$hits[]=['source_id'=>(int)$doc['id'],'title'=>$doc['title'],'offset'=>$offset,'excerpt'=>$chunk,'score'=>$score];
   }
  }
  usort($hits,static fn($a,$b)=>[$b['score'],$a['source_id'],$a['offset']]<=>[$a['score'],$b['source_id'],$b['offset']]);
  return array_slice($hits,0,5);
 }
 public static function add(PDO $db,int $tenant,int $brand,string $title,string $body):void {
  $title=trim($title);$body=trim($body);
  if($title===''||mb_strlen($title)>180||$body===''||strlen($body)>200000||!preg_match('//u',$body)||!preg_match('//u',$title))throw new InvalidArgumentException('Documento inválido o demasiado grande.');
  $s=$db->prepare('INSERT INTO studio_knowledge_documents(tenant_id,brand_id,title,body) SELECT tenant_id,id,?,? FROM brands WHERE tenant_id=? AND id=?');
  $s->execute([$title,$body,$tenant,$brand]);if($s->rowCount()!==1)throw new InvalidArgumentException('Marca no disponible.');
 }
}
