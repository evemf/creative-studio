<?php
require __DIR__.'/../src/Metrics.php';
foreach([[['data'=>[['name'=>'views','values'=>[['value'=>0]]]]],0],[['data'=>[['name'=>'views','total_value'=>['value'=>123]]]],123],[[],null],[['data'=>[['name'=>'reach','values'=>[['value'=>9]]]]],null]] as [$input,$expected])if(metric_value($input,'views')!==$expected)throw new RuntimeException('Metric parsing failed');echo "OK\n";
