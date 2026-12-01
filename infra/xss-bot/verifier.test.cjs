const { test } = require('node:test');
const assert = require('node:assert/strict');
const http = require('node:http');
const { chromium } = require('playwright');
const { verify, validPath } = require('./verifier.cjs');

test('only catalog paths are accepted', () => {
  for (const path of ['http://evil.test/produtos', '//evil.test/produtos', '/api/challenges/xss', '/produtos/../api/bootstrap', '/produtos#x', '/produtos\n']) {
    assert.equal(validPath(path), false, path);
  }
  assert.equal(validPath('/produtos?q=test'), true);
});

test('real browser requires a native alert of the bot challenge session cookie', async () => {
  let externalRequests = 0;
  const server = http.createServer((req, res) => {
    const mode = new URL(req.url, 'http://localhost').searchParams.get('mode');
    if (req.url.startsWith('/forbidden')) externalRequests++;
    res.setHeader('Content-Type', 'text/html');
    const code = {
      success: 'alert(document.cookie)',
      fixed: 'alert("xss_reward_session=fake")',
      empty: 'alert("")',
      confirm: 'confirm(document.cookie)',
      blocked: 'fetch("/forbidden").then(()=>alert(document.cookie))',
    }[mode] || '';
    res.end(`<script>${code}</script>`);
  });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const origin = `http://127.0.0.1:${server.address().port}`;
  const browser = await chromium.launch({ headless: true });
  const sessionId = '0123456789abcdef0123456789abcdef';
  try {
    assert.equal(await verify(browser, '/produtos?mode=success', sessionId, origin, 2500), `xss_reward_session=${sessionId}`);
    assert.equal(await verify(browser, '/produtos?mode=success', sessionId, origin, 2500), `xss_reward_session=${sessionId}`);
    for (const mode of ['fixed', 'empty', 'confirm', 'none', 'blocked']) {
      assert.equal(await verify(browser, `/produtos?mode=${mode}`, sessionId, origin, 1000), false, mode);
    }
    assert.equal(externalRequests, 0);
    await assert.rejects(verify(browser, '//evil.test/produtos', sessionId, origin));
  } finally {
    await browser.close();
    await new Promise(resolve => server.close(resolve));
  }
});
