# Checkpoint 2026-12-19 · Claude → Codex handoff

Branch: `claude/creative-studio-handoff-1219` (based on local `develop` at eb661bf plus one WIP commit).
**Not merged** into develop, main or production. The 7 commits below were only on local develop and have not been
pushed to `origin/develop`: integrate them from this branch.

## Commits (oldest → newest)
| Commit | Content |
|---|---|
| c8256ac | Groq `openai/gpt-oss-120b` as the free primary text engine (`src/GroqFreeTier.php`, migration `zz_20261218_groq_free_text_engine.php`); Ollama as a bounded fallback (1 attempt in web, 2 in CLI); 429 with wait/retry; breaker until the reset |
| ef14c01 | The Groq probe is evidence only on 200/429; JSON mode needs the word "json" |
| b567b6a | `EditorialRejected` → editorial repair instead of "engine unavailable"; logo only where it reads clearly (`ProductionBrandMark.php`, no white chip) |
| 160e118 | Visual fixes (infographic points, swiss_grid without decoration, motion, video backgrounds) |
| 5663550 | `production_catalogue_recompose` (worker, 3 per tick, pin sha256 in a transaction), exposure QC (`proposal_image_exposure`), one exposure regeneration, headlines up to .068w |
| 0762b7e | `intelligence_redact`: email, phone, IBAN and tokens are removed before text goes to external providers (Ollama gets the original) |
| eb661bf | Flat JSON contract for copy/creative; `OfferGrounding.php` (no invented offers, prices, %, discounts); validator errors keep the "Ningún proveedor" prefix |
| WIP (latest) | Repair attempt that names the invented claim; families event/testimonial; `planning_window` (today's date) + `stage_calendar_plan` (re-dates past plans, rejects repeated titles); strategy max_tokens 4500; later stages get a compact calendar (Groq TPM 8K limit) |

## Technical decisions
- Deployment: `STUDIO_AI_EXECUTION_POLICY` defaults to `free`, `STUDIO_OLLAMA_ROLE` defaults to `fallback` (compose.coolify.yml / config.coolify.php). The free route requires attestation from the probe (`provider_hard_limit`).
- Groq quota on the current key: **100 requests/day, 8000 tokens/min**. Keep requests small; a strategy call uses ~1.9K in / 3.3K out.
- If a stage has private knowledge sources, it is forced onto `self_hosted` (it never goes to Groq).
- The text logo fallback ("brand-name") is used when the original logo would not read clearly: intentional.
- `rights_review_required` on catalogue originals: intentional compliance control.

## Tests passed (this session)
Unit: offer_grounding, stage_contract, creative_director (573), proposal_composition, production_stills, production_brand_mark, intelligence.
Integration/HTTP: groq_free_engine (36), intelligence_engine (19), catalogue_recompose (10), direct_production (49), catalogue_layered_draft (24), orchestrator (59), orchestrator_load, podcast, agents, campaign_reels, office_operations, auto_design_slots, agent_media, seasonal_campaigns, catalogue_admin/generation, saved_proposals, brand_collection.
Full suite run 2026-12-18 (before eb661bf): 233 PASS, 2 FAIL (creative_director and podcast, both fixed afterwards), 5 BLOCKED (real services).

## Real validation (local, Groq)
- EveliaX campaign (job 5): strategy → 10 entries with future dates and varied formats; Catalan copy with no invented offers; creative OK. Media: reel without clips (no local stock keys, neural video needs paid GPU) → review, honest.
- Flow: catalogue proposal → Personalizar → editor → review (caption edited) → calendar (22/12 09:00, still a draft). API publishing is disabled by administration: nothing was sent.
- Evidence in the session scratchpad (not versioned).

## Pending / known failures
1. **`tests/http/campaign_flow.php` FAILS** ("el worker real procesa toda la campaña hasta revisión") after the WIP changes. Cause not yet diagnosed: check the stages against `tests/http/fake_llm.php` (stage_grounded_result / repair / compact calendar / planning_window).
2. Re-run `sh bin/test.sh` (not in parallel) after fixing 1.
3. Integration: merge this branch → develop → main → production (no force push; another agent writes to develop), then verify `/version.php` and `/health.php` on studio-dev.eveliax.com and studio.eveliax.com.
4. Groq in deployments: needs `STUDIO_GROQ_API_KEY` or a panel credential; check the probe evidence in Superadministración › Servicios. Not verified in deployments (no SSH or Coolify token).
5. `src/ContentLanguage.php` hard-codes the EveliaX handle → 'ca' (brand data inside the engine).
6. The model sometimes mixes Spanish and Catalan ("¿Sabes que pots…"): there is no language check on the output.
7. Catalogue pieces personalised for a brand in another language keep the source language ("Cambiar idioma" is manual).
8. Low variety in reel-only batches (Atelier Lumen local test brand).
9. Local test brands (tenant 2 "QA validación", Café Brisa, Atelier Lumen) exist only in the local DB; never in production.
