<?php
require __DIR__.'/../src/SocialIntelligence.php';
if(social_username(' @Example.co ')!=='example.co')throw new RuntimeException('normalization');foreach(['https://evil.com','x){id}','a..b','a.',''] as $v){try{social_username($v);throw new RuntimeException('accepted invalid username');}catch(InvalidArgumentException $e){}}
$r=social_summary(['followers_count'=>0,'media'=>['data'=>[['like_count'=>4,'comments_count'=>2]]]]);if($r!==['followers'=>0,'media_count'=>null,'likes'=>4,'comments'=>2,'sample_count'=>1])throw new RuntimeException('summary');if(social_summary(['media'=>['data'=>[['like_count'=>4]]]])['likes']!==null)throw new RuntimeException('missing metric');echo "Social intelligence OK\n";
