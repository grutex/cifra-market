const { randomBytes } = require('node:crypto');

function validPath(path) {
  return typeof path === 'string' && path.length <= 4096 && !/[\r\n#]/.test(path) && /^\/produtos(?:\?[^\r\n#]*)?$/.test(path);
}

async function verify(browser, path, origin = 'http://nginx', timeout = 8000) {
  if (!validPath(path)) throw new Error('Invalid challenge path');
  const target = new URL(path, origin);
  const marker = `ctf_probe=${randomBytes(32).toString('hex')}`;
  const context = await browser.newContext({ serviceWorkers: 'block', acceptDownloads: false });
  try {
    await context.addCookies([{ name: 'ctf_probe', value: marker.split('=')[1], url: origin, httpOnly: false, sameSite: 'Lax' }]);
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
      if (dialog.type() === 'alert' && dialog.message() === marker && page.url().startsWith(`${target.origin}/produtos`)) passed(true);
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
