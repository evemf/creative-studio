'use strict';
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { SUITES, provenRun, checkReuse } = require('../bin/ci_reuse.cjs');
const repo = 'example/studio';
const sha = 'a'.repeat(40);
const workflow = 'creative-stability.yml';
const run = (overrides = {}) => ({
  id: 123, run_number: 5, run_attempt: 1, head_sha: sha, head_branch: 'develop',
  event: 'push', head_repository: { full_name: repo }, status: 'completed', conclusion: 'success',
  ...overrides,
});
const jobs = () => SUITES[workflow].map(name => ({ name, status: 'completed', conclusion: 'success' }));
const proof = (runs, resultJobs = jobs()) => provenRun({
  repo, sha, workflow, waitSeconds: 0,
  listRuns: async filters => {
    assert.equal(filters.head_sha, sha);
    assert.equal(filters.branch, 'develop');
    return { total_count: runs.length, workflow_runs: runs };
  },
  listJobs: async filters => {
    assert.equal(filters.run_id, 123);
    assert.equal(filters.attempt_number, 1);
    return { total_count: resultJobs.length, jobs: resultJobs };
  },
});

test('accepts a complete exact-commit develop result', async () => assert.equal(await proof([run()]), 123));
test('rejects another SHA, branch, event or repository', async () => {
  for (const overrides of [
    { head_sha: 'b'.repeat(40) }, { head_branch: 'main' }, { event: 'pull_request' },
    { event: 'workflow_dispatch' }, { head_repository: { full_name: 'someone/fork' } },
    { head_repository: null },
  ]) assert.equal(await proof([run(overrides)]), null);
});
test('rejects missing or malformed validation', async () => {
  assert.equal(await proof([]), null);
  assert.equal(await proof([run({ id: undefined })]), null);
  assert.equal(await proof([run({ run_attempt: undefined })]), null);
});
test('rejects failed, cancelled and unfinished validation', async () => {
  for (const [status, conclusion] of [['completed', 'failure'], ['completed', 'cancelled'],
    ['in_progress', null], ['queued', null]]) assert.equal(await proof([run({ status, conclusion })]), null);
});
test('latest attempt has to pass', async () =>
  assert.equal(await proof([run(), run({ run_attempt: 2, conclusion: 'failure' })]), null));
test('rejects missing, duplicate and non-successful jobs', async () => {
  assert.equal(await proof([run()], jobs().slice(1)), null);
  const duplicate = jobs();
  assert.equal(await proof([run()], duplicate.concat(duplicate[0])), null);
  for (const conclusion of ['skipped', 'failure', 'cancelled', 'neutral']) {
    const changed = jobs(); changed[0].conclusion = conclusion;
    assert.equal(await proof([run()], changed), null);
  }
});
test('bounds wait and falls back on timeout', async () => {
  let time = 0;
  const options = {
    repo, sha, workflow, waitSeconds: 20, now: () => time, sleep: async ms => { time += ms; },
    listRuns: async () => ({ total_count: 1, workflow_runs: [time < 15000 ?
      run({ status: 'queued', conclusion: null }) : run()] }),
    listJobs: async () => ({ total_count: jobs().length, jobs: jobs() }),
  };
  assert.equal(await provenRun(options), 123);
  assert.equal(time, 15000);
  time = 0;
  assert.equal(await provenRun({ ...options, waitSeconds: 5 }), null);
  assert.equal(time, 5000);
});
test('rejects incomplete lists', async () => {
  assert.equal(await provenRun({ repo, sha, workflow, waitSeconds: 0,
    listRuns: async () => ({ total_count: 101, workflow_runs: [run()] }) }), null);
});
test('API failure is a full-check fallback, never a pass', async () => {
  const outputs = {};
  await checkReuse({
    github: { rest: { actions: { listWorkflowRuns: async () => { throw Error('API unavailable'); } } } },
    context: { repo: { owner: 'example', repo: 'studio' }, eventName: 'push', ref: 'refs/heads/main', sha },
    core: { info: () => {}, setOutput: (key, value) => { outputs[key] = value; },
      summary: { addRaw: () => ({ write: async () => {} }) } },
    workflow, waitSeconds: 0,
  });
  assert.equal(outputs.reuse, 'false');
});
