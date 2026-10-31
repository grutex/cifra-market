(() => {
  'use strict';
  if (document.body.dataset.pagina !== 'produtos') return;
  const query = new URLSearchParams(location.search).get('q') || '';
  const flag = document.getElementById('xss-challenge-flag');
  if (!flag) return;

  MarketAPI.bootstrap()
    .then(() => MarketAPI.request('/challenges/xss'))
    .then(() => {
      // Ordinary searches remain fast. Send HTML-shaped queries to the verifier
      // automatically after the same search has rendered in the student's browser.
      if (!/<[^>]*>/.test(query)) return;
      return MarketAPI.request('/challenges/xss', {
        method: 'POST',
        body: { path: `/produtos?q=${encodeURIComponent(query)}` },
      }).then(verified => {
        if (verified.solved && verified.flag) {
          flag.textContent = verified.flag;
          flag.hidden = false;
          window.alert(verified.flag);
        }
      });
    })
    .catch(() => {});
})();
