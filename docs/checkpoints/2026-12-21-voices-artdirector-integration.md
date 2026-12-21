# Catalan voices, art director and branch unification — 2026-12-21

## Voices (measured, CPU)
- Pau now uses Matxa-TTS v2 central (BSC-LT, GPL-3.0, FestCat/OpenSLR69, sha256-pinned ONNX with
  WaveNeXt vocoder, 22.05 kHz). A/B via the real /tts route, Whisper small, 160 words per voice:
  Pau 5.0 % WER (Matxa) vs 15.6 % (Piper x_low); platform evaluator: Pau 1.3 % (inside the 5 % bar).
  Ona 4.4 % (Matxa) vs 3.8 % (Piper) is within noise, so Ona stays on Piper. Matxa RTF ≈ 0.9 on
  4 local cores, ~600 MB RAM. Rollback: `CATALAN_ENGINE=piper`; widen with `MATXA_VOICES=ca-ona,ca-pau`.
- Merged with ChatGPT's bounded Whisper repair (#66): it now applies to both engines.
- Excluded: Matxa v2 multiaccent (non-commercial licence). F5-CaTTS (Open RAIL-M, 158–337M params)
  not deployed: its card says cloning may not preserve identity and it is far slower on CPU than
  ZipVoice, which stays the cloning engine. Speaker similarity and naturalness need a listening check.
- Production speech service is outside Coolify: run `deployment/speech/upgrade.sh` on Contabo
  (fetches Matxa, runs tests, rolls back on failure). Blocked here: SSH key needs `ssh-add`.

## Art director (`src/ArtDirector.php`)
- Replaces the fixed `batchId % 6` style rotation in automatic proposals. Per piece it scores
  typographic, geometric/abstract, photographic, illustrated and mixed (videos: audiovisual) from
  content type and message, brand niche/keywords/media preference, network and format, real source
  availability (own media, stock, authorised image engine) and recent treatments of the brand.
  No quotas; all styles stay available. Choice and reasons stored in `spec.art_direction`.
- Production uses the treatment to order sources: abstract library backgrounds no longer replace a
  photograph; illustrations are generated, not stocked; public stock never fills a non-photo piece.
- Agents: `select_stock_media` (multi-bank free photo/video) was defined but on no agent template;
  added (approval-gated) to the three visual agents.
- Pending: inspect real rendered proposals on studio-dev after the worker generates them (no image
  engine locally). `proposal_design_slots` (self-made design slot) still rotates by batch.
