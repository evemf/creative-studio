<?php
declare(strict_types=1);
/**
 * Custom Ollama models from the command line (run inside the Studio container on Contabo).
 *   php bin/custom-models.php list [tenant]
 *   php bin/custom-models.php build <tenant> <id>
 *   php bin/custom-models.php evaluate <tenant> <id> [run-as-tenant]
 *   php bin/custom-models.php modelfile <tenant> <version-id>
 *   php bin/custom-models.php retire <tenant> <id>
 *   php bin/custom-models.php sync        compare active versions with the models present in Ollama
 * tenant 0 = platform models. Nothing here calls a paid service.
 */
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/CustomModels.php';
if (PHP_SAPI !== 'cli') exit(1);
$db = db(); $config = studio_config();
$a = array_slice($argv, 1);
try {
    switch ($a[0] ?? 'list') {
        case 'list':
            $s = $db->prepare('SELECT m.*, v.ollama_name FROM custom_models m LEFT JOIN custom_model_versions v ON v.id=m.active_version_id'.(isset($a[1]) ? ' WHERE m.tenant_id=?' : '').' ORDER BY m.tenant_id, m.slug');
            $s->execute(isset($a[1]) ? [(int)$a[1]] : []);
            foreach ($s->fetchAll() as $m) printf("#%d t%d %-24s %-9s %-12s %s\n", $m['id'], $m['tenant_id'], $m['slug'], $m['status'], $m['method'], $m['ollama_name'] ?? '-');
            break;
        case 'build':
            $r = custom_model_build($db, $config, (int)$a[1], 0, (int)$a[2]);
            echo $r['unchanged'] ? "Sin cambios ({$r['ollama_name']})\n" : "Creado {$r['ollama_name']}\n";
            break;
        case 'evaluate':
            foreach (custom_model_evaluate($db, $config, (int)$a[1], 0, (int)$a[2], null, (int)($a[3] ?? 0)) as $r)
                printf("caso %d %s %d ms %s\n", $r['case'], $r['passed'] ? 'OK  ' : 'FALLA', $r['latency_ms'], json_encode($r['checks'], JSON_UNESCAPED_UNICODE));
            break;
        case 'modelfile':
            $s = $db->prepare('SELECT modelfile FROM custom_model_versions WHERE id=? AND tenant_id=?'); $s->execute([(int)$a[2], (int)$a[1]]);
            echo $s->fetchColumn() ?: throw new InvalidArgumentException('Versión no encontrada');
            break;
        case 'retire':
            $left = custom_model_retire($db, $config, (int)$a[1], 0, (int)$a[2]);
            echo $left ? 'Retirado; quedan en Ollama: '.implode(', ', $left)."\n" : "Retirado\n";
            break;
        case 'sync':
            $tags = OllamaAdmin::fromConfig($config)->tags();
            foreach ($db->query("SELECT v.ollama_name, v.status FROM custom_model_versions v WHERE v.status IN ('active','superseded')") as $v)
                echo (isset($tags[$v['ollama_name']]) ? 'OK      ' : 'FALTA   ').$v['ollama_name'].' ('.$v['status'].")\n";
            break;
        default:
            fwrite(STDERR, "Uso: php bin/custom-models.php list|build|evaluate|modelfile|retire|sync\n"); exit(2);
    }
} catch (InvalidArgumentException | RuntimeException $e) { fwrite(STDERR, $e->getMessage()."\n"); exit(1); }
