<?php
require __DIR__.'/../src/Agents/Research.php';
function check(bool $ok):void{if(!$ok)throw new RuntimeException('Research test failed');}
check(open_research_url([], 'test')===null);
check(open_research_url(['searxng_url'=>'http://localhost:8080'],'a & b')==='http://localhost:8080/search?q=a+%26+b&format=json');
try{open_research_url(['searxng_url'=>'https://user@host'],'x');throw new RuntimeException('accepted invalid URL');}catch(InvalidArgumentException $e){}
$r=research_agent(['previous'=>['strategy'=>['pillars'=>['marketing']]]],fn($url)=>str_contains($url,'localhost')?json_encode(['results'=>[['url'=>'https://example.org','title'=>'Test','content'=>'<b>Evidence</b>'],['url'=>'file:///etc/passwd']]]):'{}',['searxng_url'=>'http://localhost:8080']);
check(count($r['sources'])===1 && $r['sources'][0]['verified']===false && $r['sources'][0]['note']==='Evidence');
echo "Open research OK\n";
