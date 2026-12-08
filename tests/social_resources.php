<?php
declare(strict_types=1);
require __DIR__.'/../src/SocialResources.php';
function check_sr(bool $v):void{if(!$v)throw new RuntimeException('Social resources assertion');}
check_sr(social_resource_url('giphy','Som-hi!')==='https://giphy.com/search/Som-hi%21');
check_sr(social_resource_url('giphy','//evil.test')==='https://giphy.com/search/%2F%2Fevil.test');
check_sr(social_resource_url('tiktok_music','anything')===social_resource_sources()['tiktok_music'][2]);
foreach([['bad',''],['giphy',"a\n"],['giphy',str_repeat('x',241)]] as [$s,$q]){try{social_resource_url($s,$q);throw new RuntimeException('Accepted invalid input');}catch(InvalidArgumentException){}}
echo "Social resource routing OK\n";
