# Brand composition engine, native previews and learning — 2026-12-23

## What decides a design now
Brand profile → `brand_visual_system()` (energy / organic / formal axes, signature shapes, texture, emphasis,
tilt, depth, colour strategies, weight of each composition family, with the reason for each decision) →
`composition_candidates()` (13 families) → `composition_review()` (measures the real render) →
`composition_choose()` (brand weight × network fit, less what was used recently).

- The chosen document is stored in the piece (`spec.composition`, provenance) and is the same one that is
  exported, previewed and opened in the editor. Another network composes again in its own frame.
- Used by: automatic stills, catalogue proposals for a brand, translations, automatic designs
  (`proposal_single_design_store`) and editorial carousels (`composition_carousel`: figures and photograph cross from
  one page to the next). Literal formats (newspaper, chalkboard, quiz) keep their dedicated engine, and the
  `cd_*` concepts remain the fallback when nothing passes review.
- Video overlays: `composition_video_layers()`; text sits at the top, outside each network's reserved area.
- `src/DesignEffects.php` and `public/design-effects.js` must stay in step (masks, textures, fades, duotone,
  highlights). `tests/browser/social-preview.cjs` compares the editor export with the server render.

## Learning (`visual_taste`)
Ratings, discards, saves, drafts, publications, resources removed in the editor, and performance against the
brand's own median (only with 6+ measured publications). Automatic designs count too. Always by tenant and brand;
`tests/integration/brand_composition.php` checks that brand A never changes brand B.
The brand page (Identidad visual) shows the system, its reasons and three samples (`brand-style-preview.php`).

## Previews
`public/social-preview.js` draws each network's interface around the piece. It never shows interaction
figures. Stories are not drawn in the profile grid, because they do not appear there.

## Tests
- `tests/browser/library.cjs` failed on `origin/develop` too: compositions need model-written recipes since b9972fe
  and the fixture had none (it depended on a local Ollama). The fixture now goes through the real tagger, validator
  and store with fixed answers.
- `podcast.php` and `presentation.php` call the machine's real Ollama if it is up, so they can take minutes on CPU.
- Integration tests can run in parallel only on separate databases: `test_db_fresh()` drops every table.

## Limits
- Safe areas come from third-party guides and a TikTok template; Meta's official values were not verified.
- No paid generation was run. Neural pieces were not regenerated; existing ones keep their stored result.
- The model that writes the copy is unchanged: this work changes composition, not the quality of the ideas.
