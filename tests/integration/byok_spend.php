<?php
declare(strict_types=1);
// Runway and ElevenLabs with the client's own key (BYOK): still need the client's spend grant.
// Simulated transports, no network.
require __DIR__.'/bootstrap.php';
require_once TEST_ROOT.'/src/Runway.php';
require_once TEST_ROOT.'/src/ElevenLabs.php';

$db = test_db_fresh();
$guard = new SpendGuard($db);
$tA = test_tenant($db, 'BYOK A');
$tB = test_tenant($db, 'BYOK B');
foreach ([$tA, $tB] as $t) $db->prepare("INSERT INTO brands(tenant_id,name,context) VALUES(?,?,'')")->execute([$t, 'Marca '.$t]);
$bA = (int)$db->query("SELECT id FROM brands WHERE tenant_id=$tA")->fetchColumn();
$config = ['oauth_encryption_key' => base64_encode(random_bytes(32))];
provider_account_save($db, $config, $tA, 'runway', 'rw_key_tenant_a_0123456789');
provider_account_save($db, $config, $tA, 'elevenlabs', 'el_key_tenant_a_0123456789');
$root = ['id' => 1, 'platform_admin' => true, 'tenant' => 0, 'role' => 'owner'];
$adminA = ['id' => 2, 'platform_admin' => false, 'tenant' => $tA, 'role' => 'admin'];
$today = gmdate('Y-m-d');
$grantFor = function (string $provider, string $model, string $op, int $units, int $max) use ($guard, $db, $adminA, $tA, $today): int {
    $id = $guard->requestGrant($adminA, ['payer' => 'client', 'tenant_id' => $tA, 'provider' => $provider, 'model' => $model, 'operation' => $op,
        'max_total_micros' => $max, 'max_per_request_micros' => $max, 'ceiling_basis' => 'prepaid_no_autoreload', 'ceiling_amount_micros' => $max * 10,
        'ceiling_evidence' => 'Créditos prepago del cliente, sin recarga automática', 'ceiling_attested_at' => $today,
        'expires_at' => gmdate('Y-m-d', time() + 20 * 86400), 'sample_units' => $units]);
    $guard->approveGrant($id, $adminA, (string)$db->query("SELECT quote_hash FROM spend_grants WHERE id=$id")->fetchColumn());
    return $id;
};

// ---------------- Runway: 12 credits/s × 0,01 USD = 120 000 micros per output second.
$posts = 0; $mode = 'ok';
$rw = function (string $method, string $url, string $key, ?array $body) use (&$posts, &$mode) {
    if ($key !== 'rw_key_tenant_a_0123456789') return ['status' => 401, 'body' => ''];
    if ($method === 'POST') {
        $posts++;
        if ($mode === 'timeout') return ['status' => 0, 'body' => ''];
        if ($mode === 'reject') return ['status' => 400, 'body' => '{"error":"bad"}'];
        return ['status' => 200, 'body' => json_encode(['id' => sprintf('%08x-0000-4000-8000-%012x', $posts, $posts)])];
    }
    return ['status' => 200, 'body' => json_encode(['status' => 'FAILED'])];
};
$nonce = fn() => bin2hex(random_bytes(32));
runway_enqueue($db, $config, $tA, $bA, 'Plano cenital de una taza de café', $n1 = $nonce());
runway_work($db, $config, $rw);
check($posts === 0 && $db->query("SELECT status FROM media_generation WHERE request_nonce='$n1'")->fetchColumn() === 'failed', 'Runway BYOK without grant: nothing sent');
check((int)$db->query("SELECT COUNT(*) FROM notifications WHERE kind='spend_blocked' AND tenant_id=$tA")->fetchColumn() === 1, 'client told why');

$guard->setProfile('runway', 'gen4.5', 'text_to_video', ['currency' => 'USD', 'unit' => 'output_second', 'micros_per_munit' => 120_000_000_000, 'startup_max_seconds' => 0,
    'idle_seconds' => 0, 'overhead_micros_per_second' => 0, 'provider_retries' => 0, 'storage_micros_per_request' => 0, 'transfer_micros_per_request' => 0,
    'tax_rate_bp' => 0, 'max_units' => 10], 'https://docs.dev.runwayml.com/guides/pricing/', $today, 1);
check($guard->quote('runway', 'gen4.5', 'text_to_video', 5)['max_total'] === 600_000, 'Runway 5 s = 0,60 USD maximum');
$rg = $grantFor('runway', 'gen4.5', 'text_to_video', 5, 1_200_000);

runway_enqueue($db, $config, $tA, $bA, 'Segundo plano de producto', $n2 = $nonce());
runway_work($db, $config, $rw);
$row = $db->query("SELECT * FROM media_generation WHERE request_nonce='$n2'")->fetch();
check($posts === 1 && $row['status'] === 'running' && $guard->operation((int)$row['spend_operation_id'])['status'] === 'submitted', 'Runway sent once with ticket');
$db->exec("UPDATE media_generation SET updated_at=UTC_TIMESTAMP()-INTERVAL 1 MINUTE WHERE id=".(int)$row['id']);
runway_work($db, $config, $rw);
check($db->query("SELECT status FROM media_generation WHERE id=".(int)$row['id'])->fetchColumn() === 'failed', 'remote failure recorded');
check((int)$db->query("SELECT spent_micros FROM spend_grants WHERE id=$rg")->fetchColumn() === 600_000, 'failed task settled at maximum until invoice');

