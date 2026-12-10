<?php
declare(strict_types=1);
require_once __DIR__.'/KnowledgeBase.php';
/**
 * Backwards-compatible facade used by the assistant and the orchestrator.
 * Retrieval is now the hybrid search of KnowledgeBase.php (semantic + keywords) over
 * tenant-wide and brand sources; results keep the legacy keys and add citation metadata.
 */
final class StudioKnowledge {
 public static function terms(string $q):array {
  preg_match_all('/[\p{L}\p{N}]{3,}/u',mb_strtolower($q),$m);
  return array_slice(array_values(array_diff(array_unique($m[0]),['para','que','con','los','las','del','una','por','the','and','amb','els','les','per','dels'])),0,40);
 }
 public static function retrieve(PDO $db,int $tenant,int $brand,string $query,?string $agent=null):array {
  try{$embedder=Embedder::fromConfig(function_exists('studio_config')?studio_config():[]);}catch(Throwable){$embedder=null;}
  $r=knowledge_search($db,$tenant,$query,['brand'=>$brand?:null,'agent'=>$agent,'limit'=>5],$embedder);
  return array_map(static fn(array $h):array=>['source_id'=>$h['source_id'],'title'=>$h['title'],'offset'=>$h['char_start'],'excerpt'=>$h['excerpt'],'score'=>$h['score'],
   'citation'=>$h['citation'],'chunk_id'=>$h['chunk_id'],'heading'=>$h['heading'],'retrieval'=>$r['mode'],'suspicious'=>$h['suspicious']],$r['hits']);
 }
 public static function add(PDO $db,int $tenant,int $brand,string $title,string $body):void {
  if(strlen(trim($body))>200000)throw new InvalidArgumentException('Documento inválido o demasiado grande.');
  knowledge_add($db,$tenant,$brand?:null,null,'document',$title,$body);
 }
}
