<?php
declare(strict_types=1);
/**
 * Billing (sandbox) from the command line.
 *   php bin/billing.php run-due                         renewals, overdue invoices, suspension for non-payment (cron, daily)
 *   php bin/billing.php simulate-payment <invoice> [ok|fail]
 *        Signs a sandbox webhook and sends it to the local handler (no money moves).
 */
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/Billing.php';
if (PHP_SAPI !== 'cli') exit(1);
$config = studio_config();
try {
    $b = new Billing(db(), $config);
    switch ($argv[1] ?? '') {
        case 'run-due':
            echo json_encode($b->runDue()), "\n";
            break;
        case 'simulate-payment':
            $number = (string)($argv[2] ?? '');
            if (!preg_match('/^([A-Z0-9-]{2,20})-(\d{6,})$/D', $number, $m)) throw new InvalidArgumentException('Número de factura no válido');
            $s = db()->prepare('SELECT total_micros,currency FROM billing_invoices WHERE series=? AND number=?');
            $s->execute([$m[1], (int)$m[2]]);
            $inv = $s->fetch() ?: throw new InvalidArgumentException('Factura inexistente');
            $ok = ($argv[3] ?? 'ok') === 'ok';
            $body = json_encode(['id' => 'evt_cli_'.bin2hex(random_bytes(8)), 'type' => $ok ? 'payment.succeeded' : 'payment.failed',
                'data' => ['invoice' => $number, 'payment_ref' => 'pay_cli_'.bin2hex(random_bytes(8)), 'amount_micros' => (int)$inv['total_micros'], 'currency' => $inv['currency']]]);
            echo $b->handleWebhook($body, billing_sandbox_sign((string)($config['billing_webhook_secret'] ?? ''), $body, time())), "\n";
            break;
        default:
            fwrite(STDERR, "Uso: php bin/billing.php run-due | simulate-payment <factura> [ok|fail]\n");
            exit(64);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: '.$e->getMessage()."\n");
    exit(1);
}
