---
name: checkpoint
description: Create a versioned checkpoint of the work in creative-studio (handoff to another agent or end of session).
---
1. Remove temporary debug code (`grep -rn "DBG_\|var_dump\|error_log('DBG" src tests`) and check for no secrets in `git diff` (keys, emails, passwords).
2. Lint the changed files (`php -l`).
3. Write `docs/checkpoints/YYYY-MM-DD-<topic>.md`: commits, technical decisions, tests passed (with numbers), real validation, honest pending items/failures, next steps.
4. Update `CLAUDE.md`/`AGENTS.md` only if commands or rules change.
5. Commit on the requested branch and push only that branch (no merges or force push unless asked).
