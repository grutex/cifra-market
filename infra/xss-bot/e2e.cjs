const BASE = process.env.XSS_TEST_BASE || 'http://nginx';
const { chromium } = require('playwright');
const timings = { enqueue: [], poll: [], availability: null, queueFull: null, solved: null };

function check(condition, message) {
  if (!condition) throw new Error(message);
}

class Client {
  constructor() { this.cookie = ''; this.csrf = ''; }

  async call(path, method = 'GET', body = null, expected = 200, cookieHeader = null) {
    const headers = { Accept: 'application/json' };
    if (cookieHeader || this.cookie) headers.Cookie = cookieHeader || this.cookie;
    if (body !== null) {
      headers['Content-Type'] = 'application/json';
      headers['X-CSRF-Token'] = this.csrf;
    }
    const response = await fetch(BASE + path, {
      method,
      headers,
      body: body === null ? undefined : JSON.stringify(body),
      redirect: 'manual',
      cache: 'no-store',
    });
    const setCookies = response.headers.getSetCookie?.() || [response.headers.get('set-cookie')].filter(Boolean);
    const sessionCookie = setCookies.find(value => value.startsWith('cesar_market_session='));
    if (sessionCookie) this.cookie = sessionCookie.split(';', 1)[0];
    const payload = await response.json();
    check(response.status === expected, `${method} ${path} expected ${expected}, got ${response.status}: ${payload.message || 'API error'}`);
    if (response.ok) {
      if (payload.data?.csrf) this.csrf = payload.data.csrf;
      return payload.data;
    }
    return payload;
  }

  async bootstrap() { return this.call('/api/bootstrap'); }
}

async function timed(fn) {
  const started = performance.now();
  const result = await fn();
  return { result, milliseconds: performance.now() - started };
}

async function submit(client, path) {
  const measurement = await timed(() => client.call('/api/challenges/xss', 'POST', { path }, 202));
  timings.enqueue.push(measurement.milliseconds);
  return measurement.result;
}

async function waitFor(client, job, timeoutMs = 25000) {
  const deadline = Date.now() + timeoutMs;
  while (Date.now() < deadline) {
    await new Promise(resolve => setTimeout(resolve, 500));
    const measurement = await timed(() => client.call('/api/challenges/xss/status', 'POST', { job_id: job.job_id }));
    timings.poll.push(measurement.milliseconds);
    if (measurement.result.state !== 'queued' && measurement.result.state !== 'running') return measurement.result;
  }
  throw new Error(`XSS job did not finish within ${timeoutMs}ms`);
}

async function testRenderedFlow() {
  const browser = await chromium.launch({ headless: true });
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  const scriptErrors = [];
  const dialogs = [];
  page.on('pageerror', error => scriptErrors.push(error.message));
  page.on('dialog', async dialog => {
    dialogs.push(dialog.message());
    await dialog.dismiss();
  });
  try {
    const plainHtml = '/produtos?q=' + encodeURIComponent('<strong>teste visual</strong>');
    await page.goto(BASE + plainHtml, { waitUntil: 'domcontentloaded' });
    check((await page.title()).toLowerCase().includes('produtos'), 'rendered XSS page title');
    check((await page.locator('h1').first().textContent()).trim().length > 0, 'rendered XSS page has heading');
    await page.waitForFunction(() => document.getElementById('xss-challenge-flag')?.textContent.includes('Verificando o alerta'));
    await page.screenshot({ path: '/tmp/xss-async-ui.png', fullPage: false });
    await page.waitForFunction(() => document.getElementById('xss-challenge-flag')?.textContent.includes('alerta esperado'), null, { timeout: 8000 });

    const realXss = '/produtos?q=' + encodeURIComponent('<img src=x onerror=alert(document.cookie)>');
    await page.goto(BASE + realXss, { waitUntil: 'domcontentloaded' });
    await page.waitForFunction(() => document.getElementById('xss-challenge-flag')?.textContent.startsWith('xss_reward_session='), null, { timeout: 10000 });
    const instructions = await page.locator('#xss-challenge-flag').textContent();
    const capturedCookie = instructions.match(/xss_reward_session=[A-Za-z0-9,-]+/)?.[0];
    check(Boolean(capturedCookie), 'rendered page displays the captured bot session cookie');
    await page.evaluate(cookie => { document.cookie = `${cookie}; path=/`; }, capturedCookie);
    await page.reload({ waitUntil: 'domcontentloaded' });
    check(new URL(page.url()).pathname === '/xss-session', 'verified cookie redirects the product reload to the reward page');
    await page.waitForFunction(() => document.body.textContent.startsWith('ESQUENTA['), null, { timeout: 5000 });
    check(!dialogs.some(message => message.startsWith('ESQUENTA[')), 'reward page contains plain flag text without an alert');
    check(scriptErrors.length === 0, `rendered page JavaScript errors: ${scriptErrors.join('; ')}`);
  } finally {
    await browser.close();
  }
}

