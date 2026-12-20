# Recovery and integration — 2026-12-20

Recovered the interrupted overnight session and integrated it into develop, main and production.

## Integrated work
- `feature/creative-studio-quality-20261220` (brand semantic profile, mixed ca/es rejection,
  generation from supplied text) and `fix/catalan-voice-quality-1220` (Piper profiles and
  Catalan calibration) merged into develop. The feature branch was deleted after merging.
- Stash `stash@{1}` (Dec 11) was already integrated. Stash `stash@{0}` (Dec 13) held two untracked
  files that never landed: `src/SocialCopy.php` and `tests/social_copy.php`. They are now restored
  and enforced (see below). Both stashes are kept; nothing in them is missing from the code now.

## Fixes made in this session
- CI calibration step: `docker cp` cannot read the service's tmpfs `/tmp` (reproduced locally).
  The report is now streamed out with `docker exec cat`.
- Security audit on develop failed: Semgrep `tainted-sql-string` read the
  `graphic-create.php?brief=` redirect as SQL. It now uses `studio_local_redirect`. Semgrep's
  taint analysis has fixpoint timeouts, so results depend on CPU speed. To reproduce CI, scan
  changed files with `--timeout 300 --timeout-threshold 0`.
- Catalogue language (handoff item 7): a brand with an explicit content language that prepares
  a piece in another language is offered the editable translation, with the language
  preselected and the original draft one link away (`catalogue_language_mismatch`).
- Caption rules per network (restored SocialCopy): Instagram 30 hashtags / 20 mentions, network
  length and unfilled placeholders block publication in `review_blockers`. Unclickable links,
  hooks beyond the fold and excess hashtags show as advice on publish-review.
- Upstream a48ba14/bca00a4 (another agent) retired legacy library examples from both proposal
  views and admit shared catalogue pieces only with editorial review plus a proven on-screen
  render. Two tests still expected the old behaviour: `tests/http/starter_library.php` and the
  `catalogue_layered_draft.php` fixture now follow the new contract.
- Caption adaptation: publish-review offers "Adaptar a <red>" (`social_copy_adapt`, free routes
  only). It proposes text in the editor without saving it, and outputs with invented figures or
  links are rejected (integration test through the real engine with a simulated transport).
- `speech_real.php` podcast check accepts Whisper's "12" for spoken dotze/doce/twelve, the same
  equivalence the calibration benchmark uses.

## Real voice measurements (CPU, Piper + Whisper small, no ASR prompting)
- `benchmark_catalan.py` locally: Ona's baseline was best (7.7 % WER; every profile worse), so it is
  unchanged. Pau's `catalan-steady-v1` scored 15.4 % vs 23.1 % on calibration, 10.4 % vs 18.9 %
  on the held-out set, and 12.9 % vs 18.1 % on a repeated A/B (480 words). It is now active for
  Pau only. Ona's repeated baseline: 9.2 %.
- The platform evaluator against the local service passed technical acceptance (Ona 12.8 %,
  Pau 14.1 %). Single runs vary by several points because Piper is stochastic, so decide on
  repeated runs.
- CI on 86b2b57 (main/production): Ona, Pau and ZipVoice evaluator steps passed with the new
  profile. Neither voice meets the 5 % product bar. Naturalness still needs a human listening check.
- Spanish es-dave: A/B of baseline vs steady settings, 14 original sentences x4 (496 words):
  3.23 % vs 3.23 % WER, no change. In 2 of 6 local runs, `speech_real.php` heard "hacer pan de
  masa madre" as "cepar de más a madre" (31 % WER on that sample). That is a real, rare
  mis-synthesis, and it explains the intermittent CI failure of the narration step. The check is
  left as it is.

## Blocked (needs the owner)
- The production speech and ZipVoice services run outside Coolify. Rebuilding them (to pick up
  Pau's profile and the PCM fixes) needs SSH to Contabo, and `~/.ssh/eveliax_contabo` is
  passphrase-protected with no agent. Run `ssh-add ~/.ssh/eveliax_contabo`, then
  `deployment/zipvoice/upgrade.sh` and the speech rebuild, and run the real evaluators from
  Superadministración › Modelos.
- Groq in deployments needs `STUDIO_GROQ_FREE_KEY_SHA256` set by the operator (see the
  2026-12-19 release checkpoint).
- The 5 BLOCKED tests (agents_real, knowledge_real, image_worker_real, speech_real,
  voice_engines_real) need real self-hosted services or GPU. No paid spend was made.

## Pending
- Low variety in reel-only batches (handoff item 8): not reproduced without a text engine.
- Rare Spanish mis-synthesis by es-dave (above): to evaluate, `es-sharvard-f` (CC BY 3.0,
  needs attribution) or a newer Spanish Piper voice, measured the same way.
