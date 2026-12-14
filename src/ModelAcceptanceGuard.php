<?php
declare(strict_types=1);
/** For explicitly cost-confirmed acceptance runs, never switch endpoint or increase
 * the accepted maximum between web confirmation and worker submission. */
function model_acceptance_quote_matches(array $test,array $endpoint,array $quote):bool {
 return (int)$test['model_id']===(int)$endpoint['id']
  &&hash_equals((string)$test['endpoint_ref'],(string)$endpoint['endpoint_ref'])
  &&$test['currency']===$quote['currency']
  &&(int)$quote['max_total']<=(int)$test['max_micros']
  &&hash_equals((string)$test['quote_hash'],spend_quote_hash($quote));
}
function model_acceptance_assert(PDO $db,string $table,array $job,array $endpoint,array $quote):void {
 if(!in_array($table,['voice_jobs','audio_jobs','neural_jobs'],true))throw new InvalidArgumentException('Cola no válida');
 $q=$db->prepare('SELECT * FROM model_acceptance_runs WHERE job_table=? AND job_id=?');
 $q->execute([$table,$job['id']]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r)return;
 if((int)$r['tenant_id']!==(int)$job['tenant_id']||(int)$r['brand_id']!==(int)$job['brand_id']||!model_acceptance_quote_matches($r,$endpoint,$quote))throw new RuntimeException('Cambió el endpoint o la cotización de la prueba. No se envía: solicita una nueva prueba.');
}
