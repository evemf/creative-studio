<?php
declare(strict_types=1);
// AI caption adaptation through the real Intelligence Engine with a simulated self-hosted transport:
// a valid adaptation is returned unsaved; an output with an invented price is never accepted.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/SocialCopy.php';

$db = test_db_fresh();
$tenant = test_tenant($db, 'Adaptación');
$db->exec('UPDATE ai_models SET enabled=0');
test_model($db, 'self_hosted', ['provider' => 'ollama', 'model' => 'local-copy', 'quality' => 4, 'priority' => 90]);
$config = ['generation_free_only' => true, 'ai_execution_policy' => 'free', 'ollama_role' => 'primary', 'ollama_url' => 'http://eveliax-ollama:11434',
    'ollama_owned_hardware_confirmed' => true, 'ollama_private_docker_confirmed' => true];
$reply = static fn(array $o) => fn() => ['status' => 200, 'headers' => [], 'body' => ['model' => 'local-copy', 'message' => ['role' => 'assistant', 'content' => json_encode($o, JSON_UNESCAPED_UNICODE)], 'done' => true, 'prompt_eval_count' => 50, 'eval_count' => 20,
    'choices' => [['message' => ['content' => json_encode($o, JSON_UNESCAPED_UNICODE)]]], 'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 20]]];
$source = 'Aquest dissabte fem tast de cafès de Colòmbia a la botiga. Places limitades a 12 persones. Reserva a https://exemple.cat';
$good = ['caption' => "Tast de cafès de Colòmbia aquest dissabte!\nNomés 12 places. Reserva amb l'enllaç del perfil. #cafè", 'changes' => 'Ganxo curt i enllaç al perfil.'];
$engine = new IntelligenceEngine($db, new CostEngine($db), $config, $reply($good));
$out = social_copy_adapt($db, $config, $tenant, 'instagram', $source, ['brand' => 'Cafè', 'context' => 'Torrefactors', 'language' => 'ca'], 'feed', $engine);
check($out['caption'] === $good['caption'] && $out['network'] === 'instagram' && $out['changes'] !== '', 'valid adaptation returned for review');
check((int)$db->query('SELECT COUNT(*) FROM publications')->fetchColumn() === 0, 'adaptation never saves a publication');
$engine = new IntelligenceEngine($db, new CostEngine($db), $config, $reply(['caption' => 'Tast dissabte! 12 places a 15 €.', 'changes' => 'x']));
try { social_copy_adapt($db, $config, $tenant, 'instagram', $source, [], 'feed', $engine); check(false, 'invented price rejected'); }
catch (RuntimeException) { check(true, 'invented price rejected'); }
try { social_copy_adapt($db, $config, $tenant, 'instagram', '   ', [], 'feed', $engine); check(false, 'empty caption refused'); }
catch (InvalidArgumentException) { check(true, 'empty caption refused'); }
echo 'Social copy adaptation OK ('.test_checks()." checks)\n";
