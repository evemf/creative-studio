<?php
declare(strict_types=1);

/**
 * SpendGuard: the single gate for any request that a provider can bill.
 *
 * Rules (from the platform's economic policy):
 *  - Nothing billable runs without an approved grant: explicit, scoped to
 *    payer / tenant / provider / model / operation, with a maximum amount and an
 *    expiry date, approved after seeing an itemised quote.
 *  - A provider-side prepaid balance without auto-recharge or hard limit must
 *    be evidenced. RunPod separates the approved spending envelope from the
 *    replenishable balance: each request still needs sufficient verified funds.
 *  - Every request reserves its full quoted maximum (never the average estimate).
 *  - Idempotency key per request: a request that was submitted, or whose outcome is
 *    uncertain, is never sent again automatically.
 *  - Emergency stop per provider; reconciliation with invoice/usage exports.
 *
 * SpendGuard does not touch CostEngine budgets: CostEngine keeps per-client and
 * global budgets and client approvals; SpendGuard is the operator's authorization
 * against provider ceilings. Billable routes need both when they bill a client.
 */

// Installation-wide policy. Missing or invalid configuration is fail-closed.
function studio_free_only(?array $config = null): bool {
    if ($config === null) $config = function_exists('studio_setting') ? ['generation_free_only'=>studio_setting('generation_free_only', true)] : [];
    return ($config['generation_free_only'] ?? true) !== false;
}
function studio_require_paid_enabled(): void {
    if (studio_free_only()) throw new SpendBlocked('Generación de pago bloqueada: modo gratuito activo.');
}

final class SpendBlocked extends RuntimeException {}
final class SpendDoNotResubmit extends RuntimeException {}
final class SpendQuoteUnavailable extends RuntimeException {}

/** Outcome of a remote call is unknown (timeout, connection reset, 5xx): may have been billed. */
final class RemoteOutcomeUncertain extends RuntimeException {}

const SPEND_CEILING_BASES = [
    'prepaid_no_autoreload' => 'Saldo prepago sin recarga automática',
    'provider_hard_limit'   => 'Límite duro aplicado por el proveedor',
];
const SPEND_PROFILE_MAX_AGE_DAYS = 45;
const SPEND_ATTESTATION_MAX_AGE_DAYS = 30;
const SPEND_GRANT_MAX_DAYS = 90;
/** Share of an authorization or monthly budget that triggers a single warning. */
const SPEND_WARN_RATIO = 0.8;
/** Providers that may never be used without an account-wide cumulative ceiling. */
const SPEND_ACCOUNT_CAP_REQUIRED = ['runpod'];
const SPEND_ACCOUNT_VERIFY_MAX_HOURS = 24;
const SPEND_PROFILE_KEYS = [
    'currency', 'unit', 'micros_per_munit', 'startup_max_seconds', 'idle_seconds',
    'overhead_micros_per_second', 'provider_retries', 'storage_micros_per_request',
    'transfer_micros_per_request', 'tax_rate_bp', 'max_units',
];
/** Free LLM routes are usable only with one of these account protections attested. */
const FREE_QUOTA_ATTESTATIONS = [
    'no_payment_method'     => 'Cuenta sin método de pago',
    'prepaid_no_autoreload' => 'Saldo prepago sin recarga automática',
    'provider_hard_limit'   => 'Límite duro aplicado por el proveedor',
];
const FREE_QUOTA_ATTESTATION_MAX_AGE_DAYS = 90;

final class SpendTicket {
    public function __construct(
        public readonly int $id,
        public readonly int $grantId,
        public readonly int $tenantId,
        public readonly string $provider,
        public readonly string $model,
        public readonly string $operation,
        public readonly int $maxMicros,
        public readonly array $quote,
    ) {}

    /** Seconds the provider must be told as hard execution timeout (per-second routes). */
    public function executionTimeoutSeconds(): ?int {
        return isset($this->quote['execution_timeout_seconds']) ? (int)$this->quote['execution_timeout_seconds'] : null;
    }
}

/** Pure: validate a price profile. Throws SpendQuoteUnavailable when anything is missing. */
function spend_profile_validate(array $p): array {
    foreach (SPEND_PROFILE_KEYS as $k) {
        if (!array_key_exists($k, $p)) throw new SpendQuoteUnavailable("Perfil de precios incompleto: falta $k");
    }
    if (!is_string($p['currency']) || !preg_match('/^[A-Z]{3}$/D', $p['currency'])) throw new SpendQuoteUnavailable('Moneda no válida');
    if (!in_array($p['unit'], ['second', 'character', 'output_second', 'token', 'image', 'request'], true)) throw new SpendQuoteUnavailable('Unidad no válida');
    foreach (array_diff(SPEND_PROFILE_KEYS, ['currency', 'unit']) as $k) {
        if (!is_int($p[$k]) || $p[$k] < 0) throw new SpendQuoteUnavailable("Valor no válido en $k");
    }
    if ($p['tax_rate_bp'] > 10000) throw new SpendQuoteUnavailable('Impuesto no válido');
    if ($p['max_units'] < 1) throw new SpendQuoteUnavailable('max_units debe ser al menos 1');
    if ($p['unit'] === 'second' && $p['overhead_micros_per_second'] < 1) {
        throw new SpendQuoteUnavailable('Las rutas por segundo necesitan precio de arranque e inactividad');
    }
    return $p;
}

/**
 * Pure: itemised maximum for one request. Every component is a maximum, not an average.
 * For per-second routes the billable units are the execution timeout sent to the provider.
 */
function spend_quote_build(string $provider, string $model, string $operation, array $profile, int $units, string $verifiedAt, string $sourceUrl): array {
    $p = spend_profile_validate($profile);
    if ($units < 1) throw new SpendQuoteUnavailable('Cantidad no válida');
    if ($units > $p['max_units']) throw new SpendQuoteUnavailable('La solicitud supera el máximo de unidades autorizable ('.$p['max_units'].' '.$p['unit'].')');
    $usage = intdiv($units * $p['micros_per_munit'] + 999_999, 1_000_000);
    $startup = $p['startup_max_seconds'] * $p['overhead_micros_per_second'];
    $idle = $p['idle_seconds'] * $p['overhead_micros_per_second'];
    $attempt = $usage + $startup + $idle + $p['storage_micros_per_request'] + $p['transfer_micros_per_request'];
    $retries = $p['provider_retries'] * $attempt;
    $subtotal = $attempt + $retries;
    $tax = intdiv($subtotal * $p['tax_rate_bp'] + 9_999, 10_000);
    $q = [
        'provider' => $provider, 'model' => $model, 'operation' => $operation,
        'currency' => $p['currency'], 'unit' => $p['unit'], 'units' => $units,
        'components' => [
            'usage' => $usage, 'startup' => $startup, 'idle' => $idle,
            'storage' => $p['storage_micros_per_request'], 'transfer' => $p['transfer_micros_per_request'],
            'retries' => $retries, 'cancellation' => 0,
        ],
        'duration_seconds' => $p['unit'] === 'second' ? $units + $p['startup_max_seconds'] + $p['idle_seconds'] : null,
        'subtotal' => $subtotal, 'tax_rate_bp' => $p['tax_rate_bp'], 'tax' => $tax, 'max_total' => $subtotal + $tax,
        'profile_verified_at' => $verifiedAt, 'source_url' => $sourceUrl,
        'notes' => [
            'cancellation' => 'Cancelar no añade coste: el tiempo facturable ya está limitado por el máximo de ejecución.',
            'retries' => 'La plataforma nunca reenvía automáticamente; el componente cubre los reintentos internos del proveedor declarados en el perfil.',
        ],
    ];
    if ($p['unit'] === 'second') $q['execution_timeout_seconds'] = $units;
    return $q;
}

