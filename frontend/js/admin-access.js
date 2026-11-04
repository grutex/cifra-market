/* Mantém o prazo da prévia na mesma aba, inclusive após navegar entre áreas. */
(() => {
  'use strict';
  const key = 'cesar_admin_preview_deadline';
  if (location.pathname === '/acesso-negado') {
    sessionStorage.removeItem(key);
    return;
  }
  let deadline = Number(sessionStorage.getItem(key));
  if (!deadline && document.body.classList.contains('bac-access-check')) {
    deadline = Date.now() + 1000;
    sessionStorage.setItem(key, String(deadline));
  }
  if (!deadline) return;
  window.MarketAdminPreviewActive = true;
  const deny = () => {
    sessionStorage.removeItem(key);
    location.replace('/acesso-negado');
  };
  const remaining = deadline - Date.now();
  if (remaining <= 0) deny();
  else window.setTimeout(deny, remaining);
})();
