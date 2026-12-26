<?php
declare(strict_types=1);
/** Bounded subprocess lanes: existing workers, quotas and leases remain authoritative. */
function agency_runtime_slots(int $campaign,int $specialist):array {
 $out=[];foreach(['campaign'=>max(0,min(2,$campaign)),'specialist'=>max(0,min(2,$specialist))] as $kind=>$n)for($i=1;$i<=$n;$i++)$out[]=$kind.'-'.$i;return $out;
}
function agency_runtime_capacity():bool {
 $free=@disk_free_space('/state');$total=@disk_total_space('/state');
 if($free===false||$total===false||$total<=0||$free<5*1024*1024*1024||$free/$total<.05)return false;
 $m=trim((string)@file_get_contents('/sys/fs/cgroup/memory.current'));$max=trim((string)@file_get_contents('/sys/fs/cgroup/memory.max'));
 if(ctype_digit($m)&&ctype_digit($max)&&(float)$max>0&&(float)$m/(float)$max>=.80)return false;
 $host=@file_get_contents('/proc/meminfo');
 if(is_string($host)&&preg_match('/^MemAvailable:\s+(\d+)\s+kB/m',$host,$match)&&(float)$match[1]<1536*1024)return false;
 return true;
}
function agency_runtime_retry_delay(int $failures):int {return $failures<=0?3:min(300,5*(2**min(6,$failures-1)));}
final class AgencyRuntimePool {
 private array $running=[];private array $next=[];private array $failures=[];
 public function __construct(private array $slots){}
 public function enabled(string $kind):bool {foreach($this->slots as $slot)if(str_starts_with($slot,$kind.'-'))return true;return false;}
 public function poll(bool $shutdown=false):void {
  $now=time();
  foreach($this->running as $slot=>$job){
   $s=proc_get_status($job['process']);$timeout=str_starts_with($slot,'campaign-')?3900:1900;
   if($s['running']&&($shutdown||$now-$job['start']>$timeout)){proc_terminate($job['process']);usleep(250000);$s=proc_get_status($job['process']);if($s['running'])proc_terminate($job['process'],9);}
   elseif($s['running'])continue;
   $exit=proc_close($job['process']);unset($this->running[$slot]);$failed=$exit!==0&&($s['exitcode']??-1)!==0;
   $this->failures[$slot]=$failed?min(7,($this->failures[$slot]??0)+1):0;
   $this->next[$slot]=$now+agency_runtime_retry_delay($this->failures[$slot]);
   if(!$shutdown&&$failed)error_log('Agency worker '.$slot.' interrupted or failed; retry delayed');
  }
  if($shutdown)return;
  foreach($this->slots as $slot){
   if(isset($this->running[$slot])||$now<($this->next[$slot]??0)||!agency_runtime_capacity())continue;
   $p=proc_open([PHP_BINARY,__DIR__.'/../bin/agency-worker.php',$slot],[0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes);
   if(is_resource($p))$this->running[$slot]=['process'=>$p,'start'=>$now];else $this->next[$slot]=$now+10;
  }
 }
}
