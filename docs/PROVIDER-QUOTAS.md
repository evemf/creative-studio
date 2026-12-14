# Provider routing and deployment

This branch changes the existing IntelligenceEngine, not a second router. It does not activate a paid account, provision a GPU or perform external inference.

- The Coolify default remains `STUDIO_AI_EXECUTION_POLICY=self_hosted`. To allow the configured and approved external text routes, set `STUDIO_AI_EXECUTION_POLICY=auto` and `STUDIO_ALLOW_API=1`. Keep `STUDIO_GENERATION_FREE_ONLY=1` for zero external generation spend.
- Configure provider credentials through Superadministración → Servicios, not source control. OpenAI also accepts `STUDIO_OPENAI_API_KEY`.
- Free classification requires actual billing evidence and an enabled model. Review commercial terms and data processing before enabling a model for clients.
- `STUDIO_PROVIDER_FREE_DAILY_LIMITS` accepts a JSON object of verified account-wide request ceilings, e.g. `{"openrouter":50}`. Set a provider to 0 to block its free routes. These limits are UTC-day, shared across tenants and model names, and do not account for usage outside Creative Studio. The provider's own hard limit remains authoritative. No extra accounts or keys should be created to evade limits.
- OpenRouter defaults to 50 free requests/day. Its official pricing documentation also describes a larger free-model allowance after purchasing credits; only increase the local cap after confirming the account tier and obtaining approval for any purchase. https://openrouter.ai/collections/free-models
- OpenAI is an optional paid Chat Completions route. ChatGPT Plus does not include API usage. Never import browser sessions, cookies, or personal account passwords. Configure a project API key, verified positive token pricing, a SpendGuard grant and tenant budget before use. https://help.openai.com/en/articles/6950777-what-is-chatgpt-plus
- The shared request counter is for text calls through IntelligenceEngine. Cloudflare image neuron accounting remains in ImageEngine. Combined cross-modal neuron consumption, token/minute and requests/minute accounting, and measured media quality still require verification.
- Tests: `php tests/providers.php` and `php tests/integration/provider_quota_routing.php` (disposable database only). The regression uses a simulated transport, not real provider inference.
