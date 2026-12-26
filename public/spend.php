<?php
declare(strict_types=1);
// Autorizaciones de gasto: tarifas verificadas, presupuesto desglosado, aprobación,
// parada de emergencia y conciliación con facturas. Ver src/SpendGuard.php.
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AdminNavigation.php';
require_once __DIR__.'/../src/SpendGuard.php';
session_boot();
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');
$db = db();
$ctx = auth_context($db);
if (!$ctx) { header('Location: index.php'); exit; }
$user = $ctx['user'];
$isRoot = (bool)$user['platform_admin'] && empty($ctx['acting']);
$tenant = (int)$ctx['tenant'];
$isClientAdmin = $tenant > 0 && (ROLES[$user['role']] ?? 0) >= ROLES['admin'];
if (!$isRoot && !$isClientAdmin) { http_response_code(403); exit('Solo administración'); }
$actor = ['id' => (int)$user['id'], 'platform_admin' => $isRoot, 'tenant' => $tenant, 'role' => (string)$user['role']];
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$guard = new SpendGuard($db);
$flash = ''; $error = ''; $report = null;
$units = ['second' => 'segundo de GPU', 'output_second' => 'segundo de vídeo', 'character' => 'carácter', 'token' => 'token', 'image' => 'imagen', 'request' => 'solicitud'];
$statusLabel = ['pending' => 'Pendiente', 'approved' => 'Aprobada', 'suspended' => 'Suspendida', 'revoked' => 'Revocada', 'expired' => 'Caducada',
    'reserved' => 'Reservada', 'submitted' => 'Enviada', 'uncertain' => 'Incierta', 'settled' => 'Liquidada', 'released' => 'Liberada'];

