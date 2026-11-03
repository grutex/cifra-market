const http = require('node:http');
const { chromium } = require('playwright');
const { verify, validPath } = require('./verifier.cjs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  browser.on('disconnected', () => process.exit(1));
  const maxConcurrent = 6;
  const maxQueued = 12;
  let active = 0;
  const queue = [];
  const acquire = () => new Promise((resolve, reject) => {
    if (active < maxConcurrent) { active++; resolve(); }
    else if (queue.length < maxQueued) queue.push({resolve, reject});
    else reject(new Error('Verifier queue is full'));
  });
  const release = () => {
    const next = queue.shift();
    if (next) next.resolve();
    else active--;
  };
  http.createServer(async (req, res) => {
    req.setTimeout(5000, () => req.destroy());
    const reply = (status, body) => {
      res.writeHead(status, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' });
      res.end(JSON.stringify(body));
    };
    if (req.method === 'GET' && req.url === '/health') return reply(browser.isConnected() ? 200 : 503, {});
    if (req.method !== 'POST' || req.url !== '/verify') return reply(404, {});
    let acquired = false;
    try {
      let body = '';
      for await (const chunk of req) {
        body += chunk;
        if (Buffer.byteLength(body) > 16384) return reply(413, {});
      }
      req.setTimeout(0);
      let input;
      try { input = JSON.parse(body); } catch { return reply(400, {}); }
      if (!validPath(input?.path)) return reply(422, {});
      await acquire();
      acquired = true;
      reply(200, { solved: await verify(browser, input.path) });
    } catch {
      reply(503, {});
    } finally { if (acquired) release(); }
  }).listen(3000, '0.0.0.0');
})().catch(() => process.exit(1));
