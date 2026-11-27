const { randomUUID } = require('node:crypto');

class VerificationJobs {
  constructor({ verify, maxConcurrent = 16, maxQueued = 32, maxRetained = 2000, retentionMs = 5 * 60 * 1000 }) {
    this.verify = verify;
    this.maxConcurrent = maxConcurrent;
    this.maxQueued = maxQueued;
    this.maxRetained = maxRetained;
    this.retentionMs = retentionMs;
    this.active = 0;
    this.queue = [];
    this.jobs = new Map();
    this.completedOrder = [];
  }

  enqueue(path) {
    this.prune();
    if (this.queue.length >= this.maxQueued && this.active >= this.maxConcurrent) return null;
    const job = { id: randomUUID(), path, state: 'queued', solved: false, completedAt: null };
    this.jobs.set(job.id, job);
    this.queue.push(job);
    this.pump();
    return this.publicJob(job);
  }

  status(id) {
    this.prune();
    const job = this.jobs.get(id);
    return job ? this.publicJob(job) : null;
  }

  load() {
    return { active: this.active, queued: this.queue.length };
  }

  publicJob(job) {
    return { job_id: job.id, state: job.state, solved: job.state === 'complete' && job.solved };
  }

  prune() {
    const cutoff = Date.now() - this.retentionMs;
    while (this.completedOrder.length > 0) {
      const id = this.completedOrder[0];
      const job = this.jobs.get(id);
      if (!job) {
        this.completedOrder.shift();
        continue;
      }
      if (job.completedAt >= cutoff && this.jobs.size <= this.maxRetained) break;
      this.jobs.delete(id);
      this.completedOrder.shift();
    }
  }

  pump() {
    while (this.active < this.maxConcurrent && this.queue.length > 0) {
      const job = this.queue.shift();
      job.state = 'running';
      this.active++;
      Promise.resolve()
        .then(() => this.verify(job.path))
        .then(solved => {
          job.solved = solved === true;
          job.state = 'complete';
        })
        .catch(() => { job.state = 'failed'; })
        .finally(() => {
          job.completedAt = Date.now();
          job.path = null;
          this.completedOrder.push(job.id);
          this.active--;
          this.prune();
          this.pump();
        });
    }
  }
}

module.exports = { VerificationJobs };
