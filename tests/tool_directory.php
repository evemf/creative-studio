<?php
$groups=require __DIR__.'/../src/ToolDirectory.php';$seen=[];foreach($groups as $group=>$items){foreach($items as [$name,$url,$agent]){if(!$name||!$agent||!preg_match('/^[a-z-]+\.php$/D',$url)||!is_file(__DIR__.'/../public/'.$url)||isset($seen[$url]))throw new RuntimeException('Invalid tool: '.$url);$seen[$url]=true;}}echo count($seen)." tool routes verified\n";
