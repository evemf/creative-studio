<?php
declare(strict_types=1);

/**
 * Subscriptions, invoices and usage rights. Provider-agnostic; only the built-in
 * sandbox provider exists (signed webhooks, no real money), together with an
 * explicitly configured bank-transfer mode reconciled manually by the operator.
 *
 * - Plans are immutable once used: a new price is a new plan code.
 * - Invoices are numbered without gaps per series; sandbox series never mix with live ones.
 * - Taxes come from configurable rates assigned to each client profile (no rate is assumed).
 * - Webhooks: HMAC-SHA256 over "timestamp.body", 5-minute tolerance, idempotent on event id.
 * - Unpaid invoices: past_due → after the grace period, unpaid (usage rights suspended).
 */

require_once __DIR__.'/WorkspaceScope.php';

final class BillingError extends RuntimeException {}
final class EntitlementExceeded extends RuntimeException {}

const BILLING_ENTITLEMENTS = [
    'campaigns_per_month' => 'Campañas al mes',
    'brands' => 'Marcas',
    'seats' => 'Usuarios',
    'storage_mb' => 'Almacenamiento (MB)',
];
const BILLING_SUBSCRIPTION_STATES = [
    'incomplete' => 'Pendiente del primer pago', 'active' => 'Activa', 'past_due' => 'Pago pendiente',
    'unpaid' => 'Suspendida por impago', 'canceled' => 'Cancelada',
];
const BILLING_WEBHOOK_TOLERANCE = 300;

/** Sandbox signature header for a webhook body. */
function billing_sandbox_sign(string $secret, string $body, int $timestamp): string {
    return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
}

function billing_verify_signature(string $secret, string $body, string $header, int $now): void {
    if (strlen($secret) < 32) throw new BillingError('Secreto de webhook no configurado');
    if (!preg_match('/^t=(\d{9,11}),v1=([a-f0-9]{64})$/D', $header, $m)) throw new BillingError('Firma ausente o mal formada');
    if (abs($now - (int)$m[1]) > BILLING_WEBHOOK_TOLERANCE) throw new BillingError('Firma caducada');
    if (!hash_equals(hash_hmac('sha256', $m[1].'.'.$body, $secret), $m[2])) throw new BillingError('Firma no válida');
}

