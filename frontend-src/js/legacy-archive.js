// Optional archive helpers. They do not execute until explicitly called.
window.consultarArquivoLegado = async function consultarArquivoLegado() {
  const response = await fetch('/api/legacy/manifest', {
    headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'omit',
  });
  if (!response.ok) throw new Error('Arquivo indisponível.');
  return response.json();
};

window.consultarReferenciaLegada = async function consultarReferenciaLegada() {
  const response = await fetch('/cm-inventory-snapshot.json', {
    headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'omit',
  });
  if (!response.ok) throw new Error('Snapshot indisponível.');
  const snapshot = await response.json();
  return snapshot.recovery_reference;
};