function spend_quote_hash(array $quote): string {
    $q = $quote;
    ksort($q);
    return hash('sha256', json_encode($q, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}

/** Human readable lines of a quote (no JSON in the interface). */
function spend_quote_lines(array $q): array {
    // Four decimals, rounded up: a displayed maximum is never below the real one.
    $f = static fn(int $m) => number_format(intdiv($m + 99, 100) / 10_000, 4, ',', '.').' '.$q['currency'];
    $labels = ['usage' => 'Uso ('.$q['units'].' '.$q['unit'].')', 'startup' => 'Arranque máximo', 'idle' => 'Inactividad tras el trabajo',
        'storage' => 'Almacenamiento', 'transfer' => 'Transferencia', 'retries' => 'Reintentos internos del proveedor', 'cancellation' => 'Cancelación'];
    $out = [];
    foreach ($labels as $k => $label) $out[] = [$label, $f((int)$q['components'][$k])];
    $out[] = ['Subtotal', $f((int)$q['subtotal'])];
    $out[] = ['Impuestos ('.number_format($q['tax_rate_bp'] / 100, 2, ',', '.').' %)', $f((int)$q['tax'])];
    $out[] = ['Máximo efectivo por solicitud', $f((int)$q['max_total'])];
    if ($q['duration_seconds'] !== null) $out[] = ['Duración máxima facturable', $q['duration_seconds'].' s'];
    return $out;
}

final class SpendGuard {
    public function __construct(private PDO $db) {}

    // ---------------------------------------------------------------- price profiles

    public function setProfile(string $provider, string $model, string $operation, array $profile, string $sourceUrl, string $verifiedAt, int $actor): void {
        $this->scope($provider, $model, $operation, false);
        spend_profile_validate($profile);
        if (!preg_match('~^https://[^\s]{4,490}$~D', $sourceUrl)) throw new InvalidArgumentException('Indica la URL https de la tarifa oficial');
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $verifiedAt, new DateTimeZone('UTC'));
        if (!$d || $d > new DateTimeImmutable('now', new DateTimeZone('UTC'))) throw new InvalidArgumentException('Fecha de verificación no válida');
        $this->db->prepare('INSERT INTO spend_price_profiles(provider,model,operation,profile,source_url,verified_at,verified_by) VALUES(?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE profile=VALUES(profile),source_url=VALUES(source_url),verified_at=VALUES(verified_at),verified_by=VALUES(verified_by)')
            ->execute([$provider, $model, $operation, json_encode($profile, JSON_THROW_ON_ERROR), $sourceUrl, $verifiedAt, $actor]);
        // Keep the catalogue estimate in sync with the verified rate, not an old manual value.
        if($provider==='runpod'&&$profile['currency']==='USD'&&$profile['unit']==='second'){
            $this->db->prepare("UPDATE ai_models SET price_micros_per_second=? WHERE provider='runpod' AND kind='gpu' AND model=? AND capability=?")->execute([intdiv($profile['micros_per_munit']+999999,1000000),$model,$operation]);
        }
        audit($this->db, $actor, null, 'spend.profile', "$provider/$model/$operation", ['source' => $sourceUrl, 'verified_at' => $verifiedAt]);
    }

    public function profile(string $provider, string $model, string $operation): array {
        $s = $this->db->prepare('SELECT * FROM spend_price_profiles WHERE provider=? AND model=? AND operation=?');
        $s->execute([$provider, $model, $operation]);
        $r = $s->fetch();
        if (!$r) throw new SpendQuoteUnavailable("No hay tarifa verificada para $provider / $model / $operation: no se puede calcular el máximo");
        $age = (int)$this->db->query("SELECT DATEDIFF(UTC_DATE(), '".$r['verified_at']."')")->fetchColumn();
        if ($age > SPEND_PROFILE_MAX_AGE_DAYS) throw new SpendQuoteUnavailable("La tarifa de $provider se verificó hace $age días (máximo ".SPEND_PROFILE_MAX_AGE_DAYS."): vuelve a comprobarla");
        $r['profile'] = json_decode((string)$r['profile'], true, 16, JSON_THROW_ON_ERROR);
        return $r;
    }

    public function quote(string $provider, string $model, string $operation, int $units): array {
        if ($operation === 'chat') {
            // Catalog-priced LLM route: sample split half prompt, half output.
            $s = $this->db->prepare("SELECT * FROM ai_models WHERE provider=? AND model=? AND kind='llm'");
            $s->execute([$provider, $model]);
            $m = $s->fetch();
            if (!$m) throw new SpendQuoteUnavailable("Modelo $provider / $model no está en el catálogo");
            return spend_llm_quote($m, intdiv($units, 2), $units - intdiv($units, 2), (string)studio_setting('billing_currency', 'USD'));
        }
        $p = $this->profile($provider, $model, $operation);
        return spend_quote_build($provider, $model, $operation, $p['profile'], $units, (string)$p['verified_at'], (string)$p['source_url']);
    }

    // ---------------------------------------------------------------- grants

    /** Request a grant. It stays 'pending' until someone with authority approves the exact quote shown. */
    public function requestGrant(array $actor, array $g): int {
        $payer = (string)($g['payer'] ?? '');
        if (!in_array($payer, ['platform', 'client'], true)) throw new InvalidArgumentException('Pagador no válido');
        $tenant = (int)($g['tenant_id'] ?? 0);
        if ($payer === 'client' && $tenant < 1) throw new InvalidArgumentException('Un gasto del cliente necesita cliente');
        if ($tenant > 0) {
            $s = $this->db->prepare('SELECT 1 FROM tenants WHERE id=?');
            $s->execute([$tenant]);
            if (!$s->fetchColumn()) throw new InvalidArgumentException('Cliente inexistente');
        }
        $provider = (string)($g['provider'] ?? '');
        $model = (string)($g['model'] ?? '*');
        $operation = (string)($g['operation'] ?? '*');
        $this->scope($provider, $model, $operation, true);
        $maxTotal = (int)($g['max_total_micros'] ?? 0);
        $perRequest = (int)($g['max_per_request_micros'] ?? 0);
        $ceiling = (int)($g['ceiling_amount_micros'] ?? 0);
        $basis = (string)($g['ceiling_basis'] ?? '');
        $evidence = trim((string)($g['ceiling_evidence'] ?? ''));
        if ($maxTotal < 1 || $perRequest < 1 || $perRequest > $maxTotal) throw new InvalidArgumentException('Importes no válidos');
        if (!isset(SPEND_CEILING_BASES[$basis])) throw new SpendBlocked('Sin un techo garantizado por el proveedor (saldo prepago sin recarga o límite duro) el gasto queda bloqueado');
        if ($ceiling < $maxTotal) {
            // A prepaid RunPod grant is an envelope, not a promise that all funds
            // are already available. No request can bypass the live account gate.
            $account = $provider === 'runpod' && $basis === 'prepaid_no_autoreload' ? $this->accountCap('runpod', 'USD') : null;
            if ($ceiling <= 0 || !$account || !$this->accountVerificationFresh($account) || $ceiling > (int)$account['verified_balance_micros']) {
                throw new SpendBlocked('El máximo autorizado supera el techo garantizado por el proveedor');
            }
        }
        if (mb_strlen($evidence) < 10 || mb_strlen($evidence) > 500) throw new InvalidArgumentException('Describe la evidencia del techo (captura, factura, panel) en 10–500 caracteres');
        $attested = (string)($g['ceiling_attested_at'] ?? '');
        $this->assertRecentDate($attested, SPEND_ATTESTATION_MAX_AGE_DAYS, 'La comprobación del techo del proveedor');
        $expires = (string)($g['expires_at'] ?? '');
        $exp = DateTimeImmutable::createFromFormat('!Y-m-d', $expires, new DateTimeZone('UTC'));
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if (!$exp || $exp <= $now || $exp > $now->modify('+'.SPEND_GRANT_MAX_DAYS.' days')) throw new InvalidArgumentException('Caducidad entre mañana y '.SPEND_GRANT_MAX_DAYS.' días');
        // Sample quote: the approver sees the itemised maximum of one typical request.
        $sampleModel = $model === '*' ? (string)($g['sample_model'] ?? '') : $model;
        $sampleOp = $operation === '*' ? (string)($g['sample_operation'] ?? '') : $operation;
        $quote = $this->quote($provider, $sampleModel, $sampleOp, (int)($g['sample_units'] ?? 0));
        if ($quote['max_total'] > $perRequest) throw new SpendBlocked('El máximo por solicitud no cubre el presupuesto de ejemplo ('.money($quote['max_total'], $quote['currency']).')');
        $this->db->prepare('INSERT INTO spend_grants(payer,tenant_id,provider,model,operation,currency,max_total_micros,max_per_request_micros,ceiling_basis,ceiling_amount_micros,ceiling_evidence,ceiling_attested_at,sample_quote,quote_hash,created_by,expires_at)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$payer, $tenant, $provider, $model, $operation, $quote['currency'], $maxTotal, $perRequest, $basis, $ceiling, $evidence, $attested,
                json_encode($quote, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), spend_quote_hash($quote), (int)$actor['id'], $expires.' 23:59:59']);
        $id = (int)$this->db->lastInsertId();
        audit($this->db, (int)$actor['id'], $tenant ?: null, 'spend.grant_request', 'grant:'.$id, ['provider' => $provider, 'max' => $maxTotal]);
        $this->notify($payer === 'client' ? $tenant : null, $payer === 'client' ? 'both' : 'admin', 'warning', 'spend_grant_pending',
            sprintf('Autorización de gasto pendiente: %s, máximo %s hasta %s.', $provider, money($maxTotal, $quote['currency']), $expires), 'spend_grant:'.$id);
        return $id;
    }

    /**
     * Approve exactly the quote that was shown ($quoteHash). Recomputes the sample quote:
     * if the verified price changed since the request, approval is refused.
     */
    public function approveGrant(int $id, array $actor, string $quoteHash): void {
        $this->tx(function () use ($id, $actor, $quoteHash) {
            $g = $this->lockGrant($id);
            if (!in_array($g['status'], ['pending', 'suspended'], true)) throw new InvalidArgumentException('La autorización no está pendiente');
            $this->assertAuthority($g, $actor);
            if (!hash_equals((string)$g['quote_hash'], $quoteHash)) throw new InvalidArgumentException('El presupuesto mostrado no coincide con el registrado');
            $sample = json_decode((string)$g['sample_quote'], true, 16, JSON_THROW_ON_ERROR);
            $fresh = $this->quote($g['provider'], $sample['model'], $sample['operation'], (int)$sample['units']);
            if (!hash_equals(spend_quote_hash($fresh), $quoteHash)) throw new SpendBlocked('La tarifa ha cambiado desde la solicitud: crea una nueva autorización');
            $this->assertRecentDate((string)$g['ceiling_attested_at'], SPEND_ATTESTATION_MAX_AGE_DAYS, 'La comprobación del techo del proveedor');
            if (strtotime($g['expires_at'].' UTC') <= time()) throw new InvalidArgumentException('La autorización ya ha caducado');
            if ($this->stopped($g['provider'])) throw new SpendBlocked('El proveedor está en parada de emergencia');
            $this->db->prepare("UPDATE spend_grants SET status='approved',status_reason=NULL,approved_by=?,approved_at=UTC_TIMESTAMP() WHERE id=?")->execute([(int)$actor['id'], $id]);
        });
        audit($this->db, (int)$actor['id'], null, 'spend.grant_approve', 'grant:'.$id, ['quote_hash' => $quoteHash]);
    }

    public function revokeGrant(int $id, array $actor, string $reason): void {
        $this->tx(function () use ($id, $actor, $reason) {
            $g = $this->lockGrant($id);
            $this->assertAuthority($g, $actor);
            $this->db->prepare("UPDATE spend_grants SET status='revoked',status_reason=? WHERE id=? AND status IN ('pending','approved','suspended')")->execute([mb_substr($reason, 0, 300), $id]);
        });
        audit($this->db, (int)$actor['id'], null, 'spend.grant_revoke', 'grant:'.$id, ['reason' => mb_substr($reason, 0, 200)]);
    }

    /**
     * Edit an authorization in place: limits and expiry. Whoever may approve it may amend it, so
     * an approved grant stays approved (no revoke-and-recreate). Limits never drop below what is
     * already committed; the per-request maximum must still cover the stored sample quote, and
     * the total stays inside the attested provider ceiling. A budget's monthly grant is amended
     * through amendBudget().
     */
    public function amendGrant(int $id, array $actor, int $maxTotal, int $perRequest, string $expires): void {
        $this->tx(function () use ($id, $actor, $maxTotal, $perRequest, $expires) {
            $g = $this->lockGrant($id);
            $this->assertAuthority($g, $actor);
            if ($g['budget_id'] !== null) throw new InvalidArgumentException('Esta autorización pertenece a un presupuesto mensual: edita el presupuesto');
            if (!in_array($g['status'], ['pending', 'approved', 'suspended', 'expired'], true)) throw new InvalidArgumentException('Una autorización revocada no se edita');
            if ($maxTotal < 1 || $perRequest < 1 || $perRequest > $maxTotal) throw new InvalidArgumentException('Importes no válidos');
            $committed = (int)$g['reserved_micros'] + (int)$g['spent_micros'];
            if ($maxTotal < $committed) throw new InvalidArgumentException('El máximo total no puede quedar por debajo de lo ya gastado o reservado ('.money($committed, $g['currency']).')');
            $quote = json_decode((string)$g['sample_quote'], true);
            if (is_array($quote) && (int)($quote['max_total'] ?? 0) > $perRequest) throw new SpendBlocked('El máximo por solicitud no cubre el presupuesto de ejemplo ('.money((int)$quote['max_total'], $g['currency']).')');
            if ($maxTotal > (int)$g['max_total_micros'] && $maxTotal > (int)$g['ceiling_amount_micros']) {
                $account = $g['provider'] === 'runpod' && $g['ceiling_basis'] === 'prepaid_no_autoreload' ? $this->accountCap('runpod', 'USD') : null;
                if (!$account || !$this->accountVerificationFresh($account) || (int)$g['ceiling_amount_micros'] > (int)$account['verified_balance_micros']) throw new SpendBlocked('El máximo autorizado supera el techo garantizado por el proveedor');
            }
            $exp = DateTimeImmutable::createFromFormat('!Y-m-d', $expires, new DateTimeZone('UTC'));
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            if (!$exp || $exp < $now->setTime(0, 0) || $exp > $now->modify('+'.SPEND_GRANT_MAX_DAYS.' days')) throw new InvalidArgumentException('Caducidad entre hoy y '.SPEND_GRANT_MAX_DAYS.' días');
            if ($g['status'] === 'suspended' && $g['status_reason'] === 'Coste real superior al máximo autorizado') throw new SpendBlocked('Autorización suspendida por un cobro superior al máximo: revísala antes de editarla');
            $status = $g['status'] === 'expired' ? 'approved' : $g['status'];
            $this->db->prepare('UPDATE spend_grants SET max_total_micros=?,max_per_request_micros=?,expires_at=?,status=? WHERE id=?')
                ->execute([$maxTotal, $perRequest, $exp->format('Y-m-d').' 23:59:59', $status, $id]);
        });
        audit($this->db, (int)$actor['id'], null, 'spend.grant_amend', 'grant:'.$id, ['max' => $maxTotal, 'per_request' => $perRequest, 'expires' => $expires]);
    }

    public function expireGrants(): int {
        return $this->db->exec("UPDATE spend_grants SET status='expired' WHERE status IN ('pending','approved','suspended') AND expires_at<=UTC_TIMESTAMP()");
    }

    // ---------------------------------------------------------------- monthly budgets

    /**
     * A standing monthly budget, explicitly approved once by whoever may approve the
     * equivalent grant. It opens one approved grant per UTC calendar month with the
     * same limits, so routine work does not wait for new cent-sized authorizations.
     * Reservations still go through grants, the account cap and the live balance gate.
     */
    public function createBudget(array $actor, array $b): int {
        $payer = (string)($b['payer'] ?? '');
        if (!in_array($payer, ['platform', 'client'], true)) throw new InvalidArgumentException('Pagador no válido');
        $tenant = (int)($b['tenant_id'] ?? 0);
        if ($payer === 'client' && $tenant < 1) throw new InvalidArgumentException('Un gasto del cliente necesita cliente');
        $this->assertAuthority(['payer' => $payer, 'tenant_id' => $tenant], $actor);
        $provider = (string)($b['provider'] ?? ''); $model = (string)($b['model'] ?? '*') ?: '*'; $operation = (string)($b['operation'] ?? '*') ?: '*';
        $this->scope($provider, $model, $operation, true);
        $monthly = (int)($b['monthly_micros'] ?? 0); $perRequest = (int)($b['per_request_micros'] ?? 0);
        if ($monthly < 1 || $perRequest < 1 || $perRequest > $monthly) throw new InvalidArgumentException('Importes no válidos');
        $basis = (string)($b['ceiling_basis'] ?? '');
        if (!isset(SPEND_CEILING_BASES[$basis])) throw new SpendBlocked('Sin un techo garantizado por el proveedor (saldo prepago sin recarga o límite duro) el gasto queda bloqueado');
        $evidence = trim((string)($b['ceiling_evidence'] ?? ''));
        if (mb_strlen($evidence) < 10 || mb_strlen($evidence) > 500) throw new InvalidArgumentException('Describe la evidencia del techo (captura, factura, panel) en 10–500 caracteres');
        $cap = $this->accountCap($provider, 'USD');
        if ($cap && $monthly > (int)$cap['cap_micros']) throw new SpendBlocked('El presupuesto mensual supera el techo de cuenta de '.$provider.' ('.money((int)$cap['cap_micros'], 'USD').'); el techo no se amplía desde aquí');
        $until = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($b['valid_until'] ?? ''), new DateTimeZone('UTC'));
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        if (!$until || $until < $today || $until > $today->modify('+12 months')) throw new InvalidArgumentException('Vigencia entre hoy y 12 meses');
        $sampleModel = $model === '*' ? (string)($b['sample_model'] ?? '') : $model;
        $sampleOp = $operation === '*' ? (string)($b['sample_operation'] ?? '') : $operation;
        $units = (int)($b['sample_units'] ?? 0);
        $quote = $this->quote($provider, $sampleModel, $sampleOp, $units);
        if ($quote['max_total'] > $perRequest) throw new SpendBlocked('El máximo por generación no cubre el presupuesto de ejemplo ('.money($quote['max_total'], $quote['currency']).')');
        if (!hash_equals(spend_quote_hash($quote), (string)($b['quote_hash'] ?? ''))) throw new InvalidArgumentException('Revisa el presupuesto de ejemplo y confirma de nuevo: la cotización mostrada no coincide');
        $this->db->prepare('INSERT INTO spend_budgets(payer,tenant_id,provider,model,operation,currency,monthly_micros,per_request_micros,ceiling_basis,ceiling_evidence,sample_model,sample_operation,sample_units,valid_until,approved_by,approved_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())')
            ->execute([$payer, $tenant, $provider, $model, $operation, $quote['currency'], $monthly, $perRequest, $basis, $evidence, $sampleModel, $sampleOp, $units, $until->format('Y-m-d'), (int)$actor['id']]);
        $id = (int)$this->db->lastInsertId();
        audit($this->db, (int)$actor['id'], $tenant ?: null, 'spend.budget_create', 'budget:'.$id, ['provider' => $provider, 'monthly' => $monthly, 'per_request' => $perRequest, 'until' => $until->format('Y-m-d')]);
        $this->renewBudgets();
        return $id;
    }

    /** Pause, resume or end a budget. Pausing or ending revokes this month's open grant;
     * reservations already made settle normally. Resuming never raises any limit. */
    public function setBudgetStatus(int $id, string $status, array $actor, string $reason): void {
        if (!in_array($status, ['active', 'paused', 'revoked'], true)) throw new InvalidArgumentException('Estado no válido');
        $this->tx(function () use ($id, $status, $actor, $reason) {
            $s = $this->db->prepare('SELECT * FROM spend_budgets WHERE id=? FOR UPDATE'); $s->execute([$id]); $b = $s->fetch();
            if (!$b) throw new InvalidArgumentException('Presupuesto inexistente');
            $this->assertAuthority($b, $actor);
            if ($b['status'] === 'revoked') throw new InvalidArgumentException('Un presupuesto finalizado no se reactiva: crea uno nuevo');
            $this->db->prepare('UPDATE spend_budgets SET status=?,status_reason=? WHERE id=?')->execute([$status, mb_substr($reason, 0, 300) ?: null, $id]);
            if ($status !== 'active') $this->db->prepare("UPDATE spend_grants SET status='revoked',status_reason=? WHERE budget_id=? AND status IN ('approved','pending','suspended')")
                ->execute(['Presupuesto mensual '.($status === 'paused' ? 'pausado' : 'finalizado'), $id]);
        });
        audit($this->db, (int)$actor['id'], null, 'spend.budget_'.$status, 'budget:'.$id, ['reason' => mb_substr($reason, 0, 200)]);
        if ($status === 'active') $this->renewBudgets();
    }

    /**
     * Edit a standing budget without ending it: monthly amount, per-generation maximum and
     * validity. The current month's grant takes the new limits at once. A budget that ended by
     * date is reactivated by giving it a new validity. Finalized (revoked) budgets stay final.
     */
    public function amendBudget(int $id, array $actor, int $monthly, int $perRequest, string $validUntil): void {
        $this->tx(function () use ($id, $actor, $monthly, $perRequest, $validUntil) {
            $s = $this->db->prepare('SELECT * FROM spend_budgets WHERE id=? FOR UPDATE'); $s->execute([$id]); $b = $s->fetch();
            if (!$b) throw new InvalidArgumentException('Presupuesto inexistente');
            $this->assertAuthority($b, $actor);
            if ($b['status'] === 'revoked') throw new InvalidArgumentException('Un presupuesto finalizado no se reactiva: crea uno nuevo');
            if ($monthly < 1 || $perRequest < 1 || $perRequest > $monthly) throw new InvalidArgumentException('Importes no válidos');
            $cap = $this->accountCap((string)$b['provider'], 'USD');
            if ($cap && $monthly > (int)$cap['cap_micros']) throw new SpendBlocked('El presupuesto mensual supera el techo de cuenta de '.$b['provider'].' ('.money((int)$cap['cap_micros'], 'USD').'); el techo no se amplía desde aquí');
            $quote = $this->quote((string)$b['provider'], (string)$b['sample_model'], (string)$b['sample_operation'], (int)$b['sample_units']);
            if ($quote['max_total'] > $perRequest) throw new SpendBlocked('El máximo por generación no cubre el presupuesto de ejemplo ('.money($quote['max_total'], $quote['currency']).')');
            $until = DateTimeImmutable::createFromFormat('!Y-m-d', $validUntil, new DateTimeZone('UTC'));
            $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
            if (!$until || $until < $today || $until > $today->modify('+12 months')) throw new InvalidArgumentException('Vigencia entre hoy y 12 meses');
            $period = gmdate('Y-m');
            $s = $this->db->prepare('SELECT * FROM spend_grants WHERE budget_id=? AND budget_period=? FOR UPDATE'); $s->execute([$id, $period]); $grant = $s->fetch();
            if ($grant && $monthly < (int)$grant['reserved_micros'] + (int)$grant['spent_micros']) throw new InvalidArgumentException('El importe mensual no puede quedar por debajo de lo ya usado este mes');
            $status = $b['status'] === 'expired' ? 'active' : $b['status'];
            $this->db->prepare('UPDATE spend_budgets SET monthly_micros=?,per_request_micros=?,valid_until=?,status=?,last_renewal_error=NULL WHERE id=?')
                ->execute([$monthly, $perRequest, $until->format('Y-m-d'), $status, $id]);
            if ($grant && in_array($grant['status'], ['approved', 'expired'], true) && $status === 'active') {
                $end = min($today->modify('last day of this month')->format('Y-m-d'), $until->format('Y-m-d'));
                $this->db->prepare("UPDATE spend_grants SET max_total_micros=?,max_per_request_micros=?,ceiling_amount_micros=?,expires_at=?,status='approved' WHERE id=?")
                    ->execute([$monthly, $perRequest, $monthly, $end.' 23:59:59', (int)$grant['id']]);
            }
        });
        audit($this->db, (int)$actor['id'], null, 'spend.budget_amend', 'budget:'.$id, ['monthly' => $monthly, 'per_request' => $perRequest, 'until' => $validUntil]);
        $this->renewBudgets();
    }

    /**
     * Opens the current month's grant for every active budget. Idempotent (unique per
     * budget and month). A budget whose sample quote no longer fits its per-generation
     * limit, or whose provider is stopped, is not renewed and records why.
     * @return int grants opened
     */
    public function renewBudgets(?DateTimeImmutable $now = null): int {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $period = $now->format('Y-m'); $today = $now->format('Y-m-d');
        $this->db->prepare("UPDATE spend_budgets SET status='expired' WHERE status='active' AND valid_until<?")->execute([$today]);
        $s = $this->db->prepare("SELECT b.* FROM spend_budgets b WHERE b.status='active' AND b.valid_until>=? AND NOT EXISTS (SELECT 1 FROM spend_grants g WHERE g.budget_id=b.id AND g.budget_period=?)");
        $s->execute([$today, $period]);
        $opened = 0;
        foreach ($s->fetchAll() as $b) {
            $error = null;
            try {
                if ($this->stopped($b['provider'])) throw new SpendBlocked('Parada de emergencia activa');
                $quote = $this->quote($b['provider'], $b['sample_model'], $b['sample_operation'], (int)$b['sample_units']);
                if ($quote['currency'] !== $b['currency']) throw new SpendBlocked('La moneda de la tarifa cambió');
                if ($quote['max_total'] > (int)$b['per_request_micros']) throw new SpendBlocked('La tarifa verificada subió: una generación de ejemplo cuesta '.money($quote['max_total'], $quote['currency']).' y supera el máximo por generación');
                $end = $now->modify('last day of this month')->format('Y-m-d');
                $expires = min($end, (string)$b['valid_until']).' 23:59:59';
                $ins = $this->db->prepare("INSERT IGNORE INTO spend_grants(payer,tenant_id,provider,model,operation,currency,max_total_micros,max_per_request_micros,ceiling_basis,ceiling_amount_micros,ceiling_evidence,ceiling_attested_at,sample_quote,quote_hash,status,created_by,approved_by,approved_at,expires_at,budget_id,budget_period)
                    VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,'approved',?,?,UTC_TIMESTAMP(),?,?,?)");
                $ins->execute([$b['payer'], (int)$b['tenant_id'], $b['provider'], $b['model'], $b['operation'], $b['currency'], (int)$b['monthly_micros'], (int)$b['per_request_micros'],
                    $b['ceiling_basis'], (int)$b['monthly_micros'], 'Presupuesto mensual #'.$b['id'].': '.$b['ceiling_evidence'], $today,
                    json_encode($quote, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), spend_quote_hash($quote), (int)$b['approved_by'], (int)$b['approved_by'], $expires, (int)$b['id'], $period]);
                if ($ins->rowCount() === 1) {
                    $opened++;
                    audit($this->db, null, (int)$b['tenant_id'] ?: null, 'spend.budget_renew', 'budget:'.$b['id'], ['period' => $period, 'grant' => (int)$this->db->lastInsertId()]);
                }
            } catch (SpendBlocked|SpendQuoteUnavailable|InvalidArgumentException $e) {
                $error = mb_substr($e->getMessage(), 0, 300);
                $this->notify($b['payer'] === 'client' ? (int)$b['tenant_id'] : null, $b['payer'] === 'client' ? 'both' : 'admin', 'warning', 'spend_budget_not_renewed',
                    'Presupuesto mensual de '.$b['provider'].' no renovado para '.$period.': '.$error, 'spend_budget:'.$b['id'].':'.$period);
            }
            $this->db->prepare('UPDATE spend_budgets SET last_renewal_error=? WHERE id=?')->execute([$error, (int)$b['id']]);
        }
        return $opened;
    }

    /** Budgets with this month's usage, for the spend page and the CLI. */
    public function budgets(?int $tenant = null): array {
        $period = gmdate('Y-m');
        $sql = 'SELECT b.*, g.id grant_id, g.status grant_status, COALESCE(g.reserved_micros,0) reserved_micros, COALESCE(g.spent_micros,0) spent_micros
            FROM spend_budgets b LEFT JOIN spend_grants g ON g.budget_id=b.id AND g.budget_period=?'.($tenant !== null ? ' WHERE b.tenant_id=? AND b.payer=\'client\'' : '').' ORDER BY FIELD(b.status,\'active\',\'paused\',\'expired\',\'revoked\'), b.id DESC';
        $s = $this->db->prepare($sql); $s->execute($tenant !== null ? [$period, $tenant] : [$period]);
        return $s->fetchAll();
    }

    // ---------------------------------------------------------------- requests

    /**
     * Reserve the full quoted maximum of one request against an approved grant.
     * Same key again: returns the same ticket while nothing was sent; refuses otherwise.
     */
    public function begin(int $tenant, string $payer, string $provider, string $model, string $operation, int $units, string $key): SpendTicket {
        if ($tenant < 1 || !in_array($payer, ['platform', 'client'], true)) throw new InvalidArgumentException('Solicitud de gasto no válida');
        if (strlen($key) < 8 || strlen($key) > 190) throw new InvalidArgumentException('Clave de idempotencia no válida');
        $this->scope($provider, $model, $operation, false);
        $quote = $this->quote($provider, $model, $operation, $units);
        return $this->beginWithQuote($tenant, $payer, $quote, $key);
    }

    /** For catalog-priced routes (LLM tokens) whose quote is built from ai_models. */
    public function beginWithQuote(int $tenant, string $payer, array $quote, string $key): SpendTicket {
        studio_require_paid_enabled();
        try { $this->renewBudgets(); } catch (PDOException $e) { error_log('SpendGuard budget renewal failed: '.$e->getCode()); }
        $exhausted = null;
        try {
            $ticket = $this->beginTx($tenant, $payer, $quote, $key, $exhausted);
            $this->warnUsage($ticket->grantId);
            return $ticket;
        } catch (SpendBlocked $e) {
            // Notifications go outside the rolled-back transaction.
            if ($exhausted) $this->notify($exhausted['payer'] === 'client' ? (int)$exhausted['tenant_id'] : null, 'both', 'error', 'spend_grant_exhausted',
                'Autorización de gasto agotada para '.$exhausted['provider'].'.', 'spend_exhausted:'.$exhausted['id']);
            throw $e;
        }
    }

    private function beginTx(int $tenant, string $payer, array $quote, string $key, ?array &$exhausted): SpendTicket {
        return $this->tx(function () use ($tenant, $payer, $quote, $key, &$exhausted) {
            $provider = $quote['provider']; $model = $quote['model']; $operation = $quote['operation'];
            // Acquire the account lock before any consistent reads or grant locks.
            // Serializes reservations for different tenants and balance refreshes.
            if ($provider === 'runpod') {
                $lock = $this->db->prepare('SELECT provider FROM provider_account_caps WHERE provider=? AND currency=? FOR UPDATE');
                $lock->execute([$provider, $quote['currency']]); $lock->fetch();
            }
            $s = $this->db->prepare('SELECT * FROM spend_operations WHERE idempotency_key=? FOR UPDATE');
            $s->execute([$key]);
            if ($op = $s->fetch()) {
                if ((int)$op['tenant_id'] !== $tenant || $op['provider'] !== $provider || $op['model'] !== $model || $op['operation'] !== $operation) throw new InvalidArgumentException('Clave de idempotencia reutilizada con otro alcance');
                if ($op['status'] !== 'reserved') throw new SpendDoNotResubmit('Esta solicitud ya se envió o su resultado es incierto: no se reenvía (operación '.$op['id'].', estado '.$op['status'].')');
                return $this->ticket($op);
            }
            if ($this->stopped($provider)) throw new SpendBlocked("Parada de emergencia activa para $provider");
            $grant = $this->findGrant($tenant, $payer, $provider, $model, $operation, $quote['currency'], (int)$quote['max_total'], $exhausted);
            if (!$grant) throw new SpendBlocked("No hay presupuesto autorizado vigente que cubra el máximo de esta solicitud para $provider / $model / $operation");
            if ($grant['currency'] !== $quote['currency']) throw new SpendBlocked('La moneda de la tarifa no coincide con la autorización');
            $max = (int)$quote['max_total'];
            if ($max > (int)$grant['max_per_request_micros']) throw new SpendBlocked('El máximo de esta solicitud ('.money($max, $quote['currency']).') supera el permitido por solicitud');
            if ((int)$grant['reserved_micros'] + (int)$grant['spent_micros'] + $max > (int)$grant['max_total_micros']) {
                $exhausted = $grant;
                throw new SpendBlocked('La autorización de gasto no tiene saldo suficiente para el máximo de esta solicitud');
            }
            $this->assertAccountRoom($provider, $quote['currency'], $max);
            $this->db->prepare('UPDATE spend_grants SET reserved_micros=reserved_micros+? WHERE id=?')->execute([$max, $grant['id']]);
            $this->db->prepare('INSERT INTO spend_operations(grant_id,tenant_id,provider,model,operation,idempotency_key,quote,max_micros) VALUES(?,?,?,?,?,?,?,?)')
                ->execute([$grant['id'], $tenant, $provider, $model, $operation, $key, json_encode($quote, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $max]);
            $s->execute([$key]);
            return $this->ticket($s->fetch());
        });
    }

    /** Last check right before the HTTP request leaves. */
    public function assertLive(SpendTicket $t, string $provider): void {
        studio_require_paid_enabled();
        if ($t->provider !== $provider) throw new SpendBlocked('El ticket de gasto no corresponde a este proveedor');
        $s = $this->db->prepare("SELECT o.status, g.status gstatus, g.expires_at>UTC_TIMESTAMP() valid FROM spend_operations o JOIN spend_grants g ON g.id=o.grant_id WHERE o.id=?");
        $s->execute([$t->id]);
        $r = $s->fetch();
        if (!$r || $r['status'] !== 'reserved') throw new SpendDoNotResubmit('Ticket de gasto no reservado');
        if ($r['gstatus'] !== 'approved' || !(int)$r['valid']) throw new SpendBlocked('La autorización de gasto ya no está vigente');
        if ($this->stopped($provider)) throw new SpendBlocked("Parada de emergencia activa para $provider");
        $cap = $this->accountCap($provider, (string)($t->quote['currency'] ?? ''));
        if ($cap === null && in_array($provider, SPEND_ACCOUNT_CAP_REQUIRED, true)) throw new SpendBlocked('Presupuesto de cuenta no configurado');
        if ($cap !== null && !$this->accountVerificationFresh($cap)) throw new SpendBlocked("Saldo de la cuenta $provider sin verificar en las últimas ".SPEND_ACCOUNT_VERIFY_MAX_HOURS.' h');
    }

    public function markSubmitted(SpendTicket $t, string $remoteRef): void {
        if (!preg_match('/^[A-Za-z0-9_.:-]{1,190}$/D', $remoteRef)) throw new InvalidArgumentException('Referencia remota no válida');
        $u = $this->db->prepare("UPDATE spend_operations SET status='submitted',remote_ref=? WHERE id=? AND status='reserved'");
        $u->execute([$remoteRef, $t->id]);
        if ($u->rowCount() !== 1) throw new SpendDoNotResubmit('La operación no estaba reservada');
    }

    /** The provider explicitly refused the request (nothing created): release the reservation. */
    public function markRejected(SpendTicket $t, string $note): void {
        $this->tx(function () use ($t, $note) {
            $op = $this->lockOp($t->id);
            if ($op['status'] !== 'reserved') return;
            $this->db->prepare('UPDATE spend_grants SET reserved_micros=GREATEST(0,reserved_micros-?) WHERE id=?')->execute([$op['max_micros'], $op['grant_id']]);
            $this->db->prepare("UPDATE spend_operations SET status='released',note=?,settled_at=UTC_TIMESTAMP() WHERE id=?")->execute([mb_substr($note, 0, 300), $t->id]);
        });
    }

    /** Unknown outcome: keep the full maximum reserved until reconciliation. Never resent. */
    public function markUncertain(int $operationId, string $note): void {
        $u = $this->db->prepare("UPDATE spend_operations SET status='uncertain',note=? WHERE id=? AND status IN ('reserved','submitted')");
        $u->execute([mb_substr($note, 0, 300), $operationId]);
        if ($u->rowCount()) $this->notify(null, 'admin', 'error', 'spend_uncertain', 'Solicitud facturable con resultado incierto (operación '.$operationId.'). No se reenvía; revisa la conciliación.', 'spend_uncertain:'.$operationId);
    }

    /** Commit the real cost; null = provider gave no usage, charge the full maximum. */
    public function settle(int $operationId, ?int $actual, ?string $remoteRef = null): void {
        if ($actual !== null && $actual < 0) throw new InvalidArgumentException('Coste negativo');
        $overrun = null;
        $this->tx(function () use ($operationId, $actual, $remoteRef, &$overrun) {
            $op = $this->lockOp($operationId);
            if (!in_array($op['status'], ['reserved', 'submitted', 'uncertain'], true)) return;
            $real = $actual ?? (int)$op['max_micros'];
            $this->db->prepare('UPDATE spend_grants SET reserved_micros=GREATEST(0,reserved_micros-?),spent_micros=spent_micros+? WHERE id=?')->execute([$op['max_micros'], $real, $op['grant_id']]);
            $this->db->prepare("UPDATE spend_operations SET status='settled',actual_micros=?,remote_ref=COALESCE(?,remote_ref),settled_at=UTC_TIMESTAMP() WHERE id=?")->execute([$real, $remoteRef, $operationId]);
            if ($real > (int)$op['max_micros']) {
                $this->db->prepare("UPDATE spend_grants SET status='suspended',status_reason=? WHERE id=? AND status='approved'")->execute(['Coste real superior al máximo autorizado', $op['grant_id']]);
                $overrun = $op;
            }
        });
        $s = $this->db->prepare('SELECT grant_id FROM spend_operations WHERE id=?'); $s->execute([$operationId]);
        if (($gid = $s->fetchColumn()) !== false) $this->warnUsage((int)$gid);
        if ($overrun) $this->notify(null, 'admin', 'error', 'spend_overrun', sprintf('El proveedor %s cobró %s, más que el máximo %s de la operación %d. Autorización suspendida.',
            $overrun['provider'], money($actual ?? 0), money((int)$overrun['max_micros']), $operationId), 'spend_overrun:'.$operationId);
    }

    public function operation(int $id): ?array {
        $s = $this->db->prepare('SELECT * FROM spend_operations WHERE id=?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    // ---------------------------------------------------------------- account-wide ceiling

    public function accountCap(string $provider, string $currency): ?array {
        $s = $this->db->prepare('SELECT * FROM provider_account_caps WHERE provider=? AND currency=?');
        $s->execute([$provider, $currency]);
        return $s->fetch() ?: null;
    }

    /** RunPod: calendar-month budget in UTC; all unresolved reservations carry
     * across month boundaries. Other providers retain their existing policy.
     * Settlements are counted when booked; unmatched charges by occurrence date.
     */
    public function accountUsage(string $provider, string $currency): array {
        $s = $this->db->prepare('SELECT COALESCE(SUM(reserved_micros),0) reserved, COALESCE(SUM(spent_micros),0) spent FROM spend_grants WHERE provider=? AND currency=?');
        $s->execute([$provider, $currency]); $g = $s->fetch();
        $cap = $this->accountCap($provider, $currency);
        $period = $provider === 'runpod' ? gmdate('Y-m-01 00:00:00') : null;
        $spent = (int)$g['spent'];
        if ($period !== null) {
            $s = $this->db->prepare("SELECT COALESCE(SUM(o.actual_micros),0) FROM spend_operations o JOIN spend_grants g ON g.id=o.grant_id WHERE o.provider=? AND g.currency=? AND o.status='settled' AND o.settled_at>=?");
            $s->execute([$provider,$currency,$period]); $spent = (int)$s->fetchColumn();
        }
        $s = $this->db->prepare('SELECT COALESCE(SUM(amount_micros),0) FROM provider_charges WHERE provider=? AND currency=? AND operation_id IS NULL'.($period !== null?' AND occurred_at>=?':''));
        $s->execute($period !== null?[$provider,$currency,$period]:[$provider,$currency]); $unmatched = (int)$s->fetchColumn();
        $since = 0;
        if ($cap && $cap['verified_at']) {
            $s = $this->db->prepare("SELECT COALESCE(SUM(o.actual_micros),0) FROM spend_operations o JOIN spend_grants g ON g.id=o.grant_id WHERE o.provider=? AND g.currency=? AND o.status='settled' AND o.settled_at>=?");
            $s->execute([$provider,$currency,$cap['verified_at']]); $since = (int)$s->fetchColumn();
            $s = $this->db->prepare('SELECT COALESCE(SUM(amount_micros),0) FROM provider_charges WHERE provider=? AND currency=? AND operation_id IS NULL AND occurred_at>=?');
            $s->execute([$provider,$currency,$cap['verified_at']]); $since += (int)$s->fetchColumn();
        }
        $committed = (int)$g['reserved'] + $spent + $unmatched;
        return ['reserved'=>(int)$g['reserved'], 'spent'=>$spent, 'lifetime_spent'=>(int)$g['spent'], 'period'=>$period===null?null:substr($period,0,7),
            'unmatched_charges'=>$unmatched, 'committed'=>$committed,
            'cap'=>$cap?(int)$cap['cap_micros']:null, 'remaining'=>$cap?max(0,(int)$cap['cap_micros']-$committed):null,
            'balance_after_verification'=>$cap&&$cap['verified_balance_micros']!==null?(int)$cap['verified_balance_micros']-$since-(int)$g['reserved']:null,
            'verified_at'=>$cap['verified_at']??null, 'verified'=>$cap?$this->accountVerificationFresh($cap):false,
            'autoreload_confirmed'=>$cap && (int)$cap['autoreload_disabled'] === 1 && $this->accountAttestationFresh($cap),
            'autoreload_attested_at'=>$cap['autoreload_attested_at']??null];
    }

    /** Refresh prepaid funds, never the operator's attestation or spending envelope.
     * Only when idle: do not rebase a balance while a job has uncertain charges.
     * Callback is a read-only provider snapshot; failures keep the previous state.
     */
    public function refreshRunPodBalance(callable $snapshot, int $minAgeSeconds = 900): bool {
        return $this->tx(function () use ($snapshot,$minAgeSeconds) {
            $s=$this->db->prepare("SELECT * FROM provider_account_caps WHERE provider='runpod' AND currency='USD' FOR UPDATE");
            $s->execute(); $cap=$s->fetch();
            if (!$cap || !(int)$cap['autoreload_disabled'] || !$this->accountAttestationFresh($cap) || $this->stopped('runpod')) return false;
            if ($cap['verified_at'] && strtotime($cap['verified_at'].' UTC') > time()-max(0,$minAgeSeconds)) return false;
            $s=$this->db->query("SELECT COUNT(*) FROM spend_operations WHERE provider='runpod' AND status IN ('reserved','submitted','uncertain')");
            if ((int)$s->fetchColumn()!==0) return false;
            $data=$snapshot();
            if (!is_array($data)||!is_int($data['balance_micros']??null)||$data['balance_micros']<0||($data['spend_rate_verified']??false)!==true||($data['spend_per_hour_micros']??null)!==0) return false;
            $this->db->prepare("UPDATE provider_account_caps SET verified_balance_micros=?,verified_at=UTC_TIMESTAMP(),verification_source='provider_api' WHERE provider='runpod' AND currency='USD'")->execute([$data['balance_micros']]);
            return true;
        });
    }

    /** Operator (or the read-only provider API) records the real balance and that auto-recharge is off. */
    public function verifyAccount(string $provider, string $currency, int $balanceMicros, bool $autoreloadDisabled, string $source, string $note, array $actor): void {
        if (empty($actor['platform_admin'])) throw new InvalidArgumentException('Solo la superadministración verifica saldos de proveedor');
        if (!in_array($source, ['provider_api', 'operator'], true)) throw new InvalidArgumentException('Origen de verificación no válido');
        if ($balanceMicros < 0) throw new InvalidArgumentException('Saldo no válido');
        if (!$autoreloadDisabled) throw new SpendBlocked('Con recarga automática activa el saldo no limita el gasto: desactívala antes de verificar');
        if (!$this->accountCap($provider, $currency)) throw new InvalidArgumentException('Este proveedor no tiene techo acumulado configurado');
        $this->db->prepare('UPDATE provider_account_caps SET verified_balance_micros=?,autoreload_disabled=1,verification_source=?,verification_note=?,verified_at=UTC_TIMESTAMP(),autoreload_attested_at=UTC_TIMESTAMP(),verified_by=? WHERE provider=? AND currency=?')
            ->execute([$balanceMicros, $source, mb_substr($note, 0, 300), (int)$actor['id'], $provider, $currency]);
        audit($this->db, (int)$actor['id'], null, 'spend.account_verify', $provider, ['balance' => $balanceMicros, 'currency' => $currency, 'source' => $source]);
    }

    /** Lowering is always allowed; raising requires an explicit reason that is audited. */
    public function setAccountCap(string $provider, string $currency, int $capMicros, array $actor, string $reason): void {
        if (empty($actor['platform_admin'])) throw new InvalidArgumentException('Solo la superadministración modifica techos de gasto');
        if (!preg_match('/^[a-z0-9_-]{2,30}$/D', $provider) || !preg_match('/^[A-Z]{3}$/D', $currency) || $capMicros < 0) throw new InvalidArgumentException('Techo no válido');
        $old = $this->accountCap($provider, $currency);
        if ($old && $capMicros > (int)$old['cap_micros'] && mb_strlen(trim($reason)) < 10) throw new InvalidArgumentException('Aumentar el techo exige un motivo');
        $this->db->prepare('INSERT INTO provider_account_caps(provider,currency,cap_micros) VALUES(?,?,?) ON DUPLICATE KEY UPDATE cap_micros=VALUES(cap_micros)')->execute([$provider, $currency, $capMicros]);
        audit($this->db, (int)$actor['id'], null, 'spend.account_cap', $provider, ['from' => $old['cap_micros'] ?? null, 'to' => $capMicros, 'reason' => mb_substr($reason, 0, 200)]);
    }

    /** The operator's "auto-reload is off" statement holds until the operator changes it: RunPod's API
     * cannot report it, and a periodic re-confirmation adds no information. The balance itself is
     * refreshed from the API, and spend stays inside the account cap and per-request limits. */
    private function accountAttestationFresh(array $cap): bool {
        return !empty($cap['autoreload_attested_at']);
    }

    private function accountVerificationFresh(array $cap): bool {
        return $this->accountAttestationFresh($cap) && $cap['verified_at'] !== null && (int)$cap['autoreload_disabled'] === 1 && $cap['verified_balance_micros'] !== null
            && strtotime($cap['verified_at'].' UTC') >= time() - SPEND_ACCOUNT_VERIFY_MAX_HOURS * 3600;
    }

    /** Inside the reservation transaction: the cap row lock serializes concurrent reservations. */
    private function assertAccountRoom(string $provider, string $currency, int $max): void {
        $s = $this->db->prepare('SELECT * FROM provider_account_caps WHERE provider=? AND currency=? FOR UPDATE');
        $s->execute([$provider, $currency]);
        $cap = $s->fetch();
        if (!$cap) {
            if (in_array(strtolower($provider), SPEND_ACCOUNT_CAP_REQUIRED, true)) throw new SpendBlocked("$provider exige un presupuesto de cuenta en $currency antes de cualquier envío");
            return;
        }
        if (!$this->accountVerificationFresh($cap)) throw new SpendBlocked("Saldo real de $provider sin verificar en las últimas ".SPEND_ACCOUNT_VERIFY_MAX_HOURS.' h o recarga automática no descartada');
        $u = $this->accountUsage($provider, $currency);
        if ($u['committed'] + $max > (int)$cap['cap_micros']) throw new SpendBlocked(sprintf('Presupuesto de cuenta de %s agotado: comprometido %s de %s; esta solicitud puede costar %s',
            $provider, money($u['committed'], $currency), money((int)$cap['cap_micros'], $currency), money($max, $currency)));
        if ($u['balance_after_verification'] !== null && $u['balance_after_verification'] < $max) throw new SpendBlocked('El saldo verificado de '.$provider.' no cubre el máximo de esta solicitud');
    }

    // ---------------------------------------------------------------- emergency stop

    /** @return list<array> operations in flight that the caller must cancel at the provider. */
    public function stop(string $provider, array $actor, string $reason): array {
        if ($provider !== '*' && !preg_match('/^[a-z0-9_-]{2,30}$/D', $provider)) throw new InvalidArgumentException('Proveedor no válido');
        if (empty($actor['platform_admin'])) throw new InvalidArgumentException('Solo la superadministración puede activar la parada');
        $this->db->prepare('INSERT INTO spend_switches(provider,stopped,reason,changed_by) VALUES(?,1,?,?) ON DUPLICATE KEY UPDATE stopped=1,reason=VALUES(reason),changed_by=VALUES(changed_by)')
            ->execute([$provider, mb_substr($reason, 0, 300), (int)$actor['id']]);
        $where = $provider === '*' ? '' : ' AND provider='.$this->db->quote($provider);
        $this->db->exec("UPDATE spend_grants SET status='suspended',status_reason='Parada de emergencia' WHERE status IN ('approved','pending')".$where);
        audit($this->db, (int)$actor['id'], null, 'spend.stop', $provider, ['reason' => mb_substr($reason, 0, 200)]);
        $this->notify(null, 'admin', 'error', 'spend_stop', "Parada de emergencia de gasto: $provider.", null);
        return $this->db->query("SELECT * FROM spend_operations WHERE status='submitted'".$where)->fetchAll();
    }

    /** Lifts the stop. Suspended grants stay suspended until approved again. */
    public function resume(string $provider, array $actor): void {
        if (empty($actor['platform_admin'])) throw new InvalidArgumentException('Solo la superadministración puede levantar la parada');
        $this->db->prepare('UPDATE spend_switches SET stopped=0,changed_by=? WHERE provider=?')->execute([(int)$actor['id'], $provider]);
        audit($this->db, (int)$actor['id'], null, 'spend.resume', $provider, []);
    }

    public function stopped(string $provider): bool {
        $s = $this->db->prepare("SELECT 1 FROM spend_switches WHERE stopped=1 AND provider IN ('*',?)");
        $s->execute([$provider]);
        return (bool)$s->fetchColumn();
    }

    // ---------------------------------------------------------------- reconciliation

    /**
     * Import charges from an invoice or usage export. Idempotent on (provider, external_ref).
     * @param list<array{external_ref:string,amount_micros:int,currency:string,occurred_at:string,remote_ref?:?string}> $rows
     */
    public function importCharges(string $provider, array $rows, string $source, int $actor): int {
        if (!in_array($source, ['invoice', 'usage_export', 'manual'], true)) throw new InvalidArgumentException('Origen no válido');
        $ins = $this->db->prepare('INSERT IGNORE INTO provider_charges(provider,external_ref,remote_ref,amount_micros,currency,occurred_at,source,imported_by) VALUES(?,?,?,?,?,?,?,?)');
        $n = 0;
        foreach ($rows as $r) {
            $ref = (string)($r['external_ref'] ?? '');
            $remote = isset($r['remote_ref']) && $r['remote_ref'] !== '' ? (string)$r['remote_ref'] : null;
            $amount = $r['amount_micros'] ?? null;
            if (!preg_match('/^[A-Za-z0-9_.:\/-]{1,190}$/D', $ref) || ($remote !== null && !preg_match('/^[A-Za-z0-9_.:-]{1,190}$/D', $remote))
                || !is_int($amount) || $amount < 0 || !preg_match('/^[A-Z]{3}$/D', (string)($r['currency'] ?? ''))
                || !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/D', (string)($r['occurred_at'] ?? ''))) {
                throw new InvalidArgumentException('Fila de cargo no válida: '.mb_substr($ref, 0, 40));
            }
            $ins->execute([$provider, $ref, $remote, $amount, $r['currency'], $r['occurred_at'], $source, $actor]);
            $n += $ins->rowCount();
        }
        audit($this->db, $actor, null, 'spend.charges_import', $provider, ['rows' => count($rows), 'new' => $n, 'source' => $source]);
        return $n;
    }

    /**
     * Match charges to operations by remote reference. Charges explain settled,
     * submitted or uncertain operations; a charge nobody can explain suspends
     * the provider's grants until the operator acknowledges it.
     */
    public function reconcile(string $provider, int $actor): array {
        $report = ['matched' => 0, 'adjusted' => [], 'resolved_uncertain' => [], 'unexplained' => [], 'currency_mismatch' => [], 'pending_without_charge' => []];
        $charges = $this->db->prepare('SELECT * FROM provider_charges WHERE provider=? AND operation_id IS NULL AND acknowledged_by IS NULL ORDER BY id');
        $charges->execute([$provider]);
        foreach ($charges->fetchAll() as $c) {
            $op = null;
            if ($c['remote_ref'] !== null) {
                $s = $this->db->prepare('SELECT o.*, g.currency FROM spend_operations o JOIN spend_grants g ON g.id=o.grant_id WHERE o.provider=? AND o.remote_ref=?');
                $s->execute([$provider, $c['remote_ref']]);
                $op = $s->fetch() ?: null;
            }
            if (!$op) { $report['unexplained'][] = $c; continue; }
            if ($op['currency'] !== $c['currency']) { $report['currency_mismatch'][] = $c; continue; }
            $this->db->prepare('UPDATE provider_charges SET operation_id=? WHERE id=?')->execute([$op['id'], $c['id']]);
            $report['matched']++;
            if (in_array($op['status'], ['submitted', 'uncertain', 'reserved'], true)) {
                $this->settle((int)$op['id'], (int)$c['amount_micros']);
                if ($op['status'] === 'uncertain') $report['resolved_uncertain'][] = (int)$op['id'];
            } elseif ($op['status'] === 'settled') {
                $billed = (int)$this->db->query('SELECT COALESCE(SUM(amount_micros),0) FROM provider_charges WHERE operation_id='.(int)$op['id'])->fetchColumn();
                if ($billed !== (int)$op['actual_micros']) {
                    $this->tx(function () use ($op, $billed) {
                        $this->db->prepare('UPDATE spend_grants SET spent_micros=GREATEST(0,spent_micros+?) WHERE id=?')->execute([$billed - (int)$op['actual_micros'], $op['grant_id']]);
                        $this->db->prepare('UPDATE spend_operations SET actual_micros=? WHERE id=?')->execute([$billed, $op['id']]);
                        if ($billed > (int)$op['max_micros']) $this->db->prepare("UPDATE spend_grants SET status='suspended',status_reason='Factura superior al máximo autorizado' WHERE id=? AND status='approved'")->execute([$op['grant_id']]);
                    });
                    $report['adjusted'][] = ['operation' => (int)$op['id'], 'recorded' => (int)$op['actual_micros'], 'invoiced' => $billed];
                }
            }
        }
        if ($report['unexplained'] || $report['currency_mismatch']) {
            $this->db->prepare("UPDATE spend_grants SET status='suspended',status_reason='Cargos sin explicar en la conciliación' WHERE provider=? AND status='approved'")->execute([$provider]);
            $this->notify(null, 'admin', 'error', 'spend_unexplained', sprintf('%d cargo(s) de %s sin operación asociada. Autorizaciones suspendidas hasta revisarlos.',
                count($report['unexplained']) + count($report['currency_mismatch']), $provider), null);
        }
        // Idempotent follow-up for known terminal RunPod jobs, even if a previous
        // reconciliation stopped after matching the provider charge.
        if($provider==='runpod'){
            require_once __DIR__.'/CostEngine.php';
            $cost=new CostEngine($this->db);
            foreach(['voice_jobs','audio_jobs','neural_jobs'] as $table){
                $rows=$this->db->query("SELECT j.id,j.reservation_id,o.actual_micros FROM $table j JOIN spend_operations o ON o.id=j.spend_operation_id AND o.tenant_id=j.tenant_id WHERE o.provider='runpod' AND o.status='settled' AND j.status IN ('done','failed') AND j.reservation_id IS NOT NULL AND EXISTS (SELECT 1 FROM provider_charges c WHERE c.operation_id=o.id)")->fetchAll();
                foreach($rows as $j){
                    $actual=(int)$j['actual_micros'];$cost->reconcileInvoice((int)$j['reservation_id'],$actual);
                    $this->db->prepare("UPDATE $table SET cost_micros=? WHERE id=?")->execute([$actual,(int)$j['id']]);
                }
            }
        }
        $p = $this->db->prepare("SELECT id,status,remote_ref,max_micros FROM spend_operations WHERE provider=? AND status IN ('submitted','uncertain')");
        $p->execute([$provider]);
        $report['pending_without_charge'] = $p->fetchAll();
        audit($this->db, $actor, null, 'spend.reconcile', $provider, ['matched' => $report['matched'], 'unexplained' => count($report['unexplained'])]);
        return $report;
    }

    /** Operator explains a charge that belongs to no request (e.g. storage). It is added to the grant spend if given. */
    public function acknowledgeCharge(int $chargeId, array $actor, string $note, ?int $grantId = null): void {
        if (empty($actor['platform_admin'])) throw new InvalidArgumentException('Solo la superadministración');
        if (mb_strlen(trim($note)) < 5) throw new InvalidArgumentException('Explica el cargo');
        $this->tx(function () use ($chargeId, $actor, $note, $grantId) {
            $s = $this->db->prepare('SELECT * FROM provider_charges WHERE id=? AND operation_id IS NULL AND acknowledged_by IS NULL FOR UPDATE');
            $s->execute([$chargeId]);
            $c = $s->fetch();
            if (!$c) throw new InvalidArgumentException('Cargo no pendiente');
            if ($grantId !== null) {
                $g = $this->lockGrant($grantId);
                if ($g['provider'] !== $c['provider'] || $g['currency'] !== $c['currency']) throw new InvalidArgumentException('La autorización no corresponde al cargo');
                $this->db->prepare('UPDATE spend_grants SET spent_micros=spent_micros+? WHERE id=?')->execute([$c['amount_micros'], $grantId]);
            }
            $this->db->prepare('UPDATE provider_charges SET acknowledged_by=?,acknowledged_note=? WHERE id=?')->execute([(int)$actor['id'], mb_substr($note, 0, 300), $chargeId]);
        });
        audit($this->db, (int)$actor['id'], null, 'spend.charge_ack', 'charge:'.$chargeId, ['grant' => $grantId]);
    }

    // ---------------------------------------------------------------- internals

    /** $exhausted receives a matching grant that could cover this request's size but has run out, so callers can alert. */
    private function findGrant(int $tenant, string $payer, string $provider, string $model, string $operation, string $currency, int $maximum, ?array &$exhausted = null): ?array {
        $s = $this->db->prepare("SELECT * FROM spend_grants
            WHERE status='approved' AND expires_at>UTC_TIMESTAMP() AND payer=? AND provider=?
              AND (tenant_id=? OR (tenant_id=0 AND payer='platform'))
              AND model IN ('*',?) AND operation IN ('*',?)
            ORDER BY tenant_id DESC, model='*', operation='*', id
            FOR UPDATE");
        $s->execute([$payer, $provider, $tenant, $model, $operation]);
        foreach ($s->fetchAll() as $g) {
            if ($g['currency'] !== $currency || $maximum > (int)$g['max_per_request_micros']) continue;
            if ($maximum <= (int)$g['max_total_micros'] - (int)$g['reserved_micros'] - (int)$g['spent_micros']) { $exhausted = null; return $g; }
            $exhausted ??= $g;
        }
        return null;
    }

    /** One warning per grant and limit when reserved plus spent reaches SPEND_WARN_RATIO of its total. */
    private function warnUsage(int $grantId): void {
        $s = $this->db->prepare('SELECT * FROM spend_grants WHERE id=?'); $s->execute([$grantId]); $g = $s->fetch();
        if (!$g || (int)$g['max_total_micros'] < 1) return;
        $used = (int)$g['reserved_micros'] + (int)$g['spent_micros'];
        if ($used < SPEND_WARN_RATIO * (int)$g['max_total_micros']) return;
        $what = $g['budget_id'] !== null ? 'El presupuesto mensual de '.$g['provider'].' ('.$g['budget_period'].')' : 'La autorización de gasto #'.$g['id'].' de '.$g['provider'];
        $this->notify($g['payer'] === 'client' ? (int)$g['tenant_id'] : null, $g['payer'] === 'client' ? 'both' : 'admin', 'warning', 'spend_grant_threshold',
            sprintf('%s ha llegado al %d %% (%s de %s).', $what, (int)floor(100 * $used / (int)$g['max_total_micros']), money($used, $g['currency']), money((int)$g['max_total_micros'], $g['currency'])),
            'spend_warn:'.$g['id'].':'.$g['max_total_micros']);
    }

    private function ticket(array $op): SpendTicket {
        return new SpendTicket((int)$op['id'], (int)$op['grant_id'], (int)$op['tenant_id'], $op['provider'], $op['model'], $op['operation'],
            (int)$op['max_micros'], json_decode((string)$op['quote'], true, 16, JSON_THROW_ON_ERROR));
    }

    private function lockGrant(int $id): array {
        $s = $this->db->prepare('SELECT * FROM spend_grants WHERE id=? FOR UPDATE');
        $s->execute([$id]);
        $g = $s->fetch();
        if (!$g) throw new InvalidArgumentException('Autorización inexistente');
        return $g;
    }

    private function lockOp(int $id): array {
        // Lock order: grant, then operation (same as begin()).
        $s = $this->db->prepare('SELECT grant_id FROM spend_operations WHERE id=?');
        $s->execute([$id]);
        $gid = $s->fetchColumn();
        if ($gid === false) throw new InvalidArgumentException('Operación inexistente');
        $this->lockGrant((int)$gid);
        $s = $this->db->prepare('SELECT * FROM spend_operations WHERE id=? FOR UPDATE');
        $s->execute([$id]);
        return $s->fetch();
    }

    private function assertAuthority(array $g, array $actor): void {
        if (!empty($actor['platform_admin'])) return;
        if ($g['payer'] === 'client' && (int)($actor['tenant'] ?? 0) === (int)$g['tenant_id'] && (ROLES[$actor['role'] ?? ''] ?? 0) >= ROLES['admin']) return;
        throw new InvalidArgumentException($g['payer'] === 'platform' ? 'Solo la superadministración autoriza gasto de la plataforma' : 'Solo una persona administradora del cliente puede autorizar su gasto');
    }

    private function assertRecentDate(string $date, int $maxDays, string $what): void {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        if (!$d || $d > $today) throw new InvalidArgumentException("$what necesita una fecha válida");
        if ($d < $today->modify("-$maxDays days")) throw new SpendBlocked("$what tiene más de $maxDays días: vuelve a comprobarla");
    }

    private function scope(string $provider, string $model, string $operation, bool $wildcards): void {
        if (!preg_match('/^[a-z0-9_-]{2,30}$/D', $provider)) throw new InvalidArgumentException('Proveedor no válido');
        foreach ([$model, $operation] as $v) {
            if ($wildcards && $v === '*') continue;
            if (!preg_match('/^[A-Za-z0-9_.:\/-]{1,190}$/D', $v)) throw new InvalidArgumentException('Modelo u operación no válidos');
        }
        if (strlen($operation) > 40) throw new InvalidArgumentException('Operación demasiado larga');
    }

    private function notify(?int $tenant, string $audience, string $level, string $kind, string $message, ?string $dedupe): void {
        try { (new CostEngine($this->db))->notify($tenant, $audience, $level, $kind, $message, $dedupe); }
        catch (Throwable) { error_log('SpendGuard notification failed: '.$kind); }
    }

    private function tx(callable $fn): mixed {
        for ($i = 0; ; $i++) {
            $this->db->beginTransaction();
            try {
                $r = $fn();
                $this->db->commit();
                return $r;
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                $deadlock = $e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0), [1213, 1205], true);
                if (!$deadlock || $i >= 4) throw $e;
                usleep(random_int(10000, 30000) * (1 << $i));
            }
        }
    }
}

/** Quote for catalog-priced LLM routes (prices in ai_models, verified_at required and recent). */
function spend_llm_quote(array $model, int $promptTokens, int $maxOutputTokens, string $currency): array {
    $in = $model['input_micros_per_mtok'] ?? null;
    $out = $model['output_micros_per_mtok'] ?? null;
    if ($in === null || $out === null) throw new SpendQuoteUnavailable('Modelo sin precio por token');
    $verified = (string)($model['verified_at'] ?? '');
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $verified, new DateTimeZone('UTC'));
    if (!$d || $d < (new DateTimeImmutable('today', new DateTimeZone('UTC')))->modify('-'.SPEND_PROFILE_MAX_AGE_DAYS.' days')) {
        throw new SpendQuoteUnavailable('El precio de '.$model['model'].' no está verificado en los últimos '.SPEND_PROFILE_MAX_AGE_DAYS.' días');
    }
    $usage = intdiv($promptTokens * (int)$in + $maxOutputTokens * (int)$out + 999_999, 1_000_000);
    return [
        'provider' => (string)$model['provider'], 'model' => (string)$model['model'], 'operation' => 'chat',
        'currency' => $currency, 'unit' => 'token', 'units' => $promptTokens + $maxOutputTokens,
        'components' => ['usage' => $usage, 'startup' => 0, 'idle' => 0, 'storage' => 0, 'transfer' => 0, 'retries' => 0, 'cancellation' => 0],
        'duration_seconds' => null, 'subtotal' => $usage, 'tax_rate_bp' => 0, 'tax' => 0, 'max_total' => $usage,
        'profile_verified_at' => $verified, 'source_url' => 'catalog',
        'notes' => ['usage' => 'Máximo con max_tokens fijado en la petición: el proveedor no genera más salida.'],
    ];
}

/** Free LLM routes: usable only when the operator attested how the account cannot be charged. */
function spend_free_quota_allowed(array $model): bool {
    if (($model['cost_class'] ?? '') !== 'free_quota') return true;
    if (!isset(FREE_QUOTA_ATTESTATIONS[$model['billing_attestation'] ?? ''])) return false;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($model['billing_attested_at'] ?? ''), new DateTimeZone('UTC'));
    return $d !== false && $d >= (new DateTimeImmutable('today', new DateTimeZone('UTC')))->modify('-'.FREE_QUOTA_ATTESTATION_MAX_AGE_DAYS.' days');
}
