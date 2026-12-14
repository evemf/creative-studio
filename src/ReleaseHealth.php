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
  'ai_execution_policy'=>($config['ai_execution_policy']??'self_hosted')==='auto'?'auto':'self_hosted',
  'generation_free_only'=>studio_free_only($config),
  'allow_api'=>!empty($config['allow_api']),'proposals_auto_refill'=>($config['proposals_auto_refill']??true)===true];
}
