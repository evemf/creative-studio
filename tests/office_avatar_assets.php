<?php
declare(strict_types=1);
require __DIR__.'/../src/OfficeAvatarAssets.php';
$m=[];foreach(office_avatar_names() as $n=>$name)foreach(office_avatar_required() as $slot)$m[$n][$slot]=str_repeat('a',64);
if(!office_avatar_complete($m))throw new RuntimeException('Complete collection rejected');
unset($m[12]['seat4']);if(office_avatar_complete($m))throw new RuntimeException('Incomplete collection accepted');
try{office_avatar_key(1,'../invalid');throw new RuntimeException('Invalid slot accepted');}catch(InvalidArgumentException $e){}
try{office_avatar_path('../invalid');throw new RuntimeException('Invalid hash accepted');}catch(InvalidArgumentException $e){}
$old=$m;$old[12]['seat4']=str_repeat('a',64);unset($old[13]);if(!office_avatar_complete($old))throw new RuntimeException('Original twelve-character collection must stay valid');
$old[13]=['portrait'=>str_repeat('a',64)];if(office_avatar_complete($old))throw new RuntimeException('Partial Tyshae collection accepted');
echo "Office avatar asset contract OK\n";

$inventory=office_avatar_inventory();foreach(['avatars/12/portrait.webp','avatars/12/standing.webp','avatars/12/seat-1.webp','avatars/12/seat-2.webp','avatars/12/seat-3.webp','avatars/12/seat-4.webp'] as $name)if(!in_array($name,array_column($inventory[12],'file'),true)||!in_array(str_replace('/12/','/13/',$name),array_column($inventory[13],'file'),true))throw new RuntimeException('Missing avatar inventory '.$name);
