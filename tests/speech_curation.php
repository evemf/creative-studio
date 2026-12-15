<?php
declare(strict_types=1);
require __DIR__.'/../src/SpeechEvaluation.php';
require __DIR__.'/../src/SocialCuration.php';
function verify(bool $ok):void{if(!$ok)throw new RuntimeException('Speech/curation contract failed');}
verify(speech_eval_distance('El pan y el té','el pan y el té')['edits']===0);
verify(speech_eval_distance('el pan y el té','el pan el té')['edits']===1);
verify(speech_eval_distance('pan té','té pan')['edits']===2);
verify(speech_eval_distance('pan','pan pan')['edits']===1);
verify(speech_eval_distance('sí','si')['edits']===1);
verify(speech_eval_distance('a les vuit','a les 8')['edits']===1);
verify(speech_eval_distance('a les vuit','a les 8','ca')['edits']===0);
verify(speech_eval_distance('tres gots i quatre plats','3 gots i 4 plats','ca')['edits']===0);
verify(speech_eval_distance('3 gots','tres gots','ca')['edits']===0);
verify(speech_eval_distance('dues hores','2 hores','ca')['edits']===0);
verify(speech_eval_distance('dues hores','dos hores','ca')['edits']===1);
verify(speech_eval_distance('tres gots','4 gots','ca')['edits']===1);
verify(speech_eval_distance('tres gots','3 vots','ca')['edits']===1);
verify(speech_eval_distance('sí','si','ca')['edits']===1);
verify(speech_eval_distance('massa mare','demà sa mare','ca')['edits']>0);
verify(speech_eval_distance('vuit','8','es')['edits']===1);
foreach(speech_eval_corpus() as $texts)verify(count($texts)===8);
verify(curation_post('https://instagram.com/p/ABC_123/?utm_source=test')['url']==='https://www.instagram.com/p/ABC_123');
verify(curation_post('https://www.tiktok.com/@demo/video/1234')['platform']==='tiktok');
verify(curation_post('https://www.linkedin.com/feed/update/urn:li:activity:123')['platform']==='linkedin');
verify(curation_post('https://www.facebook.com/demo/posts/123')['platform']==='facebook');
verify(curation_post('https://www.instagram.com/stories/demo/1234/')['platform']==='instagram');
foreach(['https://instagram.com.evil.test/p/abc','http://instagram.com/p/abc','https://user@instagram.com/p/abc','https://instagram.com:443/p/abc','https://127.0.0.1/p/abc','https://instagram.com/p/../abc'] as $url){try{curation_post($url);throw new LogicException('Invalid URL accepted');}catch(InvalidArgumentException $e){}}
echo "Speech edit distance and curation URL contracts OK\n";
