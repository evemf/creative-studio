# Product benchmark and acceptance criteria

Reference products are a UX and quality benchmark, not external runtime dependencies or a claim of feature parity.

| Reference | Capability to benchmark | Acceptance criterion |
|---|---|---|
| FlexClip / CapCut / Kdenlive | Mixed-media editing | Combine owned/licensed video, image, audio and captions; trim, reorder, preview and export a playable MP4. |
| Higgsfield Cinema Studio / DoP | Cinematic generation and direction | Editable storyboard with shot sizes, camera-motion presets, optics/lighting intent, recurring characters and locations; render real clips with an authorized model, preserve continuity and review output before publishing. |
| Descript | Transcript-driven editing | Catalan/Spanish/English transcription with time-aligned edits, silence cuts and subtitle export. |
| OpusClip | Repurposing | Suggest short excerpts from authorized long videos, allow manual review, reframe and export independently. |
| HeyGen / Synthesia | Digital identity | Consent-bound private references, consistent photos and a real talking-avatar render; revocation blocks new jobs. |
| Canva / Photopea | Design | Compact canvas, layers, reusable brand presets, editable output and format adaptation. |
| ElevenLabs / Audacity | Voice/audio | Real Catalan reference synthesis, private owner-only corpus, controlled client use, versioned quality evaluation. |
| Metricool / Buffer | Social lifecycle | Editable copy, relevant hashtags and mentions, scheduled drafts, reuse without altering original metrics, actual provider analytics. |
| NotebookLM / Gamma | Knowledge and educational media | Grounded source citations, scripts, narratives, slides and podcasts; no invented evidence. |

Sources (verified 2026-12-10):
- https://help.flexclip.com/en/articles/7213404-how-does-flexclip-work
- https://www.flexclip.com/tools/ai-video-editor/
- https://www.descript.com/features
- https://www.opus.pro/ai-video-editor
- https://help.heygen.com/en/articles/11269603-heygen-avatar-iv-complete-guide
- https://help.metricool.com/es/mejores-horas-para-publicar-en-metricool-w7ll9

## Cinematic generation
- Separate camera movement synthesized by a neural video model from 2D crop/pan/zoom in the editor; do not label them as equivalent.
- Give the director control of framing, shot sequence, camera motion, character/location references, duration and aspect ratio. Offer simple presets and an optional advanced panel.
- Reuse the existing Wan/ComfyUI/RunPod pipeline where supported; evaluate model-specific camera control and commercial licences before adding new workers. No proprietary subscription is required by this benchmark.
- Quote and reserve GPU exposure before rendering; verify actual MP4 and continuity, and distinguish provider-billed amounts from time-based estimates.
- Reference: https://higgsfield.ai/creator-hub/help-center/tools/how-do-i-use-cinema-studio and https://higgsfield.ai/camera-controls

## Release rules
- Prioritize a complete user journey over feature count; expose unavailable engines explicitly.
- Default to own infrastructure and commercially compatible code AND weights. Paid GPU requires an enforceable ceiling, live estimated exposure, and reconciliation with provider billing. Never equate an estimate with an invoice.
- Existing copyrighted movie clips, music and third-party footage require a valid license or applicable legal exception. Do not scrape or download unauthorized clips. Prefer original, licensed stock, or public-domain footage with documented provenance.
- No client may train or alter another person's protected identity or voice.
- Measure real generated outputs and real publishing separately from mocks and connectivity checks.
- No automatic publishing, GPU activation, or production deployment without the existing authorization gates.
