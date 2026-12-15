<?php
declare(strict_types=1);
require_once __DIR__.'/../src/SeasonalCampaigns.php';
function season_check(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
$b=seasonal_slots('black_friday',2027);season_check(count($b)===26&&$b[0]['when']==='2027-11-01T12:00'&&$b[25]['when']==='2027-11-26T10:00','Black Friday dates');
$b=seasonal_slots('black_friday',2026);season_check(count($b)===27,'Black Friday changes yearly');
foreach([2026,2027,2028] as $y){
 $c=seasonal_slots('christmas',$y);$dates=array_map(fn($s)=>substr($s['when'],0,10),$c);season_check(count($dates)===count(array_unique($dates)),'No duplicate Christmas events');
 foreach(['12-06','12-08','12-24','12-25','12-26','12-31'] as $day)season_check(in_array("$y-$day",$dates,true),'Holiday missing');
 foreach($dates as $date)season_check(substr($date,0,7)==="$y-12",'Christmas bounded');
}
$h=seasonal_slots('halloween',2027);season_check(str_starts_with(end($h)['when'],'2027-11-01'),'Halloween final day');
$s=seasonal_slots('summer',2027);season_check(count($s)>=39&&count($s)<=43,'Summer three per week');
try{seasonal_local_time('2027-03-28T02:30');throw new LogicException('DST accepted');}catch(InvalidArgumentException){}
echo "Seasonal calendars: dates, holiday deduplication and DST OK\n";
