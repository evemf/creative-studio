<?php
declare(strict_types=1);
/** Read-only probes. Never submit a billable job. */
function release_health(array $config, ?callable $fetch=null): array {
 $customFetch=$fetch!==null;
 $fetch ??= static function(string $url): string|false {return @file_get_contents($url,false,stream_context_create(['http'=>['timeout'=>5,'follow_location'=>0,'ignore_errors'=>false]]),0,2097152);};
 $out=[];
 foreach(['curl','pdo_mysql','mbstring','gd','sodium','fileinfo'] as $ext)$out['PHP '.$ext]=extension_loaded($ext)?'available':'blocked';
 $out['FFmpeg']=is_executable($config['ffmpeg_binary']??'/usr/bin/ffmpeg')?'available':'blocked';
 $out['SearXNG']='not_configured';
 try{ $url=open_research_url($config,'Barcelona');if($url!==null){$raw=$fetch($url);$out['SearXNG']=is_string($raw)&&open_research_results($raw)?'search_verified':'blocked';}}catch(Throwable $e){$out['SearXNG']='blocked';}
 foreach(media_generation_routes($config) as $key=>$route){[$kind,$id]=explode(':',$key,2);try{$r=media_generation_config($config,$kind,$id);$j=$customFetch?json_decode((string)$fetch($r['url'].'/system_stats'),true):media_generation_http($r,'/system_stats');$out['ComfyUI '.$key]=is_array($j)&&isset($j['system'],$j['devices'])?'reachable_not_generated':'blocked';}catch(Throwable $e){$out['ComfyUI '.$key]='blocked';}}
 if(!media_generation_routes($config))$out['ComfyUI']='not_configured';
 return $out;
}

/** The runtime's deployment metadata is read-only and contains no credentials.
 * Coolify provides SOURCE_COMMIT and COOLIFY_BRANCH at runtime. Unknown values
 * stay unknown rather than being inferred from a URL or the repository head. */
function release_runtime_identity(array $config,?callable $env=null):array {
 $env??=static fn(string $name)=>getenv($name);
 $commit=$env('SOURCE_COMMIT');$branch=$env('COOLIFY_BRANCH');
 $host=parse_url((string)($config['public_url']??''),PHP_URL_HOST);
 return ['source_commit'=>is_string($commit)&&preg_match('/^[a-f0-9]{40}$/D',$commit)?$commit:null,
  'branch'=>is_string($branch)&&preg_match('~^[A-Za-z0-9._/-]{1,120}$~D',$branch)?$branch:null,
  'host'=>is_string($host)&&preg_match('/^[A-Za-z0-9.-]+$/D',$host)?$host:null,
  'ai_execution_policy'=>in_array($config['ai_execution_policy']??'',['auto','free'],true)?$config['ai_execution_policy']:'self_hosted',
  'generation_free_only'=>studio_free_only($config),
  'allow_api'=>!empty($config['allow_api']),'proposals_auto_refill'=>($config['proposals_auto_refill']??true)===true];
}

/** The RunPod worker includes its own ComfyUI. Do not equate the absence
 * of an optional owned gateway with a missing paid video integration.
 * Classification is pure; remote evidence never certifies actual inference. */
function release_neural_summary(array $owned,array $gpu):array {
 $video=$gpu['routes']['video']??null;
 $registered=is_array($video)&&!empty($video['registered']);
 $blockers=$video['blockers']??[];
 $state=!$registered?'not_configured':($blockers?'blocked':'ready_for_test');
 return ['owned_comfyui'=>['state'=>$owned?'configured':'optional_not_configured','routes'=>array_keys($owned)],
  'runpod_comfyui'=>['state'=>$state,'endpoint_registered'=>$registered,'blockers'=>$blockers,
   'remote_configuration'=>$video['remote']??null,'quote'=>$video['quote']??null,
   'worker_health_http'=>$video['health_http']??null,'worker_counts'=>$video['workers']??null,
   'inference_verified'=>false,'detail'=>'La configuración y /health no acreditan una generación real.'],
  'ready_for_test'=>$state==='ready_for_test'];
}
function release_neural_report(PDO $db,array $cfg):array {
 require_once __DIR__.'/RuntimeRepair.php';
 return release_neural_summary(media_generation_routes($cfg),runtime_runpod_repair($db,$cfg,false));
}