function spend_int(string $k, int $min = 0, int $max = PHP_INT_MAX): int {
    $v = filter_var($_POST[$k] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($v === false) throw new InvalidArgumentException('Valor no válido: '.$k);
    return $v;
}
function spend_str(string $k, int $max = 190): string {
    $v = trim((string)($_POST[$k] ?? ''));
    if (mb_strlen($v) > $max) throw new InvalidArgumentException('Texto demasiado largo: '.$k);
    return $v;
}

if ($_SERVER['REQUEST_METHOD']==='GET'&&($_GET['live']??'')==='runpod') {
    if(!$isRoot){http_response_code(403);exit;}
    session_write_close();
    require_once __DIR__.'/../src/SpendOverview.php';
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(spend_live_runpod($db,$guard,studio_config()),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    exit;
}
$guard->expireGrants();
try { $guard->renewBudgets(); } catch (Throwable $e) { error_log('Budget renewal failed'); }
$budgetPreview = null; $budgetQuote = null;
/** Read-only RunPod balance refresh; failures keep the previous verification. */
function spend_refresh_runpod(PDO $db, SpendGuard $guard): void {
    try {
        require_once __DIR__.'/../src/Gpu.php';
        $key = service_key($db, studio_config(), 'runpod');
        if ($key !== '') $guard->refreshRunPodBalance(static fn() => (new RunPod($key))->accountSnapshot(), 0);
    } catch (Throwable) { error_log('RunPod balance refresh unavailable'); }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit; }
    try {
        switch ((string)($_POST['action'] ?? '')) {
            case 'gpu_batch':
                if(!$isRoot)throw new InvalidArgumentException('Solo la superadministración verifica tarifas');
                if(($_POST['confirmed']??'')!=='1')throw new InvalidArgumentException('Confirma los máximos reales de todos los endpoints seleccionados.');
                require_once __DIR__.'/../src/RunPodBatch.php';
                $selected=$_POST['endpoint']??[];$rates=$_POST['rate']??[];
                if(!is_array($selected)||!is_array($rates)||count($selected)>4)throw new InvalidArgumentException('Selección no válida');
                $terms=['startup_max_seconds'=>spend_int('startup',0,3600),'provider_retries'=>spend_int('retries',0,5),'storage_micros_per_request'=>money_parse(spend_str('storage',30)),'transfer_micros_per_request'=>money_parse(spend_str('transfer',30)),'tax_rate_bp'=>spend_int('tax_bp',0,10000),'max_units'=>spend_int('max_units',1,3600)];
                $key=service_key($db,studio_config(),'runpod');
                if($key==='')throw new InvalidArgumentException('Falta la credencial RunPod');
                $plan=runpod_batch_plan($db,runpod_endpoint_config($key),$selected,$rates,$terms);
                if(($_POST['mode']??'')==='save'){
                    runpod_batch_save($db,$plan,(int)$user['id']);$flash=count($plan).' tarifas verificadas guardadas. No se han autorizado gastos ni lanzado trabajos.';
                }else{
                    $batchQuotes=$plan;$flash='Presupuesto máximo calculado. Todavía no se ha guardado ninguna tarifa.';
                }
                break;
            case 'profile':
                if (!$isRoot) throw new InvalidArgumentException('Solo la superadministración verifica tarifas');
                $profile = [
                    'currency' => strtoupper(spend_str('currency', 3)), 'unit' => spend_str('unit', 20),
                    'micros_per_munit' => money_parse(spend_str('price', 30)) * 1_000_000,
                    'startup_max_seconds' => spend_int('startup', 0, 3600), 'idle_seconds' => spend_int('idle', 0, 3600),
                    'overhead_micros_per_second' => money_parse(spend_str('overhead', 30)),
                    'provider_retries' => spend_int('retries', 0, 5),
                    'storage_micros_per_request' => money_parse(spend_str('storage', 30)),
                    'transfer_micros_per_request' => money_parse(spend_str('transfer', 30)),
                    'tax_rate_bp' => (int)round((float)str_replace(',', '.', spend_str('tax', 6)) * 100),
                    'max_units' => spend_int('max_units', 1, 10_000_000),
                ];
                $guard->setProfile(spend_str('provider', 30), spend_str('model'), spend_str('operation', 40), $profile, spend_str('source', 500), spend_str('verified_at', 10), (int)$user['id']);
                $flash = 'Tarifa verificada guardada.';
                break;
            case 'request':
                // A RunPod envelope above the attested ceiling needs a balance read in the last 24 h:
                // read it now from the API (read-only) instead of refusing an equivalent request later.
                if (spend_str('provider', 30) === 'runpod') spend_refresh_runpod($db, $guard);
                $payer = $isRoot ? spend_str('payer', 10) : 'client';
                $grantTenant = $isRoot ? spend_int('tenant', 0) : $tenant;
                $guard->requestGrant($actor, [
                    'payer' => $payer, 'tenant_id' => $grantTenant, 'provider' => spend_str('provider', 30),
                    'model' => spend_str('model') ?: '*', 'operation' => spend_str('operation', 40) ?: '*',
                    'sample_model' => spend_str('sample_model'), 'sample_operation' => spend_str('sample_operation', 40),
                    'max_total_micros' => money_parse(spend_str('max_total', 30)), 'max_per_request_micros' => money_parse(spend_str('max_request', 30)),
                    'ceiling_basis' => spend_str('basis', 30), 'ceiling_amount_micros' => money_parse(spend_str('ceiling', 30)),
                    'ceiling_evidence' => spend_str('evidence', 500), 'ceiling_attested_at' => spend_str('attested_at', 10),
                    'expires_at' => spend_str('expires_at', 10), 'sample_units' => spend_int('sample_units', 1),
                ]);
                $flash = 'Autorización solicitada. Revisa el presupuesto desglosado y apruébala para activarla.';
                break;
            case 'budget_preview':
            case 'budget_create':
                $budget = ['payer' => $isRoot ? spend_str('payer', 10) : 'client', 'tenant_id' => $isRoot ? spend_int('tenant', 0) : $tenant,
                    'provider' => spend_str('provider', 30), 'model' => spend_str('model') ?: '*', 'operation' => spend_str('operation', 40) ?: '*',
                    'sample_model' => spend_str('sample_model'), 'sample_operation' => spend_str('sample_operation', 40), 'sample_units' => spend_int('sample_units', 1),
                    'monthly_micros' => money_parse(spend_str('monthly', 30)), 'per_request_micros' => money_parse(spend_str('per_request', 30)),
                    'ceiling_basis' => spend_str('basis', 30), 'ceiling_evidence' => spend_str('evidence', 500), 'valid_until' => spend_str('valid_until', 10)];
                if ($_POST['action'] === 'budget_preview') {
                    $budgetQuote = $guard->quote($budget['provider'], $budget['model'] === '*' ? $budget['sample_model'] : $budget['model'], $budget['operation'] === '*' ? $budget['sample_operation'] : $budget['operation'], $budget['sample_units']);
                    $budgetPreview = $_POST;
                    break;
                }
                if (($_POST['confirmed'] ?? '') !== '1') throw new InvalidArgumentException('Confirma el presupuesto mensual antes de aprobarlo.');
                $guard->createBudget($actor, $budget + ['quote_hash' => spend_str('quote_hash', 64)]);
                $flash = 'Presupuesto mensual aprobado. Se renueva cada mes con los mismos límites hasta su fecha final; no se ha lanzado ningún trabajo.';
                break;
            case 'budget_status':
                $guard->setBudgetStatus(spend_int('budget', 1), spend_str('status', 10), $actor, spend_str('reason', 300));
                $flash = ['active' => 'Presupuesto reanudado.', 'paused' => 'Presupuesto pausado: no se aceptan nuevas generaciones con cargo a él.', 'revoked' => 'Presupuesto finalizado.'][$_POST['status']] ?? 'Hecho.';
                break;
            case 'amend':
                spend_refresh_runpod($db, $guard);
                $guard->amendGrant(spend_int('grant', 1), $actor, money_parse(spend_str('max_total', 30)), money_parse(spend_str('max_request', 30)), spend_str('expires_at', 10));
                $flash = 'Autorización actualizada sin revocarla.';
                break;
            case 'budget_amend':
                $guard->amendBudget(spend_int('budget', 1), $actor, money_parse(spend_str('monthly', 30)), money_parse(spend_str('per_request', 30)), spend_str('valid_until', 10));
                $flash = 'Presupuesto mensual actualizado; los nuevos límites ya se aplican este mes.';
                break;
            case 'approve':
                $guard->approveGrant(spend_int('grant', 1), $actor, spend_str('quote_hash', 64));
                $flash = 'Autorización aprobada.';
                break;
            case 'revoke':
                $guard->revokeGrant(spend_int('grant', 1), $actor, spend_str('reason', 300) ?: 'Revocada desde la interfaz');
                $flash = 'Autorización revocada.';
                break;
            case 'stop':
                $inflight = $guard->stop(spend_str('provider', 30) ?: '*', $actor, spend_str('reason', 300) ?: 'Parada manual');
                $flash = 'Parada activada. '.count($inflight).' trabajo(s) en curso: ejecuta «php bin/spend.php cancel» para cancelarlos en el proveedor.';
                break;
            case 'resume':
                $guard->resume(spend_str('provider', 30), $actor);
                $flash = 'Parada levantada. Las autorizaciones suspendidas deben aprobarse de nuevo.';
                break;
            case 'attest':
                if (!$isRoot) throw new InvalidArgumentException('Solo la superadministración');
                $kind = spend_str('attestation', 30);
                $evidence = spend_str('evidence', 500);
                if ($kind !== '' && (!isset(FREE_QUOTA_ATTESTATIONS[$kind]) || mb_strlen($evidence) < 10)) throw new InvalidArgumentException('Indica la protección y su evidencia');
                $attestModel = $db->prepare("SELECT provider FROM ai_models WHERE id=? AND cost_class='free_quota'"); $attestModel->execute([spend_int('model_id', 1)]);
                $attestProvider = (string)$attestModel->fetchColumn();
                $db->prepare("UPDATE ai_models SET billing_attestation=?,billing_attested_at=?,billing_evidence=? WHERE id=? AND cost_class='free_quota'")
                    ->execute([$kind ?: null, $kind ? gmdate('Y-m-d') : null, $kind ? $evidence : null, spend_int('model_id', 1)]);
                // Groq: the operator's check is bound to the exact key in use and persists, so the
                // worker's daily plan probe keeps the route instead of clearing it on the next tick.
                if ($attestProvider === 'groq') {
                    if ($kind) provider_key_confirm($db, 'groq', service_key($db, studio_config(), 'groq'), (int)$user['id']);
                    else $db->prepare('DELETE FROM provider_key_confirmations WHERE provider=?')->execute(['groq']);
                }
                audit($db, (int)$user['id'], null, 'spend.free_attest', 'model:'.(int)$_POST['model_id'], ['attestation' => $kind]);
                $flash = $kind ? 'Protección de la cuenta registrada.' : 'Ruta gratuita desactivada hasta nueva comprobación.';
                break;
            case 'account_verify':
                if (!$isRoot) throw new InvalidArgumentException('Solo la superadministración');
                $off = !empty($_POST['autoreload_off']);
                if (!empty($_POST['from_api'])) {
                    $snap = (new RunPod(service_key($db, studio_config(), 'runpod')))->accountSnapshot();
                    $guard->verifyAccount('runpod', 'USD', $snap['balance_micros'], $off, 'provider_api', 'API GraphQL myself.clientBalance', $actor);
                    $flash = 'Saldo leído de RunPod: '.money($snap['balance_micros'], 'USD').($snap['spend_per_hour_micros'] > 0 ? ' · AVISO: gasto activo de '.money($snap['spend_per_hour_micros'], 'USD').'/h' : '').'.';
                } else {
                    $guard->verifyAccount(spend_str('provider', 30), 'USD', money_parse(spend_str('balance', 20)), $off, 'operator', spend_str('note', 300), $actor);
                    $flash = 'Saldo registrado manualmente.';
                }
                break;
            case 'account_cap':
                if (!$isRoot) throw new InvalidArgumentException('Solo la superadministración');
                $guard->setAccountCap(spend_str('provider', 30), 'USD', money_parse(spend_str('cap', 20)), $actor, spend_str('reason', 300));
                $flash = 'Presupuesto de cuenta actualizado.';
                break;
            case 'charges':
                if (!$isRoot) throw new InvalidArgumentException('Solo la superadministración');
                $rows = [];
                foreach (preg_split('/\R/', (string)($_POST['csv'] ?? '')) as $line) {
                    if (trim($line) === '') continue;
                    $f = array_map('trim', str_getcsv($line));
                    if (count($f) !== 5) throw new InvalidArgumentException('Cada línea: referencia,trabajo_remoto,importe,moneda,fecha');
                    $rows[] = ['external_ref' => $f[0], 'remote_ref' => $f[1], 'amount_micros' => money_parse($f[2]), 'currency' => strtoupper($f[3]), 'occurred_at' => $f[4]];
                }
                $provider = spend_str('provider', 30);
                $n = $guard->importCharges($provider, $rows, spend_str('source', 20), (int)$user['id']);
                $report = $guard->reconcile($provider, (int)$user['id']);
                $flash = "$n cargo(s) nuevos importados y conciliados.";
                break;
            case 'ack':
                $g = trim((string)($_POST['grant'] ?? ''));
                $guard->acknowledgeCharge(spend_int('charge', 1), $actor, spend_str('note', 300), $g === '' ? null : (int)$g);
                $flash = 'Cargo explicado.';
                break;
            default:
                throw new InvalidArgumentException('Acción desconocida');
        }
    } catch (InvalidArgumentException | SpendBlocked | SpendQuoteUnavailable $e) {
        $error = $e->getMessage();
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$scope = $isRoot ? '' : ' AND payer=\'client\' AND tenant_id='.$tenant;
$grants = $db->query("SELECT g.*, t.name tenant_name FROM spend_grants g LEFT JOIN tenants t ON t.id=g.tenant_id WHERE 1=1$scope ORDER BY FIELD(g.status,'pending','approved','suspended','expired','revoked'), g.id DESC LIMIT 60")->fetchAll();
$ops = $db->query("SELECT o.*, g.currency FROM spend_operations o JOIN spend_grants g ON g.id=o.grant_id WHERE 1=1".($isRoot ? '' : ' AND o.tenant_id='.$tenant)." ORDER BY o.id DESC LIMIT 30")->fetchAll();
$profiles = $db->query('SELECT * FROM spend_price_profiles ORDER BY provider, model, operation')->fetchAll();
$switches = $isRoot ? $db->query('SELECT * FROM spend_switches WHERE stopped=1')->fetchAll() : [];
$free = $isRoot ? $db->query("SELECT id,provider,model,billing_attestation,billing_attested_at,billing_evidence FROM ai_models WHERE cost_class='free_quota' ORDER BY provider, model")->fetchAll() : [];
$pendingCharges = $isRoot ? $db->query('SELECT * FROM provider_charges WHERE operation_id IS NULL AND acknowledged_by IS NULL ORDER BY id DESC LIMIT 30')->fetchAll() : [];
$accountCaps = [];
if ($isRoot) foreach ($db->query('SELECT provider,currency FROM provider_account_caps ORDER BY provider')->fetchAll() as $c) $accountCaps[] = $c + $guard->accountUsage($c['provider'], $c['currency']);
$tenants = $isRoot ? $db->query('SELECT id,name FROM tenants ORDER BY name')->fetchAll() : [];
$today = gmdate('Y-m-d');
require_once __DIR__.'/../src/SpendOverview.php';
$overview = $isRoot ? spend_overview_runpod($db, $guard, studio_config()) : null;
// Pre-filled request for the next validation step; it only becomes a grant after explicit approval below.
$pre = [];
$gpuTariff=null;$gpuLive=null;$gpuSaved=[];
if($isRoot&&isset($_GET['gpu_tariff'])){
 $q=$db->prepare("SELECT id,model,capability,label,endpoint_ref,price_micros_per_second FROM ai_models WHERE id=? AND provider='runpod' AND kind='gpu'");$q->execute([(int)$_GET['gpu_tariff']]);$gpuTariff=$q->fetch(PDO::FETCH_ASSOC)?:null;
 if($gpuTariff){
  $gpuLive=$overview['endpoint_config'][$gpuTariff['endpoint_ref']]??null;
  foreach($profiles as $p)if($p['provider']==='runpod'&&$p['model']===$gpuTariff['model']&&$p['operation']===$gpuTariff['capability']){$gpuSaved=json_decode((string)$p['profile'],true)?:[];break;}
 }
}
if ($isRoot && ($_GET['pre'] ?? '') === 'video' && $overview) {
    $ep = gpu_endpoints($db, 'video')[0] ?? null;
    $q = $overview['next'][0]['quote'] ?? null;
    if ($ep && $q) $pre = ['payer' => 'client', 'tenant' => 1, 'provider' => 'runpod', 'model' => (string)$ep['model'], 'operation' => 'video', 'sample_units' => (int)$q['units'],
        'max_total' => money_input(2 * (int)$q['max_total'] + 10_000), 'max_request' => money_input((int)$q['max_total']), 'basis' => 'prepaid_no_autoreload',
        'ceiling' => money_input((int)($overview['balance'] ?? 0)), 'evidence' => 'Saldo prepago RunPod leído por API: '.money((int)($overview['balance'] ?? 0), 'USD').', recarga automática desactivada'];
}
if($isRoot&&isset($_GET['gpu_grant'])){
 require_once __DIR__.'/../src/ModelOperations.php';
 $s=$db->prepare("SELECT * FROM ai_models WHERE id=? AND provider='runpod' AND kind='gpu' AND enabled=1");$s->execute([(int)$_GET['gpu_grant']]);$endpoint=$s->fetch(PDO::FETCH_ASSOC);
 $spec=$endpoint?(model_operations_specs()[$endpoint['capability']]??null):null;
 if($spec&&$spec['units']!==null){
  try{
   $quote=$guard->quote('runpod',(string)$endpoint['model'],(string)$endpoint['capability'],$spec['units']);
   $pre=['payer'=>$spec['payer'],'tenant'=>$tenant,'provider'=>'runpod','model'=>$endpoint['model'],'operation'=>$endpoint['capability'],'sample_units'=>$quote['units'],'max_total'=>number_format($quote['max_total']/1000000,6,',',''),'max_request'=>number_format($quote['max_total']/1000000,6,',','')];
   // The operator must explicitly attest the actual provider ceiling, never infer it.
  }catch(RuntimeException $e){}
 }
}
// Shared RunPod monthly budget: one envelope for every RunPod engine (video, music, SFX, voice).
// Only a prefill; nothing is approved until the operator confirms the computed preview.
$bp = [];
if ($isRoot && isset($_GET['runpod_monthly'])) {
 require_once __DIR__.'/../src/ModelOperations.php';
 $specs=model_operations_specs();$account=$guard->accountUsage('runpod','USD');$quotes=[];$clientScope=max(0,(int)($_GET['gpu_client']??0));$payer=$clientScope?'client':'platform';if($clientScope){$check=$db->prepare('SELECT id FROM tenants WHERE id=? AND active=1');$check->execute([$clientScope]);if(!$check->fetchColumn())$error='Cliente no disponible.';}
 if(!$account['verified']||!$account['autoreload_confirmed']||empty($account['cap']))$error='Primero verifica el saldo y la recarga automática desactivada en Saldo y límites. No se crea ninguna autorización.';
 elseif(!$error){
  foreach(['video','music','sfx','tts'] as $capability){
   if(($specs[$capability]['payer']??'')!==$payer)continue;
   foreach(gpu_endpoints($db,$capability) as $ep){
    if(($specs[$capability]['units']??null)===null)continue;
    try{$quotes[]=$guard->quote('runpod',(string)$ep['model'],$capability,$specs[$capability]['units']);}catch(SpendQuoteUnavailable){}
   }
  }
  usort($quotes,static fn($a,$b)=>$b['max_total']<=>$a['max_total']);$q=$quotes[0]??null;
  if(!$q)$error='Falta una tarifa verificada de RunPod.';
  elseif((int)$q['max_total']>(int)$account['cap'])$error='La generación de ejemplo supera el techo mensual ya autorizado. Revisa las tarifas o elige un motor más económico.';
  else{
   $bp=['payer'=>$payer,'tenant'=>$clientScope,'provider'=>'runpod','model'=>'*','operation'=>'*','sample_model'=>$q['model'],'sample_operation'=>$q['operation'],'sample_units'=>$q['units'],'monthly'=>number_format($account['cap']/1000000,6,',',''),'per_request'=>number_format($q['max_total']/1000000,6,',',''),'basis'=>'prepaid_no_autoreload','evidence'=>'Verificación vigente de la cuenta RunPod: '.$account['verified_at'].'; recarga desactivada confirmada el '.$account['autoreload_attested_at'],'valid_until'=>gmdate('Y-m-d',strtotime('+12 months -1 day'))];
   $budgetPreview=$bp;$budgetQuote=$q;
  }
 }

}
if($isRoot&&isset($_GET['runpod_budget'])){
 require_once __DIR__.'/../src/ModelOperations.php';
 $specs=model_operations_specs();
 foreach(['video','music','sfx','tts'] as $capability){
  $ep=gpu_endpoints($db,$capability)[0]??null;
  if(!$ep)continue;
  try{$q=$guard->quote('runpod',(string)$ep['model'],$capability,$specs[$capability]['units']);}catch(SpendQuoteUnavailable){continue;}
  $account=$guard->accountUsage('runpod','USD');
  $pre=['payer'=>($_GET['payer']??'')==='client'?'client':'platform','tenant'=>0,'provider'=>'runpod','model'=>'*','operation'=>'*','sample_model'=>$ep['model'],'sample_operation'=>$capability,'sample_units'=>$q['units'],'max_total'=>'','max_request'=>number_format($q['max_total']/1000000,6,',',''),'basis'=>'prepaid_no_autoreload','ceiling'=>isset($overview['balance'])?number_format($overview['balance']/1000000,6,',',''):''];
  break;
 }
}
function tariff_decimal(?int $micros):string {return $micros===null?'':number_format($micros/1000000,6,'.','');}
function money_input(int $micros): string { return number_format(ceil($micros / 10_000) / 100, 2, ',', ''); }
/** Exact amount for an edit field (no rounding up): 2–6 decimals. */
function money_edit(int $micros): string { $v = rtrim(rtrim(number_format($micros / 1_000_000, 6, ',', ''), '0'), ','); return str_contains($v, ',') ? (strlen(explode(',', $v)[1]) < 2 ? $v.'0' : $v) : $v.',00'; }
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Autorizaciones de gasto · Creative Studio</title>
<link rel="stylesheet" href="style.css?v=20261215a11y"><link rel="stylesheet" href="studio.css?v=20261215a11y"><link rel="stylesheet" href="workspace.css?v=20261215a11y"><link rel="stylesheet" href="workspace-compact.css?v=1"><?php if($isRoot):?><script src="spend-live.js?v=2" defer></script><?php endif;?><link rel="stylesheet" href="platform-nav.css?v=2"><link rel="stylesheet" href="spend.css?v=4"></head>
<body><main class="campaign-workspace spend">
<div class="spend-context"><?=auth_banner($db)?></div><?=platform_navigation($db,'spend.php')?>
<header class="spend-page-heading"><div><p class="spend-eyebrow"><?= $isRoot ? 'ECONOMÍA DE LA PLATAFORMA' : 'ECONOMÍA DEL CLIENTE' ?></p><h1>Gasto y presupuestos</h1><p class="spend-intro">Consulta el saldo, controla tus límites y autoriza los gastos de los motores de IA.</p></div><div class="spend-heading-actions"><a class="spend-link" href="consumo.php">Ver consumo</a><a class="spend-primary-link" href="#solicitar">Nueva autorización</a></div></header>
<?php if($isRoot):?><section class="card"><h2>GPU bajo demanda</h2><p>Los motores propios y gratuitos son prioritarios. La GPU facturable exige una autorización vigente, tarifa verificada y saldo suficiente; no se amplían los límites automáticamente.</p><p><a class="button" href="models.php#gpu-operations">Comprobar motores y ejecutar pruebas autorizadas</a> <a class="button secondary" href="#presupuestos">Gestionar autorización compartida</a></p><p class="muted">RunPod: la política exige cero workers permanentes; comprueba la configuración efectiva del proveedor. Cada trabajo se verifica antes de enviarse. El almacenamiento puede tener coste independiente.</p></section><?php endif;?><p class="spend-policy"><strong>Control de gasto activo.</strong> Nada facturable se ejecuta sin una autorización aprobada con máximo, caducidad y techo garantizado por el proveedor. Una clave propia no autoriza gastos.</p>
<nav class="spend-nav" aria-label="Secciones de gasto"><?php if ($overview): ?><a href="#ov-title">Resumen</a><?php endif; ?><a href="#presupuestos">Presupuestos</a><a href="#autorizaciones">Autorizaciones</a><a href="#movimientos">Movimientos</a><?php if($isRoot):?><a href="#cuenta">Saldo y límites</a><a href="#tarifas">Tarifas</a><a href="#parada" class="spend-nav-danger">Emergencia</a><?php endif;?></nav>
<?php if ($overview) include __DIR__.'/partials/spend-overview.php'; ?>
<?php if ($flash): ?><p class="notice" role="status"><?=h($flash)?></p><?php endif ?>
<?php if ($error): ?><p class="notice error" role="alert"><?=h($error)?></p><?php endif ?>
<?php if ($switches): ?><section class="card danger"><h2>Parada de emergencia activa</h2><ul><?php foreach ($switches as $s): ?><li><strong><?=h($s['provider'] === '*' ? 'Todos los proveedores' : $s['provider'])?></strong>: <?=h($s['reason'])?>
<form method="post" class="inline"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="resume"><input type="hidden" name="provider" value="<?=h($s['provider'])?>"><button class="secondary">Levantar</button></form></li><?php endforeach ?></ul></section><?php endif ?>

<?php $budgets = $guard->budgets($isRoot ? null : $tenant); $budgetLabel = ['active' => 'Activo', 'paused' => 'Pausado', 'expired' => 'Finalizado por fecha', 'revoked' => 'Finalizado']; ?>
<section class="card" id="presupuestos"><h2>Presupuestos mensuales</h2>
<p class="muted">Apruebas una vez un importe mensual y un máximo por generación. Cada mes natural (UTC) se abre automáticamente una autorización con esos límites hasta la fecha final. Cada generación sigue comprobando la tarifa verificada, el techo de la cuenta del proveedor y su saldo real; nada se recarga ni se amplía solo.</p>
<?php if (!$budgets): ?><p class="muted">Ningún presupuesto mensual. Mientras tanto se usan solo las autorizaciones individuales.</p><?php endif ?>
<div class="spend-grants">
<?php foreach ($budgets as $b): $used = (int)$b['spent_micros'] + (int)$b['reserved_micros']; $cur = $b['currency']; ?>
<article class="spend-grant status-<?= $b['status'] === 'active' ? 'approved' : 'suspended' ?>">
<header><strong><?=h($b['provider'])?> · <?=h($b['model'])?> · <?=h($b['operation'])?></strong><span class="pill"><?=h($budgetLabel[$b['status']] ?? $b['status'])?></span></header>
<p><?= $b['payer'] === 'client' ? 'Paga el cliente' : 'Paga la plataforma' ?><?= (int)$b['tenant_id'] ? ' · cliente #'.(int)$b['tenant_id'] : '' ?> · hasta el <?=h($b['valid_until'])?></p>
<dl class="spend-figures"><div><dt>Mensual</dt><dd><?=h(money((int)$b['monthly_micros'], $cur))?></dd></div><div><dt>Por generación</dt><dd><?=h(money((int)$b['per_request_micros'], $cur))?></dd></div>
<div><dt>Usado este mes</dt><dd><?=h(money($used, $cur))?></dd></div><div><dt>Disponible este mes</dt><dd><?= $b['grant_id'] && $b['grant_status'] === 'approved' ? h(money(max(0, (int)$b['monthly_micros'] - $used), $cur)) : '—' ?></dd></div></dl>
<?php if ($b['grant_id'] && $b['grant_status'] === 'approved'): ?><meter min="0" max="<?= (int)$b['monthly_micros'] ?>" value="<?= $used ?>" aria-label="Uso del presupuesto este mes"></meter><?php endif ?>
<?php if ($b['last_renewal_error']): ?><p class="notice error">No renovado este mes: <?=h($b['last_renewal_error'])?></p><?php endif ?>
<?php if ($b['status_reason']): ?><p class="muted"><?=h($b['status_reason'])?></p><?php endif ?>
<div class="actions"><?php foreach (['paused' => ['active', 'Pausar', 'secondary'], 'active' => ['paused', 'Reanudar', ''], 'revoked' => ['active|paused', 'Finalizar', 'secondary']] as $to => [$from, $label, $cls]): if (!in_array($b['status'], explode('|', $from), true)) continue; ?>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="budget_status"><input type="hidden" name="budget" value="<?= (int)$b['id'] ?>"><input type="hidden" name="status" value="<?=h($to)?>"><button<?= $cls ? ' class="'.$cls.'"' : '' ?>><?=h($label)?></button></form>
<?php endforeach ?></div>
<?php if ($b['status'] !== 'revoked'): ?><details class="spend-edit"><summary><?= $b['status'] === 'expired' ? 'Renovar' : 'Editar límites y vigencia' ?></summary>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="budget_amend"><input type="hidden" name="budget" value="<?= (int)$b['id'] ?>">
<label>Importe mensual (<?=h($cur)?>)<input name="monthly" inputmode="decimal" required value="<?=h(money_edit((int)$b['monthly_micros']))?>"></label>
<label>Máximo por generación (<?=h($cur)?>)<input name="per_request" inputmode="decimal" required value="<?=h(money_edit((int)$b['per_request_micros']))?>"></label>
<label>Válido hasta<input name="valid_until" type="date" required min="<?=h($today)?>" max="<?=h(gmdate('Y-m-d', strtotime('+12 months')))?>" value="<?=h(max((string)$b['valid_until'], gmdate('Y-m-d', strtotime('+12 months -1 day'))))?>"></label>
<button>Guardar cambios</button></form></details><?php endif ?></article>
<?php endforeach ?></div>
<?php if ($budgetPreview && $budgetQuote): ?>
<div class="spend-pre"><h3>Revisa y aprueba</h3><p>Generación de ejemplo con <?=h($budgetQuote['provider'].' · '.$budgetQuote['model'].' · '.$budgetQuote['operation'])?>: máximo <?=h(money($budgetQuote['max_total'], $budgetQuote['currency']))?>. Con <?=h(money(money_parse((string)$budgetPreview['monthly']), $budgetQuote['currency']))?> al mes caben como mínimo <?= max(0, intdiv(money_parse((string)$budgetPreview['monthly']), max(1, (int)$budgetQuote['max_total']))) ?> generaciones de este tipo.</p>
<table class="spend-quote"><?php foreach (spend_quote_lines($budgetQuote) as [$label, $value]): ?><tr><th scope="row"><?=h($label)?></th><td><?=h($value)?></td></tr><?php endforeach ?></table>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="budget_create"><input type="hidden" name="quote_hash" value="<?=h(spend_quote_hash($budgetQuote))?>">
<?php foreach (['payer','tenant','provider','model','operation','sample_model','sample_operation','sample_units','monthly','per_request','basis','evidence','valid_until'] as $k): ?><input type="hidden" name="<?=h($k)?>" value="<?=h((string)($budgetPreview[$k] ?? ''))?>"><?php endforeach ?>
<label class="wide"><input type="checkbox" name="confirmed" value="1" required> Autorizo hasta <?=h(money(money_parse((string)$budgetPreview['monthly']), $budgetQuote['currency']))?> al mes y <?=h(money(money_parse((string)$budgetPreview['per_request']), $budgetQuote['currency']))?> por generación hasta el <?=h((string)$budgetPreview['valid_until'])?></label>
<button>Aprobar presupuesto mensual</button></form></div>
<?php endif ?>
<?php if ($isRoot && !array_filter($budgets, static fn($b) => $b['provider'] === 'runpod' && $b['model'] === '*' && $b['operation'] === '*' && in_array($b['status'], ['active', 'paused'], true))): ?>
<p class="spend-preset"><a class="button" href="spend.php?runpod_monthly=1#presupuestos">Activar GPU bajo demanda con mi límite actual</a> <span class="muted">Reutiliza el techo de cuenta ya autorizado y calcula el máximo por generación con tarifas verificadas. Solo confirma el resumen; no necesitas introducir importes.</span></p><?php endif ?>
<?php if($isRoot):?><form method="get" class="spend-form" action="spend.php"><input type="hidden" name="runpod_monthly" value="1"><label>GPU bajo demanda para música, efectos y vídeo de un cliente<select name="gpu_client" required><option value="">Selecciona el espacio</option><?php foreach($tenants as $t):?><option value="<?=(int)$t['id']?>"><?=h($t['name'])?></option><?php endforeach;?></select></label><button>Preparar autorización con el límite actual</button></form><p class="muted">El límite de cuenta sigue siendo compartido entre autorizaciones. No se amplía ni se cambia el pagador de trabajos existentes.</p><?php endif;?>
<details><summary>Configuración avanzada de presupuesto mensual</summary>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="budget_preview">
<?php if ($isRoot): ?><label>Pagador<select name="payer"><option value="platform">Plataforma</option><option value="client">Cliente (su propia cuenta)</option></select></label>
<label>Cliente<select name="tenant"><option value="0">Cualquier cliente (solo plataforma)</option><?php foreach ($tenants as $t): ?><option value="<?= (int)$t['id'] ?>"><?=h($t['name'])?></option><?php endforeach ?></select></label><?php endif ?>
<label>Proveedor<input name="provider" required pattern="[a-z0-9_\-]{2,30}" placeholder="runpod" value="<?=h((string)($bp['provider'] ?? ''))?>"></label>
<label>Modelo<input name="model" placeholder="gpu:abc123 o * para todos" value="<?=h((string)($bp['model'] ?? ''))?>"></label>
<label>Operación<input name="operation" placeholder="tts, text_to_video o *" value="<?=h((string)($bp['operation'] ?? ''))?>"></label>
<label>Modelo de ejemplo (si usas *)<input name="sample_model" value="<?=h((string)($bp['sample_model'] ?? ''))?>"></label>
<label>Operación de ejemplo (si usas *)<input name="sample_operation" value="<?=h((string)($bp['sample_operation'] ?? ''))?>"></label>
<label>Unidades de la generación tipo<input name="sample_units" type="number" min="1" required value="<?= (int)($bp['sample_units'] ?? 60) ?>"></label>
<label>Importe mensual<input name="monthly" inputmode="decimal" required placeholder="5,00" value="<?=h((string)($bp['monthly'] ?? ''))?>"></label>
<label>Máximo por generación<input name="per_request" inputmode="decimal" required placeholder="0,25" value="<?=h((string)($bp['per_request'] ?? ''))?>"></label>
<label>Techo garantizado<select name="basis" required><option value="">Elige…</option><?php foreach (SPEND_CEILING_BASES as $k => $l): ?><option value="<?=h($k)?>"<?= ($bp['basis'] ?? '') === $k ? ' selected' : '' ?>><?=h($l)?></option><?php endforeach ?></select></label>
<label class="wide">Evidencia del techo<input name="evidence" required minlength="10" maxlength="500" placeholder="Panel de facturación: saldo prepago, recarga automática desactivada" value="<?=h((string)($bp['evidence'] ?? ''))?>"></label>
<label>Válido hasta<input name="valid_until" type="date" required min="<?=h($today)?>" max="<?=h(gmdate('Y-m-d', strtotime('+12 months')))?>" value="<?=h((string)($bp['valid_until'] ?? gmdate('Y-m-d', strtotime('+12 months -1 day'))))?>"></label>
<button>Calcular</button></form></details></section>

<section class="card" id="autorizaciones"><header class="spend-section-heading"><h2>Autorizaciones</h2><a class="spend-link" href="#solicitar">Nueva autorización</a></header>
<?php if (!$grants): ?><p class="muted">Todavía no hay autorizaciones. Sin ellas, RunPod, Runway, ElevenLabs y los modelos de pago permanecen bloqueados.</p><?php endif ?>
<div class="spend-grants">
<?php foreach ($grants as $g): $q = json_decode((string)$g['sample_quote'], true); $left = (int)$g['max_total_micros'] - (int)$g['spent_micros'] - (int)$g['reserved_micros']; ?>
<article class="spend-grant status-<?=h($g['status'])?>">
<header><strong><?=h($g['provider'])?> · <?=h($g['model'])?> · <?=h($g['operation'])?></strong><span class="pill"><?=h($statusLabel[$g['status']] ?? $g['status'])?></span></header>
<p><?= $g['payer'] === 'client' ? 'Paga el cliente '.h((string)$g['tenant_name']) : 'Paga la plataforma'.($g['tenant_id'] ? ' (cliente '.h((string)$g['tenant_name']).')' : '') ?> · caduca <?=h(substr($g['expires_at'], 0, 10))?></p>
<dl class="spend-figures"><div><dt>Máximo total</dt><dd><?=h(money((int)$g['max_total_micros'], $g['currency']))?></dd></div><div><dt>Gastado</dt><dd><?=h(money((int)$g['spent_micros'], $g['currency']))?></dd></div>
<div><dt>Reservado</dt><dd><?=h(money((int)$g['reserved_micros'], $g['currency']))?></dd></div><div><dt>Disponible</dt><dd><?=h(money(max(0, $left), $g['currency']))?></dd></div></dl>
<p class="muted">Techo: <?=h(SPEND_CEILING_BASES[$g['ceiling_basis']] ?? $g['ceiling_basis'])?> de <?=h(money((int)$g['ceiling_amount_micros'], $g['currency']))?>, comprobado el <?=h($g['ceiling_attested_at'])?>. <?=h($g['ceiling_evidence'])?></p>
<?php if ($g['status_reason']): ?><p class="muted"><?=h($g['status_reason'])?></p><?php endif ?>
<details><summary>Presupuesto desglosado de una solicitud tipo</summary><table class="spend-quote"><?php foreach (spend_quote_lines($q) as [$label, $value]): ?><tr><th scope="row"><?=h($label)?></th><td><?=h($value)?></td></tr><?php endforeach ?></table>
<p class="muted">Tarifa verificada el <?=h((string)$q['profile_verified_at'])?><?= $q['source_url'] !== 'catalog' ? ' · <a href="'.h((string)$q['source_url']).'" rel="noopener noreferrer" target="_blank">fuente</a>' : '' ?>.</p></details>
<div class="actions">
<?php if (in_array($g['status'], ['pending', 'suspended'], true)): ?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="approve"><input type="hidden" name="grant" value="<?= (int)$g['id'] ?>"><input type="hidden" name="quote_hash" value="<?=h($g['quote_hash'])?>"><button>Aprobar este presupuesto</button></form><?php endif ?>
<?php if (in_array($g['status'], ['pending', 'approved', 'suspended'], true)): ?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="revoke"><input type="hidden" name="grant" value="<?= (int)$g['id'] ?>"><button class="secondary">Revocar</button></form><?php endif ?>
</div>
<?php if ($g['budget_id'] === null && in_array($g['status'], ['pending', 'approved', 'suspended', 'expired'], true)): ?><details class="spend-edit"><summary><?= $g['status'] === 'expired' ? 'Renovar' : 'Editar importes y caducidad' ?></summary>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="amend"><input type="hidden" name="grant" value="<?= (int)$g['id'] ?>">
<label>Máximo total (<?=h($g['currency'])?>)<input name="max_total" inputmode="decimal" required value="<?=h(money_edit((int)$g['max_total_micros']))?>"></label>
<label>Máximo por solicitud (<?=h($g['currency'])?>)<input name="max_request" inputmode="decimal" required value="<?=h(money_edit((int)$g['max_per_request_micros']))?>"></label>
<label>Caduca el<input name="expires_at" type="date" required min="<?=h($today)?>" max="<?=h(gmdate('Y-m-d', strtotime('+'.SPEND_GRANT_MAX_DAYS.' days')))?>" value="<?=h(max(substr((string)$g['expires_at'], 0, 10), $today))?>"></label>
<button>Guardar cambios</button></form></details><?php elseif ($g['budget_id'] !== null): ?><p class="muted">Abierta por el presupuesto mensual #<?= (int)$g['budget_id'] ?>: se edita desde el presupuesto.</p><?php endif ?>
</article>
<?php endforeach ?></div></section>

<section class="card" id="solicitar"><h2>Solicitar autorización</h2><?php if ($pre): ?><p class="spend-pre">Formulario preparado con una cotización de referencia. Revisa los importes y acredita el techo real antes de solicitar; después tendrás que aprobar el presupuesto desglosado.</p><?php endif ?>
<?php if($isRoot):?><p><a class="button secondary" href="spend.php?runpod_budget=1#solicitar">Presupuesto conjunto RunPod · plataforma</a> <a class="button secondary" href="spend.php?runpod_budget=1&amp;payer=client#solicitar">Presupuesto conjunto RunPod · cliente</a></p><?php endif;?>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="request">
<?php if ($isRoot): ?><label>Pagador<select name="payer"><option value="platform">Plataforma</option><option value="client"<?= ($pre['payer'] ?? '') === 'client' ? ' selected' : '' ?>>Cliente (su propia cuenta)</option></select></label>
<label>Cliente<select name="tenant"><option value="0">Cualquier cliente (solo plataforma)</option><?php foreach ($tenants as $t): ?><option value="<?= (int)$t['id'] ?>"<?= (int)($pre['tenant'] ?? 0) === (int)$t['id'] ? ' selected' : '' ?>><?=h($t['name'])?></option><?php endforeach ?></select></label><?php endif ?>
<label>Proveedor<input name="provider" required pattern="[a-z0-9_\-]{2,30}" placeholder="runpod" value="<?=h((string)($pre['provider'] ?? ''))?>"></label>
<label>Modelo<input name="model" placeholder="gpu:abc123 o * para todos" value="<?=h((string)($pre['model'] ?? ''))?>"></label>
<label>Operación<input name="operation" placeholder="tts, text_to_video, chat o *" value="<?=h((string)($pre['operation'] ?? ''))?>"></label>
<label>Modelo de ejemplo (si usas *)<input name="sample_model" value="<?=h((string)($pre['sample_model']??''))?>"></label>
<label>Operación de ejemplo (si usas *)<input name="sample_operation" value="<?=h((string)($pre['sample_operation']??''))?>"></label>
<label>Unidades de la solicitud tipo<input name="sample_units" type="number" min="1" required value="<?= (int)($pre['sample_units'] ?? 60) ?>"></label>
<label>Máximo total<input name="max_total" inputmode="decimal" required placeholder="5,00" value="<?=h((string)($pre['max_total'] ?? ''))?>"></label>
<label>Máximo por solicitud<input name="max_request" inputmode="decimal" required placeholder="0,10" value="<?=h((string)($pre['max_request'] ?? ''))?>"></label>
<label>Techo garantizado<select name="basis" required><option value="">Elige…</option><?php foreach (SPEND_CEILING_BASES as $k => $l): ?><option value="<?=h($k)?>"<?= ($pre['basis'] ?? '') === $k ? ' selected' : '' ?>><?=h($l)?></option><?php endforeach ?></select></label>
<label>Importe del techo<input name="ceiling" inputmode="decimal" required placeholder="Saldo prepago o límite" value="<?=h((string)($pre['ceiling'] ?? ''))?>"></label>
<label class="wide">Evidencia del techo<input name="evidence" required minlength="10" maxlength="500" placeholder="Panel de facturación: saldo 10 USD, recarga automática desactivada" value="<?=h((string)($pre['evidence'] ?? ''))?>"></label>
<label>Comprobado el<input name="attested_at" type="date" required max="<?=h($today)?>" value="<?=h($today)?>"></label>
<label>Caduca el<input name="expires_at" type="date" required value="<?=h(gmdate('Y-m-d', time() + 30 * 86400))?>"></label>
<button>Calcular y solicitar</button></form>
<p class="muted">Para RunPod, puedes autorizar un presupuesto superior al saldo actual: cada generación seguirá bloqueada si el saldo verificado no la cubre. No se recarga ni se aumenta el presupuesto automáticamente. Una autorización con modelo y operación * cubre todos los motores del pagador y cliente seleccionados.</p></section>

<section class="card" id="movimientos"><h2>Solicitudes facturables recientes</h2>
<?php if (!$ops): ?><p class="muted">Ninguna.</p><?php else: ?><div class="table-scroll"><table><thead><tr><th>Fecha</th><th>Proveedor</th><th>Operación</th><th>Máximo</th><th>Real</th><th>Estado</th></tr></thead><tbody>
<?php foreach ($ops as $o): ?><tr><td><?=h(substr((string)$o['created_at'], 0, 16))?></td><td><?=h($o['provider'])?> · <?=h($o['model'])?></td><td><?=h($o['operation'])?></td><td><?=h(money((int)$o['max_micros'], $o['currency']))?></td><td><?= $o['actual_micros'] === null ? '—' : h(money((int)$o['actual_micros'], $o['currency'])) ?></td><td><?=h($statusLabel[$o['status']] ?? $o['status'])?><?= $o['note'] ? ' · '.h($o['note']) : '' ?></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?></section>

<?php if ($isRoot): ?>
<section class="card" id="cuenta"><h2>Presupuesto y saldo por proveedor</h2>
<p class="muted">RunPod utiliza un presupuesto por mes natural (UTC), independiente del saldo prepago recargable. Las reservas pendientes pasan al mes siguiente. El worker actualiza el saldo en reposo, sin recargar ni ampliar autorizaciones. La declaración de recarga automática desactivada caduca a los <?= SPEND_ATTESTATION_MAX_AGE_DAYS ?> días; el saldo debe estar verificado en las últimas <?= SPEND_ACCOUNT_VERIFY_MAX_HOURS ?> h. Otros proveedores conservan su límite acumulado.</p>
<?php foreach ($accountCaps as $c): $cur = $c['currency']; ?>
<article class="spend-grant status-<?= $c['verified'] ? 'approved' : 'suspended' ?>"><header><strong><?=h($c['provider'])?> · <?=h($cur)?></strong><span class="pill"><?= $c['verified'] ? 'Saldo verificado' : 'Sin verificar · bloqueado' ?></span></header>
<dl class="spend-figures"><div><dt><?= $c['period'] ? 'Presupuesto mensual · '.h($c['period']) : 'Techo acumulado' ?></dt><dd><?=h(money((int)$c['cap'], $cur))?></dd></div><div><dt>Comprometido</dt><dd><?=h(money($c['committed'], $cur))?></dd></div>
<div><dt>Disponible</dt><dd><?=h(money((int)$c['remaining'], $cur))?></dd></div><div><dt>Saldo estimado</dt><dd><?= $c['balance_after_verification'] === null ? '—' : h(money($c['balance_after_verification'], $cur)) ?></dd></div></dl>
<p class="muted">Gastado <?=h(money($c['spent'], $cur))?> · reservado <?=h(money($c['reserved'], $cur))?> · cargos importados sin asociar <?=h(money($c['unmatched_charges'], $cur))?><?= $c['verified_at'] ? ' · última verificación '.h($c['verified_at']).' UTC' : '' ?>.</p>
<?php if ($c['provider'] === 'runpod'): ?><form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="account_verify"><input type="hidden" name="from_api" value="1">
<label class="wide"><input type="checkbox" name="autoreload_off" value="1" required<?= $c['autoreload_confirmed'] ? ' checked' : '' ?>> Confirmo que la recarga automática está desactivada en RunPod</label>
<p class="muted wide"><?= $c['autoreload_confirmed'] ? 'Confirmación vigente desde '.h((string)$c['autoreload_attested_at']).' UTC.' : 'Confirma el estado de la recarga en RunPod para guardar o renovar la declaración.' ?></p><button>Confirmar y leer saldo real desde RunPod</button></form><?php endif ?>
<details><summary>Registrar saldo manualmente o cambiar el techo</summary>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="account_verify"><input type="hidden" name="provider" value="<?=h($c['provider'])?>">
<label>Saldo del panel<input name="balance" inputmode="decimal" required></label><label class="wide">Evidencia<input name="note" required minlength="10" maxlength="300"></label>
<label class="wide"><input type="checkbox" name="autoreload_off" value="1" required<?= $c['autoreload_confirmed'] ? ' checked' : '' ?>> Recarga automática desactivada</label><button class="secondary">Registrar saldo</button></form>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="account_cap"><input type="hidden" name="provider" value="<?=h($c['provider'])?>">
<label><?= $c['period'] ? 'Nuevo presupuesto mensual' : 'Nuevo techo acumulado' ?><input name="cap" inputmode="decimal" required></label><label class="wide">Motivo (obligatorio para aumentar)<input name="reason" maxlength="300"></label><button class="secondary">Guardar presupuesto</button></form></details></article>
<?php endforeach ?></section>

<section class="card" id="tarifas"><h2>Tarifas verificadas</h2>
<?php require_once __DIR__.'/../src/RunPodBatch.php';$batchRows=runpod_batch_candidates($db,$overview['endpoint_config']??[]);?>
<details <?=isset($_GET['gpu_batch'])||($_POST['action']??'')==='gpu_batch'?'open':''?>><summary>Configurar las cuatro rutas RunPod en bloque</summary>
<p>Se consultan los endpoints reales y su tiempo de inactividad. Comprueba los precios y costes adicionales en <a href="https://www.runpod.io/pricing" target="_blank" rel="noopener noreferrer">RunPod</a>. Los importes sugeridos son referencias, no una confirmación de tu factura. No se modifican los permisos de gasto.</p>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="gpu_batch">
<?php foreach($batchRows as $cap=>$row):?><div class="wide"><strong><?=h($row['label']??$cap)?></strong> · <?=h($cap)?><?php if($row['error']):?><p><?=h($row['error'])?></p><?php else:?><label><input type="checkbox" name="endpoint[<?=h($cap)?>]" value="<?=(int)$row['id']?>" <?=($_SERVER['REQUEST_METHOD']!=='POST'||isset($_POST['endpoint'][$cap]))?'checked':''?>> Incluir</label><p>GPU: <?=h(implode(', ',$row['remote']['pools']))?> · inactividad: <?=(int)$row['remote']['idle_timeout']?> s · prueba: <?=(int)$row['units']?> s</p><label>Máximo USD por segundo<input name="rate[<?=h($cap)?>]" inputmode="decimal" value="<?=h((string)($_POST['rate'][$cap]??tariff_decimal($row['rate'])))?>" required></label><?php endif;?></div><?php endforeach;?>
<p class="wide">Indica máximos que cubran todos los endpoints seleccionados. Introduce cero en costes adicionales únicamente si lo has comprobado.</p>
<label>Arranque máximo (s)<input name="startup" type="number" min="0" max="3600" required value="<?=h((string)($_POST['startup']??''))?>"></label>
<label>Reintentos internos<input name="retries" type="number" min="0" max="5" required value="<?=h((string)($_POST['retries']??''))?>"></label>
<label>Almacenamiento máximo USD/solicitud<input name="storage" inputmode="decimal" required value="<?=h((string)($_POST['storage']??''))?>"></label>
<label>Transferencia máxima USD/solicitud<input name="transfer" inputmode="decimal" required value="<?=h((string)($_POST['transfer']??''))?>"></label>
<label>Impuestos (puntos básicos; 21% = 2100)<input name="tax_bp" type="number" min="0" max="10000" required value="<?=h((string)($_POST['tax_bp']??''))?>"></label>
<label>Máximo de segundos de ejecución<input name="max_units" type="number" min="1" max="3600" required value="<?=h((string)($_POST['max_units']??''))?>"></label>
<label class="wide"><input type="checkbox" name="confirmed" value="1" required <?=!empty($_POST['confirmed'])?'checked':''?>> He comprobado que los valores cubren los costes reales de todos los endpoints marcados.</label>
<button name="mode" value="preview">Calcular máximos</button><button name="mode" value="save">Guardar tarifas verificadas</button></form>
<?php if(!empty($batchQuotes)):?><h3>Máximo estimado de cada prueba</h3><?php foreach($batchQuotes as $cap=>$entry):?><p><strong><?=h($cap)?>: <?=h(tariff_decimal($entry['quote']['max_total']))?> USD</strong></p><ul><?php foreach(spend_quote_lines($entry['quote']) as $line):?><li><?=h(implode(': ',$line))?></li><?php endforeach;?></ul><?php endforeach;?><?php endif;?>
</details>
<?php if ($profiles): ?><div class="table-scroll"><table><thead><tr><th>Ruta</th><th>Precio</th><th>Arranque / inactividad</th><th>Impuesto</th><th>Verificada</th></tr></thead><tbody>
<?php foreach ($profiles as $p): $pr = json_decode((string)$p['profile'], true); ?><tr><td><?=h($p['provider'].' · '.$p['model'].' · '.$p['operation'])?></td><td><?=h(money(intdiv((int)$pr['micros_per_munit'], 1_000_000), $pr['currency']))?> / <?=h($units[$pr['unit']] ?? $pr['unit'])?></td><td><?= (int)$pr['startup_max_seconds'] ?> s / <?= (int)$pr['idle_seconds'] ?> s</td><td><?=h(number_format($pr['tax_rate_bp'] / 100, 2, ',', '.'))?> %</td><td><?=h($p['verified_at'])?> · <a href="<?=h($p['source_url'])?>" rel="noopener noreferrer" target="_blank">fuente</a></td></tr><?php endforeach ?>
</tbody></table></div><?php endif ?>
<details <?=$gpuTariff?'open':''?>><summary>Añadir o actualizar una tarifa</summary><?php if($gpuTariff):?><p>Endpoint: <?=h($gpuTariff['label'])?>. Comprueba el precio por segundo y los costes adicionales en <a href="https://www.runpod.io/pricing" target="_blank" rel="noopener noreferrer">RunPod</a> antes de guardar. Esto no aprueba un presupuesto.</p><?php if($gpuLive):?><p>Configuración consultada: GPU <?=h(implode(', ',$gpuLive['pools']))?> · workers <?= (int)$gpuLive['workers_min']?>–<?= (int)$gpuLive['workers_max']?> · inactividad <?= (int)$gpuLive['idle_timeout']?> s. <?= $gpuLive['workers_min']>0?'Aviso: los workers permanentes generan coste.':''?></p><?php else:?><p>Configuración remota no disponible. Comprueba los parámetros en el panel del proveedor.</p><?php endif;?><p class="muted">El arranque, almacenamiento, transferencia, impuestos y reintentos deben confirmarse explícitamente; introduce cero solo si corresponde. El precio registrado es una referencia, no una tarifa verificada.</p><?php endif;?>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="profile">
<label>Proveedor<input name="provider" required pattern="[a-z0-9_\-]{2,30}" value="<?=$gpuTariff?'runpod':''?>"></label><label>Modelo<input name="model" required value="<?=h($gpuTariff['model']??'')?>"></label><label>Operación<input name="operation" required value="<?=h($gpuTariff['capability']??'')?>"></label>
<label>Moneda<input name="currency" required maxlength="3" value="USD"></label>
<label>Unidad<select name="unit"><?php foreach ($units as $k => $l): ?><option value="<?=h($k)?>"><?=h($l)?></option><?php endforeach ?></select></label>
<label>Precio por unidad<input name="price" inputmode="decimal" required placeholder="0,00019" value="<?=h(tariff_decimal(isset($gpuSaved['micros_per_munit'])?(int)ceil($gpuSaved['micros_per_munit']/1000000):(isset($gpuTariff['price_micros_per_second'])?(int)$gpuTariff['price_micros_per_second']:null)))?>"></label>
<label>Arranque máximo (s)<input name="startup" type="number" min="0" required value="<?=h((string)($gpuSaved['startup_max_seconds']??($gpuTariff?'':0)))?>"></label><label>Inactividad (s)<input name="idle" type="number" min="0" required value="<?=h((string)($gpuLive['idle_timeout']??$gpuSaved['idle_seconds']??($gpuTariff?'':0)))?>"></label>
<label>Precio por segundo de arranque/inactividad<input name="overhead" inputmode="decimal" required value="<?=h(tariff_decimal(isset($gpuSaved['overhead_micros_per_second'])?(int)$gpuSaved['overhead_micros_per_second']:($gpuTariff?(isset($gpuTariff['price_micros_per_second'])?(int)$gpuTariff['price_micros_per_second']:null):0)))?>"></label>
<label>Reintentos internos del proveedor<input name="retries" type="number" min="0" max="5" required value="<?=h((string)($gpuSaved['provider_retries']??($gpuTariff?'':0)))?>"></label>
<label>Almacenamiento por solicitud<input name="storage" inputmode="decimal" required value="<?=h(isset($gpuSaved['storage_micros_per_request'])?tariff_decimal((int)$gpuSaved['storage_micros_per_request']):($gpuTariff?'':'0'))?>"></label><label>Transferencia por solicitud<input name="transfer" inputmode="decimal" required value="<?=h(isset($gpuSaved['transfer_micros_per_request'])?tariff_decimal((int)$gpuSaved['transfer_micros_per_request']):($gpuTariff?'':'0'))?>"></label>
<label>Impuesto (%)<input name="tax" inputmode="decimal" required value="<?=h(isset($gpuSaved['tax_rate_bp'])?number_format($gpuSaved['tax_rate_bp']/100,2,'.',''):($gpuTariff?'':'0'))?>"></label><label>Máximo de unidades por solicitud<input name="max_units" type="number" min="1" required value="<?=h((string)($gpuSaved['max_units']??''))?>"></label>
<label class="wide">URL oficial de la tarifa<input name="source" type="url" required pattern="https://.*"></label><label>Verificada el<input name="verified_at" type="date" required max="<?=h($today)?>" value="<?=h($today)?>"></label>
<button>Guardar tarifa</button></form></details></section>

<section class="card"><h2>Rutas de IA «gratuitas»</h2><p class="muted">Una cuota gratuita puede facturar si la cuenta tiene tarjeta. Cada ruta solo se usa si confirmas su protección (caduca a los <?= FREE_QUOTA_ATTESTATION_MAX_AGE_DAYS ?> días).</p>
<?php foreach ($free as $m): $ok = spend_free_quota_allowed($m + ['cost_class' => 'free_quota']); ?>
<form method="post" class="spend-row"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="attest"><input type="hidden" name="model_id" value="<?= (int)$m['id'] ?>">
<span><strong><?=h($m['provider'].' · '.$m['model'])?></strong> <span class="pill <?= $ok ? 'ok' : 'warn' ?>"><?= $ok ? 'Activa ('.h((string)$m['billing_attested_at']).')' : 'Bloqueada' ?></span></span>
<select name="attestation"><option value="">Sin protección (bloquear)</option><?php foreach (FREE_QUOTA_ATTESTATIONS as $k => $l): ?><option value="<?=h($k)?>"<?= $m['billing_attestation'] === $k ? ' selected' : '' ?>><?=h($l)?></option><?php endforeach ?></select>
<input name="evidence" placeholder="Evidencia (panel de facturación…)" value="<?=h((string)$m['billing_evidence'])?>"><button class="secondary">Confirmar hoy</button></form>
<?php endforeach ?></section>

<section class="card spend-emergency" id="parada"><h2>Parada de emergencia</h2>
<form method="post" class="spend-row"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="stop">
<label>Proveedor<input name="provider" placeholder="runpod, runway… o * para todo" required></label><label>Motivo<input name="reason" placeholder="Motivo de la parada" required></label><button class="danger">Parar gasto</button></form>
<p class="muted">Suspende las autorizaciones y bloquea nuevos envíos al instante. Para cancelar en el proveedor los trabajos ya enviados: <code>php bin/spend.php cancel</code>.</p></section>

<section class="card"><h2>Conciliación con facturas</h2>
<form method="post" class="spend-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="charges">
<label>Proveedor<input name="provider" required pattern="[a-z0-9_\-]{2,30}"></label>
<label>Origen<select name="source"><option value="invoice">Factura</option><option value="usage_export">Exportación de uso</option><option value="manual">Manual</option></select></label>
<label class="wide">Cargos (una línea por cargo: referencia,trabajo_remoto,importe,moneda,AAAA-MM-DD)<textarea name="csv" rows="4" required></textarea></label>
<button>Importar y conciliar</button></form>
<?php if ($report): ?><p>Conciliados: <?= (int)$report['matched'] ?> · ajustados: <?= count($report['adjusted']) ?> · inciertos resueltos: <?= count($report['resolved_uncertain']) ?> · sin explicar: <?= count($report['unexplained']) ?> · enviados sin cargo todavía: <?= count($report['pending_without_charge']) ?></p><?php endif ?>
<?php if ($pendingCharges): ?><h3>Cargos sin explicar</h3><?php foreach ($pendingCharges as $c): ?>
<form method="post" class="spend-row"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="ack"><input type="hidden" name="charge" value="<?= (int)$c['id'] ?>">
<span><?=h($c['provider'].' · '.$c['external_ref'].' · '.money((int)$c['amount_micros'], $c['currency']).' · '.substr($c['occurred_at'], 0, 10))?></span>
<input name="note" required minlength="5" placeholder="Qué es este cargo"><input name="grant" inputmode="numeric" placeholder="Nº autorización (opcional)"><button class="secondary">Explicar</button></form>
<?php endforeach; endif ?></section>
<?php endif ?>
</main></body></html>
