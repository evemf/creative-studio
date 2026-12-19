<?php
declare(strict_types=1);
require_once __DIR__.'/Agents/Skills.php';
require_once __DIR__.'/Agents/Academy.php';
function stage_prompt(string $stage): string {
 return professional_instruction($stage)."\n".academy_instruction($stage)."\n".match($stage){
 'strategy'=>'Return objectives, audience, pillars, calendar and platform strategy as JSON. Calendar entries must have title, type, ISO date, platforms, caption, script and visuals. Each reel entry must additionally contain its own scenes array with 3–8 distinct moving shots, each having visual, shot, duration_seconds (2–10), narration and on_screen_text; total <=60 seconds. Each shot advances a coherent narrative, with a strong hook and payoff, not the same image animated repeatedly. Spread the calendar over the whole requested period (for a month, 8–12 entries on different days), alternating formats, platforms and pillars; every entry needs its own title and angle, never a reworded repeat. Never invent statistics, customer cases or names.',
 'script'=>'Use the research evidence and remove unsupported claims. Return hook, scenes (each with duration_seconds between 1 and 30, narration, visual, shot, on_screen_text, transition), and CTA as JSON. Total duration at most 180 seconds. Match the requested language and dialect; separate spoken words from visual instructions.',
 'copy'=>'Avoid unsupported statistics and invented testimonials. Return one flat JSON object for the whole campaign, not one per platform: {"caption":"post text","headline":"short headline","cta":"short call to action","hashtags":["#tag"]}.',
 'creative'=>'Return one flat JSON object with top-level keys {"palette":["#hex"],"typography":{"heading":"","body":""},"composition":"","scenes":[]} plus the visual instructions below, not nested per concept or platform. Include a shot-by-shot visual plan, reference resource IDs only from the supplied inventory, character consistency notes, image prompts and negative prompts. Do not claim assets were generated.',
 default=>throw new InvalidArgumentException('Unsupported AI stage')};
}
function stage_result(string $stage,array $result):array {
 $keys=match($stage){'strategy'=>['objectives','audience','pillars','calendar'],'script'=>['hook','scenes','cta'],'copy'=>['caption','headline','cta','hashtags'],'creative'=>['palette','typography','composition'],default=>[]};
 // Models often nest the contract per platform or concept ({"instagram":{...}}); accept the first nested
 // object that carries every required field, never a partial one.
 if($keys&&array_diff($keys,array_keys($result)))$result=stage_result_unwrap($result,$keys)??$result;
 foreach($keys as $key)if(!isset($result[$key])||$result[$key]===''||$result[$key]===[])throw new RuntimeException('Missing output field: '.$key);
 if($stage==='script'){if(!is_array($result['scenes'])||count($result['scenes'])>60)throw new RuntimeException('Invalid scenes');foreach($result['scenes'] as $s){if(!is_array($s)||!is_numeric($s['duration_seconds']??null)||$s['duration_seconds']<=0||$s['duration_seconds']>180||!is_string($s['narration']??null)||!is_string($s['visual']??null))throw new RuntimeException('Invalid scene');}}
 foreach(academy_check($stage,$result) as $check) if(!$check['pass']) throw new RuntimeException($check['detail']);
 if($stage==='strategy'&&is_array($result['calendar']))$result['calendar']=stage_calendar_plan($result['calendar']);
 return $result;
}
/** Monthly plan hygiene: repeated titles are refused; a plan dated in the past keeps its rhythm from tomorrow on. */
function stage_calendar_plan(array $calendar,?DateTimeImmutable $today=null):array {
 $seen=[];foreach($calendar as $e){if(!is_array($e))continue;$t=trim(mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u',' ',(string)($e['title']??''))));if($t!==''&&isset($seen[$t]))throw new RuntimeException('Repeated calendar entry: '.mb_substr($t,0,60));$seen[$t]=true;}
 $today??=new DateTimeImmutable('today',new DateTimeZone('Europe/Madrid'));$tomorrow=$today->modify('+1 day');
 $dates=[];foreach($calendar as $i=>$e){$d=is_array($e)&&is_string($e['date']??null)?DateTimeImmutable::createFromFormat('!Y-m-d',substr($e['date'],0,10),$today->getTimezone()):false;if($d)$dates[$i]=$d;}
 if(!$dates)return $calendar;
 $first=min($dates);if($first>=$tomorrow)return $calendar;
 $shift=(int)$first->diff($tomorrow)->days;
 foreach($dates as $i=>$d){$calendar[$i]['date']=$d->modify("+$shift days")->format('Y-m-d');$calendar[$i]['date_adjusted']=true;}
 return $calendar;
}
function stage_result_unwrap(array $value,array $keys,int $depth=0):?array {
 if($depth>3)return null;
 foreach($value as $child){if(!is_array($child))continue;if(!array_diff($keys,array_keys($child)))return $child;if(($found=stage_result_unwrap($child,$keys,$depth+1))!==null)return $found;}
 return null;
}
/** Trust forwarded TLS only from explicitly listed immediate reverse proxies. */
function studio_request_https(array $server, array $trustedProxies=[]):bool {
 $https=strtolower((string)($server['HTTPS']??''));
 if(in_array($https,['on','1'],true))return true;
 $remote=(string)($server['REMOTE_ADDR']??'');
 return filter_var($remote,FILTER_VALIDATE_IP)!==false
  && in_array($remote,$trustedProxies,true)
  && strtolower(trim((string)($server['HTTP_X_FORWARDED_PROTO']??'')))==='https';
}
function session_boot():void {
 $trusted=array_values(array_filter(array_map('trim',explode(',',(string)getenv('STUDIO_TRUSTED_PROXIES'))),static fn($ip)=>filter_var($ip,FILTER_VALIDATE_IP)!==false));
 $secure=studio_request_https($_SERVER,$trusted);
 // Cookie policy follows the configured HTTPS public origin, not user-supplied proxy headers.
 $cookieSecure=$secure||(function_exists('studio_setting')&&strtolower((string)parse_url((string)studio_setting('public_url',''),PHP_URL_SCHEME))==='https');
 if(getenv('STUDIO_REQUIRE_HTTPS')==='1'&&!$secure){http_response_code(403);header('Cache-Control: no-store');exit('Se requiere HTTPS. Comprueba el proxy inverso autorizado.');}
 ini_set('session.use_only_cookies','1');ini_set('session.use_trans_sid','0');
 header("Content-Security-Policy: base-uri 'self'; object-src 'none'; frame-ancestors 'none'");
 if(getenv('STUDIO_CSP_REPORT_ONLY')==='1')header("Content-Security-Policy-Report-Only: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob: https:; media-src 'self' blob:; connect-src 'self'; font-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'");
 ini_set('session.use_strict_mode','1');$instance=getenv('STUDIO_SESSION_NAMESPACE');if(!is_string($instance)||$instance===''){$instance=realpath(__DIR__)?:__DIR__;if(function_exists('studio_setting'))$instance.='|'.(string)studio_setting('dsn','').'|'.(string)studio_setting('public_url','');}session_name('EVELIAX'.substr(hash('sha256',$instance),0,24));session_set_cookie_params(['httponly'=>true,'secure'=>$cookieSecure,'samesite'=>'Lax']);session_start();header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');header("Permissions-Policy: camera=(), geolocation=(), microphone=(self)");if(!headers_sent()&&$secure)header('Strict-Transport-Security: max-age=31536000');header('Cache-Control: no-store');if(function_exists('auth_banner_buffer'))auth_banner_buffer();}
