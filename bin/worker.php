<?php
declare(strict_types=1);
/**
 * Background worker. Designed for cron (every minute) on shared hosting:
 *   php bin/worker.php                    one pass of every queue (legacy behaviour)
 *   php bin/worker.php --seconds=55       keep processing campaign tasks for up to 55 s
 *   php bin/worker.php --max-tasks=20     stop after 20 campaign tasks
 * Several processes may run at once: tasks are claimed atomically with leases,
 * and tasks of a crashed process are recovered when their lease expires.
 */
require __DIR__.'/../src/core.php';
require __DIR__.'/../src/Worker.php';
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../src/Team.php';
require_once __DIR__.'/../src/SocialIntelligence.php';
require_once __DIR__.'/../src/MediaGeneration.php';
require_once __DIR__.'/../src/VideoDirector.php';
require_once __DIR__.'/../src/Runway.php';
require_once __DIR__.'/../src/ImageEngine.php';
require_once __DIR__.'/../src/CampaignImages.php';
require_once __DIR__.'/../src/DirectProduction.php';
require_once __DIR__.'/../src/KnowledgeBase.php';
require_once __DIR__.'/../src/AgentRuntime.php';
require_once __DIR__.'/../src/Podcast.php';
require_once __DIR__.'/../src/Presentation.php';
require_once __DIR__.'/../src/VoiceFinetune.php';
require_once __DIR__.'/../src/ReelVoice.php';
require_once __DIR__.'/../src/VoicePreview.php';
require_once __DIR__.'/../src/AutoProposals.php';
require_once __DIR__.'/../src/ViralProjects.php';

