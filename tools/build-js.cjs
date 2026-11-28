const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const JavaScriptObfuscator = require('javascript-obfuscator');

const root = path.resolve(__dirname, '..');
const source = path.join(root, 'frontend-src/js');
const destination = path.join(root, 'frontend/js');
const files = fs.readdirSync(source).filter(name => name.endsWith('.js')).sort();

// Preserve browser/API contracts and the console entry point of the PGP challenge.
// Renaming properties would also rename JSON fields and DOM properties.
const options = {
  target: 'browser',
  seed: 45193,
  compact: true,
  identifierNamesGenerator: 'hexadecimal',
  identifiersPrefix: 'XA',
  renameGlobals: true,
  renameProperties: false,
  reservedNames: ['^revelarFlag$', '^MarketAPI$', '^MercadoPronto$', '^MarketAdminPreviewActive$'],
  controlFlowFlattening: true,
  controlFlowFlatteningThreshold: 1,
  deadCodeInjection: true,
  deadCodeInjectionThreshold: 0.2,
  stringArray: true,
  stringArrayThreshold: 1,
  stringArrayEncoding: ['rc4'],
  stringArrayCallsTransform: true,
  stringArrayCallsTransformThreshold: 1,
  stringArrayIndexShift: true,
  stringArrayRotate: true,
  stringArrayShuffle: true,
  stringArrayWrappersCount: 2,
  splitStrings: true,
  splitStringsChunkLength: 8,
  transformObjectKeys: true,
  numbersToExpressions: true,
  simplify: true,
  unicodeEscapeSequence: true,
  sourceMap: false,
  // Players need DevTools, timers and console output to solve the challenges.
  debugProtection: false,
  selfDefending: false,
  disableConsoleOutput: false,
};

function obfuscate(name, input, prefix) {
  // Keep the global console entry point name available while obscuring its implementation.
  let output = JavaScriptObfuscator.obfuscate(input, {
    ...options,
    identifiersPrefix: prefix,
    compact: name === 'arquivo.js' ? false : options.compact,
  }).getObfuscatedCode();

  if (name === 'arquivo.js') {
    output = output.replace(/^[\t ]+/gm, indentation => {
      const spaces = indentation.replace(/\t/g, '    ').length;
      return '\t'.repeat(Math.floor(spaces / 4)) + ' '.repeat(spaces % 4);
    });
  }

  new vm.Script(output, { filename: name });
  return { name, output: output + '\n' };
}

const outputs = files.map((name, index) => {
  const input = fs.readFileSync(path.join(source, name), 'utf8');
  return obfuscate(name, input, `XA${index}`);
});

// Finite decoy tree pages are rendered from templates by obfuscated scripts.
const pages = [
  'operacoes-legadas', 'arquivo-operacional', 'validacao-historica',
  'arquivo-legado/indice',
  'arquivo-legado/financeiro', 'arquivo-legado/inventario',
  'arquivo-legado/telemetria',
  'arquivo-legado/financeiro/conciliacao', 'arquivo-legado/financeiro/retorno',
  'arquivo-legado/inventario/lote', 'arquivo-legado/inventario/espelho',
  'arquivo-legado/telemetria/sonda', 'arquivo-legado/telemetria/encerramento',
  'arquivo-legado/acervo', 'arquivo-legado/acervo/poemas', 'arquivo-legado/acervo/receitas', 'arquivo-legado/acervo/diorama',
].map((name, index) => {
  const html = fs.readFileSync(path.join(root, 'frontend-src/html', `${name}.html`), 'utf8');
  const body = html.match(/<body>([\s\S]*?)<\/body>/i)?.[1];
  const title = html.match(/<title>([^<]*)<\/title>/i)?.[1];
  if (!body || !title) throw new Error(`Missing body/title: ${name}`);
  const script = `xq${index}.js`;
  const code = `(() => { document.title = ${JSON.stringify(title)}; document.body.insertAdjacentHTML('afterbegin', ${JSON.stringify(body)}); })();`;
  outputs.push(obfuscate(script, code, `XPTO${index}`));
  return {
    name,
    script,
    html: html.replace(/<title>[^<]*<\/title>/i, '<title>Cesar Market</title>')
      .replace('</head>', `<script src="/js/${script}" defer></script></head>`)
      .replace(/<body>[\s\S]*?<\/body>/i, '<body><noscript>Ative o JavaScript para visualizar esta página.</noscript></body>'),
  };
});

// Finish generation and syntax checks before replacing any public file.
fs.mkdirSync(destination, { recursive: true });
for (const { name, output } of outputs) {
  fs.writeFileSync(path.join(destination, name), output);
  console.log(`${name}: ${Buffer.byteLength(output)} bytes`);
}
for (const { name, html } of pages) {
  const destinationPath = path.join(root, 'frontend/html', `${name}.html`);
  fs.mkdirSync(path.dirname(destinationPath), { recursive: true });
  fs.writeFileSync(destinationPath, html);
}
