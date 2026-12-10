<?php
declare(strict_types=1);
require __DIR__.'/../src/StockMedia.php';
foreach(['http://images.pexels.com/a.jpg','https://images.pexels.com.evil.test/a.jpg','https://images.pexels.com@localhost/a.jpg','https://images.pexels.com:444/a.jpg','https://127.0.0.1/a.jpg'] as $u)if(stock_url('pexels',$u,'media'))throw new RuntimeException('Unsafe URL accepted');
$r=stock_results('pexels','image',['photos'=>[['id'=>1,'url'=>'https://www.pexels.com/photo/test-1/','photographer'=>'Ana','alt'=>'Coffee shop','src'=>['medium'=>'https://images.pexels.com/a.jpg','large2x'=>'https://images.pexels.com/b.jpg']],['id'=>2,'url'=>'https://www.pexels.com/photo/test-2/','src'=>['large2x'=>'https://evil.test/image.jpg']]]],'coffee');
if(count($r)!==1||$r[0]['author']!=='Ana'||$r[0]['id']!=='1')throw new RuntimeException('Pexels normalization failed');
$r=stock_results('pixabay','video',['hits'=>[['id'=>3,'pageURL'=>'https://pixabay.com/videos/test-3/','user'=>'B','tags'=>'Coffee beans','videos'=>['medium'=>['url'=>'https://cdn.pixabay.com/video/a.mp4','thumbnail'=>'https://cdn.pixabay.com/video/a.jpg']]]]],'coffee');
if(count($r)!==1||$r[0]['kind']!=='video')throw new RuntimeException('Pixabay video normalization failed');
echo "Stock source URL and normalization regression OK\n";
