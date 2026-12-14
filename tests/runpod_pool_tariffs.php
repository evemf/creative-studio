<?php
declare(strict_types=1);
require __DIR__.'/../src/RunPodTariffs.php';
function pool_check(bool $v):void{if(!$v)throw new RuntimeException('RunPod pool tariff regression');}
function pool_reject(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Unsafe configuration accepted');}
pool_check(runpod_pool_floor(['AMPERE_24'])===209);
pool_check(runpod_pool_floor(['AMPERE_48'])===339);
pool_check(runpod_pool_floor(['ADA_24','AMPERE_24','AMPERE_48'])===373);
pool_reject(fn()=>runpod_pool_floor([]));pool_reject(fn()=>runpod_pool_floor(['UNKNOWN']));
$ep=['pools'=>['AMPERE_24','ADA_24','AMPERE_48'],'gpu_count'=>1,'workers_min'=>0,'workers_max'=>1,'idle_timeout'=>5];
$old=['currency'=>'USD','unit'=>'second','micros_per_munit'=>209000000,'overhead_micros_per_second'=>209,'startup_max_seconds'=>null,'idle_seconds'=>5,'tax_rate_bp'=>null];
pool_reject(fn()=>runpod_assert_tariff_covers($old,$ep));
$new=runpod_tariff_suggestion($old,$ep);
pool_check($new['micros_per_munit']===373000000&&$new['overhead_micros_per_second']===373&&$new['tax_rate_bp']===null&&$new['startup_max_seconds']===null);
runpod_assert_tariff_covers($new,$ep);
pool_reject(fn()=>runpod_assert_tariff_covers($new,array_replace($ep,['gpu_count'=>2])));
pool_reject(fn()=>runpod_assert_tariff_covers($new,array_replace($ep,['gpu_count'=>null])));
pool_reject(fn()=>runpod_assert_tariff_covers($new,array_replace($ep,['workers_min'=>1])));
pool_reject(fn()=>runpod_assert_tariff_covers($new,array_replace($ep,['idle_timeout'=>10])));
pool_check(runpod_tariff_suggestion(array_replace($new,['micros_per_munit'=>500000000]),$ep)['micros_per_munit']===500000000);
echo "RunPod multi-pool floor, unknown configuration, and conservative rounding OK\n";
