<?php
require __DIR__.'/../src/CommercialGate.php';
$items=commercial_acceptance_items();
if(count($items)!==8)throw new RuntimeException('Missing acceptance area');
foreach($items as [$name,$detail,$link])if(!$name||!$detail||!is_file(__DIR__.'/../public/'.$link))throw new RuntimeException('Invalid acceptance route');
echo "Commercial acceptance routes OK\n";
