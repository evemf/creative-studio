<?php
declare(strict_types=1);
require __DIR__.'/../src/core.php';
require_once __DIR__.'/../src/AdminNavigation.php';
require_once __DIR__.'/../src/ClientOnboarding.php';
require_once __DIR__.'/../src/SocialConnections.php';
require_once __DIR__.'/../src/Billing.php';
session_boot();
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
$db = db();
$ctx = auth_require_platform_admin($db);
$uid = (int)$ctx['user']['id'];
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$cost = new CostEngine($db);
$flash = '';
$secretOnce = '';
$gpuFeedback = null;
$gpuFeedbackId = 0;
$gpuFeedbackOk = false;
$adminTabs = ['overview'=>'Resumen','services'=>'Servicios','integrations'=>'Integraciones','gpu'=>'GPU','clients'=>'Clientes','users'=>'Usuarios','models'=>'Modelos','budget'=>'Presupuesto','activity'=>'Actividad'];
$actionTabs = ['service_key'=>'services','credential_diagnose'=>'services','social_probe'=>'integrations','gpu_save'=>'gpu','gpu_test'=>'gpu','tenant_create'=>'clients','user_invite'=>'users','client_reinvite'=>'users','tenant_state'=>'clients','tenant_limits'=>'clients','user_update'=>'users','user_brands'=>'users','model_save'=>'models','model_access'=>'models','breaker_reset'=>'models','global_budget'=>'budget','decide'=>'budget','notes_read'=>'activity'];
$tab = is_string($_GET['tab']??null)&&isset($adminTabs[$_GET['tab']])?$_GET['tab']:'overview';

if (isset($_GET['leave'])) { auth_switch_tenant($db, 0); header('Location: admin.php'); exit; }

