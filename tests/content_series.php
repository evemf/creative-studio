<?php
require __DIR__.'/../src/ContentSeries.php';
$x=['title'=>'Formación','brief'=>'Enseñar IA','language'=>'ca','style'=>'motion','platforms'=>['instagram','instagram'],'frequency'=>'intensive','next_date'=>'2027-01-01'];
$f=ContentSeries::fields($x);if($f[4]!=='["instagram"]'||$f[2]!=='ca')exit(1);
foreach(['next_date'=>'2027-02-30','language'=>'xx','frequency'=>'bad','platforms'=>['unknown']] as $k=>$v){try{ContentSeries::fields(array_replace($x,[$k=>$v]));exit(1);}catch(InvalidArgumentException $e){}}
echo "Content series validation OK\n";
foreach(ContentSeries::FREQUENCIES as $frequency=>$count){$slots=ContentSeries::slots($frequency,'2027-01-01');if(count($slots)!==$count||$slots[0]['position']!==1||end($slots)['position']!==$count)exit(1);}
if(ContentSeries::slots('intensive','2027-01-01')[49]['date']!=='2027-01-05')exit(1);
echo "Individual slots OK\n";

foreach (["title"=>[],"frequency"=>[],"next_date"=>[],"platforms"=>[["instagram"]]] as $k=>$v) {try {ContentSeries::fields(array_replace($x,[$k=>$v]));throw new RuntimeException("Invalid input accepted");} catch (InvalidArgumentException $e) {}}
