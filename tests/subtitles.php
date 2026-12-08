<?php
require __DIR__.'/../src/Subtitles.php';
$s=scene_subtitles([['duration'=>5,'text'=>'Bon dia!'],['duration'=>3,'text'=>''],['duration'=>4,'text'=>'Fins aviat']]);
if($s!=="1\n00:00:00,000 --> 00:00:05,000\nBon dia!\n\n2\n00:00:08,000 --> 00:00:12,000\nFins aviat\n")throw new RuntimeException('Invalid SRT');
try{scene_subtitles([['duration'=>-1,'text'=>'x']]);throw new RuntimeException('Expected validation');}catch(InvalidArgumentException $e){}
echo "Subtitles OK\n";
