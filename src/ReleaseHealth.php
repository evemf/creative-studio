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
