<?php
declare(strict_types=1);
require __DIR__.'/../src/ManualPublishing.php';
if(manual_publication_url('instagram','https://www.instagram.com/p/abc/')!=='https://www.instagram.com/p/abc/')throw new RuntimeException('valid URL');
foreach(['https://instagram.com.evil.example/p/abc','http://instagram.com/p/abc','https://instagram.com/','https://www.linkedin.com/feed/update/123','https://u@instagram.com/p/abc'] as $url){
 try{manual_publication_url('instagram',$url);throw new LogicException('invalid URL accepted');}catch(InvalidArgumentException){}
}
echo "Manual publication URL validation OK\n";
