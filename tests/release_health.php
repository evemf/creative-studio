<?php
require __DIR__.'/../src/OpenResearch.php';require __DIR__.'/../src/MediaGeneration.php';require __DIR__.'/../src/ReleaseHealth.php';
$c=['searxng_url'=>'http://localhost:8080'];
$r=release_health($c,fn($url)=>'{"results":[{"url":"https://example.org","title":"Barcelona"}]}');
if($r['SearXNG']!=='search_verified'||$r['ComfyUI']!=='not_configured')throw new RuntimeException('Health classification');
$r=release_health($c,fn($url)=>false);if($r['SearXNG']!=='blocked')throw new RuntimeException('False positive');
echo "Health classification OK (fixtures)\n";
