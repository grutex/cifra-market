/* A prévia do console não solicita a recompensa durante o redirecionamento. */
(async () => {
  'use strict';
  if (window.MarketAdminPreviewActive || sessionStorage.getItem('cesar_admin_preview_deadline')) return;
  const footer = document.querySelector('[data-logs-await]');
  const output = document.querySelector('[data-logs-completed]');
  if (!footer || !output) return;
  try {
    const response = await fetch('/api/challenges/admin-logs', {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      cache: 'no-store',
    });
    if (!response.ok) return;
    const payload = await response.json();
    if (!payload.ok || typeof payload.data?.flag !== 'string') return;
    if (window.MarketAdminPreviewActive || sessionStorage.getItem('cesar_admin_preview_deadline')) return;
    output.textContent = payload.data.flag;
    footer.hidden = false;
  } catch {
    // Uma falha de rede não exibe conteúdo incompleto nem altera a navegação.
  }
})();
