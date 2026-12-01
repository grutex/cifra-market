const http = require('node:http');
const { chromium } = require('playwright');
const { verify, validPath } = require('./verifier.cjs');
const { VerificationJobs } = require('./jobs.cjs');

const VERIFY_TIMEOUT_MS = 4000;
const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const SESSION_ID_PATTERN = /^[a-f0-9]{16,128}$/i;

async function readBody(req) {
  let body = '';
  for await (const chunk of req) {
    body += chunk;
    if (Buffer.byteLength(body) > 16384) throw Object.assign(new Error('body too large'), { status: 413 });
  }
  try { return JSON.parse(body); }
  catch { throw Object.assign(new Error('invalid json'), { status: 400 }); }
}

(async () => {
  const browser = await chromium.launch({ headless: true });
  browser.on('disconnected', () => process.exit(1));
  const jobs = new VerificationJobs({
    verify: (path, sessionId) => verify(browser, path, sessionId, 'http://nginx', VERIFY_TIMEOUT_MS),
    maxConcurrent: 16,
    maxQueued: 32,
  });

  setInterval(() => jobs.prune(), 60_000).unref();

  http.createServer(async (req, res) => {
    req.setTimeout(5000, () => req.destroy());
    const reply = (status, body) => {
      res.writeHead(status, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' });
      res.end(JSON.stringify(body));
    };

    if (req.method === 'GET' && req.url === '/health') {
      return reply(browser.isConnected() ? 200 : 503, { ...jobs.load() });
    }

    const requestUrl = new URL(req.url || '/', 'http://localhost');
    if (req.method === 'POST' && requestUrl.pathname === '/enqueue') {
      try {
        const input = await readBody(req);
        if (!validPath(input?.path)) return reply(422, { error: 'invalid_path' });
        if (!SESSION_ID_PATTERN.test(input?.session_id || '')) return reply(422, { error: 'invalid_session' });
        const job = jobs.enqueue(input.path, input.session_id);
        if (!job) return reply(429, { error: 'queue_full' });
        return reply(202, job);
      } catch (error) {
        return reply(error.status || 400, { error: error.message });
      }
    }

    if (req.method === 'GET' && requestUrl.pathname === '/status') {
      const id = requestUrl.searchParams.get('id') || '';
      if (!UUID_PATTERN.test(id)) return reply(422, { error: 'invalid_job_id' });
      const job = jobs.status(id);
      return job ? reply(200, job) : reply(404, { error: 'job_not_found' });
    }

    return reply(404, { error: 'not_found' });
  }).listen(3000, '0.0.0.0');
})().catch(() => process.exit(1));
