<?php
declare(strict_types=1);
require __DIR__.'/../src/AdminOverview.php';
$s=['operations'=>[['provider'=>'runpod','status'=>'uncertain','total'=>2],['provider'=>'runway','status'=>'submitted','total'=>1]],'grants'=>[['payer'=>'platform','currency'=>'EUR','status'=>'pending','total'=>1]],'rates'=>[['provider'=>'runpod','stale'=>1]],'unmatched'=>[['provider'=>'runway','currency'=>'USD','total'=>1]]];
$a=AdminOverview::actions($s);
if(count($a)!==4 || !str_contains($a[0]['detail'],'2 operaciones') || array_unique(array_column($a,'url'))!==['spend.php']) throw new RuntimeException('Invalid actions');
if(AdminOverview::actions(array_map(fn()=>[],$s))!==[])throw new RuntimeException('Empty snapshot');
$page=file_get_contents(__DIR__.'/../public/admin.php');
$css=file_get_contents(__DIR__.'/../public/admin-console.css');
if(!str_contains($page,'class="ac-build"')||!str_contains($page,"substr(\$build['commit'],0,7)")||!str_contains($page,'Ver identificador completo')||!str_contains($css,'.ac-build .ac-build-meta'))throw new RuntimeException('Build card must separate date and short commit');
echo "Admin overview OK\n";
