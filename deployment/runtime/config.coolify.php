<?php
declare(strict_types=1);
$required = static function(string $name): string {
    $value = getenv($name);
    if ($value === false || $value === '') throw new RuntimeException('Missing environment variable: '.$name);
    return $value;
};
$enc = $required('STUDIO_OAUTH_ENCRYPTION_KEY');
if (strlen(base64_decode($enc, true) ?: '') !== 32) throw new RuntimeException('Invalid encryption key');
$sign = $required('STUDIO_MEDIA_SIGNING_KEY');
if (!preg_match('/^[a-f0-9]{64}$/D', $sign)) throw new RuntimeException('Invalid signing key');
require_once __DIR__.'/../../src/NeuralEnvironment.php';
require_once __DIR__.'/../../src/OllamaRuntime.php';
// Operator-supplied ceilings, not advertised provider limits. Fail closed on invalid JSON.
$rawLimits = getenv('STUDIO_PROVIDER_FREE_DAILY_LIMITS');
$limits = $rawLimits === false || $rawLimits === '' ? [] : json_decode($rawLimits, true, 512, JSON_THROW_ON_ERROR);
if (!is_array($limits)) throw new RuntimeException('Invalid STUDIO_PROVIDER_FREE_DAILY_LIMITS');
foreach ($limits as $provider => $limit) {
    if (!is_string($provider) || !preg_match('/^[a-z][a-z0-9_]{0,29}$/D', $provider) || !is_int($limit) || $limit < 0) throw new RuntimeException('Invalid provider daily limit');
}
return array_replace(require '/app/config.example.php', [
    'dsn'=>'mysql:host=db;dbname=studio;charset=utf8mb4',
    'user'=>'studio', 'password'=>$required('STUDIO_DB_PASSWORD'),
    'public_url'=>$required('STUDIO_PUBLIC_URL'),
    'media_signing_key'=>$sign, 'oauth_encryption_key'=>$enc,
    'billing_webhook_secret'=>$required('STUDIO_BILLING_WEBHOOK_SECRET'),
    'runtime_billing_enabled'=>getenv('STUDIO_RUNTIME_BILLING_ENABLED')==='1',
    'billing_mode'=>(string)(getenv('STUDIO_BILLING_MODE')?:'sandbox'),
    'billing_transfer_iban'=>(string)getenv('STUDIO_BILLING_TRANSFER_IBAN'),
    'billing_transfer_confirmed'=>getenv('STUDIO_BILLING_TRANSFER_CONFIRMED')==='1',
    'billing_issuer'=>['legal_name'=>(string)getenv('STUDIO_BILLING_ISSUER_NAME'),'tax_id'=>(string)getenv('STUDIO_BILLING_ISSUER_TAX_ID'),'address'=>(string)getenv('STUDIO_BILLING_ISSUER_ADDRESS')],
    'billing_enforce'=>getenv('STUDIO_BILLING_ENFORCE')==='1',
    'billing_series_prefix'=>(string)(getenv('STUDIO_BILLING_SERIES_PREFIX')?:'EVX'),
    'asset_root'=>'/state/assets', 'voice_root'=>'/state/voices',
    // Private Docker service, provisioned separately on the fixed-price VPS.
    'ollama_url'=>'http://eveliax-ollama:11434',
    'ollama_owned_hardware_confirmed'=>getenv('STUDIO_OLLAMA_CONFIRMED') === '1',
    'ollama_private_docker_confirmed'=>getenv('STUDIO_OLLAMA_CONFIRMED') === '1',
    'visual_review_enabled'=>getenv('STUDIO_VISUAL_REVIEW_ENABLED') === '1',
    'ollama_require_acceptance'=>true,
    'visual_review_model'=>getenv('STUDIO_VISUAL_REVIEW_MODEL') ?: OLLAMA_DEFAULT_CHAT,
    'allow_api'=>getenv('STUDIO_ALLOW_API') === '1',
    'allow_metrics'=>getenv('STUDIO_ALLOW_METRICS') === '1',
    'metrics_oauth_networks'=>array_values(array_intersect(['instagram','facebook','tiktok','linkedin'],array_map('trim',explode(',',(string)getenv('STUDIO_METRICS_OAUTH_NETWORKS'))))),
    'monthly_api_calls'=>max(0,min(1000,(int)getenv('STUDIO_MONTHLY_API_CALLS'))),
    'provider_free_daily_limits'=>$limits,
    'provider_keys'=>array_filter(['openai'=>(string)getenv('STUDIO_OPENAI_API_KEY'),'groq'=>(string)getenv('STUDIO_GROQ_API_KEY'),'gpu_gateway'=>(string)getenv('STUDIO_GPU_GATEWAY_TOKEN'),'cloudflare'=>(string)getenv('STUDIO_CLOUDFLARE_API_KEY'),'cloudflare_ai'=>(string)getenv('STUDIO_CLOUDFLARE_API_KEY'),'openrouter'=>(string)getenv('STUDIO_OPENROUTER_API_KEY'),'google'=>(string)getenv('STUDIO_GOOGLE_API_KEY'),'mistral'=>(string)getenv('STUDIO_MISTRAL_API_KEY'),'cerebras'=>(string)getenv('STUDIO_CEREBRAS_API_KEY'),'huggingface'=>(string)getenv('STUDIO_HUGGINGFACE_API_KEY'),'siliconflow'=>(string)getenv('STUDIO_SILICONFLOW_API_KEY'),'qwen'=>(string)getenv('STUDIO_QWEN_API_KEY'),'zai'=>(string)getenv('STUDIO_ZAI_API_KEY'),'moonshot'=>(string)getenv('STUDIO_MOONSHOT_API_KEY'),'deepseek'=>(string)getenv('STUDIO_DEEPSEEK_API_KEY'),'pexels'=>(string)getenv('STUDIO_PEXELS_API_KEY'),'pixabay'=>(string)getenv('STUDIO_PIXABAY_API_KEY'),'image_worker'=>(string)getenv('STUDIO_IMAGE_WORKER_TOKEN')]),
    'cloudflare_account_id'=>(string)getenv('STUDIO_CLOUDFLARE_ACCOUNT_ID'),
    // Operator-managed private search; no paid search API.
    'searxng_url'=>'http://eveliax-searxng:8080',
    // Paid GPU stays blocked unless the owner sets STUDIO_GENERATION_FREE_ONLY=0 explicitly;
    // even then SpendGuard grants, the RunPod account ceiling and client budgets apply.
    'proposals_auto_refill'=>getenv('STUDIO_PROPOSALS_AUTO_REFILL') !== '0',
    // free (default): own Ollama plus free-quota routes whose billing protection is verified; never paid.
    'ai_execution_policy'=>match (getenv('STUDIO_AI_EXECUTION_POLICY')) { 'auto' => 'auto', 'self_hosted' => 'self_hosted', default => 'free' },
    // The VPS Ollama runs on CPU: keep it as the fallback text engine unless the operator promotes it.
    'ollama_role'=>getenv('STUDIO_OLLAMA_ROLE') === 'primary' ? 'primary' : 'fallback',
    // Set only after verifying the exact Groq key belongs to a non-billable account.
    'groq_free_key_sha256'=>(string)getenv('STUDIO_GROQ_FREE_KEY_SHA256'),
    'generation_free_only'=>getenv('STUDIO_GENERATION_FREE_ONLY') !== '0', 'allow_publish'=>getenv('STUDIO_ALLOW_PUBLISH') === '1',
    'meta_instagram_config_id'=>(string)getenv('STUDIO_META_INSTAGRAM_CONFIG_ID'),
    'meta_ads_config_id'=>(string)getenv('STUDIO_META_ADS_CONFIG_ID'),
    'meta_app_id'=>(string)(getenv('STUDIO_META_APP_ID')),
    'meta_app_secret'=>(string)(getenv('STUDIO_META_APP_SECRET')),
    'instagram_app_id'=>(string)(getenv('STUDIO_INSTAGRAM_APP_ID')),
    'instagram_app_secret'=>(string)(getenv('STUDIO_INSTAGRAM_APP_SECRET')),
    'tiktok_client_key'=>(string)(getenv('STUDIO_TIKTOK_CLIENT_KEY')),
    'tiktok_client_secret'=>(string)(getenv('STUDIO_TIKTOK_CLIENT_SECRET')),
    'linkedin_client_id'=>(string)(getenv('STUDIO_LINKEDIN_CLIENT_ID')),
    'linkedin_client_secret'=>(string)(getenv('STUDIO_LINKEDIN_CLIENT_SECRET')),
    'meta_graph_version'=>(string)(getenv('STUDIO_META_GRAPH_VERSION') ?: 'v23.0'),
    'instagram_graph_version'=>(string)(getenv('STUDIO_INSTAGRAM_GRAPH_VERSION') ?: 'v23.0'),
    'linkedin_api_version'=>(string)(getenv('STUDIO_LINKEDIN_API_VERSION') ?: '202610'),
    'campaign_auto_images'=>getenv('STUDIO_CAMPAIGN_AUTO_IMAGES') === '1',
    'welcome_mail_from'=>(string)getenv('STUDIO_WELCOME_MAIL_FROM'),
    'password_reset_from'=>(string)getenv('STUDIO_PASSWORD_RESET_FROM'),
    // Outgoing mail through our existing mailbox (CDMON): TLS 465 or STARTTLS 587, authenticated.
    'smtp_host'=>(string)getenv('STUDIO_SMTP_HOST'), 'smtp_port'=>(int)(getenv('STUDIO_SMTP_PORT')?:0),
    'smtp_security'=>(string)getenv('STUDIO_SMTP_SECURITY'), 'smtp_user'=>(string)getenv('STUDIO_SMTP_USER'),
    'smtp_password'=>(string)getenv('STUDIO_SMTP_PASSWORD'),
    // Only after the Wan 2.2 A14B weights (gpu-workers/comfyui/models-a14b.txt) are on the endpoint volume.
    'neural_a14b_ready'=>getenv('STUDIO_NEURAL_A14B_READY')==='1',
    // 16→24 fps motion-compensated interpolation on this server's CPU (minutes per clip); kept only if coherence does not degrade.
    'neural_interpolation'=>getenv('STUDIO_NEURAL_INTERPOLATION')==='1',
    'runpod_api_key'=>(string)getenv('STUDIO_RUNPOD_API_KEY'),
    'voice_finetune_runtime_confirmed'=>getenv('STUDIO_VOICE_FINETUNE_RUNTIME_CONFIRMED')==='1',
    'avatar_speech_commercial_approved'=>getenv('STUDIO_AVATAR_SPEECH_COMMERCIAL_APPROVED')==='1',
    'avatar_speech_runtime_confirmed'=>getenv('STUDIO_AVATAR_SPEECH_RUNTIME_CONFIRMED')==='1',
    'avatar_speech_model'=>getenv('STUDIO_AVATAR_SPEECH_MODEL')?:'echo',
    'avatar_speech_endpoint'=>(string)getenv('STUDIO_AVATAR_SPEECH_ENDPOINT'),
    // Self-hosted CPU speech service (deployment/speech): Piper voices + Whisper.
    // Knowledge embeddings on the same private Ollama (qwen3-embedding:0.6b or :4b; changing it requires reindexing).
    'embedding_model'=>in_array(getenv('STUDIO_EMBEDDING_MODEL'),['qwen3-embedding:0.6b','qwen3-embedding:4b'],true)?getenv('STUDIO_EMBEDDING_MODEL'):'qwen3-embedding:0.6b',
    'embedding_dimensions'=>(int)(getenv('STUDIO_EMBEDDING_DIMENSIONS') ?: 0) ?: null,
    'speech_url'=>(string)getenv('STUDIO_SPEECH_URL'), 'speech_token'=>(string)getenv('STUDIO_SPEECH_TOKEN'),
    'allow_media_conversion'=>true, 'allow_local_narration'=>true,
    'local_narration_binary'=>'/usr/bin/espeak-ng',
    'allow_educational_render'=>true, 'allow_autonomous_render'=>true,
], studio_neural_environment(getenv()));
