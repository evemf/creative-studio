<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/RuntimeHealth.php';
require_once __DIR__.'/../src/AgencyRuntimePool.php';
$lock = fopen('/state/locks/runtime-worker.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit(1);
$stop = false;
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    foreach ([SIGTERM, SIGINT] as $signal) pcntl_signal($signal, function () use (&$stop) { $stop = true; });
}
$campaignSlots=getenv('STUDIO_AGENCY_CAMPAIGN_WORKERS');$specialistSlots=getenv('STUDIO_AGENCY_SPECIALIST_WORKERS');
$pool=new AgencyRuntimePool(agency_runtime_slots($campaignSlots===false?2:(int)$campaignSlots,$specialistSlots===false?2:(int)$specialistSlots));
$jobs = ['publish'=>['publish.php'], 'worker'=>['worker.php','--seconds=10'],'library'=>['library-editorial.php'],'tagger'=>['resource-tagger.php'], 'metrics'=>['metrics.php'], 'billing'=>['billing.php','run-due']];
if($pool->enabled('campaign'))$jobs['worker'][]='--delegate-campaign';if($pool->enabled('specialist'))$jobs['worker'][]='--delegate-specialists';
$interval = ['worker'=>60,'library'=>120,'tagger'=>180,'publish'=>60,'metrics'=>300,'billing'=>86400];
$next = array_fill_keys(array_keys($jobs), 0);
$voiceProcess=null;$voiceStarted=0;$voiceNext=0;
$pollVoice=static function(bool $shutdown=false)use(&$voiceProcess,&$voiceStarted,&$voiceNext):void{
    if(!is_resource($voiceProcess))return;
    $s=proc_get_status($voiceProcess);
    if($s['running']&&($shutdown||time()-$voiceStarted>1620)){
        proc_terminate($voiceProcess);sleep(1);
        $s=proc_get_status($voiceProcess);
        if($s['running'])proc_terminate($voiceProcess,9);
    }elseif($s['running'])return;
    $exit=proc_close($voiceProcess);$voiceProcess=null;$voiceNext=time()+20;
    if(!$shutdown&&$exit!==0&&($s['exitcode']??-1)!==0)error_log('Runtime: voice acceptance worker interrupted or failed');
};
while (!$stop) {
    if (getenv('STUDIO_WORKER_ENABLED') !== '1') { $pool->poll(true);$pollVoice(true); runtime_health_mark('worker','disabled'); error_log('Runtime: worker desactivado (STUDIO_WORKER_ENABLED=0)'); sleep(60); continue; }
    $pool->poll();$pollVoice();
    if(!$stop&&!is_resource($voiceProcess)&&time()>=$voiceNext){
        $voiceProcess=proc_open([PHP_BINARY,__DIR__.'/voice-acceptance.php'],[0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$voicePipes);
        $voiceStarted=time();$voiceNext=time()+20;
    }
    foreach ($jobs as $name=>$args) {
        if ($stop || time() < $next[$name]) continue;
        $c = studio_config();
        if ($name==='publish' && empty($c['allow_publish'])) { runtime_health_mark('publisher','disabled'); $next[$name]=time()+$interval[$name]; continue; }
        if ( ($name==='metrics' && empty($c['allow_metrics'])) || ($name==='billing' && empty($c['runtime_billing_enabled']))) { $next[$name]=time()+$interval[$name]; continue; }
        // Do not admit a new batch under disk or memory pressure. Existing jobs are not deleted.
        if (in_array($name,['worker','library','tagger'],true)) {
            $free = disk_free_space('/state');
            $current = @file_get_contents('/sys/fs/cgroup/memory.current');
            $limit = @file_get_contents('/sys/fs/cgroup/memory.max');
            $memoryHigh = is_string($current) && is_string($limit)
                && ctype_digit(trim($current)) && ctype_digit(trim($limit))
                && (float)trim($limit) > 0
                && (float)trim($current) / (float)trim($limit) >= 0.85;
            $total = disk_total_space('/state');
            $meminfo = @file_get_contents('/proc/meminfo');
            // CPU saturation alone is not a reason to starve the queue: the worker
            // has a CPU quota and remote requests spend most of their time waiting.
            $hostMemoryLow = is_string($meminfo) && preg_match('/^MemAvailable:\s+(\d+)\s+kB/m', $meminfo, $match)
                && (float)$match[1] < 1024 * 1024;
            $diskLow = $free === false || $total === false || $total <= 0 || $free < 5 * 1024 * 1024 * 1024 || $free / $total < 0.05;
            if ($diskLow || $memoryHigh || $hostMemoryLow) {
                error_log('Runtime: worker aplazado: '.implode(', ',array_keys(array_filter(['disco insuficiente'=>$diskLow,'memoria del contenedor'=>$memoryHigh,'memoria del servidor'=>$hostMemoryLow]))));
                $next[$name] = time() + 60;
                continue;
            }
        }
        $next[$name]=time()+$interval[$name];
        $cmd = array_merge([PHP_BINARY, __DIR__.'/'.array_shift($args)], $args);
        $p = proc_open($cmd, [0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR], $pipes);
        if (!is_resource($p)) { error_log('Runtime: cannot start '.$name); continue; }
        $start=time();
        do { $pool->poll($stop);$pollVoice(); $s=proc_get_status($p); if (!$s['running']) break; if ($stop || time()-$start>900) { proc_terminate($p); sleep(2); $s=proc_get_status($p); if ($s['running']) proc_terminate($p,9); break; } sleep(1); } while (true);
        $exit=proc_close($p);
        if ($exit!==0 && ($s['exitcode']??-1)!==0) error_log('Runtime: '.$name.' failed');
    }
    if (!$stop) sleep(2);
}
$pool->poll(true);$pollVoice(true);
