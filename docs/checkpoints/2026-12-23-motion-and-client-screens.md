# Directed motion, story comparison and client screens — 2026-12-23

## Motion (`src/MotionStudio.php`)
`production_motion_graphic()` → `proposal_motion_designed()`: approved copy → `motion_script()` (hook, ideas, close;
whole sentences) → `motion_storyboard()` (one composition of the brand per scene, never the same structure twice in a
row) → `motion_render()` (layers animated with FFmpeg, transitions chosen by the brand's character).
- The headline is already arriving on the first frame, because that frame is also the cover.
- It uses the piece's picture plus a second authorised one when the brand has it. No new copy or facts are written.
- If a scene cannot be composed, the previous typographic renderer (`proposal_motion_render`) is used.
- Provenance keeps `motion_documents`. The video editor opens every scene as a background plus editable text; the
  backgrounds are brand resources marked `scene_plate`, and are never offered as photographs.
- These are animated graphics, not neural video. A 10 s piece takes about 30–70 s of CPU.

## Compositions without a photograph
New family `echo_rings`: three structures were not enough for three different alternatives or scenes.

## Client screens
- `story-create.php`: three rendered alternatives; the chosen document is the one that opens in the editor. The
  comparison lives in the session (`src/StoryProposals.php`). It replaces `StoryComposer.php`, whose fixed templates no screen used any more.
- `design-preview.php`: renders saved designs in "Mis contenidos" and on the start page.
- `knowledge.php`: engine details only for administration; each document can be turned into a carousel, video, FAQ, quiz
  or post. `knowledge_named_hits()` grounds the request in the whole document named between «».
- `video-director.php`: says when no compatible video engine is available; generation buttons are disabled then.
- `studio_video_label()`: "Reel" only for Instagram and Facebook.

## Permission fix
A user limited to some brands could open, change or delete another brand's documents in `knowledge.php` by id, and the
list showed them. Now checked on the server; company-wide documents are read-only for those users.

## Tests
`tests/motion_studio.php`, `tests/integration/motion_production.php`, `tests/http/story_design.php`,
`tests/http/knowledge.php`, `tests/browser/client-screens.cjs`. `tests/browser/run.php` prints the server error of a failed suite.
`customer_workspace.php` and `proposal_bulk.php` already failed at `aaa597b`: they expected the old gallery links and
labels, and were updated to the current ones.
