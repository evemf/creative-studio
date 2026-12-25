<?php
declare(strict_types=1);
require_once __DIR__.'/ModelOperations.php';
require_once __DIR__.'/SpendOverview.php';

/** Read-only provider preflight, except optional repair of an already authorized
 * balance and an estimate derived exclusively from an existing verified tariff.
 * No grants, caps, endpoint creation, paid inference, or tariff attestation. */
function runtime_runpod_repair(PDO $db,array $cfg,bool $repair=false):array {
    $guard=new SpendGuard($db);
    $key=service_key($db,$cfg,'runpod');
    $accountError=null;$remoteError=null;$remote=[];$snapshot=null;$refreshed=false;$synced=0;
    if($key!==''){
        try{$client=new RunPod($key);$snapshot=$client->accountSnapshot();
            if($repair)$refreshed=$guard->refreshRunPodBalance(static fn()=>$snapshot,0);
        }catch(Throwable){$accountError='No se pudo consultar o actualizar el saldo con la API.';}
        try{$remote=runpod_endpoint_config($key);if(!$remote)$remoteError='GraphQL no devolvió configuraciones de endpoints utilizables.';}
        catch(Throwable){$remoteError='No se pudo consultar la configuración remota.';}
    }
    $account=$guard->accountUsage('runpod','USD');
    $routes=[];
    foreach(['tts','sfx','music','video','video_av','lip_sync','speech_video'] as $cap){
        $rows=gpu_endpoints($db,$cap,false);
        if(in_array($cap,['video_av','lip_sync'],true)&&!$rows)continue;
        $enabled=array_values(array_filter($rows,static fn($r)=>!empty($r['enabled'])&&$r['provider']==='runpod'));
        $ep=$enabled[0]??null;$profile=null;$why=[];$remoteConfig=null;$quote=null;$tariffSuggestion=null;$healthHttp=null;$workers=null;
        if($ep){
            $remoteConfig=$remote[$ep['endpoint_ref']]??null;
            if($remoteConfig!==null)try{$tariffSuggestion=runpod_tariff_suggestion(['currency'=>'USD','unit'=>'second','micros_per_munit'=>(int)($ep['price_micros_per_second']??0)*1000000,'overhead_micros_per_second'=>(int)($ep['price_micros_per_second']??0)],$remoteConfig);}catch(InvalidArgumentException $e){$why[]=$e->getMessage();}
            try{
                $record=$guard->profile('runpod',(string)$ep['model'],$cap);
                $profile=spend_profile_validate($record['profile']);
                $remoteConfig=$remote[$ep['endpoint_ref']]??null;
                if($remoteConfig!==null)runpod_assert_tariff_covers($profile,$remoteConfig);
                else $why[]='Configuración remota no confirmada';
                if($repair&&$remoteConfig!==null&&$profile['currency']==='USD'&&$profile['unit']==='second'){
                    $rate=intdiv($profile['micros_per_munit']+999999,1000000);
                    if($rate>0&&$rate!==(int)($ep['price_micros_per_second']??0)){
                        $q=$db->prepare("UPDATE ai_models SET price_micros_per_second=? WHERE id=? AND provider='runpod' AND kind='gpu' AND model=? AND capability=? AND endpoint_ref=? AND price_micros_per_second <=> ?");
                        $q->execute([$rate,(int)$ep['id'],$ep['model'],$cap,$ep['endpoint_ref'],$ep['price_micros_per_second']]);
                        if($q->rowCount()){$synced++;foreach($rows as &$r)if((int)$r['id']===(int)$ep['id'])$r['price_micros_per_second']=$rate;unset($r);}
                    }
                }
                $quote=$guard->quote('runpod',(string)$ep['model'],$cap,model_operations_specs()[$cap]['units']);
            }catch(SpendQuoteUnavailable|InvalidArgumentException $e){$why[]=$e->getMessage();}
            catch(Throwable){$why[]='No se pudo calcular una cotización segura';}
            if($key!==''){
                $remoteConfig=$remote[$ep['endpoint_ref']]??null;
                if($remoteConfig===null)$why[]='Endpoint no localizado en la configuración remota';
                try{$h=(new RunPod($key))->health((string)$ep['endpoint_ref']);$healthHttp=(int)$h['status'];if($healthHttp!==200)$why[]='Health HTTP '.$healthHttp;
                    if(is_array($h['body']['workers']??null)){$workers=[];foreach(['ready','running','initializing','idle','unhealthy','throttled'] as $name)$workers[$name]=max(0,(int)($h['body']['workers'][$name]??0));}}
                
                catch(Throwable){$why[]='Health sin respuesta';}
            }
        }
        $local=model_gpu_primary_readiness(array_values(array_filter($rows,static fn($r)=>$r['provider']==='runpod')),studio_free_only($cfg),$key!=='',$account,$guard->stopped('runpod'),$profile);
        $why=array_merge($local['blockers'],$why);
        if($cap==='speech_video'&&($speechWhy=avatar_speech_blocker($db,$cfg)))$why[]=$speechWhy;
        if($quote!==null&&(($account['remaining']??0)<$quote['max_total']||($account['balance_after_verification']??0)<$quote['max_total']))$why[]='Saldo o techo insuficientes para la prueba';
        $routes[$cap]=['registered'=>$ep!==null,'health_http'=>$healthHttp,'workers'=>$workers,'label'=>$ep['label']??$cap,'blockers'=>array_values(array_unique($why)),'remote'=>$remoteConfig,'tariff_suggestion'=>$tariffSuggestion,'quote'=>$quote===null?null:['max_micros'=>$quote['max_total'],'currency'=>$quote['currency']]];
    }
    return ['routes'=>$routes,'account'=>$account,'account_error'=>$accountError,'remote_error'=>$remoteError,'balance_refreshed'=>$refreshed,'catalogue_synced'=>$synced,'balance_live_micros'=>$snapshot['balance_micros']??null];
}
