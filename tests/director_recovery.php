<?php
require_once __DIR__.'/../src/VideoDirector.php';
if(director_route_evidence_adjustment(['completed'=>2])!==0.)throw new RuntimeException('Insufficient evidence');
if(director_route_evidence_adjustment(['completed'=>10])<=0||director_route_evidence_adjustment(['failed'=>10])>=0)throw new RuntimeException('Observed reliability ordering');
if(abs(director_route_evidence_adjustment(['completed'=>1000]))>=45)throw new RuntimeException('Unbounded evidence');
if(director_failed_routes(['a'],['status'=>'uncertain','engine'=>'b'])!==['a'])throw new RuntimeException('Uncertain state is not confirmed failure');
echo "Director recovery contracts OK\n";

if(neural_delivery_review([])['status']!=='unknown')throw new RuntimeException('Missing evidence approved');
if(neural_delivery_review(['passed'=>true,'uniform_samples'=>1])['status']!=='review_required')throw new RuntimeException('Visual warning lost');
if(neural_delivery_review(['passed'=>false,'failures'=>['invalid']])['status']!=='rejected')throw new RuntimeException('Defective clip accepted');
if(neural_delivery_review(['passed'=>true])['approved']!==false)throw new RuntimeException('Technical check falsely approved artistry');
