<?php
declare(strict_types=1);
require __DIR__.'/../src/ActorCaptions.php';
function ac_check(bool $v):void{if(!$v)throw new RuntimeException('Actor captions contract failed');}
$s=[['start'=>.2,'end'=>1.5,'text'=>'Bon dia!','words'=>[['start'=>.2,'end'=>.6,'word'=>'Bon'],['start'=>.7,'end'=>1.5,'word'=>'dia!']]],['start'=>2,'end'=>3,'text'=>'Com estàs?']];
$c=actor_caption_cues($s,4,'word');ac_check(count($c)===3&&$c[1]['start']===.7&&$c[2]['text']==='Com estàs?');
ac_check(count(actor_caption_cues($s,4,'phrase'))===2);
$partial=$s;$partial[0]['words']=[$partial[0]['words'][0]];ac_check(actor_caption_cues($partial,4,'word')[0]['text']==='Bon dia!');
ac_check(str_contains(actor_caption_render($c,'vtt'),'00:00:00.700 --> 00:00:01.500'));
ac_check(str_contains(actor_caption_render($c,'srt'),'00:00:00,700 --> 00:00:01,500'));
ac_check(!str_contains(actor_caption_render([['start'=>0,'end'=>1,'text'=>'<b>test</b>']],'vtt'),'<b>'));
echo "Actor caption timing contracts OK\n";
