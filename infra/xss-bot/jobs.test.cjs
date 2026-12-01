const { test } = require('node:test');
const assert = require('node:assert/strict');
const { VerificationJobs } = require('./jobs.cjs');

const tick = () => new Promise(resolve => setImmediate(resolve));

test('verification queue bounds work and drains after a browser slot frees', async () => {
  const pending = [];
  const jobs = new VerificationJobs({
    maxConcurrent: 2,
    maxQueued: 1,
    verify: (path, sessionId) => new Promise(resolve => pending.push({ path, sessionId, resolve })),
  });
  const first = jobs.enqueue('/produtos?q=first', 'first-session-0000000000000000');
  const second = jobs.enqueue('/produtos?q=second', 'second-session-000000000000000');
  const third = jobs.enqueue('/produtos?q=third', 'third-session-0000000000000000');
  assert.equal(first.state, 'running');
  assert.equal(second.state, 'running');
  assert.equal(third.state, 'queued');
  assert.equal(jobs.enqueue('/produtos?q=overflow'), null);
  assert.deepEqual(jobs.load(), { active: 2, queued: 1 });
  await tick();
  assert.equal(pending.length, 2);

  pending[0].resolve('xss_reward_session=first-session-0000000000000000');
  await tick();
  await tick();
  assert.equal(jobs.status(first.job_id).solved, true);
  assert.equal(jobs.status(third.job_id).state, 'running');
  assert.equal(jobs.load().active, 2);
  assert.equal(jobs.load().queued, 0);

  pending.find(job => job.path.endsWith('second')).resolve(false);
  pending.find(job => job.path.endsWith('third')).resolve(false);
  await tick();
  await tick();
  await tick();
  assert.deepEqual(jobs.status(second.job_id), { job_id: second.job_id, state: 'complete', solved: false, proof: null });
  assert.deepEqual(jobs.status(third.job_id), { job_id: third.job_id, state: 'complete', solved: false, proof: null });
  assert.deepEqual(jobs.load(), { active: 0, queued: 0 });
});

test('completed job records expire from bounded in-memory history', async () => {
  const jobs = new VerificationJobs({ verify: async () => false, retentionMs: 10 });
  const job = jobs.enqueue('/produtos?q=short-lived', 'short-session-0000000000000000');
  const stored = jobs.jobs.get(job.job_id);
  for (let attempt = 0; attempt < 5 && stored.completedAt === null; attempt++) await tick();
  stored.state = 'complete';
  stored.completedAt = Date.now() - 20;
  assert.equal(jobs.status(job.job_id), null);
});

test('completed job history stays under its memory cap', async () => {
  const jobs = new VerificationJobs({ verify: async () => false, maxRetained: 2 });
  const created = [];
  for (const name of ['one', 'two', 'three']) {
    const job = jobs.enqueue(`/produtos?q=${name}`, `${name}-session-0000000000000000`);
    created.push(job);
    for (let attempt = 0; attempt < 5 && jobs.status(job.job_id)?.state !== 'complete'; attempt++) await tick();
  }
  assert.equal(jobs.jobs.size, 2);
  assert.equal(jobs.status(created[0].job_id), null);
  assert.equal(jobs.status(created[1].job_id).state, 'complete');
  assert.equal(jobs.status(created[2].job_id).state, 'complete');
});
