<?php
declare(strict_types=1);
require __DIR__.'/../src/ViralProduction.php';
function vr_check(bool $ok):void{if(!$ok)throw new RuntimeException('Radar viral contract failed');}
vr_check(viral_watch_url('https://www.instagram.com/reel/Abc_12/?x=1')==='https://www.instagram.com/reel/Abc_12/');
vr_check(viral_watch_url('https://youtu.be/abcdefghijk')==='https://www.youtube.com/watch?v=abcdefghijk');
foreach(['https://instagram.com.evil.example/reel/abc/','http://instagram.com/reel/abc/','https://user@instagram.com/reel/abc/','https://instagram.com:443/reel/abc/','https://youtube.com/watch?v[]=abcdefghijk','file:///etc/passwd','https://127.0.0.1/'] as $u)vr_check(viral_watch_url($u)===null);
$r=viral_search_results(json_encode(['results'=>[['url'=>'https://youtu.be/abcdefghijk','title'=>'<b>Example</b>','view_count'=>999999],['url'=>'https://www.youtube.com/watch?v=abcdefghijk'],['url'=>'https://example.com/']]]));vr_check(count($r)===1&&$r[0]['title']==='Example'&&$r[0]['metrics_verified']===false);
$r=viral_frame_changes(str_repeat(chr(0),576).str_repeat(chr(255),576).str_repeat(chr(255),576));vr_check($r['sample_count']===3&&$r['visual_changes_seconds']===[0.5]);
$p=array_fill_keys(['style','concept','hook','storyboard','direction','caption'],'Original');vr_check(str_contains(viral_production_brief($p,'ca',15),'catalán'));try{viral_validate_plan([]);throw new LogicException('Expected validation');}catch(InvalidArgumentException){}
$now=1700000000;$data=['items'=>[['id'=>'abcdefghijk','snippet'=>['publishedAt'=>gmdate('c',$now-86400),'title'=>'New'],'statistics'=>['viewCount'=>'1000']],['id'=>'12345678901','snippet'=>['publishedAt'=>gmdate('c',$now-864000),'title'=>'Old'],'statistics'=>['viewCount'=>'5000']],['id'=>'aaaaaaaaaaa','snippet'=>['publishedAt'=>gmdate('c',$now-86400)]]]];$r=viral_youtube_results($data,$now);vr_check(count($r)===2&&$r[0]['title']==='New'&&$r[0]['views_per_day']===1000&&$r[0]['metrics_verified']===true);
$p=array_fill_keys(['style','concept','hook','storyboard','direction','caption'],str_repeat('à',500));$p['storyboard']=str_repeat('à',1400);vr_check(strlen(viral_production_brief($p,'ca',15))<=4000);
echo "Viral radar contracts OK\n";

$meta=viral_link_metadata('https://youtu.be/abcdefghijk',static function($url){vr_check(str_starts_with($url,'https://www.youtube.com/oembed?'));return '{"title":"Example","author_name":"Author","html":"<script>bad</script>"}';});vr_check($meta===['status'=>'metadata_only','title'=>'Example','author'=>'Author']);
vr_check(viral_link_metadata('https://www.instagram.com/reel/abc/')['status']==='unavailable');
$p=array_fill_keys(['style','concept','hook','storyboard','direction','caption','image_prompt','video_prompt'],'Original');
$p['scenes']=array_fill(0,3,['seconds'=>5,'visual'=>'New image','motion'=>'Pan','overlay'=>'','narration'=>'']);
$r=viral_script_validate($p,15);vr_check(array_column($r['scenes'],'start')===[0,5,10]);
try{viral_script_validate($p,20);throw new LogicException('Expected validation');}catch(InvalidArgumentException){}
echo "Viral project contracts OK\n";

$sc=[['seconds'=>7,'visual'=>'One','motion'=>'Track','overlay'=>'Hook','narration'=>'Hello'],['seconds'=>8,'visual'=>'Two','motion'=>'Pan','overlay'=>'End','narration'=>'Bye']];
$sh=viral_scene_shots($sc,5);vr_check(array_column($sh,'seconds')===[4,3,4,4]&&array_column($sh,'start')===[0,4,7,11]&&array_column($sh,'overlay')===['Hook','','End','']);
$sh=viral_scene_shots($sc,3);vr_check(array_sum(array_column($sh,'seconds'))===15&&max(array_column($sh,'seconds'))===3&&min(array_column($sh,'seconds'))>=2);
echo "Viral shot contracts OK\n";

require_once __DIR__.'/../src/AgentTools.php';
vr_check(agent_tools()['viral_search']['risk']==='read'&&agent_tools()['viral_project_status']['risk']==='read');
vr_check(agent_tool_validate('viral_search',['query'=>'curiosidades','network'=>'youtube'])===['query'=>'curiosidades','network'=>'youtube']);
try{agent_tool_validate('viral_project_status',['project_id'=>0]);throw new LogicException('Expected validation');}catch(InvalidArgumentException){}
echo "Viral agent tools OK\n";
