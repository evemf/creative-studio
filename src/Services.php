<?php
declare(strict_types=1);

/**
 * Services panel: one place that says, for every external service, whether it
 * is free, free with limits, pay-per-use or a subscription, and whether it is
 * configured. Credentials pasted in the panel are sealed with libsodium using
 * config oauth_encryption_key; they are never shown again (only a short hint).
 */
const BILLING_LABELS = [
    'free' => 'Gratis',
    'free_limited' => 'Gratis con límite',
    'pay_per_use' => 'Pago por uso',
    'subscription' => 'Suscripción',
    'unknown' => 'Coste sin verificar',
];

/** Services whose key can be pasted in the panel. */
const PANEL_SERVICES = [
    'runpod' => ['RunPod (GPU bajo demanda)', 'pay_per_use', 'Voz, imagen y vídeo con modelos abiertos. La facturación puede incluir arranque, espera y tiempo inactivo según configuración. Configura un límite de gasto en tu cuenta de RunPod.', 'https://console.runpod.io/user/credentials'],
    'gpu_gateway' => ['Pasarela GPU propia (Modal, Beam o servidor GPU)', 'pay_per_use', 'Token compartido con gpu-workers/gateway/gateway.py (mínimo 32 caracteres). Ejecuta nuestras imágenes versionadas fuera de RunPod; el límite de gasto lo fija el proveedor de la GPU.', 'https://modal.com/docs/guide/webhooks'],
    'groq' => ['Groq (texto)', 'free_limited', 'Modelos abiertos de texto. Plan Free sin cargo mientras la cuenta no tenga método de pago.', 'https://console.groq.com/keys'],
    'openrouter' => ['OpenRouter (texto)', 'free_limited', 'Modelos «:free» con límite diario por cuenta. El resto son de pago.', 'https://openrouter.ai/keys'],
    'google' => ['Google AI Studio (texto)', 'free_limited', 'Nivel gratuito con condiciones de datos distintas al de pago: no usar con datos de clientes sin revisar.', 'https://aistudio.google.com/apikey'],
    'mistral' => ['Mistral (texto)', 'unknown', 'Revisa el plan de tu cuenta antes de clasificar.', 'https://console.mistral.ai/api-keys'],
    'cerebras' => ['Cerebras (texto)', 'free_limited', 'Nivel gratuito con cuota diaria.', 'https://cloud.cerebras.ai'],
    'openai' => ['OpenAI API (texto)', 'pay_per_use', 'API independiente de ChatGPT Plus. Requiere precio verificado y autorización SpendGuard; no se activa con la clave sola.', 'https://platform.openai.com/api-keys'],
    'huggingface' => ['Hugging Face Inference (texto)', 'unknown', 'Verifica crédito y proveedor de inferencia; no todos los modelos son gratuitos.', 'https://huggingface.co/settings/tokens'],
    'siliconflow' => ['SiliconFlow (texto)', 'unknown', 'Revisa la tarifa del modelo y las condiciones de la cuenta.', 'https://cloud.siliconflow.com/'],
    'qwen' => ['Alibaba Cloud Model Studio (Qwen)', 'unknown', 'Revisa las cuotas y las tarifas del modelo.', 'https://modelstudio.console.alibabacloud.com/'],
    'zai' => ['Z.ai (texto)', 'unknown', 'Revisa las cuotas y las tarifas del modelo.', 'https://z.ai/'],
    'moonshot' => ['Moonshot (texto)', 'unknown', 'Revisa las cuotas y las tarifas del modelo.', 'https://platform.moonshot.ai/'],
    'deepseek' => ['DeepSeek (texto)', 'pay_per_use', 'API de pago por tokens.', 'https://platform.deepseek.com/api_keys'],
    'cloudflare_ai' => ['Cloudflare Workers AI (imagen FLUX.2)', 'free_limited', 'Token con permiso «Workers AI: Read/Edit». Plan Workers Free: 10.000 neuronas/día; por encima, la API devuelve error y no cobra. No actives Workers Paid. El ID de cuenta se indica en Motores de imagen.', 'https://dash.cloudflare.com/profile/api-tokens'],
    'pexels' => ['Pexels (fotografías y vídeos)', 'free_limited', 'API gratuita con límites. Usar en composiciones, no como banco independiente; conservar créditos y derechos.', 'https://www.pexels.com/api/'],
    'pixabay' => ['Pixabay (fotografías y vídeos)', 'free_limited', 'API gratuita con límites. Búsquedas en caché durante 24 horas.', 'https://pixabay.com/api/docs/'],
    'image_worker' => ['Worker de imagen propio (fondos y resolución)', 'free', 'Token Bearer del worker gpu-workers/image (Hugging Face Space CPU gratuito o tu equipo). Mínimo 32 caracteres.', ''],
];

