<?php
declare(strict_types=1);
/**
 * Spend control from the command line (cron, SSH, emergencies).
 *   php bin/spend.php status                         grants, stops, operations in flight
 *   php bin/spend.php stop <provider|*> "<reason>"   emergency stop: suspends grants, blocks new spend
 *   php bin/spend.php cancel                         cancels at the provider the jobs already sent (RunPod)
 *   php bin/spend.php resume <provider|*>            lifts the stop (grants stay suspended until re-approved)
 *   php bin/spend.php reconcile <provider> <file.csv> [invoice|usage_export|manual]
 *       CSV lines: external_ref,remote_ref,amount,currency,YYYY-MM-DD
 *   php bin/spend.php expire                         marks expired grants
 *   php bin/spend.php account [provider] [currency]  lifetime ceiling, committed, remaining, verification
 *   php bin/spend.php runpod-verify --autoreload-off  reads the real RunPod balance (read-only API) and records it
 */
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/SpendGuard.php';
if (PHP_SAPI !== 'cli') exit(1);
$db = db();
$g = new SpendGuard($db);
$cli = ['id' => 0, 'platform_admin' => true, 'tenant' => 0, 'role' => 'owner'];
$cmd = $argv[1] ?? 'status';
try {
    switch ($cmd) {
        case 'status':
            foreach ($db->query('SELECT provider,reason FROM spend_switches WHERE stopped=1') as $s) echo "PARADA {$s['provider']}: {$s['reason']}\n";
            foreach ($db->query("SELECT id,payer,tenant_id,provider,model,operation,currency,max_total_micros,spent_micros,reserved_micros,status,expires_at FROM spend_grants WHERE status IN ('pending','approved','suspended') ORDER BY id") as $r) {
                printf("#%d %-9s %-9s %s/%s/%s cliente=%d gastado=%s reservado=%s máximo=%s caduca=%s\n", $r['id'], $r['status'], $r['payer'], $r['provider'], $r['model'], $r['operation'],
                    $r['tenant_id'], money((int)$r['spent_micros'], $r['currency']), money((int)$r['reserved_micros'], $r['currency']), money((int)$r['max_total_micros'], $r['currency']), $r['expires_at']);
            }
            foreach ($db->query("SELECT id,provider,status,remote_ref,max_micros FROM spend_operations WHERE status IN ('reserved','submitted','uncertain') ORDER BY id") as $o) {
                printf("op %d %s %s %s máx=%s\n", $o['id'], $o['provider'], $o['status'], $o['remote_ref'] ?? '-', money((int)$o['max_micros']));
            }
            break;
        case 'account':
            $u = $g->accountUsage((string)($argv[2] ?? 'runpod'), (string)($argv[3] ?? 'USD'));
            $c = (string)($argv[3] ?? 'USD');
            if ($u['cap'] === null) { echo "Sin techo acumulado configurado.\n"; break; }
            printf("techo=%s comprometido=%s (reservado=%s gastado=%s cargos sin asociar=%s) disponible=%s saldo estimado=%s verificado=%s %s\n", money($u['cap'], $c), money($u['committed'], $c),
                money($u['reserved'], $c), money($u['spent'], $c), money($u['unmatched_charges'], $c), money((int)$u['remaining'], $c),
                $u['balance_after_verification'] === null ? '—' : money($u['balance_after_verification'], $c), $u['verified'] ? 'sí' : 'NO', $u['verified_at'] ?? '');
            break;
        case 'runpod-verify':
            if (!in_array('--autoreload-off', $argv, true)) throw new InvalidArgumentException('Confirma con --autoreload-off que la recarga automática está desactivada en RunPod');
            $snap = (new RunPod(service_key($db, studio_config(), 'runpod')))->accountSnapshot();
            if ($snap['spend_per_hour_micros'] > 0) echo 'AVISO: RunPod informa gasto activo de '.money($snap['spend_per_hour_micros'], 'USD')."/h (workers o pods encendidos).\n";
            $g->verifyAccount('runpod', 'USD', $snap['balance_micros'], true, 'provider_api', 'API GraphQL myself.clientBalance', $cli);
            echo 'Saldo verificado: '.money($snap['balance_micros'], 'USD').". Vigencia: ".SPEND_ACCOUNT_VERIFY_MAX_HOURS." h.\n";
            break;
        case 'stop':
            $ops = $g->stop((string)($argv[2] ?? '*'), $cli, (string)($argv[3] ?? 'Parada desde CLI'));
            echo 'Parada activa. Trabajos enviados: '.count($ops).". Ejecuta 'php bin/spend.php cancel' para cancelarlos en el proveedor.\n";
            break;
        case 'cancel':
            $rows = $db->query("SELECT o.id, j.remote_id, m.endpoint_ref FROM spend_operations o JOIN voice_jobs j ON j.spend_operation_id=o.id JOIN ai_models m ON m.id=j.model_id WHERE o.status='submitted' AND o.provider='runpod'")->fetchAll();
            if ($rows) {
                $rp = new RunPod(service_key($db, studio_config(), 'runpod'));
                foreach ($rows as $r) { $rp->cancel((string)$r['endpoint_ref'], (string)$r['remote_id']); echo "RunPod cancelado: {$r['remote_id']} (op {$r['id']})\n"; }
            }
            $other = (int)$db->query("SELECT COUNT(*) FROM spend_operations WHERE status='submitted' AND provider<>'runpod'")->fetchColumn();
            if ($other) echo "$other trabajo(s) de otros proveedores siguen enviados: cancélalos desde su panel (no hay cancelación automática verificada).\n";
            echo "El cron del worker liquidará los cancelados con el tiempo real que informe el proveedor.\n";
            break;
        case 'resume':
            $g->resume((string)($argv[2] ?? ''), $cli);
            echo "Parada levantada. Vuelve a aprobar las autorizaciones suspendidas en spend.php.\n";
            break;
        case 'reconcile':
            [$provider, $file, $source] = [(string)($argv[2] ?? ''), (string)($argv[3] ?? ''), (string)($argv[4] ?? 'invoice')];
            if (!is_file($file)) throw new InvalidArgumentException('Archivo no encontrado');
            $rows = [];
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $f = array_map('trim', str_getcsv($line));
                if (count($f) !== 5) throw new InvalidArgumentException('Línea no válida: '.$line);
                $rows[] = ['external_ref' => $f[0], 'remote_ref' => $f[1], 'amount_micros' => money_parse($f[2]), 'currency' => strtoupper($f[3]), 'occurred_at' => $f[4]];
            }
            echo 'Nuevos cargos: '.$g->importCharges($provider, $rows, $source, 0)."\n";
            $r = $g->reconcile($provider, 0);
            printf("Conciliados %d · ajustados %d · inciertos resueltos %d · sin explicar %d · enviados sin cargo %d\n", $r['matched'], count($r['adjusted']), count($r['resolved_uncertain']), count($r['unexplained']), count($r['pending_without_charge']));
            if ($r['unexplained']) echo "ATENCIÓN: autorizaciones de $provider suspendidas hasta explicar los cargos en spend.php.\n";
            exit($r['unexplained'] ? 2 : 0);
        case 'expire':
            echo 'Caducadas: '.$g->expireGrants()."\n";
            break;
        default:
            fwrite(STDERR, "Uso: php bin/spend.php status|stop|cancel|resume|reconcile|expire\n");
            exit(64);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: '.$e->getMessage()."\n");
    exit(1);
}
