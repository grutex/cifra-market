function validPath(path) {
  return typeof path === 'string' && path.length <= 4096 && !/[\r\n#]/.test(path) && /^\/produtos(?:\?[^\r\n#]*)?$/.test(path);
}

function validSessionId(sessionId) {
  return typeof sessionId === 'string' && /^[a-f0-9]{16,128}$/i.test(sessionId);
}

async function verify(browser, path, sessionId, origin = 'http://nginx', timeout = 8000) {
  if (!validPath(path)) throw new Error('Invalid challenge path');
  if (!validSessionId(sessionId)) throw new Error('Invalid challenge session');
  const target = new URL(path, origin);
  const expectedCookie = `xss_reward_session=${sessionId}`;
  const context = await browser.newContext({ serviceWorkers: 'block', acceptDownloads: false });
  try {
    await context.addCookies([{ name: 'xss_reward_session', value: sessionId, url: origin, httpOnly: false, sameSite: 'Lax' }]);
    await context.route('**/*', route => {
      const request = route.request();
      const url = new URL(request.url());
      const allowed = url.origin === target.origin && request.method() === 'GET' && (
        url.pathname === '/produtos' || url.pathname === '/api/bootstrap' || url.pathname === '/api/products' ||
        /^\/(?:css|js|imagens)\//.test(url.pathname)
      );
      return allowed ? route.continue() : route.abort();
    });
    await context.routeWebSocket('**/*', socket => socket.close());
    const page = await context.newPage();
    let passed;
    const success = new Promise(resolve => { passed = resolve; });
    page.on('dialog', async dialog => {
      if (dialog.type() === 'alert' && dialog.message() === expectedCookie && page.url().startsWith(`${target.origin}/produtos`)) passed(expectedCookie);
      await dialog.dismiss().catch(() => {});
    });
    let timer;
    try {
      const deadline = new Promise(resolve => { timer = setTimeout(() => resolve(false), timeout); });
      // Navigation errors do not award a flag. The deadline also covers scripts
      // that never finish loading or keep the renderer busy.
      void page.goto(target.href, { waitUntil: 'domcontentloaded', timeout }).catch(() => {});
      return await Promise.race([success, deadline]);
    } finally { clearTimeout(timer); }
  } finally { await context.close(); }
}

module.exports = { verify, validPath };
