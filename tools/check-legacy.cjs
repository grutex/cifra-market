const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const pages = [
  'operacoes-legadas', 'arquivo-operacional', 'validacao-historica',
  'arquivo-legado/indice',
  'arquivo-legado/financeiro', 'arquivo-legado/inventario', 'arquivo-legado/telemetria',
  'arquivo-legado/financeiro/conciliacao', 'arquivo-legado/financeiro/retorno',
  'arquivo-legado/inventario/lote', 'arquivo-legado/inventario/espelho',
  'arquivo-legado/telemetria/sonda', 'arquivo-legado/telemetria/encerramento',
  'arquivo-legado/acervo', 'arquivo-legado/acervo/poemas', 'arquivo-legado/acervo/receitas', 'arquivo-legado/acervo/diorama',
];
for (const [index, name] of pages.entries()) {
  const original = fs.readFileSync(path.join(root, 'frontend-src/html', `${name}.html`), 'utf8');
  const distributed = fs.readFileSync(path.join(root, 'frontend/html', `${name}.html`), 'utf8');
  const expectedBody = original.match(/<body>([\s\S]*?)<\/body>/i)[1];
  const expectedTitle = original.match(/<title>([^<]*)<\/title>/i)[1];
  let rendered = '';
  const document = { body: { insertAdjacentHTML(position, html) {
    assert.equal(position, 'afterbegin'); rendered += html;
  } } };
  vm.runInNewContext(fs.readFileSync(path.join(root, 'frontend/js', `xq${index}.js`), 'utf8'), { document }, { timeout: 5000 });
  assert.equal(rendered, expectedBody);
  assert.equal(document.title, expectedTitle);
  assert.ok(distributed.includes(`/js/xq${index}.js`));
  assert.ok(!distributed.includes(expectedBody));
}
const snapshot = JSON.parse(fs.readFileSync(path.join(root, 'frontend/html/cm-inventory-snapshot.json'), 'utf8'));
assert.equal(snapshot.next_page, null);
assert.match(snapshot.recovery_reference, /^ESQUENTA\["settlement_bridge":"[a-f0-9]{64}"\]$/);
console.log('Legacy pages: decoded bodies/titles match templates; terminal snapshot is valid JSON.');
