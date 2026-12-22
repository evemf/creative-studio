'use strict';

// Only reuse full, successful develop push checks for the exact immutable SHA.
const SUITES = Object.freeze({
  'creative-stability.yml': ['browser-social', 'browser-catalogue', 'offline', 'agent-integration'],
  'security-audit.yml': ['security', 'behavioral-security', 'secret-history'],
  'neural-acceptance.yml': ['voice', 'zipvoice-finetune-image'],
});

function canonicalRun(runs, repo, sha) {
  return runs.filter(run =>
    run.head_sha === sha && run.head_branch === 'develop' && run.event === 'push' &&
    run.head_repository?.full_name?.toLowerCase() === repo.toLowerCase()
  ).sort((a, b) => b.run_number - a.run_number || b.run_attempt - a.run_attempt)[0] ?? null;
}

function allJobsPassed(jobs, required) {
  // A successful overall workflow may still contain skipped or missing jobs.
  return required.every(name => {
    const matches = jobs.filter(job => job.name === name);
    return matches.length === 1 && matches[0].status === 'completed' && matches[0].conclusion === 'success';
  });
}

async function provenRun({ listRuns, listJobs, repo, sha, workflow, waitSeconds,
  now = Date.now, sleep = ms => new Promise(resolve => setTimeout(resolve, ms)) }) {
  const required = Object.hasOwn(SUITES, workflow) ? SUITES[workflow] : null;
  if (!required || !Number.isInteger(waitSeconds) || waitSeconds < 0 || waitSeconds > 600) return null;
  const deadline = now() + waitSeconds * 1000;
  while (true) {
    const result = await listRuns({ branch: 'develop', event: 'push', head_sha: sha, per_page: 100 });
    if (result.total_count > 100) return null;
    const run = canonicalRun(result.workflow_runs, repo, sha);
    if (!run || !Number.isSafeInteger(run.id) || run.id <= 0 ||
        !Number.isSafeInteger(run.run_attempt) || run.run_attempt <= 0) return null;
    if (run.status === 'completed') {
      if (run.conclusion !== 'success') return null;
      const result = await listJobs({ run_id: run.id, attempt_number: run.run_attempt, per_page: 100 });
      if (result.total_count > 100 || !allJobsPassed(result.jobs, required)) return null;
      return run.id;
    }
    const remaining = deadline - now();
    if (remaining <= 0) return null;
    await sleep(Math.min(15000, remaining));
  }
}

async function checkReuse({ github, context, core, workflow, waitSeconds }) {
  let runId = null;
  try {
    const { owner, repo } = context.repo;
    if (context.eventName === 'push' &&
        ['refs/heads/main', 'refs/heads/production'].includes(context.ref) &&
        /^[a-f0-9]{40}$/.test(context.sha)) {
      // The official GitHub action provides a pre-authenticated, read-only API client.
      runId = await provenRun({
        repo: owner + '/' + repo, sha: context.sha, workflow, waitSeconds,
        listRuns: async filters => (await github.rest.actions.listWorkflowRuns({
          owner, repo, workflow_id: workflow, ...filters,
        })).data,
        listJobs: async filters => (await github.rest.actions.listJobsForWorkflowRunAttempt({
          owner, repo, ...filters,
        })).data,
      });
    }
  } catch {
    // Any API error means no proof; do not print response headers, tokens or body.
    core.info('Validation reuse unavailable; running all checks.');
  }
  core.setOutput('reuse', runId !== null ? 'true' : 'false');
  const message = runId === null
    ? 'No verified complete develop validation found. Running all checks.'
    : 'Reusing full develop validation for this exact commit: run ' + runId + '.';
  core.info(message);
  try { await core.summary.addRaw(message).write(); } catch { /* Logging cannot change proof. */ }
}

module.exports = { SUITES, canonicalRun, allJobsPassed, provenRun, checkReuse };
