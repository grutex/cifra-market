/* Terminal de diagnóstico PDV (desafio de format string).
   O que o operador digita vira bytes e é enviado ao sensor; o terminal mostra
   exatamente o que o binário retornar — sem validação/mensagens do front.
   Toggle "hexadecimal": marcado, a entrada é lida como pares hex (p/ enviar
   bytes crus que não dá pra digitar como texto); desmarcado, vai o texto como é. */
(async () => {
  'use strict';
  const app = await window.MercadoPronto;
  if (!app) return;
  const { dados, api } = app;
  if (!dados.current_user || dados.current_user.role !== 'admin') {
    location.replace('/acesso-negado');
    return;
  }

  const form = document.querySelector('[data-term-form]');
  const input = document.querySelector('[data-term-input]');
  const output = document.querySelector('[data-term-output]');
  const hexToggle = document.querySelector('[data-term-hex]');
  if (!form || !input || !output) return;

  function append(text, cls) {
    const span = document.createElement('span');
    if (cls) span.className = cls;
    span.textContent = text;
    output.appendChild(span);
    output.scrollTop = output.scrollHeight;
  }

  // O que foi digitado -> bytes crus.
  function bytesFromInput(typed) {
    if (hexToggle && hexToggle.checked) {
      const clean = (typed.match(/[0-9a-fA-F]/g) || []).join('');
      const even = clean.length - (clean.length % 2);
      const bytes = new Uint8Array(even / 2);
      for (let i = 0; i < even; i += 2) bytes[i / 2] = parseInt(clean.substr(i, 2), 16);
      return bytes;
    }
    return new TextEncoder().encode(typed);
  }

  function toBase64(bytes) {
    let s = '';
    for (let i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]);
    return btoa(s);
  }

  // Bytes crus -> texto seguro para <pre>: imprimíveis como estão, resto \xNN.
  function renderBytes(bin) {
    let out = '';
    for (let i = 0; i < bin.length; i++) {
      const c = bin.charCodeAt(i);
      if (c === 10 || c === 9) out += bin[i];
      else if (c >= 0x20 && c <= 0x7e) out += bin[i];
      else out += '\\x' + c.toString(16).padStart(2, '0');
    }
    return out;
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const typed = input.value;
    if (typed === '') return;

    append('\n$ ' + typed + '\n', 'diag-sent');
    input.value = '';

    try {
      const data = await api.request('/diagnostico/exec', {
        method: 'POST',
        body: { payload_b64: toBase64(bytesFromInput(typed)) },
      });
      const bin = atob((data && data.output_b64) || '');
      if (bin.length) append(renderBytes(bin) + '\n', 'diag-out');
    } catch (error) {
      append('[' + (error && error.message ? error.message : 'falha de conexão com o sensor') + ']\n', 'diag-err');
    } finally {
      input.focus();
    }
  });

  input.focus();
})();
