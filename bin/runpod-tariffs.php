<?php
declare(strict_types=1);
/** Batch setup for existing RunPod endpoints. No grant, job, worker or cap is created. */
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/SpendOverview.php';
require_once __DIR__.'/../src/ModelOperations.php';
$options=getopt('',['template','preview','apply','actor:','help']);
if(isset($options['help'])){
    echo "php bin/runpod-tariffs.php --template > tariffs.json\n";
    echo "php bin/runpod-tariffs.php --preview < tariffs.json\n";
    echo "php bin/runpod-tariffs.php --apply --actor=ADMIN_ID < tariffs.json\n";
    echo "Complete actual provider data, in integer USD micro-units (1 USD = 1000000). Preview creates no records. Apply saves verified tariffs only.\n";
    exit(0);
}
try{
    if(count(array_intersect(['template','preview','apply'],array_keys($options)))!==1)throw new InvalidArgumentException('Elige --template, --preview o --apply');
    $db=db();$cfg=studio_config();$guard=new SpendGuard($db);$specs=model_operations_specs();
    $rows=$db->query("SELECT id,model,capability,endpoint_ref,label,price_micros_per_second FROM ai_models WHERE provider='runpod' AND kind='gpu' AND enabled=1 AND capability IN ('tts','sfx','music','video','video_av','lip_sync') ORDER BY capability,id")->fetchAll(PDO::FETCH_ASSOC);
    if(!$rows)throw new InvalidArgumentException('No hay endpoints habilitados');
    $byId=[];foreach($rows as $r)$byId[(int)$r['id']]=$r;
    if(isset($options['template'])){
        $live=[];try{$key=service_key($db,$cfg,'runpod');if($key!=='')$live=runpod_endpoint_config($key);}catch(Throwable $e){}
        $out=['confirmed'=>false,'source_url'=>null,'verified_at'=>null,'endpoints'=>[]];
        foreach($rows as $r){
            $rate=isset($r['price_micros_per_second'])&&(int)$r['price_micros_per_second']>0?(int)$r['price_micros_per_second']:null;
            $e=$live[$r['endpoint_ref']]??null;
            $p=['currency'=>'USD','unit'=>'second','micros_per_munit'=>$rate===null?null:$rate*1000000,'startup_max_seconds'=>null,'idle_seconds'=>$e['idle_timeout']??null,'overhead_micros_per_second'=>$rate,'provider_retries'=>null,'storage_micros_per_request'=>null,'transfer_micros_per_request'=>null,'tax_rate_bp'=>null,'max_units'=>null];
            $previous=null;
            // Keep the operator's previous actual startup/storage/tax/retry evidence
            // even after expiry; only --apply with explicit confirmation renews it.
            $old=$db->prepare("SELECT profile,source_url,verified_at FROM spend_price_profiles WHERE provider='runpod' AND model=? AND operation=?");
            $old->execute([$r['model'],$r['capability']]);$old=$old->fetch(PDO::FETCH_ASSOC);
            if($old)try{$p=spend_profile_validate(json_decode((string)$old['profile'],true,16,JSON_THROW_ON_ERROR));$previous=['source_url'=>$old['source_url'],'verified_at'=>$old['verified_at']];}catch(Throwable $ex){}

            $suggestionError=null;
            try{if(!$e)throw new InvalidArgumentException('Configuración remota no disponible');$p=runpod_tariff_suggestion($p,$e);}catch(InvalidArgumentException $ex){$suggestionError=$ex->getMessage();}
            $out['endpoints'][]=['previous_verification'=>$previous,'pricing_warning'=>$suggestionError,'id'=>(int)$r['id'],'model'=>$r['model'],'operation'=>$r['capability'],'label'=>$r['label'],'remote_configuration'=>$e,'profile'=>$p];
        }
        echo json_encode($out,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;exit(0);
    }
    $raw=stream_get_contents(STDIN,262145);
    if(strlen($raw)>262144)throw new InvalidArgumentException('Archivo demasiado grande');
    $in=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($in)||!is_array($in['endpoints']??null)||!$in['endpoints']||count($in['endpoints'])>100)throw new InvalidArgumentException('Formato de perfiles no válido');
    $source=$in['source_url']??null;$date=$in['verified_at']??null;
    if(!is_string($source)||!preg_match('~^https://[^\s]{4,490}$~D',$source))throw new InvalidArgumentException('Indica la URL oficial de precios verificada');
    $d=is_string($date)?DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC')):false;
    if(!$d||$d->format('Y-m-d')!==$date||$date>gmdate('Y-m-d')||$d->getTimestamp()<strtotime('-'.SPEND_PROFILE_MAX_AGE_DAYS.' days UTC')-86400)throw new InvalidArgumentException('Fecha de verificación no válida o caducada');
    // Never trust the configuration copied into the input JSON: read it again.
    $key=service_key($db,$cfg,'runpod');
    $live=$key!==''?runpod_endpoint_config($key):[];
    $plan=[];$seen=[];
    foreach($in['endpoints'] as $entry){
        if(!is_array($entry)||!is_int($entry['id']??null))throw new InvalidArgumentException('ID de endpoint no válido');
        $id=$entry['id'];$r=$byId[$id]??null;
        if(!$r||isset($seen[$id])||($entry['model']??null)!==$r['model']||($entry['operation']??null)!==$r['capability'])throw new InvalidArgumentException('Endpoint inexistente, duplicado o cambiado');
        $seen[$id]=true;
        if(!is_array($entry['profile']??null))throw new InvalidArgumentException('Falta el perfil de '.$r['capability']);
        $p=spend_profile_validate($entry['profile']);
        if(!isset($live[$r['endpoint_ref']]))throw new InvalidArgumentException('No se pudo verificar configuración de '.$r['label']);
        runpod_assert_tariff_covers($p,$live[$r['endpoint_ref']]);
        if($p['currency']!=='USD'||$p['unit']!=='second'||$p['micros_per_munit']<1||$p['provider_retries']>5||$p['max_units']>3600||$p['startup_max_seconds']>3600||$p['idle_seconds']>3600)throw new InvalidArgumentException('Perfil GPU fuera de límites: '.$r['capability']);
        // Bound arithmetic before building the maximum quote.
        foreach(['micros_per_munit','overhead_micros_per_second','storage_micros_per_request','transfer_micros_per_request'] as $field)if($p[$field]>1000000000000)throw new InvalidArgumentException('Importe fuera de límites');
        $quote=spend_quote_build('runpod',(string)$r['model'],(string)$r['capability'],$p,$specs[$r['capability']]['units'],$date,$source);
        $plan[]=['row'=>$r,'profile'=>$p,'quote'=>$quote];
    }
    foreach($plan as $item){$q=$item['quote'];printf("%s | máximo de prueba: %.6f USD | %d s de ejecución\n",$q['operation'],$q['max_total']/1000000,$q['units']);}
    if(isset($options['preview'])){echo "Vista previa: no se ha guardado ni autorizado gasto.\n";exit(0);}
    if(($in['confirmed']??false)!==true)throw new InvalidArgumentException('Confirma los datos reales del proveedor con confirmed=true antes de guardar');
    $actor=$options['actor']??'';if(!is_string($actor)||!ctype_digit($actor)||(int)$actor<1)throw new InvalidArgumentException('Indica --actor=ID de superadministración');
    $a=$db->prepare('SELECT id FROM users WHERE id=? AND active=1 AND platform_admin=1');$a->execute([(int)$actor]);if(!$a->fetchColumn())throw new InvalidArgumentException('Superadministración no válida');
    $db->beginTransaction();try{
        foreach($plan as $item){$r=$item['row'];$guard->setProfile('runpod',(string)$r['model'],(string)$r['capability'],$item['profile'],$source,$date,(int)$actor);}
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    echo "Tarifas guardadas en bloque. No se han creado autorizaciones, trabajos ni workers.\n";
}catch(Throwable $e){
    fwrite(STDERR,($e instanceof InvalidArgumentException||$e instanceof SpendQuoteUnavailable?$e->getMessage():'No se pudo completar; revisa los datos y registros del servidor').PHP_EOL);exit(2);
}