/** External view of a public deployment: DNS, TLS certificate, HTTP status and the
 * build identity served by /version.php. Read-only; explains the usual Coolify/Traefik
 * failure modes instead of reporting a bare error. */
function release_public_probe(string $url,?string $expectedCommit=null,?callable $tls=null,?callable $get=null):array {
 $host=parse_url($url,PHP_URL_HOST);if(!is_string($host)||!preg_match('/^[A-Za-z0-9.-]+$/D',$host)||parse_url($url,PHP_URL_SCHEME)!=='https')throw new InvalidArgumentException('URL https no válida');
 $tls??=static function(string $host):array{
  $ctx=stream_context_create(['ssl'=>['capture_peer_cert'=>true,'verify_peer'=>false,'verify_peer_name'=>false,'SNI_enabled'=>true,'peer_name'=>$host]]);
  $s=@stream_socket_client('ssl://'.$host.':443',$no,$err,8,STREAM_CLIENT_CONNECT,$ctx);if(!$s)return ['error'=>$err?:'sin conexión'];
  $cert=stream_context_get_params($s)['options']['ssl']['peer_certificate']??null;fclose($s);$c=$cert?openssl_x509_parse($cert):null;
  return is_array($c)?['subject'=>(string)($c['subject']['CN']??''),'issuer'=>(string)($c['issuer']['CN']??($c['issuer']['O']??'')),'san'=>(string)($c['extensions']['subjectAltName']??''),'valid_to'=>(int)($c['validTo_time_t']??0)]:['error'=>'certificado ilegible'];};
 $get??=static function(string $u):array{$ch=curl_init($u);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);$b=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);return ['status'=>$code,'body'=>is_string($b)?substr($b,0,4096):'','error'=>$err];};
 $ips=gethostbynamel($host)?:[];$cert=$tls($host);
 $certOk=!isset($cert['error'])&&$cert['subject']!=='TRAEFIK DEFAULT CERT'&&(str_contains($cert['san'],'DNS:'.$host)||$cert['subject']===$host)&&$cert['valid_to']>time();
 $root=$get('https://'.$host.'/');$ver=$get('https://'.$host.'/version.php');
 $build=$ver['status']===200?json_decode($ver['body'],true):null;$commit=is_array($build)&&is_string($build['commit']??null)?$build['commit']:null;
 $findings=[];
 if(!$ips)$findings[]='DNS sin resolver: revisa el registro A del dominio.';
 if(($cert['subject']??'')==='TRAEFIK DEFAULT CERT')$findings[]='Traefik usa su certificado por defecto: no hay un router sano para este dominio con certificado emitido (aplicación caída, healthcheck fallido, dominio mal escrito en Coolify o reto ACME fallido).';
 elseif(!$certOk)$findings[]='Certificado no válido para el dominio o caducado.';
 if($root['status']===503)$findings[]='HTTP 503 de Traefik: el servicio existe pero ningún contenedor está sano (revisa healthchecks, conflicto de puerto del host y logs del despliegue).';
 if($root['status']===404&&!$commit)$findings[]='HTTP 404: Traefik no tiene router para este host.';
 if($root['status']>0&&$root['status']<500&&$ver['status']===404)$findings[]='La aplicación responde pero no tiene /version.php: sirve una versión anterior al 15-12 (Coolify no ha desplegado la rama esperada o el despliegue nuevo falló y se mantuvo el anterior).';
 if($commit&&$expectedCommit&&!str_starts_with($commit,$expectedCommit)&&!str_starts_with($expectedCommit,$commit))$findings[]='El commit servido ('.substr($commit,0,12).') no es el esperado ('.substr($expectedCommit,0,12).').';
 return ['host'=>$host,'dns'=>$ips,'certificate'=>$cert+['valid_for_host'=>$certOk],'http_status'=>$root['status'],'version_status'=>$ver['status'],'build'=>is_array($build)?array_intersect_key($build,array_flip(['version','commit','branch','built_at','source'])):null,
  'ok'=>$ips&&$certOk&&$root['status']>0&&$root['status']<500&&$commit!==null&&(!$expectedCommit||!array_filter($findings,fn($f)=>str_starts_with($f,'El commit'))),'findings'=>$findings];
}