$mode = 'timeout';
runway_enqueue($db, $config, $tA, $bA, 'Tercer plano, red caída', $n3 = $nonce());
runway_work($db, $config, $rw);
$row = $db->query("SELECT * FROM media_generation WHERE request_nonce='$n3'")->fetch();
check($row['status'] === 'uncertain' && $guard->operation((int)$row['spend_operation_id'])['status'] === 'uncertain', 'timeout after POST is uncertain');
runway_work($db, $config, $rw);
check($posts === 2, 'uncertain Runway task never resent');
runway_enqueue($db, $config, $tA, $bA, 'Cuarto plano', $n4 = $nonce());
runway_work($db, $config, $rw);
check($posts === 2 && $db->query("SELECT status FROM media_generation WHERE request_nonce='$n4'")->fetchColumn() === 'failed', 'grant exhausted (spent + uncertain reserved): blocked');

// ---------------- ElevenLabs: 0,30 USD per 1 000 characters = 300 micros per character.
$el = 0; $elMode = 'ok';
$elHttp = function (string $url, array $headers, string $body, $out, int $limit) use (&$el, &$elMode): int {
    $el++;
    if ($elMode === 'reject') return 422;
    if ($elMode === 'gateway') return 504;
    fwrite($out, "\xFF\xFB\x90\x64".str_repeat("\x00", 400));
    return 200;
};
$text = 'Bon dia, això és una prova.';
expect(SpendQuoteUnavailable::class, fn() => eleven_generate($db, $config, $tA, $bA, 'voice_abcdefghij', 'es', 'eleven_v3', $text, bin2hex(random_bytes(24)), $elHttp), 'ElevenLabs without tariff blocked');
$guard->setProfile('elevenlabs', 'eleven_v3', 'tts', ['currency' => 'USD', 'unit' => 'character', 'micros_per_munit' => 300_000_000, 'startup_max_seconds' => 0,
    'idle_seconds' => 0, 'overhead_micros_per_second' => 0, 'provider_retries' => 0, 'storage_micros_per_request' => 0, 'transfer_micros_per_request' => 0,
    'tax_rate_bp' => 0, 'max_units' => 5000], 'https://elevenlabs.io/pricing/api', $today, 1);
expect(SpendBlocked::class, fn() => eleven_generate($db, $config, $tA, $bA, 'voice_abcdefghij', 'es', 'eleven_v3', $text, bin2hex(random_bytes(24)), $elHttp), 'BYOK is not authorization');
check($el === 0, 'nothing sent to ElevenLabs without grant');
$eg = $grantFor('elevenlabs', 'eleven_v3', 'tts', 100, 50_000);
$k = bin2hex(random_bytes(24));
$res = eleven_generate($db, $config, $tA, $bA, 'voice_abcdefghij', 'es', 'eleven_v3', $text, $k, $elHttp);
check($res > 0 && $el === 1 && (int)$db->query("SELECT spent_micros FROM spend_grants WHERE id=$eg")->fetchColumn() === mb_strlen($text) * 300, 'narration stored and billed per character');
expect(SpendDoNotResubmit::class, fn() => eleven_generate($db, $config, $tA, $bA, 'voice_abcdefghij', 'es', 'eleven_v3', $text, $k, $elHttp), 'same request key cannot be sent twice');
$elMode = 'gateway';
$k2 = bin2hex(random_bytes(24));
expect(RemoteOutcomeUncertain::class, fn() => eleven_generate($db, $config, $tA, $bA, 'voice_abcdefghij', 'es', 'eleven_v3', $text, $k2, $elHttp), 'gateway error is uncertain');
expect(SpendDoNotResubmit::class, fn() => eleven_generate($db, $config, $tA, $bA, 'voice_abcdefghij', 'es', 'eleven_v3', $text, $k2, $elHttp), 'uncertain narration not resent');
$elMode = 'reject';
$before = (int)$db->query("SELECT reserved_micros FROM spend_grants WHERE id=$eg")->fetchColumn();
expect(RuntimeException::class, fn() => eleven_generate($db, $config, $tA, $bA, 'voice_abcdefghij', 'es', 'eleven_v3', $text, bin2hex(random_bytes(24)), $elHttp), 'explicit rejection');
check((int)$db->query("SELECT reserved_micros FROM spend_grants WHERE id=$eg")->fetchColumn() === $before, 'rejection releases its reservation');
check($el === 3, 'exactly three requests reached ElevenLabs');
// Tenant B cannot use A's grant even with its own brand.
$bB = (int)$db->query("SELECT id FROM brands WHERE tenant_id=$tB")->fetchColumn();
provider_account_save($db, $config, $tB, 'elevenlabs', 'el_key_tenant_b_0123456789');
expect(SpendBlocked::class, fn() => eleven_generate($db, $config, $tB, $bB, 'voice_abcdefghij', 'es', 'eleven_v3', $text, bin2hex(random_bytes(24)), $elHttp), 'grant isolated per client');
echo 'BYOK spend integration OK ('.test_checks()." checks)\n";
