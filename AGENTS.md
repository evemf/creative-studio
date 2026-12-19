# Creative Studio · notes for agents (Codex, Claude, others)

Read first: `docs/checkpoints/` (latest checkpoint) and `AGENTS.md`.

- Stack: PHP 8.3 + MariaDB (prod/test) / MySQL 8.4 (local dev on 3309), GD/FFmpeg. Dev server: `bash bin/dev.sh start` → http://127.0.0.1:8094.
- Tests: `sh bin/test.sh` (lint + bin/audit.php, test DB container on 3307). **Never run DB tests in parallel.**
  Single test: `STUDIO_TEST_DSN='mysql:host=127.0.0.1;port=3307;dbname=studio_test;charset=utf8mb4' STUDIO_TEST_USER=studio STUDIO_TEST_PASS=studio_pw php tests/integration/<name>.php`.
- Branches: develop → main (studio-dev.eveliax.com) → production (studio.eveliax.com). Keep `gpu-*`. No force push, no rebase over shared work; other agents commit to develop.
- Text engine: Groq gpt-oss-120b on the free tier (100 req/day, 8K TPM) with Ollama as fallback. No paid spend without explicit approval (RunPod included).
- Rules: do not invent offers or claims (`src/OfferGrounding.php`), redact PII for external providers (`intelligence_redact`), private brand resources stay isolated, no brand data hard-coded in the engine, no real publishing during tests.