(async () => {
  const player = new Client();
  const other = new Client();
  const [playerBootstrap, otherBootstrap] = await Promise.all([player.bootstrap(), other.bootstrap()]);
  check(playerBootstrap.current_user === null && otherBootstrap.current_user === null, 'XSS challenge must be usable without login');
  const initial = await player.call('/api/challenges/xss');
  check(initial.solved === false && initial.flag === null, 'GET must not return solved state or flag');

  const payload = '/produtos?q=' + encodeURIComponent('<img src=x onerror=alert(document.cookie)>');
  const enqueueStarted = performance.now();
  const job = await submit(player, payload);
  timings.solved = null;
  check(typeof job.job_id === 'string' && job.state, 'enqueue must return a job ID and state');
  await player.call('/api/challenges/xss', 'POST', { path: payload }, 429);
  await other.call('/api/challenges/xss/status', 'POST', { job_id: job.job_id }, 404);
  const solved = await waitFor(player, job);
  timings.solved = performance.now() - enqueueStarted;
  check(solved.state === 'complete' && solved.solved === true && typeof solved.session_cookie === 'string' && !('flag' in solved), 'poll returns the captured bot session without exposing the flag');
  const rewardResponse = await fetch(`${BASE}/xss-session`, { headers: { Cookie: solved.session_cookie }, redirect: 'manual', cache: 'no-store' });
  const rewardText = await rewardResponse.text();
  check(rewardResponse.status === 200 && rewardText.startsWith('ESQUENTA['), 'imported bot session receives the server-side flag as plain text');
  const repeatedReward = await fetch(`${BASE}/xss-session`, { headers: { Cookie: solved.session_cookie }, redirect: 'manual', cache: 'no-store' });
  check(repeatedReward.status === 404, 'reward cookie is single-use');
  const after = await player.call('/api/challenges/xss');
  check(after.solved === false && after.flag === null, 'GET must remain flag-free after success');

  const maxConcurrent = 16;
  const maxQueued = 32;
  const acceptedJobs = maxConcurrent + maxQueued;
  const users = Array.from({ length: acceptedJobs + 1 }, () => new Client());
  await Promise.all(users.map(client => client.bootstrap()));
  const slowPath = '/produtos?q=' + encodeURIComponent('<img src=x>');
  const queuedJobs = await Promise.all(users.slice(0, acceptedJobs).map(client => submit(client, slowPath)));
  const health = await (await fetch('http://127.0.0.1:3000/health', { cache: 'no-store' })).json();
  check(health.active === maxConcurrent && health.queued === maxQueued, `expected bounded queue ${maxConcurrent} active + ${maxQueued} queued, got ${health.active} + ${health.queued}`);

  const fullRequest = await timed(() => users[acceptedJobs].call('/api/challenges/xss', 'POST', { path: slowPath }, 429));
  timings.queueFull = fullRequest.milliseconds;
  const unrelated = await timed(() => other.bootstrap());
  timings.availability = unrelated.milliseconds;
  check(timings.queueFull < 1000, `full queue rejection took ${timings.queueFull.toFixed(0)}ms`);
  check(timings.availability < 1500, `unrelated bootstrap took ${timings.availability.toFixed(0)}ms while queue was full`);

  const drained = await Promise.all(users.slice(0, acceptedJobs).map((client, index) => waitFor(client, queuedJobs[index])));
  check(drained.every(result => result.state === 'complete' && result.solved === false), 'bounded no-alert jobs must finish without flags');
  await testRenderedFlow();

  const average = values => values.reduce((sum, value) => sum + value, 0) / Math.max(values.length, 1);
  const maximum = values => Math.max(...values, 0);
  console.log(`PASS async XSS E2E. enqueue avg/max ${average(timings.enqueue).toFixed(0)}/${maximum(timings.enqueue).toFixed(0)}ms; status poll avg/max ${average(timings.poll).toFixed(0)}/${maximum(timings.poll).toFixed(0)}ms; solved flag ${timings.solved.toFixed(0)}ms; full-queue 429 ${timings.queueFull.toFixed(0)}ms; unrelated bootstrap ${timings.availability.toFixed(0)}ms.`);
})().catch(error => {
  console.error(error.message);
  process.exitCode = 1;
});
