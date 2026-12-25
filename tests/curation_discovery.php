<?php
require_once __DIR__.'/../src/SocialCuration.php';
$raw=json_encode(['results'=>[['url'=>'https://www.instagram.com/reel/ABC/?tracking=1','title'=>'Public reel'],['url'=>'https://instagram.com/reel/ABC','title'=>'Duplicate'],['url'=>'https://instagram.com.evil.example/reel/ABC'],['url'=>'https://www.facebook.com/reel/123'],['url'=>'https://www.instagram.com/p/DEF']]]);
$r=curation_discovery_results($raw,'instagram','reel');
if(count($r)!==1||$r[0]['url']!=='https://www.instagram.com/reel/ABC')throw new RuntimeException('Discovery scope/dedupe failed');
if(!str_contains(curation_discovery_query('disseny','linkedin','post',''), 'site:linkedin.com/posts/'))throw new RuntimeException('Discovery query failed');
echo "Curation discovery OK\n";
