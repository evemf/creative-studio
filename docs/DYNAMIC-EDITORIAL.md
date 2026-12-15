# Dynamic public editorial discovery

The cultural resolver now requests a bounded batch of public Wikipedia articles in the requested content language (ca/es/en/fr). It keeps the exact source extract, revision link, attribution, licence, source language and a mandatory editorial-review marker. It does not claim independent fact verification. No private client data is sent to Wikipedia. Network failure falls back to the existing curated cards. Set editorial_public_sources=false in runtime configuration to disable external discovery. Existing quality checks, tenant boundaries and GPU spending limits still apply. The generic catalogue manual format request now offers a content-language selector. Fact provenance is retained in new editable design briefs and checked against previous stored concepts in the same workspace and language.

## Infinite trivia (src/Trivia.php, public/trivia.php)

A platform bank per language (ca/es/en/fr), each built from its own Wikipedia, Wikiquote and Wikidata labels — never translated:

- **proverb**: traditional sayings from Wikiquote that cite a printed collection (`{{Dita}}`, `{{citation}}` + `{{Réf Livre}}`, «» bullets with `<ref>`, `**` source lines); question = first half, answer = second half, distractors = endings from the same page.
- **quote**: authors whose writing language is that language (Wikidata P6886) and who died more than 70 years ago; only cited quotes.
- **literature**: work → author (Wikidata P50); **discovery**: element/compound/device/tool/machine/food/technique → discoverer or inventor (P61), single attribution only.
- Verification: `cited` (printed collection), `contrasted` (author's surname found in the article of the same language), `single` (waits for superadmin review in /trivia.php).
- Filters: markup, instruction-like text, prejudice, violence, religion and politics are skipped, not reworded.
- Continuous discovery: the worker runs `trivia_tick()` — one language and one kind per run, each language at most every 20 minutes, ≤ 5000 items per language. Disable with `trivia_discovery=false` or `editorial_public_sources=false`. Only fixed Wikimedia hosts, no client data, no redirects.
- Use: a question is never offered twice to the same brand; «Diseñar carrusel» creates a whiteboard quiz carousel (question + options, solution + explanation, close + sources) with the licence in the caption and `fact_reference` in the brief.

Wikipedia is a reference, not independent fact-checking. Generated illustrations are not archival evidence.

Voice: previews select the best take across the corpus by default; fine-tuning excludes duplicate audio hashes, and the owner can deactivate the active shared version without deleting recordings. Independent voices (`voice_identities`): each voice has its own takes and versions; «Reinicia el corpus» archives the current corpus (nothing deleted, restorable) and starts an empty one with the same name. Fine-tuning can reserve dev/test (honest held-out evaluation) or train on the full corpus (`corpus_mode=full`, dev/test also trained and flagged as not held out). Avatar talking-video and music acceptance still require GPU runtime validation. No paid job is launched by these changes.