function secret_key(array $config): string {
    $raw = base64_decode((string)($config['oauth_encryption_key'] ?? ''), true);
    if (!is_string($raw) || strlen($raw) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
        throw new InvalidArgumentException('Falta oauth_encryption_key válida en config.php (base64 de 32 bytes). Ver CONFIGURACION.md.');
    }
    return $raw;
}

function secret_seal(string $plain, array $config): string {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, secret_key($config)));
}

function secret_open(string $sealed, array $config): string {
    $b = base64_decode($sealed, true);
    if (!is_string($b) || strlen($b) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) throw new RuntimeException('Credencial dañada');
    $plain = sodium_crypto_secretbox_open(substr($b, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($b, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), secret_key($config));
    if ($plain === false) throw new RuntimeException('No se puede descifrar la credencial (¿cambió oauth_encryption_key?)');
    return $plain;
}

function service_store_key(PDO $db, array $config, string $service, string $key, int $userId): void {
    if (!isset(PANEL_SERVICES[$service])) throw new InvalidArgumentException('Servicio no válido');
    $key = trim($key);
    if ($key === '' || strlen($key) > 500 || preg_match('/[\s]/', $key)) throw new InvalidArgumentException('Clave no válida');
    $db->prepare('INSERT INTO service_credentials(service,sealed,hint,updated_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE sealed=VALUES(sealed),hint=VALUES(hint),updated_by=VALUES(updated_by)')
        ->execute([$service, secret_seal($key, $config), '…'.substr($key, -4), $userId]);
    audit($db, $userId, null, 'service.key_set', 'service:'.$service);
}

function service_delete_key(PDO $db, string $service, int $userId): void {
    $db->prepare('DELETE FROM service_credentials WHERE service=?')->execute([$service]);
    audit($db, $userId, null, 'service.key_removed', 'service:'.$service);
}

/** Key from the panel, falling back to config.php provider_keys. */
function service_key(PDO $db, array $config, string $service): string {
    $s = $db->prepare('SELECT sealed FROM service_credentials WHERE service=?');
    $s->execute([$service]);
    $sealed = $s->fetchColumn();
    if (is_string($sealed)) return secret_open($sealed, $config);
    if ($service === 'runpod') return (string)($config['runpod_api_key'] ?? '');
    return (string)($config['provider_keys'][$service] ?? '');
}

/** Merge panel keys into config so IntelligenceEngine can use them. */
function config_with_service_keys(PDO $db, array $config): array {
    try {
        foreach ($db->query('SELECT service FROM service_credentials')->fetchAll(PDO::FETCH_COLUMN) as $svc) {
            if ($svc === 'runpod') continue;
            $config['provider_keys'][$svc] = service_key($db, $config, $svc);
        }
    } catch (Throwable) { /* table may not exist before migrating; keys stay as in config.php */ }
    // A free-plan key confirmed in the panel persists in the database; the environment value,
    // when set, still takes precedence.
    if (trim((string)($config['groq_free_key_sha256'] ?? '')) === '') {
        try {
            $s = $db->prepare('SELECT key_sha256 FROM provider_key_confirmations WHERE provider=?'); $s->execute(['groq']);
            $hash = $s->fetchColumn();
            if (is_string($hash) && $hash !== '') $config['groq_free_key_sha256'] = $hash;
        } catch (Throwable) { /* not migrated yet */ }
    }
    return $config;
}

/** Records that the operator checked this exact key belongs to an account without billing access. */
function provider_key_confirm(PDO $db, string $provider, string $key, int $actor): void {
    if ($key === '' || !preg_match('/^[a-z0-9_-]{2,40}$/D', $provider)) throw new InvalidArgumentException('Falta la credencial del proveedor');
    $db->prepare('INSERT INTO provider_key_confirmations(provider,key_sha256,confirmed_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE key_sha256=VALUES(key_sha256),confirmed_by=VALUES(confirmed_by),confirmed_at=CURRENT_TIMESTAMP')
        ->execute([$provider, hash('sha256', $key), $actor]);
}

/** The same environment names are used by the shared web/worker Compose configuration.
 * Presence is not evidence of provider access, quota, or successful inference. */
const SERVICE_ENV_NAMES = [
 'runpod'=>'STUDIO_RUNPOD_API_KEY','gpu_gateway'=>'STUDIO_GPU_GATEWAY_TOKEN','groq'=>'STUDIO_GROQ_API_KEY','cloudflare_ai'=>'STUDIO_CLOUDFLARE_API_KEY',
 'openai'=>'STUDIO_OPENAI_API_KEY','openrouter'=>'STUDIO_OPENROUTER_API_KEY','google'=>'STUDIO_GOOGLE_API_KEY',
 'mistral'=>'STUDIO_MISTRAL_API_KEY','cerebras'=>'STUDIO_CEREBRAS_API_KEY','huggingface'=>'STUDIO_HUGGINGFACE_API_KEY',
 'siliconflow'=>'STUDIO_SILICONFLOW_API_KEY','qwen'=>'STUDIO_QWEN_API_KEY','zai'=>'STUDIO_ZAI_API_KEY',
 'moonshot'=>'STUDIO_MOONSHOT_API_KEY','deepseek'=>'STUDIO_DEEPSEEK_API_KEY','pexels'=>'STUDIO_PEXELS_API_KEY',
 'pixabay'=>'STUDIO_PIXABAY_API_KEY','image_worker'=>'STUDIO_IMAGE_WORKER_TOKEN'
];
function service_panel_group(string $id,bool $present):string {
 return in_array($id,['runpod','groq','cloudflare_ai'],true)||$present?'selected':'optional';
}
/** Overview rows for the panel. */
function services_overview(PDO $db, array $config): array {
    $configured = $db->query('SELECT service,sealed,hint,updated_at FROM service_credentials')->fetchAll(PDO::FETCH_UNIQUE);
    $rows = [];
    foreach (PANEL_SERVICES as $id => [$name, $billing, $desc, $url]) {
        $fromConfig = $id === 'runpod' ? !empty($config['runpod_api_key']) : !empty($config['provider_keys'][$id]);
        $stored=isset($configured[$id]);$present=$stored||$fromConfig;$valid=false;$fingerprint='';$envName=SERVICE_ENV_NAMES[$id]??'';
        try{$key=$stored?secret_open($configured[$id]['sealed'],$config):($id==='runpod'?(string)($config['runpod_api_key']??''):(string)($config['provider_keys'][$id]??''));
            $valid=trim($key)!==''&&!preg_match('/\s/',$key);
            if($valid)$fingerprint=substr(hash('sha256',$key),0,8);
        }catch(Throwable $e){}
        $source=$stored?'panel':($fromConfig?'config':'none');
        $sourceLabel=$stored?'Clave cifrada en Creative Studio':($fromConfig?($envName!==''&&getenv($envName)!==false?'Variable de entorno '.$envName:'Configuración del servidor'):'No se ha añadido una clave');
        $state=$present?($valid?'saved':'invalid'): (service_panel_group($id,false)==='selected'?'missing':'optional');
        if($id==='cloudflare_ai'&&$state==='saved'&&empty($config['cloudflare_account_id']))$state='incomplete';
        $rows[] = ['id' => $id, 'name' => $name, 'billing' => $billing, 'description' => $desc, 'url' => $url,
            'status'=>$sourceLabel,'configured'=>$valid,'present'=>$present,'editable'=>true,'state'=>$state,
            'group'=>service_panel_group($id,$present),'source'=>$source,'env_name'=>$envName,'fingerprint'=>$fingerprint,
            'has_server_fallback'=>$stored&&$fromConfig];
    }
    $fixed = [
        ['Kokoro TTS (voces predefinidas)', 'free', 'Modelo abierto Apache-2.0. Gratis como software; se ejecuta en tu GPU (RunPod), que se paga por uso.'],
        ['Chatterbox Multilingual (clonación de voz)', 'free', 'Modelo abierto MIT con marca de agua en cada audio. Se ejecuta en tu GPU (RunPod).'],
        ['FFmpeg (conversión de vídeo)', 'free', !empty($config['allow_media_conversion']) ? 'Activado en el servidor.' : 'Desactivado (allow_media_conversion).'],
        ['Meta: Facebook e Instagram', 'free_limited', !empty($config['meta_app_id']) ? 'Aplicación configurada.' : 'Sin configurar. API gratuita sujeta a revisión de la app y a límites.'],
        ['TikTok', 'free_limited', !empty($config['tiktok_client_key']) ? 'Aplicación configurada.' : 'Sin configurar. Publicación directa requiere aprobación.'],
        ['LinkedIn', 'free_limited', !empty($config['linkedin_client_id']) ? 'Aplicación configurada.' : 'Sin configurar.'],
        ['Hosting CDMON', 'subscription', 'Tu alojamiento actual (PHP + MySQL + cron).'],
    ];
    foreach ($fixed as [$name, $billing, $desc]) $rows[] = ['id' => '', 'name' => $name, 'billing' => $billing, 'description' => $desc, 'url' => '', 'status' => '', 'configured' => true, 'editable' => false];
    return $rows;
}
