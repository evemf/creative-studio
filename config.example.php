<?php
// Copia este archivo como config.php (nunca lo subas a Git). Ver CONFIGURACION.md.
return [
    // Base de datos (panel MySQL de CDMON o local)
    'dsn' => 'mysql:host=localhost;dbname=studio;charset=utf8mb4',
    'user' => '',
    'password' => '',
    'public_url' => 'https://studio.eveliax.com',
    // Use a real mailbox authorized by your hosting mail transport; PHP mail() must be enabled.
    'welcome_mail_from' => '', // falls back to password_reset_from if omitted
    'password_reset_from' => '',

    // Claves locales: generar con los comandos de CONFIGURACION.md §2 y guardar copia segura
    'media_signing_key' => '',      // hex de 32 bytes: URLs firmadas de medios
    'oauth_encryption_key' => '',   // base64 de 32 bytes: cifra tokens y claves del panel

    // IA de texto: desactivada por defecto. Las claves van aquí o en Superadministración → Servicios
    'proposals_auto_refill' => true, // reposición automática de propuestas de marcas activas
    'generation_free_only' => true, // bloquea nuevas operaciones facturables, incluso con permisos anteriores
    'ollama_owned_hardware_confirmed' => false,
    'ollama_require_acceptance' => true, // managed chat models need successful real acceptance
    'allow_api' => false,
    'monthly_api_calls' => 0,       // límite adicional de llamadas por cliente y mes (0 = sin llamadas)
    'billing_currency' => 'USD',
    // Optional account-wide daily free-request caps. Set only from the actual provider plan.
    // OpenRouter defaults to 50 shared free calls/day; 0 disables free calls for a provider.
    'provider_free_daily_limits' => [],
    'provider_keys' => [/* 'openai' => '', 'groq' => '', 'openrouter' => '', 'google' => '', 'mistral' => '', 'cerebras' => '', 'cloudflare' => '' */],
    'cloudflare_account_id' => '',
    'ollama_url' => '',             // servidor propio compatible con OpenAI (https://…)
    'legacy_free_confirmed' => false,
    'ai_provider' => 'groq', 'api_key' => '', 'model' => 'openai/gpt-oss-20b', // ruta antigua (opcional)

    // Orquestador: tareas de campaña simultáneas por cliente
    'orchestrator_tenant_concurrency' => 3,

    // Redes sociales: publicación real desactivada hasta validar cuentas y permisos
    'allow_publish' => false,
    'allow_metrics' => false,
    'metrics_oauth_networks' => [], // only explicitly app-approved networks request extra read scopes
    'allow_social_intelligence' => false,
    'instagram_app_id' => '', 'instagram_app_secret' => '', 'instagram_graph_version' => 'v23.0',
    'meta_instagram_config_id' => '',
    'meta_ads_config_id' => '', // Facebook Login for Business: user token, ads_read, no ads_management
    'meta_app_id' => '', 'meta_app_secret' => '', 'meta_graph_version' => 'v23.0',
    // Optional read-only Meta Ads mapping: tenant => brand => account_id, token (ads_read), conversion_action.
    // Keep credentials outside version control; Coolify uses STUDIO_META_ADS_ACCOUNTS JSON.
    'facebook_accounts' => [], 'instagram_accounts' => [],
    'tiktok_client_key' => '', 'tiktok_client_secret' => '',
    'linkedin_client_id' => '', 'linkedin_client_secret' => '',

    // Optional operator-managed SearXNG instance with JSON format enabled.
    // 'searxng_url' => 'http://127.0.0.1:8080',

    // Multimedia
    'campaign_auto_images' => false, // activar con php bin/campaign-images.php on
    'allow_media_conversion' => false,
    'ffmpeg_binary' => '/usr/bin/ffmpeg',
    'ffprobe_binary' => '/usr/bin/ffprobe',
    'allow_local_narration' => false, // explicit offline synthetic voice for motion series
    'local_narration_binary' => '/usr/bin/espeak',
    'allow_illustrated_reels' => false, // imágenes generadas + movimiento FFmpeg, no vídeo neuronal
    'allow_educational_render' => false, // CPU-only text-led silent microlearning, explicit motion series
    'allow_autonomous_render' => false, // montaje automático de los clips asignados a cada escena (FFmpeg en el servidor)

    // Facturación a clientes: solo sandbox (no hay proveedor de pagos real integrado)
    'billing_mode' => 'sandbox', // transfer = cobro bancario real, conciliación manual
    'billing_transfer_iban' => '',
    'billing_transfer_confirmed' => false, // confirm bank details and issuer before real invoice issuance
    'billing_webhook_secret' => '',     // 48+ caracteres aleatorios, ver CONFIGURACION.md §0
    'billing_enforce' => false,         // true = aplicar los límites del plan (p. ej. campañas al mes)
    'billing_grace_days' => 7,          // días con pago pendiente antes de suspender derechos de uso
    'billing_due_days' => 7,            // vencimiento de cada factura
    'billing_series_prefix' => 'EVX',   // serie de facturas reales (sandbox usa siempre SBX)
    'billing_issuer' => ['legal_name' => '', 'tax_id' => '', 'address' => ''],
    // 'media_generation' => [...],  // ComfyUI propio, ver CONFIGURACION.md §8

    // Departamento gráfico: los motores de imagen se configuran en Superadministración › Motores de imagen.
    'image_jobs_per_tenant_day' => 80,  // operaciones de imagen por cliente y día (generar, editar, retocar…)

    // Almacenamiento privado (opcional; por defecto private-assets/ y private-voices/ junto al proyecto)
    // 'asset_root' => '/ruta/privada/assets',
    // 'voice_root' => '/ruta/privada/voces',
];
