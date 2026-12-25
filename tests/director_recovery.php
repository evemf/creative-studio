<?php
require_once __DIR__.'/../src/VideoDirector.php';
if(director_route_evidence_adjustment(['completed'=>2])!==0.)throw new RuntimeException('Insufficient evidence');
if(director_route_evidence_adjustment(['completed'=>10])<=0||director_route_evidence_adjustment(['failed'=>10])>=0)throw new RuntimeException('Observed reliability ordering');
if(abs(director_route_evidence_adjustment(['completed'=>1000]))>=45)throw new RuntimeException('Unbounded evidence');
if(director_failed_routes(['a'],['status'=>'uncertain','engine'=>'b'])!==['a'])throw new RuntimeException('Uncertain state is not confirmed failure');
echo "Director recovery contracts OK\n";
