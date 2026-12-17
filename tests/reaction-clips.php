<?php
declare(strict_types=1);
require_once __DIR__.'/../src/StockMedia.php';

function reaction_expect(bool $ok,string $label):void {
 if(!$ok)throw new RuntimeException($label);
}
reaction_expect(stock_clip_range('','')===null,'Empty interval preserves full import');
reaction_expect(stock_clip_range('12','8')===['start'=>12,'duration'=>8],'Valid interval');
foreach([['0','0'],['0','31'],['3601','1'],['-1','5'],['0',''],['','5'],['1.5','3'],[['0'],'3'],['0','3;id']] as [$start,$duration]){
 $rejected=false;try{stock_clip_range($start,$duration);}catch(InvalidArgumentException $e){$rejected=true;}
 reaction_expect($rejected,'Unsafe or invalid interval must be rejected');
}
$video=['id'=>123,'pageURL'=>'https://pixabay.com/videos/test-123/','user'=>'author','tags'=>'reaction, surprised','duration'=>12,'videos'=>[
 'medium'=>['url'=>'https://cdn.pixabay.com/video/medium.mp4','width'=>1280,'height'=>720,'size'=>STOCK_MAX_BYTES+1],
 'small'=>['url'=>'https://cdn.pixabay.com/video/small.mp4','width'=>640,'height'=>360,'size'=>100000,'thumbnail'=>'https://cdn.pixabay.com/video/thumb.jpg']
]];
$r=stock_results('pixabay','video',['hits'=>[$video]],'reaction');
reaction_expect(count($r)===1&&$r[0]['media']===$video['videos']['small']['url']&&$r[0]['duration']===12,'Fallback to bounded video variant');
$video['videos']['small']['url']='https://127.0.0.1/secret.mp4';
reaction_expect(stock_results('pixabay','video',['hits'=>[$video]],'reaction')===[],'Reject non-provider media');
reaction_expect(!stock_url('pixabay','https://cdn.pixabay.com.evil.example/video/test.mp4','media'),'Reject lookalike domains');
echo "Reaction clip tests passed\n";
