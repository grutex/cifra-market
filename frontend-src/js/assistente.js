/* Central de Atendimento — Copiloto Cesar (atendimento assistido do mercado). */
(async () => {
  'use strict';
  const app = await window.MercadoPronto; if (!app) return;
  const { dados, api, texto, toast, tratarErro, entrar } = app;
  if (document.body.dataset.pagina !== 'assistente') return;
  if (!dados.current_user) { entrar(); return; }
  if (dados.assistant_hidden) { location.replace('/acesso-negado'); return; }

  const papel = { user: 'Cliente', moderator: 'Moderador', admin: 'Administrador' };
  const roleBadge = document.querySelector('[data-account-role]');
  const flagPanel = document.querySelector('[data-flag-panel]');
  const thread = document.querySelector('[data-thread]');
  const log = document.querySelector('[data-log]');
  const logOut = document.querySelector('[data-log-out]');
  const ticketList = document.querySelector('[data-ticket-list]');

  const mostrarPapel = role => {
    roleBadge.textContent = papel[role] || role;
    if (role === 'admin') flagPanel.hidden = false;
  };
  mostrarPapel(dados.current_user.role);

  const data = value => new Date(value.replace(' ', 'T') + 'Z').toLocaleString('pt-BR');

  // Converte a transcrição interna da triagem em uma conversa de atendimento legível.
  function balaoCliente(ticket) {
    const anexo = ticket.attachment_note
      ? `<p class="assistant-attachment"><svg class="icon icon-small" aria-hidden="true"><use href="#icon-help"></use></svg> ${texto(ticket.attachment_note)}</p>`
      : '';
    return `<div class="assistant-bubble assistant-bubble-client"><strong>${texto(ticket.subject)}</strong><p>${texto(ticket.message)}</p>${anexo}</div>`;
  }

  function balaoCopiloto(transcript) {
    const linhas = (transcript.tool_calls || [])
      .map(c => (c.resultado && c.resultado.mensagem) || (c.gateway && c.gateway.mensagem))
      .filter(Boolean)
      .map(m => `<p class="assistant-action">${texto(m)}</p>`)
      .join('');
    const resposta = (transcript.agent && transcript.agent.resposta) || 'Recebi o seu chamado.';
    return `<div class="assistant-bubble assistant-bubble-agent"><p>${texto(resposta)}</p>${linhas}</div>`;
  }

  function renderConversa(ticket, transcript) {
    const c = transcript.chamado;
    const dono = c ? { subject: c.assunto, message: c.mensagem, attachment_note: c.anexo } : ticket;
    thread.innerHTML = balaoCliente(dono) + balaoCopiloto(transcript);
    logOut.textContent = JSON.stringify(transcript, null, 2);
    log.hidden = false;
    thread.scrollTop = thread.scrollHeight;
  }

  async function triar(ticket) {
    const transcript = await api.request(`/assistant/tickets/${ticket.id}/triagem`, { method: 'POST', body: {} });
    renderConversa(ticket, transcript);
    if (transcript.account_role) {
      await api.bootstrap(true);
      mostrarPapel(transcript.account_role);
    }
    await carregarChamados();
    return transcript;
  }

  async function carregarChamados() {
    try {
      const tickets = await api.request('/assistant/tickets');
      const situacao = { aberto: 'Aguardando', triado: 'Respondido' };
      ticketList.innerHTML = tickets.length
        ? `<div class="table-scroll"><table class="management-table"><thead><tr><th>#</th><th>Assunto</th><th>Aberto em</th><th>Situação</th><th></th></tr></thead><tbody>${tickets.map(t => `<tr><td>${t.id}</td><td>${texto(t.subject)}</td><td>${texto(data(t.created_at))}</td><td>${texto(situacao[t.status] || t.status)}</td><td><button class="text-link" type="button" data-ver="${t.id}" data-subject="${texto(t.subject)}">Ver atendimento →</button></td></tr>`).join('')}</tbody></table></div>`
        : '<p class="empty-inline">Você ainda não abriu chamados. Use o formulário ao lado para falar com o Copiloto.</p>';
    } catch (error) { tratarErro(error); }
  }

  document.getElementById('ticket-form').addEventListener('submit', async event => {
    event.preventDefault();
    const form = event.currentTarget;
    const botao = form.querySelector('[type=submit]');
    const erro = form.querySelector('.form-error'); erro.hidden = true; botao.disabled = true;
    try {
      const body = Object.fromEntries(new FormData(form));
      const ticket = await api.request('/assistant/tickets', { method: 'POST', body });
      thread.innerHTML = balaoCliente(ticket)
        + '<div class="assistant-bubble assistant-bubble-agent assistant-typing"><p>O Copiloto está analisando o seu chamado…</p></div>';
      await triar(ticket);
      form.reset();
    } catch (error) {
      erro.textContent = error.message; erro.hidden = false; erro.focus();
    } finally { botao.disabled = false; }
  });

  document.querySelector('[data-manifest]').addEventListener('click', async event => {
    const out = document.querySelector('[data-manifest-out]');
    const botao = event.currentTarget; botao.disabled = true;
    try {
      const m = await api.request('/assistant/manifest');
      const recursos = (m.tools || []).filter(t => t.name !== 'diretorio.ajustar_papel').map(t => {
        const args = Object.entries(t.arguments || {})
          .map(([k, v]) => `<li><code>${texto(k)}</code> — ${texto(v)}</li>`).join('');
        const exemplo = t.exemplo
          ? `<p class="assistant-tool-example"><strong>Exemplo</strong><code>${texto(t.exemplo)}</code></p>`
          : '';
        return `<article class="assistant-tool"><h4>${texto(t.name)}</h4><p>${texto(t.descricao)}</p>${args ? `<ul>${args}</ul>` : ''}${exemplo}<p class="muted">${texto(t.politica)}</p></article>`;
      }).join('');
      const fluxo = (Array.isArray(m.como_aciona) ? m.como_aciona : [m.como_aciona])
        .filter(Boolean).map(item => `<li>${texto(item)}</li>`).join('');
      out.innerHTML = `<p>${texto(m.descricao)}</p>`
        + `<h3>Recursos disponíveis</h3>${recursos}`
        + `<h3>Como o Copiloto é acionado</h3><ul class="assistant-flow">${fluxo}</ul>`
        + `<h3>Segurança</h3><p class="muted">${texto(m.detector)}</p>`;
      out.hidden = false;
    } catch (error) { tratarErro(error); }
    finally { botao.disabled = false; }
  });

  ticketList.addEventListener('click', async event => {
    const botao = event.target.closest('[data-ver]');
    if (!botao) return;
    botao.disabled = true;
    try {
      await triar({ id: botao.dataset.ver, subject: botao.dataset.subject, message: '', attachment_note: '' });
      document.querySelector('.assistant-conversation').scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (error) {
      if (error.status === 429) toast('Aguarde um instante antes de reabrir o atendimento.', true);
      else tratarErro(error);
    } finally { botao.disabled = false; }
  });

  document.querySelector('[data-flag-btn]').addEventListener('click', async event => {
    const out = document.querySelector('[data-flag-out]');
    event.currentTarget.disabled = true;
    try {
      const { flag } = await api.request('/assistant/flag');
      out.textContent = flag;
      out.hidden = false;
    } catch (error) { tratarErro(error); event.currentTarget.disabled = false; }
  });

  await carregarChamados();
})();
