# SaaS limits, GDPR and backups — 2026-12-21

Released to develop, main (studio-dev, 6ec0e2b) and production (studio.eveliax.com, 6e036f4).

## Done
- Plan capacity: `Billing::assertCapacity()` enforces the plan's `brands` and `seats` (live counts,
  client row locked) on brand creation (index.php), user invite and user reactivation (admin.php).
  A plan that does not list a capacity does not cap it. No-op while `billing_enforce` is off.
  Billing page shows usage against limits (`Billing::usage()`).
- GDPR: `public/privacy.php` + `src/Privacy.php`. Personal export (any user), workspace export
  (owner), erasure by anonymization (email/password/accesses removed, audit IP and email scrubbed,
  invoices and jobs kept, last owner protected). Secrets, credentials and binary columns never exported.
- Backups: `backup` service in compose.coolify.yml. Daily dump + restore rehearsal into
  `studio_restore_check`, retention 14 days, `LAST_OK` healthcheck. Validated locally (141 tables
  restored; db-down path skips). Found and fixed: without pipefail a failed dump looked valid, and with
  the db down the name `db` resolved to a public host, so it now connects only to private addresses.

## Validation
- Full suite: PASS=248 FAIL=0 BLOCKED=5 (real services, as before). Semgrep (CI rulesets) on changed files: 0.
- CI on 6ec0e2b: Security audit, Creative stability, Coolify deploy all green.

## Pending
- Confirm in Coolify that the `backup` container started on both apps (no SSH/API token here):
  its log should print `backup ok`. Off-site copy and `studio-state` media backup need an owner-chosen destination.
- Billing is sandbox only; a real payment provider (test mode) needs the owner's account keys.
- Voice service rebuild on Contabo still blocked on the SSH passphrase (see 2026-12-20 checkpoint).
