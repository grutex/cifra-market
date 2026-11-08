(() => {
  'use strict';
  if (document.body.dataset.pagina !== 'produtos') return;
  const query = new URLSearchParams(location.search).get('q') || '';
  const flag = document.getElementById('xss-challenge-flag');
  if (!flag) return;

  const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
  const show = message => { flag.textContent = message; flag.hidden = false; };

  MarketAPI.bootstrap()
    .then(() => {
      // Ordinary searches never reach the verifier. HTML-shaped queries enqueue
      // a bounded background check and poll without keeping a PHP request open.
      if (!/<[^>]*>/.test(query)) return;
      return MarketAPI.request('/challenges/xss', {
        method: 'POST',
        body: { path: `/produtos?q=${encodeURIComponent(query)}` },
      }).then(async job => {
        show('Verificando o alerta do desafio…');
        let pollDelay = 500;
        while (true) {
          await pause(pollDelay);
          const result = await MarketAPI.request('/challenges/xss/status', {
            method: 'POST', body: { job_id: job.job_id },
          });
          if (result.state === 'queued' || result.state === 'running') {
            show(result.state === 'queued' ? 'Verificação na fila…' : 'Verificando o alerta do desafio…');
            pollDelay = Math.min(pollDelay + 250, 1500);
            continue;
          }
          if (result.solved && result.flag) {
            show(result.flag);
            window.alert(result.flag);
          } else if (result.state === 'complete') {
            show('O alerta esperado não foi detectado. Ajuste o payload e tente novamente.');
          } else if (result.state === 'failed') {
            show('O verificador falhou. Tente enviar o desafio novamente.');
          } else {
            show('A verificação expirou. Tente enviar o desafio novamente.');
          }
          return;
        }
      });
    })
    .catch(error => show(error.message || 'O verificador está indisponível. Tente novamente.'));
})();
