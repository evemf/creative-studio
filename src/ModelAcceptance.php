<?php
declare(strict_types=1);
require_once __DIR__.'/ModelOperations.php';
require_once __DIR__.'/WorkspaceScope.php';
require_once __DIR__.'/ModelAcceptanceGuard.php';

/** One explicit acceptance job. Uses the normal queue and both spending ledgers;
 * no remote calls, no implicit authorization, no private reference media. */
function model_acceptance_enqueue(PDO $db,array $cfg,int $tenant,int $brand,int $actor,string $cap,string $nonce,string $hash,int $max,string $currency):int {
 if(in_array($cap,['lip_sync','speech_video'],true))throw new InvalidArgumentException('La prueba labial necesita un clip y una locución autorizados desde Avatares.');
 $spec=model_operations_specs()[$cap]??throw new InvalidArgumentException('Motor desconocido');
 if($spec['table']===null||!preg_match('/^[a-f0-9]{64}$/D',$nonce)||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new InvalidArgumentException('Prueba no válida');
 if(studio_free_only($cfg))throw new RuntimeException('Modo gratuito activo');
 $guard=new SpendGuard($db);if($guard->stopped('runpod'))throw new RuntimeException('Parada de emergencia activa');
 if(service_key($db,$cfg,'runpod')==='')throw new RuntimeException('Falta la credencial RunPod');
 $ep=gpu_endpoints($db,$cap)[0]??throw new RuntimeException('Endpoint no habilitado');
 if((int)($ep['price_micros_per_second']??0)<=0)throw new RuntimeException('Falta precio del endpoint');
 $quote=$guard->quote('runpod',(string)$ep['model'],$cap,$spec['units']);
 if($max!==(int)$quote['max_total']||$currency!==$quote['currency']||!hash_equals($hash,spend_quote_hash($quote)))throw new RuntimeException('La cotización cambió: vuelve a revisar el máximo');
 if($currency!==(string)studio_setting('billing_currency','USD'))throw new RuntimeException('La moneda de la tarifa no coincide con la facturación');
 $account=$guard->accountUsage('runpod',$currency);
 if(!$account['verified']||($account['remaining']??0)<$max||($account['balance_after_verification']??0)<$max)throw new RuntimeException('Saldo o techo insuficiente');
 if(!model_operations_grant($db,$tenant,$spec['payer'],(string)$ep['model'],$cap,$quote))throw new RuntimeException('Falta una autorización de gasto suficiente');
 $policy=(new CostEngine($db))->policy($tenant);if($policy['paid_policy']==='block')throw new RuntimeException('La política del cliente bloquea recursos de pago');
 $db->beginTransaction();try{
  $q=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1 FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Espacio no disponible');
  $q=$db->prepare('SELECT id FROM brands WHERE id=? AND tenant_id=? AND '.workspace_public_brand_sql());$q->execute([$brand,$tenant]);if(!$q->fetchColumn())throw new InvalidArgumentException('Marca no disponible');
  $q=$db->prepare('SELECT id FROM model_acceptance_runs WHERE tenant_id=? AND nonce=?');$q->execute([$tenant,$nonce]);if($id=$q->fetchColumn()){$db->commit();return (int)$id;}
  $table=$spec['table'];
  $q=$db->prepare("SELECT a.id FROM model_acceptance_runs a JOIN $table j ON j.id=a.job_id AND j.tenant_id=a.tenant_id WHERE a.tenant_id=? AND a.capability=? AND a.job_table=? AND j.status IN ('queued','running','authorization','uncertain') LIMIT 1");
  $q->execute([$tenant,$cap,$table]);if($q->fetchColumn())throw new RuntimeException('Ya hay una prueba sin resolver para este motor. No se duplica.');
  $id=match($cap){
   'tts'=>voice_job_create($db,$tenant,$brand,$actor,['engine'=>'kokoro','voice'=>'ef_dora','language'=>'es','text'=>MODEL_TEST_VOICE_TEXT,'speed'=>1]),
   'sfx'=>audio_job_enqueue($db,$tenant,$brand,$actor,'sfx','Soft rain falling on a garden path, natural ambience, no music',3,null,$nonce),
   'music'=>audio_job_enqueue($db,$tenant,$brand,$actor,'music','Original warm instrumental ambient cue, gentle piano and soft percussion, no vocals',5,null,$nonce),
   'video_av'=>neural_job_enqueue($db,$tenant,$brand,$actor,'A close shot of a metal spoon gently stirring ice cubes in a glass of sparkling water. Visible rotation and bubbles, crisp synchronized clinks, no music or text.','draft',null,$nonce,NEURAL_KANDINSKY),
   'video'=>neural_job_enqueue($db,$tenant,$brand,$actor,'Vertical editorial shot of a ceramic cup on a wooden table, morning light, slow camera push-in, natural steam, no text','draft',null,$nonce),
  };
  $db->prepare('INSERT INTO model_acceptance_runs(tenant_id,brand_id,user_id,capability,job_table,job_id,model_id,endpoint_ref,quote_hash,max_micros,currency,nonce) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$tenant,$brand,$actor,$cap,$table,$id,$ep['id'],$ep['endpoint_ref'],$hash,$max,$currency,$nonce]);
  $run=(int)$db->lastInsertId();
  audit($db,$actor,$tenant,'models.acceptance_enqueue','model_acceptance:'.$run,['capability'=>$cap,'job'=>$id,'max_micros'=>$max]);
  $db->commit();return $run;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
