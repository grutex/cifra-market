/* Gestão de catálogo e moderadores. A autorização é refeita pela API a cada ação. */
(async () => {
  'use strict';
  const app = await window.MercadoPronto; if (!app) return;
  const {dados, api, texto, dinheiro, toast, tratarErro} = app;
  const admin = document.body.dataset.pagina === 'admin';
  if (!dados.current_user || !['admin', 'moderator'].includes(dados.current_user.role) || (admin && dados.current_user.role !== 'admin')) { location.replace('/acesso-negado'); return; }
  const form = document.getElementById('produto-form');
  form.elements.category_id.insertAdjacentHTML('beforeend', dados.categories.map(c => `<option value="${c.id}">${texto(c.name)}</option>`).join(''));
  const callButton = document.querySelector('[data-superadmin-call]');
  if (callButton) callButton.addEventListener('click', async () => {
    const description = document.querySelector('[data-superadmin-call-description]');
    if (!description.reportValidity()) return;
    callButton.disabled = true;
    const status = document.querySelector('[data-superadmin-call-status]');
    status.hidden = true;
    try {
      const issued = await api.request('/catalog/superadmin-call/token', {method:'POST', body:{}});
      const result = await api.request('/catalog/superadmin-call', {method:'POST', body:{token:issued.token, description:description.value.trim()}});
      const ticketSummary = result.call ? ` Chamado ${result.call.number} · ${new Date(result.call.date.replace(' ', 'T') + 'Z').toLocaleString('pt-BR')}.` : '';
      status.textContent = `${result.message}${ticketSummary}${result.flag ? ` ${result.flag}` : ''}`;
      if (!result.flag) description.value = '';
      status.className = 'form-success'; status.hidden = false;
    } catch (error) { status.textContent = error.message; status.className = 'form-error'; status.hidden = false; }
    finally { callButton.disabled = false; }
  });
  form.addEventListener('submit', async event => {
    event.preventDefault(); const botao = form.querySelector('[type=submit]');
    const erro = form.querySelector('.form-error'); const sucesso = form.querySelector('.form-success');
    erro.hidden = true; sucesso.hidden = true; botao.disabled = true;
    try {
      const body = new FormData(form);
      if (!form.elements.image.files.length) body.delete('image');
      const produto = await api.request('/products', {method:'POST', body});
      form.reset(); sucesso.innerHTML = `Produto publicado. <a class="text-link" href="/produto?id=${texto(produto.slug)}">Ver no catálogo ↗</a>`; sucesso.hidden = false;
      toast('Novo produto publicado no catálogo.');
      if (admin) await carregarMetricas();
    } catch(error) { tratarErro(error, erro); }
    finally { botao.disabled = false; }
  });
  async function carregarMetricas() {
    const stats = await api.request('/admin/stats');
    const metricas = [['Contas cadastradas',stats.users,'user'],['Produtos no catálogo',stats.products,'basket'],['Pedidos registrados',stats.orders,'bag'],['Total dos pedidos',dinheiro(stats.order_total),'wallet']];
    document.querySelector('[data-metrics]').innerHTML = metricas.map(([label,value,icon]) => `<article class="metric-card"><div class="metric-icon">${app.icone(icon)}</div><span>${texto(label)}</span><strong>${texto(value)}</strong></article>`).join('');
    document.querySelector('[data-recent-orders]').innerHTML = stats.recent_orders.length ? stats.recent_orders.map(p => `<div class="recent-order"><div><strong>#${texto(p.reference)}</strong><small>${texto(p.customer)}</small></div><div><strong>${dinheiro(p.total)}</strong><small>${p.payment_status === 'paid' ? 'Carteira virtual' : 'Simulado'}</small></div></div>`).join('') : '<p class="empty-inline">Os próximos pedidos aparecerão aqui.</p>';
  }
  if (!admin) return;
  const clubeForm = document.querySelector('[data-clube]');
  if (clubeForm) {
    // O form faz navegacao GET para /painel-administrativo/fidelidade?user_id=... (pagina HTML renderizada pelo servidor).
    clubeForm.querySelector('[data-clube-avatar]').innerHTML = app.icone('user');
    clubeForm.querySelector('[data-clube-nome]').textContent = dados.current_user.name;
    // Em /painel-administrativo/fidelidade o servidor já injeta o user_id consultado; só preenche quando vazio (/painel-administrativo).
    if (!clubeForm.elements.user_id.value) clubeForm.elements.user_id.value = dados.current_user.id;
  }
  let usuarios = [];
  function loginOculto(login) {
    const caracteres = Array.from(login);
    return caracteres.slice(0, 2).join('') + '•'.repeat(30);
  }
  function listarUsuarios() {
    const busca = document.querySelector('[data-user-search]').value.trim().toLocaleLowerCase('pt-BR');
    const lista = usuarios.filter(u => `${u.name} ${u.login}`.toLocaleLowerCase('pt-BR').includes(busca));
    document.querySelector('[data-users-total]').textContent = busca ? `Mostrando ${lista.length} de ${usuarios.length} contas` : `${usuarios.length} contas cadastradas no total`;
    document.querySelector('[data-users]').innerHTML = `<table class="management-table"><thead><tr><th>Conta</th><th>Perfil</th><th class="moderator-status">Moderador</th></tr></thead><tbody>${lista.map(u => `<tr><td><strong>${texto(u.name)}</strong><small aria-label="Login parcialmente oculto">${texto(loginOculto(u.login))}</small></td><td><span class="role-badge">${texto(({user:'Usuário',moderator:'Moderador',admin:'Admin'})[u.role])}</span></td><td class="moderator-status"><span class="moderator-light${u.role === 'moderator' ? ' is-moderator' : ''}" role="img" aria-label="${u.role === 'moderator' ? 'Moderador' : 'Sem permissão de moderador'}"></span></td></tr>`).join('') || '<tr><td colspan="3">Nenhuma conta encontrada.</td></tr>'}</tbody></table>`;
  }
  document.querySelector('[data-user-search]').addEventListener('input', listarUsuarios);
  document.querySelector('[data-moderator-form]').addEventListener('submit', async event => {
    event.preventDefault();
    const form = event.currentTarget;
    const botao = form.querySelector('[type=submit]');
    const erro = document.querySelector('[data-role-error]');
    const login = form.elements.login.value.trim();
    erro.hidden = true; botao.disabled = true;
    try {
      const usuario = usuarios.find(u => u.login.toLowerCase() === login.toLowerCase());
      if (!usuario) throw new Error('Username não encontrado. Informe o login exato da conta.');
      if (usuario.role === 'admin') throw new Error('A conta com perfil Admin não pode ser promovida por esse controle.');
      const estavaPromovido = usuario.role === 'moderator';
      let resposta;
      try {
        resposta = await api.request('/admin/users/moderator', {method:'POST', body:{login}});
      } catch (error) {
        // Backends antigos ainda não conhecem a rota por username; usam o endpoint existente por ID.
        if (error.status !== 404) throw error;
        resposta = await api.request(`/admin/users/${usuario.id}/moderator`, {method:'PATCH', body:{enabled:true}});
      }
      if (usuario) usuario.role = resposta.role;
      form.reset(); listarUsuarios();
      const mudou = typeof resposta.changed === 'boolean' ? resposta.changed : !estavaPromovido;
      toast(mudou ? 'Moderador concedido. Essa ação não pode ser desfeita.' : 'Essa conta já é moderadora.');
    } catch(error) { tratarErro(error, erro); }
    finally { botao.disabled = false; }
  });
  try {
    await carregarMetricas(); usuarios = await api.request('/admin/users'); listarUsuarios();
    const calls = await api.request('/admin/superadmin-calls');
    const status = document.querySelector('[data-superadmin-calls-status]');
    status.textContent = calls.length ? `${calls.length} chamado(s) aguardando aprovação.` : 'Nenhum chamado aberto.';
    document.querySelector('[data-superadmin-calls]').innerHTML = calls.length
      ? `<table class="management-table"><thead><tr><th>Número</th><th>Data</th><th>Login</th><th>Descrição</th><th>Status</th></tr></thead><tbody>${calls.map(call => `<tr><td>${texto(call.number)}</td><td>${texto(new Date(call.date.replace(' ', 'T') + 'Z').toLocaleString('pt-BR'))}</td><td>${texto(call.login)}</td><td>${texto(call.description)}</td><td>${texto(call.status === 'blocked' ? '[Bloqueado]' : call.status === 'approved' ? 'Aprovado via JWT' : 'Aguardando JWT')}</td></tr>`).join('')}</tbody></table>`
      : '';
  }
  catch(error) { tratarErro(error); }
})();
