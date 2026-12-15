<?php
declare(strict_types=1);
require __DIR__.'/../src/AvatarPresenter.php';
function ap_check(bool $ok):void{if(!$ok)throw new RuntimeException('Presenter contract failed');}
$video=['video'=>['codec'=>'h264'],'duration'=>15.5];$audio=['audio'=>['codec'=>'aac'],'video'=>null,'duration'=>14.8];
avatar_lip_durations($video,$audio,true);
try{avatar_lip_durations($video,$audio,false);throw new LogicException('Synthetic take accepted outside its duration limit');}catch(InvalidArgumentException){}
try{avatar_lip_durations($video,array_replace($audio,['duration'=>15.5]),true);throw new LogicException('Audio longer than source accepted');}catch(InvalidArgumentException){}
$s=avatar_presenter_scenes(42,4.2,[['start'=>.5,'end'=>1.5,'text'=>'Hola!'],['start'=>2,'end'=>3.5,'text'=>'Com estàs?']]);
ap_check(count($s)===5&&$s[0]['text']===''&&$s[1]['text']==='Hola!'&&$s[1]['sourceStart']===.5&&$s[3]['text']==='Com estàs?');
ap_check(abs(array_sum(array_column($s,'duration'))-4.5)<.001);
$d=creative_project(['aspect'=>'9:16','scenes'=>$s], [42]);
ap_check($d['scenes'][1]['clipVolume']===1.0&&$d['scenes'][1]['transition']==='cut'&&$d['scenes'][1]['textAnimation']==='none');
try{avatar_presenter_scenes(42,4,[['start'=>1,'end'=>9,'text'=>'Invalid']]);throw new LogicException('Invented timing accepted');}catch(InvalidArgumentException){}
echo "Avatar presenter timing and duration contracts OK\n";

$prompt=avatar_scene_prompt('At a restaurant','seated','Black sweater');
ap_check(str_contains($prompt,'At a restaurant')&&str_contains($prompt,'Seated medium shot')&&str_contains($prompt,'Black sweater'));
try{avatar_scene_prompt('Restaurant','invalid','');throw new LogicException('Invalid framing accepted');}catch(InvalidArgumentException){}
