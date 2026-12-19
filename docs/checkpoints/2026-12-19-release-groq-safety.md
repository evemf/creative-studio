# Release checkpoint — 2026-12-19

Pre-release CI on 06fba3f: Security audit and all Creative stability jobs passed; Groq 37 checks, orchestrator 59 checks, campaign HTTP 26 checks (simulated provider).
Release safety fix: quota headers cannot establish a non-billable account. Groq auto-probe now requires explicit operator confirmation tied to the exact API key. The deployed text engine blocks Groq free routes without that confirmation and does not reuse automated quota evidence after a key rotation. Automatic quota evidence applies only to the global GPT-OSS 120B route.

## Deployment activation (both studio-dev and studio)

1. Verify the exact Groq account uses the Free plan and has no billing access/payment method.
2. Set `STUDIO_GROQ_FREE_KEY_SHA256` in Coolify to the SHA-256 of the exact configured key (from secret storage or panel), without publishing the key or hash in Git.
3. Deploy or restart with the updated environment. The worker may now run its bounded quota probe; check its status and verify real generation.
4. If the account/key changes, remove the confirmation, verify the new account, update the fingerprint, and re-probe. Until then Groq is unavailable and permitted Ollama remains the fallback.

No real provider call is made by the review. Do not claim real Groq or site health until checked. Existing handoff pending work includes brand language configuration, locale validation, catalogue translations and reel variety. Keep all GPU branches.
