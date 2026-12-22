# AI runtime and model lifecycle

## Non-negotiable constraints
- Contabo first; no heavy inference on client laptops.
- No mandatory Hugging Face Spaces/Inference or personal development-assistant services. Public model repositories are optional artifact sources, not runtime dependencies.
- No incremental paid usage without explicit authorization and enforceable budget.
- Verify exact model and dependency commercial licenses before activation; unknown licenses fail closed.
- Keep develop as integration, main as staging, production as release. Never auto-deploy untested candidates.

## Model lifecycle
Discover official releases daily using allowlisted upstream sources. Record immutable revision/digest, provenance, license evidence, hardware requirements and runtime compatibility. Discovery never installs executable code or changes active models. Evaluate candidates in isolation with bounded CPU, RAM, disk and timeout; prefer safe weight formats and disallow unreviewed remote code. Compare against current baseline for quality (CA/ES/EN), latency, peak memory, failure rate and cost. Human approval is required for new providers, license changes, paid resources and initial production promotion. Retain previous verified version for rollback. Never use floating latest tags in production.

## Product acceptance
Before changing a module, document heuristic UX findings, target user tasks and competitive references; distinguish simulated research from real user tests. Preserve existing functionality, original office avatars and tenant isolation. Test accessibility, responsive layouts, autosave, error recovery, resource reuse and end-to-end generation. A running worker is not evidence of successful generation or publication.

## Deployment integration
Keep persistent model storage separate from application deployments. Private authenticated or isolated service networking only; do not expose inference APIs publicly. Validate connectivity from both web and worker after each deployment. Benchmark CPU inference before considering external GPU. No production publication until explicit authorization and provider integration tests.

This document defines acceptance requirements; it does not implement the model manager or assert that any runtime has passed them.
