<?php
declare(strict_types=1);
require_once __DIR__.'/Agents/Skills.php';
require_once __DIR__.'/Agents/Academy.php';
function stage_prompt(string $stage): string {
 return professional_instruction($stage)."\n".academy_instruction($stage)."\n".match($stage){
 'strategy'=>'Return objectives, audience, pillars, calendar and platform strategy as JSON. Calendar entries must have title, type, ISO date, platforms, caption, script and visuals. Each reel entry must additionally contain its own scenes array with 3–8 distinct moving shots, each having visual, shot, duration_seconds (2–10), narration and on_screen_text; total <=60 seconds. Each shot advances a coherent narrative, with a strong hook and payoff, not the same image animated repeatedly. Never invent statistics, customer cases or names.',
 'script'=>'Use the research evidence and remove unsupported claims. Return hook, scenes (each with duration_seconds between 1 and 30, narration, visual, shot, on_screen_text, transition), and CTA as JSON. Total duration at most 180 seconds. Match the requested language and dialect; separate spoken words from visual instructions.',
 'copy'=>'Avoid unsupported statistics and invented testimonials. Return caption, headline, CTA and hashtags as JSON.',
 'creative'=>'Return palette, typography, composition and scene visual instructions as JSON. Include a shot-by-shot visual plan, reference resource IDs only from the supplied inventory, character consistency notes, image prompts and negative prompts. Do not claim assets were generated.',
 default=>throw new InvalidArgumentException('Unsupported AI stage')};
}
function stage_result(string $stage,array $result):array {
 $keys=match($stage){'strategy'=>['objectives','audience','pillars','calendar'],'script'=>['hook','scenes','cta'],'copy'=>['caption','headline','cta','hashtags'],'creative'=>['palette','typography','composition'],default=>[]};
 foreach($keys as $key)if(!isset($result[$key])||$result[$key]===''||$result[$key]===[])throw new RuntimeException('Missing output field: '.$key);
 if($stage==='script'){if(!is_array($result['scenes'])||count($result['scenes'])>60)throw new RuntimeException('Invalid scenes');foreach($result['scenes'] as $s){if(!is_array($s)||!is_numeric($s['duration_seconds']??null)||$s['duration_seconds']<=0||$s['duration_seconds']>180||!is_string($s['narration']??null)||!is_string($s['visual']??null))throw new RuntimeException('Invalid scene');}}
 foreach(academy_check($stage,$result) as $check) if(!$check['pass']) throw new RuntimeException($check['detail']);
 return $result;
}
function session_boot():void {ini_set('session.use_strict_mode','1');$instance=getenv('STUDIO_SESSION_NAMESPACE');if(!is_string($instance)||$instance===''){$instance=realpath(__DIR__)?:__DIR__;if(function_exists('studio_setting'))$instance.='|'.(string)studio_setting('dsn','').'|'.(string)studio_setting('public_url','');}session_name('EVELIAX'.substr(hash('sha256',$instance),0,24));session_set_cookie_params(['httponly'=>true,'secure'=>isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','samesite'=>'Lax']);session_start();header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');header('X-Frame-Options: DENY');header("Permissions-Policy: camera=(), geolocation=(), microphone=(self)");if(!headers_sent()&&isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')header('Strict-Transport-Security: max-age=31536000');header('Cache-Control: no-store');if(function_exists('auth_banner_buffer'))auth_banner_buffer();}
