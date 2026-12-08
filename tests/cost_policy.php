<?php
require __DIR__.'/../src/core.php';
$c=['ai_provider'=>'groq','api_key'=>'fake','model'=>'openai/gpt-oss-20b'];
if(intelligence_routes($c,'copy'))throw new RuntimeException('Implicit free route');
$c['legacy_free_confirmed']=true;if(count(intelligence_routes($c,'copy'))!==1)throw new RuntimeException('Confirmed route');
$c['ai_routes']=[['ai_provider'=>'openrouter','api_key'=>'fake','model'=>'paid','free'=>true,'enabled'=>true]];if(intelligence_routes($c,'copy'))throw new RuntimeException('Paid model allowed');
$c['ai_routes'][0]['model']='example:free';if(count(intelligence_routes($c,'copy'))!==1)throw new RuntimeException('Free model rejected');
echo "Cost policy OK\n";
