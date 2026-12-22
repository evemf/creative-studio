# CI and release workflow

The same immutable Git commit is promoted from develop to main (staging) and production.
Run full validation on develop before promotion. Wait for Creative stability and Security audit
to pass, plus Neural acceptance when it is triggered by speech-related changes. Check the actual
deployed commit and health on staging before promoting to production. A direct push to a promotion
branch with new or unproven code still runs the original full checks.

For pushes to main and production, each suite checks the Actions API for a successful latest push
run from develop for the exact commit SHA. Every named original job must have completed successfully.
Skipped jobs, a different commit, PR results, unavailable API, failed or missing results are not
evidence. When a matching run is already in progress, the check waits for a bounded period, then
falls back to running the full suite. Manual runs and scheduled security/voice scans always run
the original checks. A successful promotion can therefore include skipped heavy jobs only when
the prior complete run was verified; the reuse job summary identifies the source run.

The full secret-history audit still runs on each protected application-branch push and its weekly
schedule: a test of one commit cannot establish the safety of every other Git ref. The local
GitHub-native push-protection feature and the Gitleaks audit are distinct: Gitleaks in CI reports
findings after a push, not before. Use a local secret scanner before pushing sensitive configuration.

Deployments remain environment-specific. The explicit deploy workflow skips an extra API deployment
on automatic pushes only when the target already serves the exact commit and health returns 200.
Manual redeploys and recovery when the target is stale remain available. Coolify webhook settings
are independent of these CI workflows; do not assume direct pushes to production are gated by CI.
Use the normal sequential promotion process.

Artifact retention is finite; download valuable preview and voice samples before expiry.
Do not enable additional paid compute or increase spending limits without explicit authorization.
If the included allowance runs out, pause promotions until validation can run, or validate on an
isolated, trusted runner using already-authorized infrastructure. Do not mix untrusted PR builds
with a production host or weaken security checks to save compute.