$opt = getopt('', ['seconds:', 'max-tasks:', 'quiet', 'images-only', 'campaign-media', 'proposals', 'identity', 'viral', 'library', 'allow-local-worker','delegate-campaign','delegate-specialists']);
// A development shell can opt into a single bounded image queue, never the full worker by accident.
if (getenv('STUDIO_DEVELOPMENT_LIGHT') === '1' && !isset($opt['images-only']) && !isset($opt['campaign-media']) && !isset($opt['proposals']) && !isset($opt['identity']) && !isset($opt['viral']) && !isset($opt['library']) && !isset($opt['allow-local-worker'])) {
    fwrite(STDERR, "Worker general bloqueado en desarrollo ligero. Usa --images-only o ejecuta el worker en producción.\n");
    exit(2);
}
$seconds = max(0, min(3600, (int)($opt['seconds'] ?? 0)));
$maxTasks = max(1, min(1000, (int)($opt['max-tasks'] ?? ($seconds ? 1000 : 1))));
$stop = false;
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    foreach ([SIGTERM, SIGINT] as $sig) pcntl_signal($sig, function () use (&$stop) { $stop = true; });
}
$db = db();
$config = studio_config();
if(isset($opt['viral'])){echo 'Radar viral: '.viral_tick($db,$config)." etapa procesada\n";exit(0);}
// Library agent only: pixel analysis, free vision cataloguing, derived cut-outs and editorial proposals.
if(isset($opt['library'])){require_once __DIR__.'/../src/LibraryAgent.php';echo json_encode(library_agent_tick($db,$config,3,6),JSON_THROW_ON_ERROR)."\n";exit(0);}
// Explicit bounded development pass, no publishing, billing or paid GPU queues.
if(isset($opt['campaign-media'])){
    require_once __DIR__.'/../src/RuntimeHealth.php';
    runtime_health_mark('worker','started');
    campaign_images_tick($db,$config,4);
    $done=image_jobs_work($db,$config,1,null,null,true);
    media_generation_work($db,$config,true);
    runtime_health_mark('worker','finished');
    echo "Ciclo de medios de campaña completado; imágenes procesadas: $done\n";
    exit(0);
}
// Isolated proposal production: existing provider policies and budgets remain authoritative.
if(isset($opt['proposals'])){
    require_once __DIR__.'/../src/RuntimeHealth.php';
    runtime_health_mark('worker','started');
    try{
        require_once __DIR__.'/../src/GroqFreeTier.php';groq_free_tier_refresh($db,$config);
        $batches=auto_proposals_tick($db,$config,true);
        $items=production_tick($db,$config,null,2,true);
        $images=image_jobs_work($db,$config,1,null,null,false,true);
        media_generation_work($db,$config,false,true);
        $videos=neural_work($db,$config,null,1,true);
        $admitted=auto_catalogue_admission_tick($db,$config);
        echo "Propuestas: $batches lotes, $items avances, $images imágenes, $videos vídeos neuronales, $admitted recursos validados\n";
    }finally{runtime_health_mark('worker','finished');}
    exit(0);
}
if(isset($opt['identity'])){
    require_once __DIR__.'/../src/RuntimeHealth.php';
    runtime_health_mark('worker','started');
    try{ $v=neural_work($db,$config,null,1,false,true);$p=podcast_tick($db,$config,1);echo "Identidad: $v vídeos procesados, $p pódcasts terminados\n"; }
    finally{runtime_health_mark('worker','finished');}
    exit(0);
}
// Isolated image queue: no social collection, publishing, voice or other providers.
if (isset($opt['images-only'])) {
    $deadline = microtime(true) + $seconds;
    $done = 0;
    do {
        $count = image_jobs_work($db, $config, 1);
        $done += $count;
        if (!$count && $seconds > 0) usleep(500000);
    } while (!$stop && $done < $maxTasks && microtime(true) < $deadline);
    if (!isset($opt['quiet'])) echo "Operaciones de imagen procesadas: $done\n";
    exit(0);
}
require_once __DIR__."/../src/ContentSeries.php";
require_once __DIR__."/../src/RuntimeHealth.php";
runtime_health_mark("worker","started");
try { ContentSeries::tick($db,$config); } catch (Throwable $e) { error_log("series: ".$e->getMessage()); }
require_once __DIR__."/../src/SeasonalCampaigns.php";
require_once __DIR__."/../src/Trivia.php";
try { seasonal_tick($db,$config); } catch (Throwable $e) { error_log("seasonal: ".get_class($e)); }
// Continuous public-source trivia discovery: one language and kind per run, throttled per language.
try { trivia_tick($db,$config); } catch (Throwable $e) { error_log('trivia: '.get_class($e)); }
// Read-only RunPod balance refresh: recargas manuales do not change grants or budgets.
// Read-only and free of charge, so it also runs in free-only mode: grants need a recent balance.
try { if (($key=service_key($db,$config,'runpod'))!=='') (new SpendGuard($db))->refreshRunPodBalance(static fn()=>(new RunPod($key))->accountSnapshot()); }
catch (Throwable $e) { error_log('RunPod balance refresh unavailable'); }
// Free text engine: confirm (at most daily) that the Groq key is still on the free plan, or block it.
try { require_once __DIR__.'/../src/GroqFreeTier.php'; $g=groq_free_tier_refresh($db,$config); if(!in_array($g['state'],['skipped','unconfirmed','no_key'],true))error_log('groq free tier: '.$g['state']); }
catch (Throwable $e) { error_log('groq free tier check failed: '.get_class($e)); }
// Housekeeping: reservations left by crashed processes and expired cache.
try { (new CostEngine($db))->releaseStale(30); $sg=new SpendGuard($db);$sg->expireGrants();$sg->renewBudgets(); (new CostEngine($db))->expirePendingGpuAuthorizations(); $db->exec('DELETE FROM ai_cache WHERE expires_at < UTC_TIMESTAMP() LIMIT 500'); }
catch (Throwable $e) { error_log('worker housekeeping: '.$e->getMessage()); }
// Replenish and advance proposal orders before unrelated queues can delay them.
foreach ([fn() => voice_preview_tick($db), fn() => auto_proposals_tick($db,$config), fn() => production_tick($db,$config,null,2,true), fn() => team_work($db), fn() => voice_work($db, $config), fn() => voice_finetune_work($db, $config), fn() => reel_voice_tick($db), fn() => social_collect($db, $config), fn() => media_generation_work($db, $config), fn() => director_continuity_tick($db,$config), fn() => runway_work($db, $config), fn() => campaign_images_tick($db,$config), fn() => image_jobs_work($db, $config, 4), fn() => audio_work($db, $config), fn() => neural_work($db, $config), fn() => production_tick($db, $config), fn() => auto_catalogue_admission_tick($db,$config), fn() => production_catalogue_recompose($db,$config,3), fn() => (require_once __DIR__.'/../src/LibraryAgent.php') && library_agent_tick($db,$config,1,2), fn() => knowledge_sync_signals($db), fn() => knowledge_index_tick($db, $config), fn() => isset($opt['delegate-specialists'])?0:agent_runs_tick($db, $config), fn() => podcast_tick($db, $config), fn() => presentation_tick($db, $config), fn() => viral_tick($db,$config)] as $step) {
    try { $step(); } catch (Throwable $e) { error_log('worker: '.$e->getMessage()); }
}
$deadline = microtime(true) + $seconds;
$done = 0;
if(isset($opt['delegate-campaign'])){runtime_health_mark("worker","finished");exit(0);}
$o = orchestrator($db, $config);
do {
    try {
        image_jobs_work($db, $config, 1);
        orch_reconcile($db, $o);
        $id = $o->tick();
    } catch (Throwable $e) { error_log('worker orchestrator: '.$e->getMessage()); $id = null; }
    if ($id !== null) { $done++; continue; }
    if ($seconds === 0) break;
    usleep(500000);
} while (!$stop && $done < $maxTasks && microtime(true) < $deadline);
if (!isset($opt['quiet'])) echo "Tareas de campaña procesadas: $done\n";

runtime_health_mark("worker","finished");