/** Validate a canonical IBAN without retaining or logging it. */
function billing_iban_valid(string $iban):bool {
 $iban=strtoupper(preg_replace('/\s+/','',$iban));
 if(!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D',$iban))return false;
 if(str_starts_with($iban,'ES')&&strlen($iban)!==24)return false;
 $rot=substr($iban,4).substr($iban,0,4);$mod=0;
 foreach(str_split($rot) as $ch){$part=ctype_digit($ch)?$ch:(string)(ord($ch)-55);foreach(str_split($part) as $digit)$mod=($mod*10+(int)$digit)%97;}
 return $mod===1;
}
function billing_transfer_configured(array $config):bool {
 $issuer=$config['billing_issuer']??[];
 return !empty($config['billing_transfer_confirmed'])&&is_array($issuer)
  &&trim((string)($issuer['legal_name']??''))!==''&&trim((string)($issuer['tax_id']??''))!==''&&trim((string)($issuer['address']??''))!==''
  &&billing_iban_valid((string)($config['billing_transfer_iban']??''));
}
final class Billing {
    private string $mode;
    /** @var callable(): DateTimeImmutable */
    private $clock;

    public function __construct(private PDO $db, private array $config, ?callable $clock = null) {
        $this->mode = (string)($config['billing_mode'] ?? 'sandbox');
        if (!in_array($this->mode, ['sandbox','transfer'], true)) throw new BillingError('Modo de facturación no admitido');
        $this->clock = $clock ?? static fn() => new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function now(): DateTimeImmutable { return ($this->clock)(); }
    private function ts(DateTimeImmutable $d): string { return $d->format('Y-m-d H:i:s'); }

    // ------------------------------------------------------------ catalog

    public function setTaxRate(string $code, string $label, int $rateBp, string $legalNote, int $actor): void {
        if (!preg_match('/^[A-Z0-9_-]{2,30}$/D', $code) || $label === '' || mb_strlen($label) > 120 || $rateBp < 0 || $rateBp > 10000 || mb_strlen($legalNote) > 300) throw new InvalidArgumentException('Impuesto no válido');
        $this->db->prepare('INSERT INTO billing_tax_rates(code,label,rate_bp,legal_note) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE label=VALUES(label),rate_bp=VALUES(rate_bp),legal_note=VALUES(legal_note),active=1')
            ->execute([$code, $label, $rateBp, $legalNote]);
        audit($this->db, $actor, null, 'billing.tax_rate', $code, ['rate_bp' => $rateBp]);
    }

    /** @param array<string,?int> $entitlements null = unlimited */
    public function createPlan(string $code, string $name, string $currency, int $priceMicros, int $intervalMonths, array $entitlements, int $actor): int {
        if (!preg_match('/^[a-z0-9_-]{2,40}$/D', $code) || $name === '' || mb_strlen($name) > 120 || !preg_match('/^[A-Z]{3}$/D', $currency) || $priceMicros < 0 || !in_array($intervalMonths, [1, 12], true)) throw new InvalidArgumentException('Plan no válido');
        foreach ($entitlements as $k => $v) {
            if (!isset(BILLING_ENTITLEMENTS[$k]) || ($v !== null && (!is_int($v) || $v < 0))) throw new InvalidArgumentException('Derecho de uso no válido: '.$k);
        }
        $this->db->prepare('INSERT INTO billing_plans(code,name,currency,price_micros,interval_months,entitlements) VALUES(?,?,?,?,?,?)')
            ->execute([$code, $name, $currency, $priceMicros, $intervalMonths, json_encode($entitlements, JSON_THROW_ON_ERROR)]);
        $id = (int)$this->db->lastInsertId();
        audit($this->db, $actor, null, 'billing.plan_create', $code, ['price' => $priceMicros, 'currency' => $currency]);
        return $id;
    }

    public function setProfile(int $tenant, array $p, int $actor): void {
        $legal = trim((string)($p['legal_name'] ?? ''));
        $email = trim((string)($p['email'] ?? ''));
        $country = strtoupper(trim((string)($p['country'] ?? '')));
        $tax = (string)($p['tax_code'] ?? '');
        $taxId = trim((string)($p['tax_id'] ?? ''));
        $address = trim((string)($p['address'] ?? ''));
        if ($legal === '' || mb_strlen($legal) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[A-Z]{2}$/D', $country) || mb_strlen($taxId) > 40 || mb_strlen($address) > 400) throw new InvalidArgumentException('Datos de facturación no válidos');
        $s = $this->db->prepare('SELECT 1 FROM billing_tax_rates WHERE code=? AND active=1');
        $s->execute([$tax]);
        if (!$s->fetchColumn()) throw new InvalidArgumentException('Impuesto no configurado: la plataforma debe darlo de alta');
        $this->db->prepare('INSERT INTO billing_profiles(tenant_id,legal_name,tax_id,address,country,email,tax_code) VALUES(?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE legal_name=VALUES(legal_name),tax_id=VALUES(tax_id),address=VALUES(address),country=VALUES(country),email=VALUES(email),tax_code=VALUES(tax_code)')
            ->execute([$tenant, $legal, $taxId, $address, $country, $email, $tax]);
        audit($this->db, $actor, $tenant, 'billing.profile', 'tenant:'.$tenant, ['tax_code' => $tax]);
    }

    // ------------------------------------------------------------ subscriptions

    /** @return array{subscription:int,invoice:int} */
    public function subscribe(int $tenant, string $planCode, int $actor): array {
        $r = $this->tx(function () use ($tenant, $planCode) {
            $this->lockTenant($tenant);
            $s = $this->db->prepare("SELECT id FROM billing_subscriptions WHERE tenant_id=? AND provider=? AND status IN ('incomplete','active','past_due','unpaid')");
            $s->execute([$tenant,$this->mode]);
            if ($s->fetchColumn()) throw new InvalidArgumentException('El cliente ya tiene una suscripción: cámbiala o cancélala');
            $plan = $this->plan($planCode);
            if (!(int)$plan['active']) throw new InvalidArgumentException('Plan no disponible');
            $this->profile($tenant);
            $start = $this->now();
            $end = $start->modify('+'.(int)$plan['interval_months'].' months');
            $this->db->prepare("INSERT INTO billing_subscriptions(tenant_id,plan_id,status,current_period_start,current_period_end,provider) VALUES(?,?,'incomplete',?,?,?)")
                ->execute([$tenant, $plan['id'], $this->ts($start), $this->ts($end), $this->mode]);
            $sub = (int)$this->db->lastInsertId();
            $inv = $this->issue($tenant, $sub, $plan, $start, $end);
            return ['subscription' => $sub, 'invoice' => $inv];
        });
        audit($this->db, $actor, $tenant, 'billing.subscribe', 'subscription:'.$r['subscription'], ['plan' => $planCode]);
        return $r;
    }

    public function cancel(int $tenant, bool $atPeriodEnd, int $actor): void {
        $this->tx(function () use ($tenant, $atPeriodEnd) {
            $sub = $this->currentSubscription($tenant, true);
            if (!$sub) throw new InvalidArgumentException('No hay suscripción');
            if ($atPeriodEnd) $this->db->prepare('UPDATE billing_subscriptions SET cancel_at_period_end=1 WHERE id=?')->execute([$sub['id']]);
            else $this->db->prepare("UPDATE billing_subscriptions SET status='canceled',canceled_at=? WHERE id=?")->execute([$this->ts($this->now()), $sub['id']]);
        });
        audit($this->db, $actor, $tenant, 'billing.cancel', 'tenant:'.$tenant, ['at_period_end' => $atPeriodEnd]);
    }

    /**
     * Cron: renew subscriptions at period end, mark overdue invoices, apply dunning.
     * Idempotent: an invoice per (subscription, period_start) at most.
     */
    public function runDue(): array {
        $now = $this->now();
        $out = ['renewed' => 0, 'canceled' => 0, 'past_due' => 0, 'unpaid' => 0];
        $due = $this->db->prepare("SELECT id FROM billing_subscriptions WHERE status IN ('active','past_due') AND current_period_end<=? AND provider=?");
        $due->execute([$this->ts($now), $this->mode]);
        foreach ($due->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $this->tx(function () use ($id, $now, &$out) {
                $s = $this->db->prepare('SELECT * FROM billing_subscriptions WHERE id=? FOR UPDATE');
                $s->execute([$id]);
                $sub = $s->fetch();
                if (!$sub || !in_array($sub['status'], ['active', 'past_due'], true) || $sub['current_period_end'] > $this->ts($now)) return;
                if ((int)$sub['cancel_at_period_end']) {
                    $this->db->prepare("UPDATE billing_subscriptions SET status='canceled',canceled_at=? WHERE id=?")->execute([$sub['current_period_end'], $id]);
                    $out['canceled']++;
                    return;
                }
                $plan = $this->planById((int)$sub['plan_id']);
                $start = new DateTimeImmutable($sub['current_period_end'], new DateTimeZone('UTC'));
                $end = $start->modify('+'.(int)$plan['interval_months'].' months');
                $this->issue((int)$sub['tenant_id'], (int)$id, $plan, $start, $end);
                $this->db->prepare('UPDATE billing_subscriptions SET current_period_start=?,current_period_end=? WHERE id=?')->execute([$this->ts($start), $this->ts($end), $id]);
                $out['renewed']++;
            });
        }
        // Overdue open invoices put active subscriptions into past_due.
        $u = $this->db->prepare("UPDATE billing_subscriptions s JOIN billing_invoices i ON i.subscription_id=s.id
            SET s.status='past_due', s.past_due_since=COALESCE(s.past_due_since, i.due_at)
            WHERE s.status IN ('active','incomplete') AND i.status='open' AND i.due_at<=? AND s.provider=?");
        $u->execute([$this->ts($now), $this->mode]);
        $out['past_due'] = $u->rowCount();
        $grace = max(0, (int)($this->config['billing_grace_days'] ?? 7));
        $u = $this->db->prepare("UPDATE billing_subscriptions SET status='unpaid' WHERE status='past_due' AND past_due_since<=? AND provider=?");
        $u->execute([$this->ts($now->modify("-$grace days")), $this->mode]);
        $out['unpaid'] = $u->rowCount();
        if ($out['unpaid']) (new CostEngine($this->db))->notify(null, 'admin', 'warning', 'billing_unpaid', $out['unpaid'].' suscripción(es) suspendidas por impago.', null);
        return $out;
    }

    // ------------------------------------------------------------ payments and webhooks

    /**
     * Verified webhook entry point. Returns the processing result; a repeated event
     * returns 'duplicate' without side effects.
     */
    public function handleWebhook(string $body, string $signature): string {
        if ($this->mode !== 'sandbox') throw new BillingError('Webhook de pruebas deshabilitado');
        billing_verify_signature((string)($this->config['billing_webhook_secret'] ?? ''), $body, $signature, $this->now()->getTimestamp());
        $event = json_decode($body, true);
        if (!is_array($event) || !is_string($event['id'] ?? null) || !preg_match('/^[A-Za-z0-9_.:-]{6,190}$/D', $event['id'])
            || !is_string($event['type'] ?? null) || !is_array($event['data'] ?? null)) throw new BillingError('Evento no válido');
        // Event receipt and payment are a single transaction. An interrupted attempt
        // must never turn a retry into a false duplicate with no recorded payment.
        return $this->tx(function () use ($body,$event) {
            $hash=hash('sha256',$body);
            try {
                $this->db->prepare('INSERT INTO billing_webhook_events(provider,event_id,type,payload_sha256) VALUES(?,?,?,?)')
                    ->execute(['sandbox',$event['id'],substr($event['type'],0,60),$hash]);
                $eventRow=(int)$this->db->lastInsertId();
            } catch(PDOException $e) {
                if((int)($e->errorInfo[1]??0)!==1062)throw $e;
                $q=$this->db->prepare("SELECT id,payload_sha256,result FROM billing_webhook_events WHERE provider='sandbox' AND event_id=? FOR UPDATE");
                $q->execute([$event['id']]);$prior=$q->fetch();
                if(!$prior||!hash_equals($prior['payload_sha256'],$hash))throw new BillingError('Identificador de evento reutilizado con otro contenido');
                if($prior['result']!=='')return 'duplicate';
                // Recover a historical receipt written before atomic processing was introduced.
                $eventRow=(int)$prior['id'];
            }
            $d=$event['data'];
            $result=match($event['type']){
                'payment.succeeded','payment.failed'=>$this->applyPayment('sandbox',(string)($d['payment_ref']??''),(string)($d['invoice']??''),$d['amount_micros']??null,(string)($d['currency']??''),$event['type']==='payment.succeeded'),
                default=>'ignored',
            };
            $this->db->prepare('UPDATE billing_webhook_events SET result=? WHERE id=?')->execute([substr($result,0,300),$eventRow]);
            return $result;
        });
    }

    /** Idempotent on (provider, paymentRef). The invoice is paid only when amount and currency match exactly. */
    public function applyPayment(string $provider, string $paymentRef, string $invoiceNumber, mixed $amount, string $currency, bool $succeeded): string {
        if ($provider !== $this->mode) throw new BillingError('Proveedor incompatible con el modo de facturación');
        if (!preg_match('/^[A-Za-z0-9_.:-]{4,190}$/D', $paymentRef) || !is_int($amount) || $amount < 0 || !preg_match('/^[A-Z]{3}$/D', $currency)) throw new BillingError('Pago no válido');
        if (!preg_match('/^([A-Z0-9-]{2,20})-(\d{6,})$/D', $invoiceNumber, $m)) throw new BillingError('Factura no válida');
        return $this->tx(function () use ($provider, $paymentRef, $m, $amount, $currency, $succeeded) {
            $s = $this->db->prepare('SELECT * FROM billing_invoices WHERE series=? AND number=? FOR UPDATE');
            $s->execute([$m[1], (int)$m[2]]);
            $inv = $s->fetch();
            if (!$inv) return 'unknown_invoice';
            if (($provider === 'sandbox') !== str_starts_with($inv['series'], 'SBX-')) throw new BillingError('Serie incompatible con proveedor');
            $p = $this->db->prepare('SELECT id FROM billing_payments WHERE provider=? AND provider_ref=?');
            $p->execute([$provider, $paymentRef]);
            if ($p->fetchColumn()) return 'duplicate_payment';
            $this->db->prepare('INSERT INTO billing_payments(invoice_id,provider,provider_ref,amount_micros,currency,status) VALUES(?,?,?,?,?,?)')
                ->execute([$inv['id'], $provider, $paymentRef, $amount, $currency, $succeeded ? 'succeeded' : 'failed']);
            if (!$succeeded) {
                // A late failed attempt must not suspend an already paid or canceled invoice.
                if ($inv['status'] !== 'open') return 'invoice_not_open';
                if ($inv['subscription_id']) $this->db->prepare("UPDATE billing_subscriptions SET status='past_due',past_due_since=COALESCE(past_due_since,?) WHERE id=? AND status IN ('active','incomplete')")
                    ->execute([$this->ts($this->now()), $inv['subscription_id']]);
                return 'payment_failed';
            }
            if ($inv['status'] !== 'open') return 'invoice_not_open';
            if ($amount !== (int)$inv['total_micros'] || $currency !== $inv['currency']) return 'amount_mismatch';
            $this->db->prepare("UPDATE billing_invoices SET status='paid',paid_at=? WHERE id=?")->execute([$this->ts($this->now()), $inv['id']]);
            if ($inv['subscription_id']) {
                $open = $this->db->prepare("SELECT COUNT(*) FROM billing_invoices WHERE subscription_id=? AND status='open'");
                $open->execute([$inv['subscription_id']]);
                if (!(int)$open->fetchColumn()) {
                    $this->db->prepare("UPDATE billing_subscriptions SET status='active',past_due_since=NULL WHERE id=? AND status IN ('incomplete','past_due','unpaid')")->execute([$inv['subscription_id']]);
                }
            }
            return 'paid';
        });
    }

    // ------------------------------------------------------------ usage rights

    public function enforced(): bool { return (bool)($this->config['billing_enforce'] ?? false); }

    /** @return array<string,?int> empty when the client has no usable subscription */
    public function entitlements(int $tenant): array {
        $sub = $this->currentSubscription($tenant, false);
        if (!$sub || !in_array($sub['status'], ['active', 'past_due'], true)) return [];
        return json_decode((string)$this->planById((int)$sub['plan_id'])['entitlements'], true) ?: [];
    }

    /**
     * Counts one unit of a monthly entitlement. Must run inside the caller's transaction
     * together with the creation it guards. No-op while enforcement is off.
     */
    public function consume(int $tenant, string $key): void {
        if (!$this->enforced()) return;
        if (!isset(BILLING_ENTITLEMENTS[$key])) throw new InvalidArgumentException('Derecho de uso desconocido');
        $ent = $this->entitlements($tenant);
        if (!array_key_exists($key, $ent)) throw new EntitlementExceeded('Tu plan no incluye '.mb_strtolower(BILLING_ENTITLEMENTS[$key]).' o la suscripción no está activa');
        $period = $this->now()->format('Y-m');
        $this->db->prepare('INSERT INTO billing_usage(tenant_id,period,entitlement,used) VALUES(?,?,?,0) ON DUPLICATE KEY UPDATE used=used')->execute([$tenant, $period, $key]);
        if ($ent[$key] === null) {
            $this->db->prepare('UPDATE billing_usage SET used=used+1 WHERE tenant_id=? AND period=? AND entitlement=?')->execute([$tenant, $period, $key]);
            return;
        }
        $u = $this->db->prepare('UPDATE billing_usage SET used=used+1 WHERE tenant_id=? AND period=? AND entitlement=? AND used<?');
        $u->execute([$tenant, $period, $key, $ent[$key]]);
        if ($u->rowCount() !== 1) throw new EntitlementExceeded('Has alcanzado el límite de '.mb_strtolower(BILLING_ENTITLEMENTS[$key]).' de tu plan ('.$ent[$key].')');
    }

    /**
     * Checks a capacity entitlement (brands, seats) before creating one more unit.
     * Must run inside the caller's transaction, before the insert it guards: it locks
     * the client row so two concurrent creations cannot both pass the check.
     * A plan that does not list the entitlement does not cap it. No-op while enforcement is off.
     */
    public function assertCapacity(int $tenant, string $key): void {
        if (!$this->enforced()) return;
        $counts = [
            'brands' => 'SELECT COUNT(*) FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql(),
            'seats' => 'SELECT COUNT(*) FROM users WHERE tenant_id=? AND active=1 AND platform_admin=0',
        ];
        if (!isset($counts[$key])) throw new InvalidArgumentException('Derecho de uso sin capacidad');
        if (!$this->db->inTransaction()) throw new LogicException('assertCapacity needs the caller transaction');
        $this->lockTenant($tenant);
        $ent = $this->entitlements($tenant);
        if ($ent === []) throw new EntitlementExceeded('La suscripción no está activa: revisa Plan y facturación');
        if (!array_key_exists($key, $ent) || $ent[$key] === null) return;
        $s = $this->db->prepare($counts[$key]);
        $s->execute([$tenant]);
        if ((int)$s->fetchColumn() >= $ent[$key]) throw new EntitlementExceeded('Has alcanzado el límite de '.mb_strtolower(BILLING_ENTITLEMENTS[$key]).' de tu plan ('.$ent[$key].')');
    }

    /** @return array<string,int> current use of each entitlement (monthly counters for this month, live counts for capacity) */
    public function usage(int $tenant): array {
        $q = $this->db->prepare('SELECT entitlement, used FROM billing_usage WHERE tenant_id=? AND period=?');
        $q->execute([$tenant, $this->now()->format('Y-m')]);
        $out = array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR));
        $q = $this->db->prepare('SELECT COUNT(*) FROM brands WHERE tenant_id=? AND '.workspace_public_brand_sql()); $q->execute([$tenant]); $out['brands'] = (int)$q->fetchColumn();
        $q = $this->db->prepare('SELECT COUNT(*) FROM users WHERE tenant_id=? AND active=1 AND platform_admin=0'); $q->execute([$tenant]); $out['seats'] = (int)$q->fetchColumn();
        return $out;
    }

    // ------------------------------------------------------------ reads

    public function currentSubscription(int $tenant, bool $lock): ?array {
        $s = $this->db->prepare("SELECT s.*, p.code plan_code, p.name plan_name FROM billing_subscriptions s JOIN billing_plans p ON p.id=s.plan_id
            WHERE s.tenant_id=? AND s.provider=? AND s.status<>'canceled' ORDER BY s.id DESC LIMIT 1".($lock ? ' FOR UPDATE' : ''));
        $s->execute([$tenant,$this->mode]);
        return $s->fetch() ?: null;
    }

    public function invoice(int $tenant, int $id): ?array {
        $s = $this->db->prepare('SELECT * FROM billing_invoices WHERE id=? AND tenant_id=?');
        $s->execute([$id, $tenant]);
        return $s->fetch() ?: null;
    }

    public static function invoiceNumber(array $inv): string { return $inv['series'].'-'.str_pad((string)$inv['number'], 6, '0', STR_PAD_LEFT); }

    // ------------------------------------------------------------ internals

    private function issue(int $tenant, int $sub, array $plan, DateTimeImmutable $start, DateTimeImmutable $end): int {
        $ex = $this->db->prepare('SELECT id FROM billing_invoices WHERE subscription_id=? AND period_start=?');
        $ex->execute([$sub, $this->ts($start)]);
        if ($id = $ex->fetchColumn()) return (int)$id;
        if ($this->mode==='transfer'&&!billing_transfer_configured($this->config)) throw new BillingError('Configura y confirma el emisor y la cuenta de cobro antes de emitir facturas reales');
        $profile = $this->profile($tenant);
        $t = $this->db->prepare('SELECT * FROM billing_tax_rates WHERE code=?');
        $t->execute([$profile['tax_code']]);
        $tax = $t->fetch();
        if (!$tax) throw new BillingError('Impuesto del cliente no configurado');
        $subtotal = (int)$plan['price_micros'];
        $taxAmount = intdiv($subtotal * (int)$tax['rate_bp'] + 9_999, 10_000);
        $series = $this->series();
        $this->db->prepare('INSERT INTO billing_sequences(series,last_number) VALUES(?,0) ON DUPLICATE KEY UPDATE last_number=last_number')->execute([$series]);
        $q = $this->db->prepare('SELECT last_number FROM billing_sequences WHERE series=? FOR UPDATE');
        $q->execute([$series]);
        $number = (int)$q->fetchColumn() + 1;
        $this->db->prepare('UPDATE billing_sequences SET last_number=? WHERE series=?')->execute([$number, $series]);
        $lines = [['description' => $plan['name'].' ('.$start->format('d/m/Y').' – '.$end->format('d/m/Y').')', 'quantity' => 1, 'unit_micros' => $subtotal, 'amount_micros' => $subtotal]];
        $customer = ['legal_name' => $profile['legal_name'], 'tax_id' => $profile['tax_id'], 'address' => $profile['address'], 'country' => $profile['country'], 'email' => $profile['email'],
            'tax_label' => $tax['label'], 'tax_note' => $tax['legal_note'], 'issuer' => array_intersect_key((array)($this->config['billing_issuer']??[]),array_flip(['legal_name','tax_id','address']))];
        $due = $this->now()->modify('+'.max(0, (int)($this->config['billing_due_days'] ?? 7)).' days');
        $this->db->prepare('INSERT INTO billing_invoices(tenant_id,subscription_id,series,number,period_start,period_end,currency,subtotal_micros,tax_code,tax_rate_bp,tax_micros,total_micros,line_items,customer,issued_at,due_at,mode)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$tenant, $sub, $series, $number, $this->ts($start), $this->ts($end), $plan['currency'], $subtotal, $tax['code'], (int)$tax['rate_bp'], $taxAmount, $subtotal + $taxAmount,
                json_encode($lines, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), json_encode($customer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $this->ts($this->now()), $this->ts($due), $this->mode]);
        return (int)$this->db->lastInsertId();
    }

    private function series(): string {
        $prefix = (string)($this->config['billing_series_prefix'] ?? 'EVX');
        if ($prefix === 'SBX' || !preg_match('/^[A-Z0-9]{2,8}$/D', $prefix)) throw new BillingError('Prefijo de serie no válido');
        // Sandbox invoices never share numbering with real ones.
        return ($this->mode === 'sandbox' ? 'SBX' : $prefix).'-'.$this->now()->format('Y');
    }

    private function plan(string $code): array {
        $s = $this->db->prepare('SELECT * FROM billing_plans WHERE code=?');
        $s->execute([$code]);
        return $s->fetch() ?: throw new InvalidArgumentException('Plan inexistente');
    }

    private function planById(int $id): array {
        $s = $this->db->prepare('SELECT * FROM billing_plans WHERE id=?');
        $s->execute([$id]);
        return $s->fetch() ?: throw new BillingError('Plan inexistente');
    }

    private function profile(int $tenant): array {
        $s = $this->db->prepare('SELECT * FROM billing_profiles WHERE tenant_id=?');
        $s->execute([$tenant]);
        return $s->fetch() ?: throw new InvalidArgumentException('Faltan los datos de facturación del cliente');
    }

    private function lockTenant(int $tenant): void {
        $s = $this->db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');
        $s->execute([$tenant]);
        if (!$s->fetchColumn()) throw new InvalidArgumentException('Cliente inexistente');
    }

    private function tx(callable $fn): mixed {
        if ($this->db->inTransaction()) return $fn();
        for ($i = 0; ; $i++) {
            $this->db->beginTransaction();
            try { $r = $fn(); $this->db->commit(); return $r; }
            catch (Throwable $e) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                if (!($e instanceof PDOException) || !in_array((int)($e->errorInfo[1] ?? 0), [1213, 1205], true) || $i >= 4) throw $e;
                usleep(random_int(10000, 30000) * (1 << $i));
            }
        }
    }
}