function opt_micros(string $v): ?int { return trim($v) === '' ? null : money_parse($v); }
function csv_json(string $v, string $pattern): ?string {
    $items = array_values(array_filter(array_map('trim', explode(',', strtolower($v))), fn($x) => $x !== ''));
    foreach ($items as $i) if (!preg_match($pattern, $i)) throw new InvalidArgumentException('Lista no válida: '.$i);
    return $items ? json_encode($items) : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit; }
    $a = (string)($_POST['action'] ?? '');
    $tab = $actionTabs[$a] ?? $tab;
    try {
        switch ($a) {
            case 'enter':
                auth_switch_tenant($db, (int)$_POST['tenant']);
                header('Location: home.php'); exit;
            case 'tenant_create':
                $name=trim((string)($_POST['name']??''));$brand=trim((string)($_POST['brand_name']??''));$email=trim((string)($_POST['email']??''));
                $withoutBrand=($_POST['brand_mode']??'')==='later';
                if($withoutBrand)$brand='';elseif($brand==='')$brand=$name;
                if($name===''||mb_strlen($name)>150||mb_strlen($brand)>150||strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL)||workspace_is_catalogue(['name'=>$brand]))throw new InvalidArgumentException('Revisa el nombre del cliente, marca y correo.');
                $db->beginTransaction();
                $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute([$name]);
                $tid=(int)$db->lastInsertId();
                $db->prepare("INSERT INTO users(tenant_id,email,password,role,must_change_password,temporary_password_expires_at) VALUES(?,?,?,'owner',1,UTC_TIMESTAMP()+INTERVAL 48 HOUR)")->execute([$tid,$email,password_hash(client_password_generate(),PASSWORD_DEFAULT)]);
                $clientId=(int)$db->lastInsertId();
                if(!$withoutBrand)$db->prepare('INSERT INTO brands(tenant_id,name,context) VALUES(?,?,?)')->execute([$tid,$brand,'']);
                $url=client_activation_issue($db,studio_config(),$clientId);
                audit($db,$uid,$tid,'tenant.create','tenant:'.$tid,['owner'=>$email,'brand'=>$brand]);
                $db->commit();
                try{team_init_safe($db,$tid);}catch(Throwable){error_log('Client team initialization failed');}
                $sent=($_POST['send_welcome']??'')==='1'&&client_activation_send(studio_config(),$name,$email,$url);
                if($sent)$db->prepare('UPDATE users SET welcome_sent_at=UTC_TIMESTAMP() WHERE id=?')->execute([$clientId]);
                audit($db,$uid,$tid,'client.welcome','user:'.$clientId,['accepted_by_mail'=>$sent]);
                $flash=($withoutBrand?'Cliente creado sin marca. ':'Cliente y marca creados. ').($sent?'Invitación aceptada por el servidor de correo (entrega no confirmada).':'Correo no enviado; comparte el enlace de forma privada.');
                if(!$sent)$secretOnce='Usuario: '.$email.' · Enlace privado de activación (48 h): '.$url;
                unset($url);break;
            case 'user_invite':
                $tid=(int)($_POST['tenant']??0);$email=trim((string)($_POST['email']??''));$role=(string)($_POST['role']??'viewer');
                if(strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL)||!in_array($role,['owner','admin','editor','viewer'],true))throw new InvalidArgumentException('Revisa el correo y el rol.');
                $db->beginTransaction();
                $q=$db->prepare('SELECT t.name FROM tenants t WHERE t.id=? AND t.active=1 AND NOT EXISTS (SELECT 1 FROM users u WHERE u.tenant_id=t.id AND u.platform_admin=1) FOR UPDATE');$q->execute([$tid]);$name=$q->fetchColumn();
                if(!$name)throw new InvalidArgumentException('Selecciona un espacio de cliente activo, no el espacio interno.');
                try{(new Billing($db,studio_config()))->assertCapacity($tid,'seats');}catch(EntitlementExceeded $e){throw new InvalidArgumentException($e->getMessage().'. Cambia el plan del cliente o desactiva un usuario.');}
                $db->prepare('INSERT INTO users(tenant_id,email,password,role,must_change_password,temporary_password_expires_at) VALUES(?,?,?,?,1,UTC_TIMESTAMP()+INTERVAL 48 HOUR)')->execute([$tid,$email,password_hash(client_password_generate(),PASSWORD_DEFAULT),$role]);
                $clientId=(int)$db->lastInsertId();$url=client_activation_issue($db,studio_config(),$clientId);
                $scopeBrand=(int)($_POST['brand_scope']??0);if($scopeBrand>0)brand_access_set($db,$tid,$clientId,[$scopeBrand=>$role==='owner'?'admin':$role],$uid);
                audit($db,$uid,$tid,'client.user_invite','user:'.$clientId,['role'=>$role,'brand'=>$scopeBrand?:null]);$db->commit();
                $sent=($_POST['send_welcome']??'')==='1'&&client_activation_send(studio_config(),$name,$email,$url);
                if($sent)$db->prepare('UPDATE users SET welcome_sent_at=UTC_TIMESTAMP() WHERE id=?')->execute([$clientId]);
                audit($db,$uid,$tid,'client.welcome','user:'.$clientId,['accepted_by_mail'=>$sent]);
                $flash=$sent?'Usuario creado e invitación aceptada por el servidor de correo.':'Usuario creado. Comparte el enlace de activación por un canal privado.';
                if(!$sent)$secretOnce='Usuario: '.$email.' · Enlace privado de activación (48 h): '.$url;
                unset($url);break;
            case 'user_brands':
                $target=(int)($_POST['user']??0);
                $q=$db->prepare('SELECT tenant_id FROM users WHERE id=? AND platform_admin=0');$q->execute([$target]);$tid=(int)$q->fetchColumn();
                if(!$tid)throw new InvalidArgumentException('Usuario no disponible.');
                $grants=is_array($_POST['grants']??null)?$_POST['grants']:[];
                $clean=[];foreach($grants as $b=>$r){if(!is_string($r)||!preg_match('/^[1-9][0-9]{0,18}$/D',(string)$b))throw new InvalidArgumentException('Permisos no válidos.');if($r!=='all'&&$r!=='none')$clean[(int)$b]=$r;}
                // "Todo el espacio" on every brand = no restriction; any specific choice restricts to the chosen brands.
                $restricted=array_filter($grants,static fn($r)=>$r!=='all')!==[];
                if($restricted&&!$clean)throw new InvalidArgumentException('Asigna al menos una marca o deja «Todo el espacio».');
                brand_access_set($db,$tid,$target,$restricted?$clean:[],$uid);
                $flash=$restricted?'Permisos por marca guardados: el usuario solo verá las marcas asignadas.':'El usuario trabaja con todas las marcas de su espacio.';
                break;
            case 'client_reinvite':
                $target=(int)($_POST['user']??0);
                $db->beginTransaction();
                $q=$db->prepare('SELECT u.id,u.tenant_id,u.email,t.name FROM users u JOIN tenants t ON t.id=u.tenant_id WHERE u.id=? AND u.active=1 AND t.active=1 AND u.platform_admin=0 AND u.must_change_password=1 FOR UPDATE');$q->execute([$target]);$client=$q->fetch();
                if(!$client)throw new InvalidArgumentException('Solo se puede reenviar la invitación a un usuario pendiente de primer acceso.');
                $db->prepare('UPDATE users SET password=?,temporary_password_expires_at=UTC_TIMESTAMP()+INTERVAL 48 HOUR,welcome_sent_at=NULL WHERE id=?')->execute([password_hash(client_password_generate(),PASSWORD_DEFAULT),$target]);
                $url=client_activation_issue($db,studio_config(),$target);$db->commit();
                $sent=client_activation_send(studio_config(),$client['name'],$client['email'],$url);
                if($sent)$db->prepare('UPDATE users SET welcome_sent_at=UTC_TIMESTAMP() WHERE id=?')->execute([$target]);
                audit($db,$uid,(int)$client['tenant_id'],'client.welcome_reissue','user:'.$target,['accepted_by_mail'=>$sent]);
                $flash=$sent?'Nueva invitación aceptada por el servidor de correo. El enlace anterior ya no es válido.':'No se pudo enviar. Comparte el nuevo enlace de forma privada.';
                if(!$sent)$secretOnce='Usuario: '.$client['email'].' · Enlace privado de activación (48 h): '.$url;
                unset($url);break;
            case 'tenant_state':
                $tid = (int)$_POST['tenant']; $active = ($_POST['state'] ?? '') === 'activate';
                if ($tid === (int)$ctx['user']['tenant_id'] && !$active) throw new InvalidArgumentException('No puedes suspender el cliente de la plataforma');
                $db->prepare('UPDATE tenants SET active=?,suspended_reason=? WHERE id=?')->execute([$active ? 1 : 0, $active ? null : mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 255), $tid]);
                audit($db, $uid, $tid, $active ? 'tenant.activate' : 'tenant.suspend', 'tenant:'.$tid, ['reason' => $_POST['reason'] ?? '']);
                break;
            case 'tenant_limits':
                $tid = (int)$_POST['tenant'];
                $storage = filter_var($_POST['storage'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10_000_000]]);
                $tasks = filter_var($_POST['tasks'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10_000_000]]);
                if ($storage === false || $tasks === false) throw new InvalidArgumentException('Límites no válidos');
                $db->prepare('UPDATE tenants SET storage_limit_mb=?,monthly_task_limit=? WHERE id=?')->execute([$storage, $tasks, $tid]);
                $cost->setPolicy($tid, (string)$_POST['policy'], money_parse((string)$_POST['budget']), money_parse((string)($_POST['auto_below'] ?? '0')));
                audit($db, $uid, $tid, 'tenant.limits', 'tenant:'.$tid, ['storage_mb' => $storage, 'tasks' => $tasks, 'policy' => $_POST['policy'], 'budget' => $_POST['budget']]);
                break;
            case 'global_budget':
                $cost->setPolicy(0, 'block', money_parse((string)$_POST['budget']), 0, (float)($_POST['alert'] ?? 0.8));
                audit($db, $uid, null, 'platform.budget', null, ['budget' => $_POST['budget']]);
                break;
            case 'user_update':
                $target = (int)$_POST['user'];
                $role = (string)$_POST['role'];
                if (!isset(ROLES[$role])) throw new InvalidArgumentException('Rol no válido');
                if ($target === $uid && empty($_POST['active'])) throw new InvalidArgumentException('No puedes desactivar tu propia cuenta');
                $db->beginTransaction();
                $q = $db->prepare('SELECT tenant_id,active,platform_admin FROM users WHERE id=? FOR UPDATE'); $q->execute([$target]); $before = $q->fetch();
                if (!$before) throw new InvalidArgumentException('Usuario inexistente');
                if (!empty($_POST['active']) && !(int)$before['active'] && !(int)$before['platform_admin']) {
                    try { (new Billing($db, studio_config()))->assertCapacity((int)$before['tenant_id'], 'seats'); }
                    catch (EntitlementExceeded $e) { throw new InvalidArgumentException($e->getMessage().'. Cambia el plan del cliente antes de reactivar el usuario.'); }
                }
                $db->prepare('UPDATE users SET role=?,active=? WHERE id=?')->execute([$role, empty($_POST['active']) ? 0 : 1, $target]);
                audit($db, $uid, null, 'user.update', 'user:'.$target, ['role' => $role, 'active' => !empty($_POST['active'])]);
                $db->commit();
                break;
            case 'model_save':
                $id = (int)($_POST['id'] ?? 0);
                $provider = (string)$_POST['provider'];
                $class = (string)$_POST['cost_class'];
                if (!in_array($provider, AI_PROVIDERS, true) || !in_array($class, COST_CLASSES, true)) throw new InvalidArgumentException('Proveedor o clase de coste no válidos');
                $model = trim((string)$_POST['model']);
                if ($model === '' || strlen($model) > 190) throw new InvalidArgumentException('Modelo no válido');
                $in = opt_micros((string)$_POST['price_in']); $out = opt_micros((string)$_POST['price_out']);
                if (in_array($class, ['paid', 'infra'], true) && ($in === null || $out === null)) $flash = 'Aviso: sin precios, el coste se considera desconocido y no se ejecutará.';
                $daily = trim((string)$_POST['daily']) === '' ? null : filter_var($_POST['daily'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                if ($daily === false) throw new InvalidArgumentException('Cuota diaria no válida');
                $commercial = in_array($_POST['commercial'] ?? '', ['yes', 'no', 'unknown'], true) ? $_POST['commercial'] : 'unknown';
                $verified = trim((string)($_POST['verified_at'] ?? ''));
                if ($verified !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $verified)) throw new InvalidArgumentException('Fecha no válida');
                $enabled = !empty($_POST['enabled']) ? 1 : 0;
                if ($enabled && $commercial === 'no') throw new InvalidArgumentException('No se puede habilitar un modelo sin uso comercial permitido');
                $vals = [$provider, $model, mb_substr(trim((string)$_POST['label']), 0, 190), $class, $in, $out, $daily, $commercial,
                    mb_substr(trim((string)$_POST['license']), 0, 120), mb_substr(trim((string)$_POST['data_policy']), 0, 255),
                    csv_json((string)$_POST['stages'], '/^[a-z_]{2,30}$/D'), csv_json((string)$_POST['languages'], '/^[a-z]{2}$/D'),
                    max(1, min(5, (int)$_POST['quality'])), (int)$_POST['priority'], $enabled, $verified ?: null, mb_substr((string)$_POST['notes'], 0, 2000)];
                if ($id > 0) {
                    $db->prepare('UPDATE ai_models SET provider=?,model=?,label=?,cost_class=?,input_micros_per_mtok=?,output_micros_per_mtok=?,daily_request_limit=?,commercial_use=?,license=?,data_policy=?,stages=?,languages=?,quality=?,priority=?,enabled=?,verified_at=?,notes=? WHERE id=?')->execute([...$vals, $id]);
                } else {
                    $db->prepare('INSERT INTO ai_models(provider,model,label,cost_class,input_micros_per_mtok,output_micros_per_mtok,daily_request_limit,commercial_use,license,data_policy,stages,languages,quality,priority,enabled,verified_at,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($vals);
                    $id = (int)$db->lastInsertId();
                }
                audit($db, $uid, null, 'model.save', 'model:'.$id, ['provider' => $provider, 'model' => $model, 'class' => $class, 'enabled' => $enabled]);
                break;
            case 'model_access':
                $db->prepare('INSERT INTO ai_model_access(tenant_id,model_id,allowed) VALUES(?,?,?) ON DUPLICATE KEY UPDATE allowed=VALUES(allowed)')->execute([(int)$_POST['tenant'], (int)$_POST['model'], ($_POST['allowed'] ?? '') === '1' ? 1 : 0]);
                audit($db, $uid, (int)$_POST['tenant'], 'model.access', 'model:'.(int)$_POST['model'], ['allowed' => $_POST['allowed'] ?? '']);
                break;
            case 'decide':
                $s = $db->prepare('SELECT tenant_id FROM cost_authorizations WHERE id=?'); $s->execute([(int)$_POST['id']]);
                $cost->decide((int)$_POST['id'], (int)$s->fetchColumn(), ($_POST['decision'] ?? '') === 'approve', $uid, true);
                break;
            case 'social_probe':
                $network=$_POST['network']??'';$brand=filter_var($_POST['brand']??null,FILTER_VALIDATE_INT);
                if(!is_string($network)||!isset(social_provider_catalog(studio_config())[$network])||!$brand)throw new InvalidArgumentException('Conexión no válida.');
                $q=$db->prepare("SELECT s.credential,b.name FROM social_connections s JOIN brands b ON b.id=s.brand_id AND b.tenant_id=s.tenant_id JOIN tenants t ON t.id=s.tenant_id AND t.active=1 WHERE s.brand_id=? AND s.platform=?");
                $q->execute([$brand,$network]);$row=$q->fetch();
                if(!$row)throw new InvalidArgumentException('No hay una cuenta vinculada en esa marca.');
                $sc=studio_config();
                try{$a=tt_open($row['credential'],$sc);$verified=social_verify_saved($network,$a,$sc);}catch(Throwable){$verified=['state'=>'invalid','detail'=>'No se pudo descifrar la autorización. Reconecta la cuenta.'];}
                $flash=$row['name'].' · '.social_provider_catalog($sc)[$network]['name'].': '.$verified['detail'];
                break;
            case 'credential_diagnose':
                require_once __DIR__.'/../src/CredentialDiagnostics.php';
                $last=(int)($_SESSION['credential_diagnosis_at']??0);
                if($last>time()-20)throw new InvalidArgumentException('Espera unos segundos antes de repetir el diagnóstico.');
                $_SESSION['credential_diagnosis_at']=time();
                $diag=credential_runpod_diagnose($db,studio_config());
                $_SESSION['credential_diagnosis']=$diag;
                audit($db,$uid,null,'credential.diagnose','runpod',['verdict'=>$diag['verdict'],'effective'=>$diag['effective'],'sources'=>array_map(fn($x)=>['source'=>$x['source'],'verdict'=>$x['verdict'],'fingerprint'=>$x['fingerprint']],$diag['sources'])]);
                header('Location: admin.php?tab=services#credential-diagnosis');exit;
            case 'service_key':
                $svc = (string)$_POST['service'];
                if (($_POST['op'] ?? '') === 'delete') service_delete_key($db, $svc, $uid);
                else service_store_key($db, studio_config(), $svc, (string)($_POST['key']??''), $uid);
                if($svc==='runpod'){unset($_SESSION['credential_diagnosis'],$_SESSION['credential_diagnosis_at']);}
                break;
            case 'gpu_save':
                $id = (int)($_POST['id'] ?? 0);
                $ref = trim((string)$_POST['endpoint_ref']);
                $gpuProvider = (string)($_POST['provider'] ?? 'runpod');
                if (!in_array($gpuProvider, GPU_PROVIDERS, true)) throw new InvalidArgumentException('Proveedor GPU no válido');
                if ($gpuProvider === 'runpod' && !preg_match('/^[a-z0-9]{6,40}$/D', $ref)) throw new InvalidArgumentException('ID de endpoint no válido (minúsculas y números, como aparece en RunPod)');
                if ($gpuProvider === 'gpu_gateway') { $ref = GpuGateway::base($ref); if (strlen($ref) > 120) throw new InvalidArgumentException('URL de pasarela demasiado larga (máximo 120 caracteres)'); }
                $gpuModel = $gpuProvider === 'runpod' ? 'gpu:'.$ref : 'gw:'.substr(hash('sha256', $ref), 0, 16);
                $cap = (string)$_POST['capability'];
                if (!in_array($cap, ['tts', 'image', 'video', 'video_av', 'lip_sync', 'speech_video', 'sfx', 'music', 'voice_finetune'], true)) throw new InvalidArgumentException('Uso no válido');
                $hour = trim((string)$_POST['price_hour']);
                $perSecond = $hour === '' ? null : (int)ceil(money_parse($hour) / 3600);
                $vals = [$gpuProvider, $gpuModel, mb_substr(trim((string)$_POST['label']), 0, 190), 'infra', 'gpu', $cap, $ref, $perSecond, mb_substr(trim((string)$_POST['region']), 0, 40), empty($_POST['enabled']) ? 0 : 1, (int)($_POST['priority'] ?? 0), 'yes', 'MIT / Apache-2.0 (modelos del worker)'];
                if ($id > 0) $db->prepare("UPDATE ai_models SET provider=?,model=?,label=?,cost_class=?,kind=?,capability=?,endpoint_ref=?,price_micros_per_second=?,region=?,enabled=?,priority=?,commercial_use=?,license=? WHERE id=? AND kind='gpu'")->execute([...$vals, $id]);
                else { $db->prepare('INSERT INTO ai_models(provider,model,label,cost_class,kind,capability,endpoint_ref,price_micros_per_second,region,enabled,priority,commercial_use,license) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($vals); $id = (int)$db->lastInsertId(); }
                if ($perSecond === null) $flash = 'Guardado sin precio: el coste se considera desconocido y no se ejecutará hasta que indiques el precio por hora.';
                audit($db, $uid, null, 'gpu.save', 'model:'.$id, ['endpoint' => $ref, 'price_hour' => $hour, 'enabled' => !empty($_POST['enabled'])]);
                break;
            case 'gpu_test':
                $gpuFeedbackId = (int)$_POST['id'];
                $q = $db->prepare("SELECT * FROM ai_models WHERE id=? AND kind='gpu'");
                $q->execute([$gpuFeedbackId]); $ep = $q->fetch();
                if (!$ep || !in_array($ep['provider'], GPU_PROVIDERS, true)) throw new InvalidArgumentException('Servicio no encontrado');
                if ($ep['provider'] === 'gpu_gateway') {
                    try { $hb = (new GpuGateway(service_key($db, studio_config(), 'gpu_gateway')))->health((string)$ep['endpoint_ref']); $gpuFeedbackOk = true;
                        $gpuFeedback = 'Pasarela correcta ('.GPU_GATEWAY_CONTRACT.'). GPU: '.(is_string($hb['gpu'] ?? null) ? $hb['gpu'] : 'no informada').' · '.(!empty($hb['busy']) ? 'ocupada' : 'libre').' · en cola: '.(int)($hb['queued'] ?? 0).'. No se ha iniciado ninguna generación.'; }
                    catch (RuntimeException | InvalidArgumentException $e) { $gpuFeedback = $e->getMessage(); }
                    break;
                }
                try {
                    $r = (new RunPod(service_key($db, studio_config(), 'runpod')))->health((string)$ep['endpoint_ref']);
                    $w = $r['body']['workers'] ?? [];
                    $gpuFeedbackOk = $r['status'] === 200;
                    $gpuFeedback = $gpuFeedbackOk ? 'Conexión correcta. Workers listos: '.(int)($w['ready']??0).' · activos: '.(int)($w['running']??0).' · iniciando: '.(int)($w['initializing']??0).' · con incidencias: '.(int)($w['unhealthy']??0).'. No se ha iniciado ninguna generación.' : ($r['status'] === 401 || $r['status'] === 403 ? 'RunPod rechazó la clave o sus permisos.' : 'RunPod respondió HTTP '.$r['status'].'. Revisa el ID del endpoint.');
                } catch (RuntimeException | InvalidArgumentException $e) { $gpuFeedback = $e->getMessage(); }
                break;
            case 'breaker_reset':
                $db->prepare('UPDATE provider_health SET consecutive_failures=0,open_until=NULL WHERE model_id=?')->execute([(int)$_POST['model']]);
                audit($db, $uid, null, 'model.breaker_reset', 'model:'.(int)$_POST['model']);
                break;
            case 'notes_read':
                $db->exec("UPDATE notifications SET read_at=UTC_TIMESTAMP() WHERE audience='admin' AND read_at IS NULL");
                break;
            default: throw new InvalidArgumentException('Acción no válida');
        }
        if (!$flash && !$secretOnce && $gpuFeedback === null) { header('Location: admin.php?tab='.$tab.'&ok=1'.($a==='gpu_save'?'#gpu-'.(int)$id:'')); exit; }
    } catch (InvalidArgumentException $e) {
        if ($db->inTransaction()) $db->rollBack();
        $flash = $e->getMessage();
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        $flash = $e->getCode() === '23000' ? 'Registro duplicado (email o modelo ya existente).' : 'Error de base de datos.';
    }
}

function team_init_safe(PDO $db, int $tenant): void { if (function_exists('team_init')) team_init($db, $tenant); else { require_once __DIR__.'/../src/Team.php'; team_init($db, $tenant); } }

$period = gmdate('Y-m');
$tenants = $db->query("SELECT t.*, (SELECT COUNT(*) FROM users u WHERE u.tenant_id=t.id) users, (SELECT COUNT(*) FROM users u WHERE u.tenant_id=t.id AND u.platform_admin=1) platform_users,
    (SELECT COUNT(*) FROM jobs j WHERE j.tenant_id=t.id AND j.status IN ('queued','authorization')) pending,
    COALESCE(b.spent_micros,0) spent, COALESCE(b.limit_micros,0) budget_limit, COALESCE(p.paid_policy,'block') paid_policy, COALESCE(p.auto_approve_below_micros,0) auto_below
    FROM tenants t LEFT JOIN budgets b ON b.tenant_id=t.id AND b.period='$period' LEFT JOIN cost_policies p ON p.tenant_id=t.id ORDER BY t.id")->fetchAll();
$users = $db->query('SELECT u.id,u.tenant_id,u.email,u.role,u.active,u.platform_admin,u.must_change_password,u.welcome_sent_at,t.name tenant FROM users u JOIN tenants t ON t.id=u.tenant_id ORDER BY t.id,u.id LIMIT 500')->fetchAll();
$brandsByTenant=[];foreach($db->query('SELECT id,tenant_id,name FROM brands WHERE '.workspace_public_brand_sql().' ORDER BY tenant_id,name LIMIT 2000')->fetchAll() as $b)$brandsByTenant[(int)$b['tenant_id']][]=$b;
$userGrants=[];foreach($db->query('SELECT user_id,brand_id,role FROM user_brand_access')->fetchAll() as $g)$userGrants[(int)$g['user_id']][(int)$g['brand_id']]=$g['role'];
$global = $cost->budget(0);
$models = $db->query('SELECT m.*, h.open_until, h.consecutive_failures, h.last_error,
    (SELECT COUNT(*) FROM ai_calls c WHERE c.model_id=m.id AND c.status=\'ok\' AND c.created_at > UTC_TIMESTAMP() - INTERVAL 30 DAY) ok30,
    (SELECT COUNT(*) FROM ai_calls c WHERE c.model_id=m.id AND c.status=\'failed\' AND c.created_at > UTC_TIMESTAMP() - INTERVAL 30 DAY) fail30,
    (SELECT COALESCE(SUM(cost_micros),0) FROM ai_calls c WHERE c.model_id=m.id AND c.created_at > UTC_TIMESTAMP() - INTERVAL 30 DAY) cost30
    FROM ai_models m LEFT JOIN provider_health h ON h.model_id=m.id WHERE m.kind=\'llm\' ORDER BY m.enabled DESC, FIELD(m.cost_class,\'self_hosted\',\'free_quota\',\'infra\',\'paid\',\'unknown\'), m.priority DESC')->fetchAll();
$pending = $db->query("SELECT a.*,t.name tenant,m.provider,m.model FROM cost_authorizations a JOIN tenants t ON t.id=a.tenant_id JOIN ai_models m ON m.id=a.model_id WHERE a.status='pending' ORDER BY a.id DESC LIMIT 100")->fetchAll();
$notes = $db->query("SELECT n.*,t.name tenant FROM notifications n LEFT JOIN tenants t ON t.id=n.tenant_id WHERE n.audience='admin' ORDER BY n.id DESC LIMIT 40")->fetchAll();
$audit = $db->query('SELECT a.*,u.email FROM audit_log a LEFT JOIN users u ON u.id=a.actor_user_id ORDER BY a.id DESC LIMIT 100')->fetchAll();
$tasks = $db->query("SELECT status,COUNT(*) n FROM jobs GROUP BY status UNION ALL SELECT CONCAT('encargo:',status),COUNT(*) FROM office_tasks GROUP BY status")->fetchAll();
$services = services_overview($db, studio_config());
$gpus = $db->query("SELECT * FROM ai_models WHERE kind='gpu' ORDER BY capability, priority DESC, id")->fetchAll();
$classLabel = ['self_hosted' => 'Autoalojado', 'free_quota' => 'Gratuito con cuota', 'paid' => 'De pago', 'infra' => 'Infraestructura', 'unknown' => 'Desconocido'];
$policyLabel = ['block' => 'Bloquear pago', 'client_approval' => 'Aprobación del cliente', 'admin_approval' => 'Aprobación de plataforma', 'auto_within_budget' => 'Automático en presupuesto'];
$token = '<input type="hidden" name="csrf" value="'.h($csrf).'">';
$micros = fn(?int $v) => $v === null ? '' : rtrim(rtrim(number_format($v / 1_000_000, 6, '.', ''), '0'), '.');
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Superadministración · Creative Studio</title>
<link rel="stylesheet" href="style.css"><link rel="stylesheet" href="studio.css"><link rel="stylesheet" href="workspace.css"><link rel="stylesheet" href="operations.css"><link rel="stylesheet" href="admin.css"><link rel="stylesheet" href="identity.css?v=10"><script src="studio.js?v=24" defer></script><link rel="stylesheet" href="workspace-compact.css?v=1"><link rel="stylesheet" href="admin-console.css?v=5"><script src="admin-console.js?v=1" defer></script><link rel="stylesheet" href="platform-nav.css?v=2"><link rel="stylesheet" href="social-admin.css?v=1"></head>
<body><main class="campaign-workspace admin">
<?= auth_banner($db) ?>
<header class="ac-heading"><div><h1>Superadministración</h1><p>Clientes, motores, infraestructura y economía en un único espacio.</p></div><a class="ac-link" href="control.php">Centro de control →</a></header>
<?=platform_navigation($db,'admin.php?tab='.$tab)?>
<?php if ($secretOnce): ?><p class="ac-notice" role="alert"><?= h($secretOnce) ?></p><?php endif; ?>
<?php if ($flash): ?><p class="ac-notice" role="status"><?= h($flash) ?></p><?php elseif(isset($_GET['ok'])):?><p class="ac-notice" role="status">Cambios guardados.</p><?php endif; ?>
<?php if($tab==='overview'):?>
<div class="ac-metrics">
 <?php require_once __DIR__.'/../src/BuildInfo.php';$build=studio_build_info();?>
 <article class="ac-build">
  <small>Versión desplegada</small>
  <strong><?=h($build['built_at']!==''?substr($build['version'],0,10):'Sin fecha')?></strong>
  <span class="ac-build-meta"><?=h($build['branch']!==''?$build['branch']:'rama no declarada')?><?php if($build['commit']!==''):?> · <code><?=h(substr($build['commit'],0,7))?></code><?php endif;?></span>
  <?php if($build['built_at']!==''):?><small><?=h(substr($build['built_at'],11,5))?> UTC</small><?php endif;?>
  <a href="version.php">Ver identificador completo</a>
 </article>
 <article><small>Clientes</small><strong><?= count($tenants) ?></strong><a href="?tab=clients">Gestionar clientes</a></article>
 <article><small>Gasto del mes</small><strong><?= h(money((int)$global['spent_micros'])) ?></strong><a href="consumo.php">Ver consumo</a></article>
 <article><small>Presupuesto mensual</small><strong><?= h(money((int)$global['limit_micros'])) ?></strong><a href="?tab=budget">Editar presupuesto</a></article>
 <article><small>Autorizaciones pendientes</small><strong><?= count($pending) ?></strong><a href="?tab=budget#decide">Revisar</a></article>
</div>
<section class="panel ac-overview"><h2>Infraestructura</h2><div class="ac-shortcuts">
<a href="?tab=services"><strong>Servicios y claves</strong><small><?=count(array_filter($services,fn($v)=>$v['editable']&&$v['configured']))?> credenciales configuradas</small></a>
<a href="?tab=gpu"><strong>Motores GPU</strong><small><?=count($gpus)?> endpoints registrados</small></a>
<a href="models.php"><strong>Centro de modelos y diagnóstico</strong><small>Conexiones, pruebas reales y versiones</small></a><a href="?tab=models"><strong>Catálogo de modelos de lenguaje</strong><small><?=count(array_filter($models,fn($v)=>$v['enabled']))?> habilitados</small></a>
<a href="infrastructure.php"><strong>Infraestructura y rentabilidad</strong><small>Recursos y costes</small></a>
<a href="spend.php"><strong>Control de gasto</strong><small>Autorizaciones y límites del proveedor</small></a>
<a href="billing.php"><strong>Planes y facturación</strong><small>Suscripciones y facturas</small></a>
</div></section><section class="panel"><h2>Colas de trabajo</h2><div class="ac-queue"><?php foreach($tasks as $t):?><span><?=h($t['status'])?> <strong><?=(int)$t['n']?></strong></span><?php endforeach;?><?php if(!$tasks):?><p>Sin tareas registradas.</p><?php endif;?></div></section>
<?php endif;?>
<?php if($tab==='integrations'): $sc=studio_config(); require __DIR__.'/partials/social-admin.php'; endif;?>
<?php if($tab==='services'):require_once __DIR__.'/../src/CredentialDiagnostics.php';$diag=$_SESSION['credential_diagnosis']??null;$inventory=credential_panel_inventory($db,studio_config());$readiness=credential_service_readiness($db,studio_config(),$services,$models,$gpus);$envInfo=credential_environment($db,studio_config());$serviceIndex=array_column(array_filter($services,static fn($s)=>!empty($s['editable'])),null,'id');
$stateLabel=['ok'=>'Funciona','invalid_key'=>'Clave no reconocida','insufficient_permissions'=>'Sin permisos suficientes','restricted_scope'=>'Permisos restringidos','endpoint_mismatch'=>'Endpoint de otra cuenta','decrypt_error'=>'No se puede descifrar','network'=>'Sin conexión','missing'=>'Sin clave','partial'=>'Parcial','invalid'=>'No reconocida','forbidden'=>'Sin permiso','not_found'=>'No existe','rate_limited'=>'Límite temporal','provider_error'=>'Error del proveedor'];?>
<section class="panel cred-diag" id="credential-diagnosis"><div class="ac-section-head"><div><h2>Diagnóstico de credenciales</h2><p>Qué entorno, base de datos y clave usa esta instancia, y por qué falla. Solo consultas gratuitas de lectura: no envía trabajos, no muestra claves y no cambia autorizaciones de gasto.</p></div>
<form method="post"><?=$token?><input type="hidden" name="action" value="credential_diagnose"><button>Diagnosticar RunPod</button></form></div>
<p class="cred-help"><strong><?=h($envInfo['public_host']?:$envInfo['deployment'])?></strong> · <?=h($envInfo['build'])?>. Estado local de esta instancia, sin llamadas a proveedores. Una clave presente no prueba permisos ni inferencia.</p>
<div class="cred-table-scroll"><table class="cred-table cred-readiness"><caption>Credenciales y preparación de servicios</caption><thead><tr><th scope="col">Servicio / variable</th><th scope="col">Credencial efectiva</th><th scope="col">Qué falta / evidencia</th><th scope="col">Acción</th></tr></thead><tbody><?php foreach($serviceIndex as $id=>$sv):if($sv['group']==='optional')continue;$r=$readiness[$id];$iv=null;foreach($inventory as $entry)if($entry['service']===$id){$iv=$entry;break;}?><tr><th scope="row"><?=h($sv['name'])?><small><?=h($sv['env_name'])?></small></th><td><strong class="ac-state <?=!$sv['configured']?'is-attention':''?>"><?=!$sv['present']?'Sin clave':($sv['configured']?'Detectada':'Revisar clave')?></strong><small><?=h($sv['status'])?></small><?php if($iv&&$iv['panel']):?><small><?=h($iv['decrypt']==='ok'?'Descifra':'NO descifra')?><?= $iv['config']?' · sustituye la clave de Coolify':''?></small><?php endif;?></td><td><strong class="ac-state <?=$r['issues']?'is-attention':''?>"><?=$r['issues']?'Requiere atención':'Configuración local · revisar conexión'?></strong><?php if($r['issues']):?><ul><?php foreach($r['issues'] as $issue):?><li><?=h($issue)?></li><?php endforeach;?></ul><?php endif;?><?php foreach($r['facts'] as $fact):?><small><?=h($fact)?></small><?php endforeach;?></td><td><a href="<?=h($r['link'])?>"><?=h($r['link_label'])?> →</a><small><a href="#service-<?=h($id)?>">Gestionar credencial</a></small></td></tr><?php endforeach;?></tbody></table></div>
<?php if($diag):?><div class="cred-result" data-verdict="<?=h($diag['verdict'])?>"><p class="cred-verdict"><strong><?=h($stateLabel[$diag['verdict']]??$diag['verdict'])?></strong> · <?=h($diag['verdict_text'])?></p>
<dl class="cred-env"><?php foreach(['deployment'=>'Instancia','config'=>'Configuración','database'=>'Base de datos','public_host'=>'Dominio','build'=>'Versión'] as $k=>$label):?><dt><?=h($label)?></dt><dd><?=h((string)($diag['environment'][$k]??''))?></dd><?php endforeach;?><dt>Comprobado</dt><dd><?=h(gmdate('d/m/Y H:i',strtotime($diag['checked_at'])))?> UTC</dd></dl>
<?php foreach($diag['notes'] as $note):?><p class="cred-note"><?=h($note)?></p><?php endforeach;?>
<?php foreach($diag['sources'] as $src):?><article class="cred-source<?=$diag['effective']===$src['source']?' is-effective':''?>"><h3><?=h($src['label'])?><?=$diag['effective']===$src['source']?' <span>en uso</span>':''?></h3>
<?php if(!$src['present']):?><p>Sin credencial.</p><?php else:?><p><?=$src['hint']!==''?'Termina en <code>'.h($src['hint']).'</code> · huella <code>'.h($src['fingerprint']).'</code>':''?><?=$src['updated_at']!==''?' · guardada el '.h($src['updated_at']):''?></p>
<?php if($src['decrypt']==='error'):?><p class="cred-bad"><?=h($src['decrypt_detail'])?></p><?php endif;?>
<?php if($src['account']):?><ul><li data-state="<?=h($src['account']['state'])?>">Cuenta y saldo (lectura): <?=h($stateLabel[$src['account']['state']]??$src['account']['state'])?> · <?=h($src['account']['text'])?></li><?php foreach($src['endpoints'] as $e):?><li data-state="<?=h($e['state'])?>">Endpoint <?=h($e['capability'])?> <code><?=h($e['endpoint'])?></code><?=$e['enabled']?'':' (desactivado)'?>: <?=h($e['text'])?></li><?php endforeach;?></ul><?php endif;?>
<p class="cred-source-verdict"><strong><?=h($stateLabel[$src['verdict']]??$src['verdict'])?></strong> · <?=h($src['verdict_text'])?></p><?php endif;?></article><?php endforeach;?>
<p class="cred-help">Para comparar con otra instancia (p. ej. Contabo), ejecuta allí <code>php bin/credential-diagnose.php</code> o este mismo diagnóstico: si la huella coincide, es la misma clave.</p></div><?php endif;?></section>
<section class="panel" id="service_key"><div class="ac-section-head"><div><h2>Servicios de Creative Studio</h2><p>No necesitas una cuenta en cada proveedor. Los servicios alternativos solo se configuran cuando decidas utilizarlos.</p></div><a href="models.php">Estado de los motores →</a></div>
<div class="ac-service-summary"><div><strong>Texto e investigación</strong><small>Groq y servicios propios · <a href="models.php">Comprobar modelos</a></small></div><div><strong>Imagen</strong><small>Cloudflare Workers AI o motores propios</small></div><div><strong>Vídeo, voz y música</strong><small>RunPod · <a href="admin.php?tab=gpu">Endpoints GPU</a></small></div></div>
<p class="ac-service-note">Una clave guardada no confirma que el servicio esté operativo. Los permisos, cuotas, tarifas y pruebas de generación se verifican por separado. No se activa ningún gasto al guardar una clave.</p>
<?php
$renderService=static function(array $sv)use($token,$diag,$stateLabel,$readiness):void{
 $state=$sv['state'];$label=['saved'=>'Clave guardada','invalid'=>'Revisar credencial','incomplete'=>'Falta ID de cuenta','missing'=>'Sin clave','optional'=>'No utilizado'][$state];
 $effectiveProbe=null;
 if($sv['id']==='runpod'&&is_array($diag)&&$state==='saved'&&time()-strtotime($diag['checked_at'])<900){
  foreach($diag['sources']??[] as $src)if($src['source']===$diag['effective']&&$sv['fingerprint']!==''&&hash_equals($sv['fingerprint'],(string)$src['fingerprint'])){$effectiveProbe=$src;break;}
  if($effectiveProbe){$state=$effectiveProbe['verdict']==='ok'?'verified':'attention';$label=$state==='verified'?'Conexión verificada':($stateLabel[$effectiveProbe['verdict']]??'Revisar conexión');}
 }
 ?>
 <details class="ac-service" id="service-<?=h($sv['id'])?>"><summary><div><strong><?=h($sv['name'])?></strong><small><?=h(BILLING_LABELS[$sv['billing']])?></small></div><span class="ac-state <?=$state==='verified'?'is-on':(in_array($state,['attention','invalid','incomplete','missing'],true)?'is-attention':'')?>"><?=h($label)?></span></summary>
 <div class="ac-service-body"><p><?=h($sv['description'])?></p><p><strong><?=h($sv['status'])?></strong><?php if($sv['fingerprint']):?> · Huella <code><?=h($sv['fingerprint'])?></code><?php endif;?></p>
 <?php if($sv['has_server_fallback']):?><p>La clave del panel tiene prioridad sobre la del servidor. Quitarla hará que se use la configuración del servidor.</p><?php endif;?>
 <?php if($sv['id']==='runpod'):?><p>Si ya has guardado <code>STUDIO_RUNPOD_API_KEY</code> en Coolify, no la vuelvas a pegar. <a href="#credential-diagnosis">Diagnosticar conexión y permisos</a> · <a href="admin.php?tab=gpu">Ver endpoints</a>.</p><?php elseif($sv['id']==='cloudflare_ai'&&$sv['state']==='incomplete'):?><p>La clave existe, pero falta el ID de cuenta. <a href="image-engines.php">Configurar motor de imagen</a>.</p><?php endif;?>
 <?php if($effectiveProbe):?><p><?=h($effectiveProbe['verdict_text'])?></p><?php elseif($sv['configured']):?><p>Conexión actual no comprobada. La actividad histórica no valida la clave actual.</p><?php endif;?>
 <?php $ready=$readiness[$sv['id']];if($ready['issues']):?><ul><?php foreach($ready['issues'] as $issue):?><li><?=h($issue)?></li><?php endforeach;?></ul><?php endif;?><?php foreach($ready['facts'] as $fact):?><p><?=h($fact)?></p><?php endforeach;?><p><a href="<?=h($ready['link'])?>"><?=h($ready['link_label'])?> →</a></p>
 <details class="ac-key-edit"><summary><?=$sv['present']?'Cambiar credencial':'Añadir credencial'?></summary>
 <p><?php if($sv['env_name']):?>También puedes configurar <code><?=h($sv['env_name'])?></code> en Coolify.<?php endif;?> <?php if($sv['url']):?><a href="<?=h($sv['url'])?>" target="_blank" rel="noopener noreferrer">Portal del proveedor ↗</a><?php endif;?></p>
 <form method="post" class="admin-row ac-key-form"><?=$token?><input type="hidden" name="action" value="service_key"><input type="hidden" name="service" value="<?=h($sv['id'])?>"><label>Nueva API key<input name="key" type="password" autocomplete="new-password" placeholder="Pegar solo si es nueva"></label><button>Guardar</button><?php if($sv['source']==='panel'):?><button type="submit" class="secondary" name="op" value="delete"><?=$sv['has_server_fallback']?'Usar clave del servidor':'Quitar clave guardada'?></button><?php endif;?></form>
 </details></div></details>
 <?php
};
$selected=array_filter($services,fn($sv)=>$sv['editable']&&$sv['group']==='selected');
$optional=array_filter($services,fn($sv)=>$sv['editable']&&$sv['group']==='optional');
?>
<h3>Servicios principales y configurados</h3><div class="ac-services"><?php foreach($selected as $sv)$renderService($sv);?></div>
<details class="ac-extra"><summary>Proveedores opcionales (<?=count($optional)?>)</summary><p>Alternativas disponibles. No constituyen errores ni bloquean Creative Studio.</p><div class="ac-services"><?php foreach($optional as $sv)$renderService($sv);?></div></details>
<details class="ac-extra"><summary>Otros servicios y herramientas</summary><div class="ac-services"><?php foreach($services as $sv):if($sv['editable'])continue;?><article class="ac-fixed"><strong><?=h($sv['name'])?></strong><small><?=h(BILLING_LABELS[$sv['billing']])?></small><p><?=h($sv['description'])?></p></article><?php endforeach;?></div></details></section>
<?php endif;?>
<?php if($tab==='gpu'):?>
<section class="panel" id="gpu_save"><div class="ac-section-head"><div><h2>GPU bajo demanda</h2><p>Endpoints RunPod o pasarelas propias con nuestras imágenes (gpu-workers/gateway) · conexión sin iniciar generaciones.</p></div><a href="spend.php">Autorizaciones de gasto →</a></div>

<?php foreach ([...$gpus, ['id' => 0]] as $g): $newG = !$g['id']; ?><details class="model-card ac-gpu" id="gpu-<?= (int)$g['id'] ?>" <?= (!$newG && ((int)$g['id']===$gpuFeedbackId)) ? 'open' : '' ?>><summary><?= $newG ? 'Añadir endpoint de GPU +' : '<strong>'.h($g['label'] ?: $g['endpoint_ref']).'</strong> · '.h($g['capability']).' · '.($g['price_micros_per_second'] !== null ? h(money((int)$g['price_micros_per_second'] * 3600)).'/hora' : 'sin precio').' · '.($g['enabled'] ? 'habilitado' : 'deshabilitado') ?></summary>
<form method="post" class="admin-grid"><?= $token ?><input type="hidden" name="action" value="gpu_save"><input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
<label>Nombre<input name="label" maxlength="190" value="<?= h($g['label'] ?? 'Voz · RTX 4090 UE') ?>"></label>
<label>Proveedor<select name="provider"><option value="runpod">RunPod Serverless</option><option value="gpu_gateway" <?= ($g['provider'] ?? '') === 'gpu_gateway' ? 'selected' : '' ?>>Pasarela propia (Modal, Beam o servidor GPU)</option></select></label>
<label>ID del endpoint o URL https de la pasarela<input name="endpoint_ref" required maxlength="120" value="<?= h($g['endpoint_ref'] ?? '') ?>"></label>
<label>Uso<select name="capability"><?php foreach (['tts' => 'Voz', 'image' => 'Imagen', 'video' => 'Vídeo', 'video_av'=>'Vídeo con sonido (Kandinsky)', 'lip_sync'=>'Sincronización labial (MuseTalk)', 'speech_video'=>'Actuación con voz (EchoMimic / Wan S2V)', 'sfx' => 'Efectos y ambientes', 'music' => 'Música', 'voice_finetune'=>'Entrenamiento de voz'] as $k => $l): ?><option value="<?= $k ?>" <?= ($g['capability'] ?? 'tts') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
<label>Precio por hora de GPU<input name="price_hour" inputmode="decimal" placeholder="0.69" value="<?= isset($g['price_micros_per_second']) && $g['price_micros_per_second'] !== null ? h(rtrim(rtrim(number_format((int)$g['price_micros_per_second'] * 3600 / 1e6, 4, '.', ''), '0'), '.')) : '' ?>"></label>
<label>Región<input name="region" maxlength="40" placeholder="EU-RO-1" value="<?= h($g['region'] ?? '') ?>"></label>
<label>Prioridad<input name="priority" type="number" value="<?= (int)($g['priority'] ?? 0) ?>"></label>
<label class="check"><input type="checkbox" name="enabled" value="1" <?= !empty($g['enabled']) ? 'checked' : '' ?>> Habilitado</label>
<button><?= $newG ? 'Añadir' : 'Guardar' ?></button></form><?php if(!$newG):?><p><a href="spend.php?gpu_tariff=<?=(int)$g['id']?>#tarifas">Preparar tarifa verificada de este endpoint →</a></p><?php endif;?>
<?php if (!$newG): ?><form method="post" class="plain-form"><?= $token ?><input type="hidden" name="action" value="gpu_test"><input type="hidden" name="id" value="<?= (int)$g['id'] ?>"><button class="secondary">Probar conexión</button></form><?php if($gpuFeedbackId===(int)$g['id']&&$gpuFeedback!==null):?><p class="ac-gpu-result <?=$gpuFeedbackOk?'is-on':'is-error'?>" role="status" id="gpu-result"><?=h($gpuFeedback)?></p><?php endif;?><?php endif; ?></details><?php endforeach; ?>
</section><?php endif;?>
<?php if($tab==='budget'):?><section class="panel" id="global_budget"><h2>Presupuesto global</h2>
<form method="post" class="admin-row"><?= $token ?><input type="hidden" name="action" value="global_budget">
<label>Límite mensual (<?= h((string)(studio_config()['billing_currency'] ?? 'USD')) ?>)<input name="budget" inputmode="decimal" value="<?= h($micros((int)$global['limit_micros'])) ?>"></label>
<label>Aviso al alcanzar (ratio)<input name="alert" inputmode="decimal" value="0.8"></label><button>Guardar</button></form>
<p><small>Ninguna tarea de pago se ejecuta si supera este límite, aunque el cliente tenga presupuesto propio. Configura también límites de gasto en cada proveedor.</small></p></section>

<section class="panel" id="decide"><h2>Autorizaciones de coste pendientes</h2>
<?php if (!$pending): ?><p>Nada pendiente.</p><?php endif; ?>
<?php foreach ($pending as $a): ?><div class="ops-line"><span><strong><?= h($a['tenant']) ?></strong> · <?= h($a['task_ref']) ?><br><small><?= h($a['provider'].' · '.$a['model']) ?> · aprueba: <?= $a['approver'] === 'admin' ? 'plataforma' : 'cliente' ?></small></span><strong><?= h(money((int)$a['estimated_micros'])) ?></strong>
<form method="post" class="plain-form inline"><?= $token ?><input type="hidden" name="action" value="decide"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button name="decision" value="approve">Autorizar</button><button class="secondary" name="decision" value="reject">Rechazar</button></form></div><?php endforeach; ?>
</section>

<?php endif;?>
<?php if($tab==='clients'):?>
<section class="panel ac-clients" id="tenant_create">
<div class="ac-section-head"><div><h2>Clientes</h2><p>Gestiona sus presupuestos, acceso y límites desde un único lugar.</p></div><span class="ac-client-count"><?=count($tenants)?> clientes</span></div>
<details class="ac-client-new" <?=isset($_GET['new'])?'open':''?>><summary>+ Nuevo cliente</summary><form method="post" class="admin-row"><?= $token ?><input type="hidden" name="action" value="tenant_create"><label>Nombre del cliente / empresa<input name="name" required maxlength="150"></label><label>Marca inicial<select name="brand_mode"><option value="now">Crear marca ahora</option><option value="later">El cliente creará su propia marca</option></select></label><label>Nombre comercial de la marca<input name="brand_name" maxlength="150" placeholder="Opcional si el cliente la creará"></label><label>Email de la persona propietaria<input name="email" type="email" required maxlength="190"></label><small>El usuario configura su contraseña mediante un enlace de activación de un solo uso, válido durante 48 horas.</small><label class="check"><input type="checkbox" name="send_welcome" value="1" checked> Enviar correo con enlace de activación</label><button>Crear cliente e invitar</button></form></details>
<div class="ac-client-list">
<?php foreach($tenants as $t): $budgetLimit=(int)$t['budget_limit']; $spent=(int)$t['spent']; $pct=$budgetLimit>0?min(100,max(0,(int)round(100*$spent/$budgetLimit))):0; ?>
<article class="ac-client">
<header class="ac-client-head"><div class="ac-client-name"><strong><?=h($t['name'])?></strong><span class="ac-state <?=$t['active']?'is-on':''?>"><?=$t['active']?'Activo':'Suspendido'?></span><small>#<?=(int)$t['id']?> · <?=(int)$t['users']?> usuarios · <?=(int)$t['pending']?> campañas en espera</small></div>
<div class="ac-client-head-actions"><?php if($t['active']):?><form method="post" class="plain-form"><?= $token ?><input type="hidden" name="action" value="enter"><input type="hidden" name="tenant" value="<?=(int)$t['id']?>"><button class="secondary" title="Acceso visible y auditado">Abrir espacio de cliente</button></form><?php endif;?></div></header>
<div class="ac-client-finance"><div><small>Gasto del mes</small><strong><?=h(money($spent))?></strong></div><div><small>Presupuesto mensual</small><strong><?=h(money($budgetLimit))?></strong></div><div class="ac-client-progress"><small>Presupuesto consumido</small><meter min="0" max="100" value="<?=$pct?>" aria-label="Presupuesto consumido"><?=$pct?>%</meter><small><?=$budgetLimit>0?$pct.'%':'Sin presupuesto asignado'?></small></div></div>
<form method="post" class="ac-client-form"><?= $token ?><input type="hidden" name="action" value="tenant_limits"><input type="hidden" name="tenant" value="<?=(int)$t['id']?>">
<div class="ac-client-fields">
<fieldset><legend>Presupuesto y pagos</legend><div class="ac-client-grid">
<label>Presupuesto mes<input name="budget" inputmode="decimal" value="<?=h($micros($budgetLimit))?>"></label>
<label>Política de pagos<select name="policy"><?php foreach($policyLabel as $k=>$l):?><option value="<?=h($k)?>" <?=$t['paid_policy']===$k?'selected':''?>><?=h($l)?></option><?php endforeach;?></select></label>
<label>Autoaprobar por debajo de<input name="auto_below" inputmode="decimal" value="<?=h($micros((int)$t['auto_below']))?>"></label>
</div></fieldset>
<fieldset><legend>Límites de uso</legend><div class="ac-client-grid">
<label>Almacenamiento (MB)<input name="storage" type="number" min="0" value="<?=(int)$t['storage_limit_mb']?>"></label>
<label>Tareas al mes<input name="tasks" type="number" min="0" value="<?=(int)$t['monthly_task_limit']?>"></label>
</div><small class="ac-client-hint">Valores guardados; aplicación en subidas y colas aún pendiente.</small></fieldset>
</div><div class="ac-client-save"><small>Las autorizaciones de gasto del proveedor siguen siendo necesarias.</small><button>Guardar cambios</button></div></form>
<details class="ac-client-access"><summary>Gestionar acceso</summary><?php if(!$t['active']&&!empty($t['suspended_reason'])):?><p><?=h($t['suspended_reason'])?></p><?php endif;?>
<form method="post" class="plain-form ac-client-state-form"><?= $token ?><input type="hidden" name="action" value="tenant_state"><input type="hidden" name="tenant" value="<?=(int)$t['id']?>"><?php if($t['active']):?><label>Motivo de suspensión<input name="reason" placeholder="Indica el motivo" maxlength="255"></label><button class="secondary" name="state" value="suspend">Suspender cliente</button><?php else:?><button name="state" value="activate">Reactivar cliente</button><?php endif;?></form></details>
</article><?php endforeach;?>
<?php if(!$tenants):?><p class="ac-client-hint">Todavía no hay clientes registrados.</p><?php endif;?>
</div></section>
<?php endif;?>
<?php if($tab==='users'):?><section class="panel" id="user_update"><h2>Usuarios</h2>
<details class="ac-client-new"><summary>+ Invitar usuario a un cliente existente</summary><form method="post" class="admin-row"><?= $token ?><input type="hidden" name="action" value="user_invite"><label>Espacio de cliente<select name="tenant" required><option value="">Seleccionar</option><?php foreach($tenants as $t):if(!$t['active']||!empty($t['platform_users']))continue;?><option value="<?=(int)$t['id']?>"><?=h($t['name'])?></option><?php endforeach;?></select></label><label>Correo electrónico<input name="email" type="email" maxlength="190" required></label><label>Rol<select name="role"><option value="editor">Editor</option><option value="viewer">Consulta</option><option value="admin">Administrador</option><option value="owner">Propietario</option></select></label><label>Marca<select name="brand_scope"><option value="0">Todas las marcas del espacio</option><?php foreach($tenants as $t):if(!$t['active']||!empty($t['platform_users'])||empty($brandsByTenant[(int)$t['id']]))continue;?><optgroup label="<?=h($t['name'])?>"><?php foreach($brandsByTenant[(int)$t['id']] as $b):?><option value="<?=(int)$b['id']?>"><?=h($b['name'])?></option><?php endforeach;?></optgroup><?php endforeach;?></select></label><small>Elige una marca para que el usuario solo acceda a ella con el rol indicado (el rol «Propietario» se aplica como «Administrador» de la marca). La marca debe pertenecer al espacio elegido. Ajusta varias marcas después en la tabla.</small><label class="check"><input type="checkbox" name="send_welcome" value="1" checked> Enviar enlace para configurar contraseña</label><button>Invitar usuario</button></form></details>
<p><a href="?tab=clients&amp;new=1">Crear usuario con un espacio nuevo (con o sin marca)</a></p>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Usuario</th><th>Cliente</th><th>Rol y estado</th></tr></thead><tbody>
<?php foreach ($users as $u): ?><tr><td><?= h($u['email']) ?><?= $u['platform_admin'] ? ' <small>(superadmin)</small>' : '' ?></td><td><?= h($u['tenant']) ?><?php if($u['must_change_password']):?><p><small>Primer acceso pendiente · <?=$u['welcome_sent_at']?'Correo aceptado por servidor':'Correo no registrado'?></small></p><?php endif;?></td>
<td><form method="post" class="admin-row"><?= $token ?><input type="hidden" name="action" value="user_update"><input type="hidden" name="user" value="<?= (int)$u['id'] ?>"><select name="role"><?php foreach (array_keys(ROLES) as $r): ?><option <?= $u['role'] === $r ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select><label class="check"><input type="checkbox" name="active" value="1" <?= $u['active'] ? 'checked' : '' ?>> Activo</label><button class="secondary">Guardar</button></form><?php if(!$u['platform_admin']&&!empty($brandsByTenant[(int)$u['tenant_id']])):$g=$userGrants[(int)$u['id']]??null;?><details class="admin-brand-access"><summary><?=$g?'Acceso limitado a '.count($g).' marca'.(count($g)===1?'':'s'):'Acceso a todas las marcas'?></summary><form method="post" class="admin-row"><?= $token ?><input type="hidden" name="action" value="user_brands"><input type="hidden" name="user" value="<?=(int)$u['id']?>"><?php foreach($brandsByTenant[(int)$u['tenant_id']] as $b):$cur=$g===null?'all':($g[(int)$b['id']]??'none');?><label><?=h($b['name'])?><select name="grants[<?=(int)$b['id']?>]"><?php foreach(['all'=>'Todo el espacio','none'=>'Sin acceso','viewer'=>'Consulta','editor'=>'Editor','admin'=>'Administrador'] as $v=>$l):?><option value="<?=$v?>" <?=$cur===$v?'selected':''?>><?=$l?></option><?php endforeach;?></select></label><?php endforeach;?><small>«Todo el espacio» en todas las marcas mantiene el acceso completo. Cualquier otra elección limita al usuario a las marcas con rol asignado.</small><button class="secondary">Guardar permisos por marca</button></form></details><?php endif;?><?php if($u['must_change_password']&&!$u['platform_admin']&&$u['active']):?><form method="post" class="plain-form"><?= $token ?><input type="hidden" name="action" value="client_reinvite"><input type="hidden" name="user" value="<?=(int)$u['id']?>"><button class="secondary">Renovar enlace de activación</button><small>Invalida el enlace y la contraseña inicial anteriores.</small></form><?php endif;?></td></tr><?php endforeach; ?>
</tbody></table></div></section>

<?php endif;?>
<?php if($tab==='models'):?><section class="panel" id="model_save"><h2>Catálogo de modelos de IA</h2>
<p><small>Configura las credenciales en <a href="?tab=services">Servicios</a> o mediante la configuración privada. «Gratuito con cuota» es una declaración de la operadora: verifica condiciones, licencia comercial y política de datos del proveedor y anota la fecha de verificación. Los precios se indican por millón de tokens. Un modelo de pago sin precios se trata como coste desconocido y nunca se ejecuta.</small></p>
<?php foreach ([...$models, ['id' => 0]] as $m): $new = !$m['id']; ?>
<details <?= $new ? '' : '' ?> class="model-card<?= !$new && !$m['enabled'] ? ' disabled' : '' ?>"><summary><?php if ($new): ?>Añadir modelo +<?php else: ?><strong><?= h($m['label'] ?: $m['model']) ?></strong> · <?= h($m['provider']) ?> · <?= h($classLabel[$m['cost_class']] ?? '') ?> · <?= $m['enabled'] ? 'habilitado' : 'deshabilitado' ?> · 30 días: <?= (int)$m['ok30'] ?> ok / <?= (int)$m['fail30'] ?> errores / <?= h(money((int)$m['cost30'])) ?><?= $m['open_until'] && $m['open_until'] > gmdate('Y-m-d H:i:s') ? ' · <strong>circuito abierto</strong>' : '' ?><?php endif; ?></summary>
<form method="post" class="admin-grid"><?= $token ?><input type="hidden" name="action" value="model_save"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
<label>Proveedor<select name="provider"><?php foreach (AI_PROVIDERS as $p): ?><option <?= ($m['provider'] ?? '') === $p ? 'selected' : '' ?>><?= $p ?></option><?php endforeach; ?></select></label>
<label>Modelo (id exacto)<input name="model" required maxlength="190" value="<?= h($m['model'] ?? '') ?>"></label>
<label>Nombre visible<input name="label" maxlength="190" value="<?= h($m['label'] ?? '') ?>"></label>
<label>Clase de coste<select name="cost_class"><?php foreach (COST_CLASSES as $c): ?><option value="<?= $c ?>" <?= ($m['cost_class'] ?? 'unknown') === $c ? 'selected' : '' ?>><?= h($classLabel[$c]) ?></option><?php endforeach; ?></select></label>
<label>Precio entrada / Mtok<input name="price_in" inputmode="decimal" value="<?= h($micros(isset($m['input_micros_per_mtok']) ? (int)$m['input_micros_per_mtok'] : null)) ?>"></label>
<label>Precio salida / Mtok<input name="price_out" inputmode="decimal" value="<?= h($micros(isset($m['output_micros_per_mtok']) ? (int)$m['output_micros_per_mtok'] : null)) ?>"></label>
<label>Peticiones gratuitas/día (plataforma)<input name="daily" type="number" min="0" value="<?= h((string)($m['daily_request_limit'] ?? '')) ?>"></label>
<label>Uso comercial<select name="commercial"><?php foreach (['unknown' => 'Sin verificar', 'yes' => 'Permitido', 'no' => 'No permitido'] as $k => $l): ?><option value="<?= $k ?>" <?= ($m['commercial_use'] ?? 'unknown') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
<label>Licencia<input name="license" maxlength="120" value="<?= h($m['license'] ?? '') ?>"></label>
<label>Datos / privacidad<input name="data_policy" maxlength="255" value="<?= h($m['data_policy'] ?? '') ?>"></label>
<label>Etapas (vacío = todas)<input name="stages" placeholder="strategy,script,copy,creative" value="<?= h(implode(',', json_decode($m['stages'] ?? '[]', true) ?: [])) ?>"></label>
<label>Idiomas fuertes<input name="languages" placeholder="es,ca,en" value="<?= h(implode(',', json_decode($m['languages'] ?? '[]', true) ?: [])) ?>"></label>
<label>Calidad 1-5<input name="quality" type="number" min="1" max="5" value="<?= (int)($m['quality'] ?? 3) ?>"></label>
<label>Prioridad<input name="priority" type="number" value="<?= (int)($m['priority'] ?? 0) ?>"></label>
<label>Verificado el<input name="verified_at" type="date" value="<?= h($m['verified_at'] ?? '') ?>"></label>
<label class="wide">Notas<textarea name="notes" maxlength="2000"><?= h($m['notes'] ?? '') ?></textarea></label>
<label class="check"><input type="checkbox" name="enabled" value="1" <?= !empty($m['enabled']) ? 'checked' : '' ?>> Habilitado</label>
<button><?= $new ? 'Añadir' : 'Guardar' ?></button></form>
<?php if (!$new && $m['consecutive_failures']): ?><form method="post" class="plain-form"><?= $token ?><input type="hidden" name="action" value="breaker_reset"><input type="hidden" name="model" value="<?= (int)$m['id'] ?>"><small>Fallos consecutivos: <?= (int)$m['consecutive_failures'] ?> (<?= h((string)$m['last_error']) ?>)</small> <button class="secondary">Reiniciar circuito</button></form><?php endif; ?>
<?php if (!$new && $tenants): ?><form method="post" class="admin-row"><?= $token ?><input type="hidden" name="action" value="model_access"><input type="hidden" name="model" value="<?= (int)$m['id'] ?>"><select name="tenant"><?php foreach ($tenants as $t): ?><option value="<?= (int)$t['id'] ?>"><?= h($t['name']) ?></option><?php endforeach; ?></select><select name="allowed"><option value="1">Permitir</option><option value="0">Prohibir</option></select><button class="secondary">Aplicar a cliente</button></form><?php endif; ?>
</details><?php endforeach; ?>
</section>

<?php endif;?>
<?php if($tab==='activity'):?><section class="panel" id="notes_read"><div class="ops-head"><h2>Avisos de plataforma</h2><form method="post" class="plain-form"><?= $token ?><button class="secondary" name="action" value="notes_read">Marcar leídos</button></form></div>
<?php if (!$notes): ?><p>Sin avisos.</p><?php endif; ?>
<?php foreach ($notes as $n): ?><p class="note-<?= h($n['level']) ?><?= $n['read_at'] ? ' read' : '' ?>"><small><?= h($n['created_at']) ?> UTC · <?= h($n['tenant'] ?? 'Plataforma') ?></small> <?= h($n['message']) ?></p><?php endforeach; ?>
</section>

<section class="panel"><h2>Registro de auditoría</h2>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Fecha (UTC)</th><th>Quién</th><th>Acción</th><th>Objeto</th><th>Cliente</th><th>IP</th></tr></thead><tbody>
<?php foreach ($audit as $l): ?><tr><td><?= h($l['created_at']) ?></td><td><?= h($l['email'] ?? '—') ?></td><td><?= h($l['action']) ?></td><td><?= h((string)$l['target']) ?></td><td><?= $l['tenant_id'] ? (int)$l['tenant_id'] : '—' ?></td><td><?= h((string)$l['ip']) ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<?php endif;?></main></body></html>
