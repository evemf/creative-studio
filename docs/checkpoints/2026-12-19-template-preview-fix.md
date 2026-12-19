# Editorial preview repair — 2026-12-19

Base: 6571048 (see [release checkpoint](2026-12-19-release-groq-safety.md) for the separate Groq activation gate and outstanding work).

Reported problem: the gallery shows unavailable previews for editable editorial presets, including menu, newspaper-story and brand-manifesto. Their authenticated PNG endpoint calls studio_cached_png() without loading Assets.php, where asset_root() is defined. The dependency is now loaded at the shared helper boundary; no media regeneration, provider change or payment is needed.

Regression: tests/http/editorial_preview.php requests every advertised editorial preset/page as a real authenticated HTTP PNG, checks vector cards as SVG, tests changed aspects of the reported presets, first render/cache reuse, and denial of anonymous or nonexistent previews. Included in Creative stability's database-backed job. Follow CI and the Coolify deploy workflow for the actual verification results; this checkpoint is not a claim that the deployed site has been visually checked.

No external providers or GPU calls are used by the regression. Do not remove GPU branches or modify production data as part of this fix.
