<?php
declare(strict_types=1);
require __DIR__.'/../src/ViralRadar.php';
function vr_check(bool $ok):void{if(!$ok)throw new RuntimeException('Radar viral contract failed');}
vr_check(viral_watch_url('https://www.instagram.com/reel/Abc_12/?x=1')==='https://www.instagram.com/reel/Abc_12/');
vr_check(viral_watch_url('https://youtu.be/abcdefghijk')==='https://www.youtube.com/watch?v=abcdefghijk');
foreach(['https://instagram.com.evil.example/reel/abc/','http://instagram.com/reel/abc/','https://user@instagram.com/reel/abc/','https://instagram.com:443/reel/abc/','https://youtube.com/watch?v[]=abcdefghijk','file:///etc/passwd','https://127.0.0.1/'] as $u)vr_check(viral_watch_url($u)===null);
$r=viral_search_results(json_encode(['results'=>[['url'=>'https://youtu.be/abcdefghijk','title'=>'<b>Example</b>','view_count'=>999999],['url'=>'https://www.youtube.com/watch?v=abcdefghijk'],['url'=>'https://example.com/']]]));vr_check(count($r)===1&&$r[0]['title']==='Example'&&$r[0]['metrics_verified']===false);
$r=viral_frame_changes(str_repeat(chr(0),576).str_repeat(chr(255),576).str_repeat(chr(255),576));vr_check($r['sample_count']===3&&$r['visual_changes_seconds']===[0.5]);
$p=array_fill_keys(['style','concept','hook','storyboard','direction','caption'],'Original');vr_check(str_contains(viral_production_brief($p,'ca',15),'catalán'));try{viral_validate_plan([]);throw new LogicException('Expected validation');}catch(InvalidArgumentException){}
echo "Viral radar contracts OK\n";
