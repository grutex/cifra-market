(() => {
  'use strict';
  if (document.body.dataset.pagina !== 'produtos') return;
  const query = new URLSearchParams(location.search).get('q') || '';
  const status = document.getElementById('xss-challenge-status');
  const flag = document.getElementById('xss-challenge-flag');
  if (!status || !flag) return;

  MarketAPI.bootstrap()
    .then(() => MarketAPI.request('/challenges/xss'))
    .then(() => {
      // Ordinary searches remain fast. Send HTML-shaped queries to the verifier
      // automatically after the same search has rendered in the student's browser.
      if (!query.includes('<')) return;
      status.hidden = false;
      status.textContent = 'Verificando o payload enviado na busca…';
      return MarketAPI.request('/challenges/xss', {
        method: 'POST',
        body: { path: `/produtos?q=${encodeURIComponent(query)}` },
      }).then(verified => {
        if (verified.solved && verified.flag) {
          flag.textContent = verified.flag;
          flag.hidden = false;
          status.textContent = 'Desafio concluído! Sua flag:';
          status.hidden = false;
          window.alert(verified.flag);
          return;
        }
        status.hidden = false;
        status.textContent = 'O verificador não recebeu o alerta esperado.';
      });
    })
    .catch(error => {
      status.hidden = false;
      status.textContent = error.message;
    });
})();
