# Creative Studio · development and contribution guide

Read the current README, relevant domain code and tests, and exact-commit CI results before making changes. Historical checkpoints are available in Git; do not recreate them.

- Stack: PHP 8.3 + MariaDB (prod/test) / MySQL 8.4 (local dev on 3309), GD/FFmpeg. Dev server: `bash bin/dev.sh start` → http://127.0.0.1:8094.
- Tests: `sh bin/test.sh` (lint + bin/audit.php, test DB container on 3307). **Never run DB tests in parallel.**
  Single test: `STUDIO_TEST_DSN='mysql:host=127.0.0.1;port=3307;dbname=studio_test;charset=utf8mb4' STUDIO_TEST_USER=studio STUDIO_TEST_PASS=studio_pw php tests/integration/<name>.php`.
- Branches: develop → main (studio-dev.eveliax.com) → production (studio.eveliax.com). Keep `gpu-*`. No force push, no rebase over shared work; coordinate concurrent changes on develop.
- Text engines: prioritize owned, commercially permitted models and verified free routes; use runtime quota and provider checks rather than static assumptions. No paid spend without explicit approval (RunPod included).
- Rules: do not invent offers or claims (`src/OfferGrounding.php`), redact PII for external providers (`intelligence_redact`), private brand resources stay isolated, no brand data hard-coded in the engine, no real publishing during tests.

## Local development tools

Personal tool settings, prompts, session logs and instructions belong outside source control. The application and deployment workflows must run independently of developer tooling. Use concise technical commit messages; do not add automated-tool attribution, session links or personal environment details. Preserve required license and human contributor attribution. Shared documentation should describe the product, its architecture and its tests, not individual development tools.
