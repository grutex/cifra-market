// Exercise challenge contracts against both readable and deployed scripts.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const tick = () => new Promise(resolve => setImmediate(resolve));
function run(folder, name, values = {}) {
  const context = vm.createContext({ console, URLSearchParams, FormData, setTimeout, ...values });
  context.window = context;
  vm.runInContext(fs.readFileSync(path.join(root, folder, name), 'utf8'), context, { timeout: 5000 });
  return context;
}
async function check(folder) {
  const calls = [];
  const logs = [];
  const pgp = run(folder, 'arquivo.js', {
    console: { log: value => logs.push(value), error: () => assert.fail('PGP console error') },
    fetch: async (url, options) => {
      calls.push(url);
      assert.equal(options.cache, 'no-store');
      return { ok: true, json: async () => ({ ok: true, data: { flag: 'synthetic-pgp-reward' } }) };
    },
  });
  assert.equal(await pgp.revelarFlag(), 'synthetic-pgp-reward');
  assert.deepEqual(logs, ['synthetic-pgp-reward']);
  assert.deepEqual(calls, ['/api/challenges/arquivo-key']);

  const requests = [];
  const api = run(folder, 'api.js', {
    fetch: async (url, options) => {
      requests.push({ url, options });
      return { ok: true, json: async () => ({ ok: true, data: { csrf: 'synthetic-csrf' } }) };
    },
  });
  await api.MarketAPI.bootstrap();
  await api.MarketAPI.request('/assistant/tickets', { method: 'POST', body: { attachment_note: 'synthetic-note' } });
  assert.equal(requests[1].url, '/api/assistant/tickets');
  assert.equal(requests[1].options.headers['X-CSRF-Token'], 'synthetic-csrf');
  assert.equal(JSON.parse(requests[1].options.body).attachment_note, 'synthetic-note');

  const storage = new Map();
  const timers = [];
  const redirects = [];
  const preview = run(folder, 'admin-access.js', {
    Date: class { static now() { return 10000; } },
    location: { pathname: '/admin', replace: url => redirects.push(url) },
    sessionStorage: { getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value), removeItem: key => storage.delete(key) },
    document: { body: { classList: { contains: name => name === 'bac-access-check' } } },
    setTimeout: (callback, delay) => timers.push({ callback, delay }),
  });
  assert.equal(preview.MarketAdminPreviewActive, true);
  assert.equal(timers[0].delay, 1000);
  timers[0].callback();
  assert.deepEqual(redirects, ['/acesso-negado']);

  const footer = { hidden: true };
  const output = {};
  run(folder, 'admin-logs.js', {
    sessionStorage: { getItem: () => null },
    document: { querySelector: selector => selector === '[data-logs-await]' ? footer : output },
    fetch: async url => {
      assert.equal(url, '/api/challenges/admin-logs');
      return { ok: true, json: async () => ({ ok: true, data: { flag: 'synthetic-logs-reward' } }) };
    },
  });
  await tick();
  assert.equal(footer.hidden, false);
  assert.equal(output.textContent, 'synthetic-logs-reward');
  let fetched = false;
  run(folder, 'admin-logs.js', { MarketAdminPreviewActive: true, fetch: () => { fetched = true; } });
  await tick();
  assert.equal(fetched, false);

  const badge = { style: {} };
  const alerts = [];
  const xssCalls = [];
  run(folder, 'xss-challenge.js', {
    location: { search: '?q=%3Cimg%20src=x%3E' },
    document: { body: { dataset: { pagina: 'produtos' } }, getElementById: () => badge },
    setTimeout: callback => { callback(); },
    alert: value => alerts.push(value),
    MarketAPI: {
      bootstrap: async () => ({}),
      request: async (url, options) => {
        xssCalls.push(url);
        if (url.endsWith('/status')) {
          assert.equal(options.body.job_id, 'synthetic-job');
          return { state: 'complete', solved: true, session_cookie: 'xss_reward_session=synthetic-session-0000000000000000' };
        }
        assert.equal(options.body.path, '/produtos?q=%3Cimg%20src%3Dx%3E');
        return { job_id: 'synthetic-job' };
      },
    },
  });
  await tick();
  assert.deepEqual(xssCalls, ['/challenges/xss', '/challenges/xss/status']);
  assert.deepEqual(alerts, []);
  assert.equal(badge.textContent, 'xss_reward_session=synthetic-session-0000000000000000');
  console.log(`${folder}: PGP, API/CSRF, admin timer, logs and XSS contracts passed`);
}
(async () => {
  await check('frontend-src/js');
  await check('frontend/js');
})().catch(error => { console.error(error); process.exitCode = 1; });
