<?php
require __DIR__.'/../src/InfrastructureOptions.php';
if(infrastructure_estimate(75,1000,30,0)!==625)exit(1);
if(infrastructure_estimate(27,1000,30,0)!==225)exit(1);
try { infrastructure_estimate(-1,1,1,0); exit(1); } catch(InvalidArgumentException $e){}
if(count(infrastructure_options())!==5)exit(1);
echo "Infrastructure estimates OK\n";
