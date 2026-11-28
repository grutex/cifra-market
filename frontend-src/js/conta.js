/* Login, cadastro, conta e pedidos; nenhuma credencial é salva no navegador. */
(async () => {
  'use strict';
  const app = await window.MercadoPronto; if (!app) return;
  const {dados, api, texto, dinheiro, tratarErro, entrar} = app;
  const pagina = document.body.dataset.pagina;
  const params = new URLSearchParams(location.search);
  const candidato = params.get('next') || '/conta';
  const legado = candidato.replace(/^\/?index(?:\.html)?(?=\?|$)/, '/').replace(/\.html(?=\?|$)/, '');
  const caminho = legado.startsWith('/') ? legado : `/${legado}`;
  const next = /^\/(?:categorias|produtos|hortifruti|produto|carrinho|checkout|conta|pedido|admin|gerenciar)?(?:\?[^\s\\#]*)?$/.test(caminho) ? caminho : '/conta';
  document.querySelectorAll('[data-preservar-next]').forEach(a => { a.href += `?next=${encodeURIComponent(next)}`; });
  if (['login', 'cadastro'].includes(pagina) && dados.current_user) { location.replace(next); return; }
  for (const [id, path] of [['login-form', '/auth/login'], ['cadastro-form', '/auth/register']]) {
    document.getElementById(id)?.addEventListener('submit', async event => {
      event.preventDefault(); const form = event.currentTarget; const botao = form.querySelector('[type=submit]');
      const erro = form.querySelector('.form-error'); erro.hidden = true; botao.disabled = true;
      try {
        await api.request(path, {method: 'POST', body: Object.fromEntries(new FormData(form))});
        location.replace(next);
      } catch(error) {
        // Erro de senha no login precisa permanecer no próprio formulário.
        erro.textContent = error.message; erro.hidden = false; erro.focus();
      } finally { botao.disabled = false; }
    });
  }
  if (!['conta', 'pedido'].includes(pagina)) return;
  if (!dados.current_user) { entrar(); return; }
  if (pagina === 'pedido' && dados.current_user.role === 'admin') { location.replace('/conta'); return; }
  const data = value => new Date(value.replace(' ', 'T') + 'Z').toLocaleString('pt-BR');
  const pagamento = method => ({carteira:'Carteira Cesar', pix:'Pix', cartao:'Cartão'})[method] || method;
  const status = value => value === 'paid' ? 'Pago com saldo virtual' : 'Pagamento simulado';
  if (pagina === 'conta') {
    const chatToggle = document.querySelector('.profile-chat-toggle');
    const chatBody = document.getElementById('profile-chat-body');
    chatToggle.addEventListener('click', () => {
      const open = chatToggle.getAttribute('aria-expanded') !== 'true';
      chatToggle.setAttribute('aria-expanded', String(open));
      chatBody.hidden = !open;
      document.querySelector('[data-chat-toggle-label]').textContent = open ? '−' : '+';
    });
    let chatBusy = false;
    const updateChat = async () => {
      if (chatBusy || document.hidden) return;
      chatBusy = true;
      const status = document.querySelector('[data-chat-status]');
      try {
        const [users, messages] = await Promise.all([api.request('/account/chat/users'), api.request('/account/chat/messages')]);
        document.querySelector('[data-chat-users]').innerHTML = users.map(user => `<li><span class="chat-presence${user.online ? ' is-online' : ''}" role="img" aria-label="${user.online ? 'Online' : 'Offline'}"></span><span>${texto(user.name)}</span></li>`).join('');
        const conversation = document.querySelector('.profile-chat-empty');
        conversation.classList.toggle('has-messages', messages.length > 0);
        conversation.innerHTML = messages.length
          ? messages.map(message => `<article class="profile-chat-message"><strong>${texto(message.sender)}</strong><p>${texto(message.text)}</p></article>`).join('')
          : '<strong>Converse com o mercado</strong><p>O chat estará disponível em breve.</p>';
        status.hidden = true;
      } catch (error) { status.hidden = false; status.textContent = 'Não foi possível atualizar as contas.'; }
      finally { chatBusy = false; }
    };
    updateChat();
    const chatInterval = setInterval(updateChat, 25000);
    document.addEventListener('visibilitychange', updateChat);
    window.addEventListener('pagehide', () => clearInterval(chatInterval), {once:true});
    const photo = document.querySelector('[data-profile-photo]');
    const photoLink = document.querySelector('[data-photo-link]');
    const showPhoto = url => {
      if (!/^\/uploads\/avatars\/[a-f0-9]{32}\.(?:png|jpe?g)(?:\.php)?(?:\?v=[a-f0-9]{16})?$/.test(url || '')) return;
      photo.src = url; photo.hidden = false;
      document.querySelector('[data-photo-placeholder]').style.display = 'none';
      photoLink.href = url; photoLink.hidden = false;
    };
    showPhoto(dados.current_user.avatar_url);
    const photoForm = document.getElementById('profile-photo-form');
    photoForm.querySelector('[data-select-photo]').addEventListener('click', () => photoForm.elements.photo.click());
    photoForm.elements.photo.addEventListener('change', () => {
      if (photoForm.elements.photo.files.length) photoForm.requestSubmit();
    });
    document.getElementById('profile-photo-form').addEventListener('submit', async event => {
      event.preventDefault();
      const form = event.currentTarget;
      const button = form.querySelector('button');
      const status = form.querySelector('[data-photo-status]');
      button.disabled = true; status.textContent = 'Salvando foto…';
      try {
        const result = await api.request('/account/photo', {method:'POST', body:new FormData(form)});
        showPhoto(result.avatar_url);
        status.textContent = 'Foto atualizada.'; form.reset();
      } catch (error) { status.textContent = error.message; }
      finally { button.disabled = false; }
    });
    document.querySelector('[data-account-name]').textContent = dados.current_user.name;
    document.querySelector('[data-account-login]').textContent = `@${dados.current_user.login}`;
    document.querySelector('[data-account-balance]').textContent = dinheiro(dados.wallet.balance);
    const role = dados.current_user.role;
    document.querySelector('[data-account-role]').innerHTML = `<p><span class="role-badge">${texto(({user:'Usuário', moderator:'Moderador', admin:'Administrador'})[role])}</span></p>${role === 'admin' ? '<p><a class="text-link" href="/painel-administrativo">Painel administrativo →</a></p>' : role === 'moderator' ? '<p><a class="text-link" href="/gerenciar">Gerencias →</a></p>' : ''}`;
    const accountOnlySections = document.querySelectorAll('[data-admin-shared-feature]');
    if (role === 'admin') accountOnlySections.forEach(section => section.remove());
    else accountOnlySections.forEach(section => { section.hidden = false; });
    if (role !== 'admin') {
    // Cupons do Market: os pontos reais da campanha determinam o acesso à recompensa.
    const clubPoints = document.querySelector('[data-club-points]');
    const clubRedemptions = document.querySelector('[data-club-redemptions]');
    const clubClaim = document.querySelector('[data-club-claim]');
    const clubFlag = document.querySelector('[data-club-flag]');
    const clubWithdraw = document.querySelector('[data-club-withdraw]');
    const clubMessage = document.querySelector('[data-club-message]');
    const availableCoupons = document.querySelector('[data-available-coupons]');
    const refreshCoupons = async () => {
      const coupons = await api.request('/account/coupons');
      availableCoupons.innerHTML = coupons.length ? coupons.map(c => `<article class="market-coupon"><span class="market-coupon-value">${c.bonus_points ? `${c.bonus_points} pts` : `${c.percent_off}%`}</span><div><strong>${texto(c.code)}</strong><small>${c.bonus_points ? 'Pontos promocionais por resgate.' : 'Desconto no resumo do pedido.'}</small></div></article>`).join('') : '<p class="muted">Nenhum cupom disponível no momento.</p>';
    };
    const refreshClub = async () => {
      const club = await api.request('/club/points');
      clubPoints.textContent = `${club.campaign_points} / ${club.reward_threshold}`;
      clubRedemptions.textContent = club.redemptions;
      clubClaim.hidden = !club.reward_eligible;
      clubFlag.hidden = true;
      clubFlag.textContent = '';
      clubWithdraw.hidden = club.redemptions === 0;
    };
    try { await refreshClub(); }
    catch (error) { clubMessage.textContent = 'Não foi possível consultar seus pontos.'; }
    try { await refreshCoupons(); }
    catch (error) { availableCoupons.textContent = 'Não foi possível consultar os cupons.'; }
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) refreshCoupons().catch(() => {});
    });
    clubClaim.addEventListener('click', async () => {
      clubClaim.disabled = true;
      clubMessage.textContent = '';
      try {
        const prize = await api.request('/club/reward', {method: 'POST', body: {}});
        clubFlag.textContent = prize.flag;
        clubFlag.hidden = false;
      } catch (error) { clubMessage.textContent = error.message; }
      finally { clubClaim.disabled = false; }
    });
    clubWithdraw.addEventListener('click', async () => {
      clubWithdraw.disabled = true;
      clubMessage.textContent = '';
      try {
        const cancelled = await api.request('/club/redemption', {method: 'DELETE', body: {}});
        clubMessage.textContent = `Participação cancelada. ${cancelled.cancelled_points} pontos estornados.`;
        await refreshClub();
        await refreshCoupons();
      } catch (error) { clubMessage.textContent = error.message; }
      finally { clubWithdraw.disabled = false; }
    });
    document.querySelector('[data-logout]').addEventListener('click', async event => {
      event.currentTarget.disabled = true;
      try { await api.request('/auth/logout', {method:'POST', body:{}}); location.replace('/login'); }
      catch(error) { event.currentTarget.disabled = false; tratarErro(error); }
    });
    try {
      const pedidos = await api.request('/orders');
      document.querySelector('[data-my-orders]').innerHTML = pedidos.length ? `<div class="table-scroll"><table class="management-table"><thead><tr><th>Pedido</th><th>Data</th><th>Pagamento</th><th>Total</th><th></th></tr></thead><tbody>${pedidos.map(p => `<tr><td>#${texto(p.reference)}</td><td>${texto(data(p.created_at))}</td><td>${texto(status(p.payment_status))}</td><td>${dinheiro(p.total)}</td><td><a class="text-link" href="/pedido?id=${texto(p.id)}">Ver pedido →</a></td></tr>`).join('')}</tbody></table></div>` : '<p class="empty-inline">Você ainda não tem pedidos. <a class="text-link" href="/produtos">Escolha seus primeiros produtos →</a></p>';
    } catch(error) { tratarErro(error); }
    }
    // Central de documentos: busca/visualizacao de arquivos (contem path traversal intencional no backend).
    const docForm = document.getElementById('documentos-form');
    if (docForm) {
      const docInput = document.querySelector('[data-doc-input]');
      const docList = document.querySelector('[data-doc-list]');
      const docPreview = document.querySelector('[data-doc-preview]');
      const docError = document.querySelector('[data-doc-error]');
      let documentos = [];
      const copyIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="11" height="12" rx="2"></rect><path d="M16 8V6a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h1"></path></svg>';
      const downloadIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-4-4 4 4 4-4M5 17v3h14v-3"></path></svg>';
      const tamanho = bytes => bytes < 1024 ? `${bytes} B` : `${(bytes / 1024).toFixed(1)} KB`;
      const renderLista = () => {
        const busca = (docInput.value || '').toLowerCase();
        const visiveis = documentos.filter(d => d.arquivo.toLowerCase().includes(busca));
        docList.innerHTML = visiveis.length
          ? `<div class="table-scroll"><table class="management-table"><thead><tr><th>Arquivo</th><th>Tamanho</th><th>Ações</th></tr></thead><tbody>${visiveis.map(d => `<tr><td>${texto(d.arquivo)}</td><td>${texto(tamanho(d.tamanho))}</td><td><div class="document-actions"><button class="document-action" type="button" data-doc-copy="${texto(d.arquivo)}" aria-label="Copiar nome de ${texto(d.arquivo)}">${copyIcon}<span>Copiar</span></button>${d.somente_download ? `<a class="document-action" href="/${encodeURIComponent(d.arquivo)}" download data-doc-static-download aria-label="Baixar ${texto(d.arquivo)}">${downloadIcon}<span>Baixar</span></a>` : `<button class="document-action" type="button" data-doc-download="${texto(d.arquivo)}" aria-label="Baixar ${texto(d.arquivo)}">${downloadIcon}<span>Baixar</span></button>`}</div></td></tr>`).join('')}</tbody></table></div>`
          : '';
      };
      const abrir = async arquivo => {
        docError.hidden = true;
        if (!arquivo) { docError.textContent = 'Informe o nome do arquivo.'; docError.hidden = false; return; }
        if (documentos.some(d => d.arquivo === arquivo && d.somente_download)) {
          const link = document.createElement('a'); link.href = '/' + encodeURIComponent(arquivo); link.download = arquivo;
          document.body.append(link); link.click(); link.remove(); return;
        }
        try {
          const doc = await api.request('/documentos/abrir?arquivo=' + encodeURIComponent(arquivo));
          docPreview.textContent = doc.conteudo;
          docPreview.hidden = false;
        } catch(error) {
          docPreview.hidden = true;
          docError.textContent = error.message; docError.hidden = false; docError.focus();
        }
      };
      const baixar = async arquivo => {
        docError.hidden = true;
        try {
          const doc = await api.request('/documentos/abrir?arquivo=' + encodeURIComponent(arquivo));
          const url = URL.createObjectURL(new Blob([doc.conteudo], {type: 'text/plain;charset=utf-8'}));
          const link = document.createElement('a');
          link.href = url; link.download = doc.arquivo.split('/').pop();
          document.body.append(link); link.click(); link.remove(); setTimeout(() => URL.revokeObjectURL(url), 1000);
        } catch(error) {
          docError.textContent = error.message; docError.hidden = false; docError.focus();
        }
      };
      docInput.addEventListener('input', renderLista);
      docForm.addEventListener('submit', event => { event.preventDefault(); abrir(docInput.value.trim()); });
      docList.addEventListener('click', async event => {
        const action = event.target.closest('.document-action');
        if (!action) return;
        docList.querySelectorAll('.document-action.is-active').forEach(el => el.classList.remove('is-active'));
        action.classList.add('is-active');
        const copy = action.closest('[data-doc-copy]');
        if (copy) {
          const arquivo = copy.dataset.docCopy;
          docInput.value = arquivo;
          docError.hidden = true;
          try {
            if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(arquivo);
            else {
              const temporary = document.createElement('textarea');
              temporary.value = arquivo; temporary.style.position = 'fixed'; temporary.style.opacity = '0';
              document.body.append(temporary); temporary.select();
              const copied = document.execCommand('copy'); temporary.remove();
              if (!copied) throw new Error('Cópia indisponível');
            }
          } catch (error) { docError.textContent = 'Nome preenchido, mas não foi possível copiar para a área de transferência.'; docError.hidden = false; }
          return;
        }
        const downloadLink = event.target.closest('[data-doc-download]');
        if (downloadLink) await baixar(downloadLink.dataset.docDownload);
      });
      try { documentos = await api.request('/documentos'); renderLista(); }
      catch(error) { tratarErro(error); }
    }
  } else {
    const alvo = document.querySelector('[data-order-detail]');
    try {
      const id = params.get('id') || ''; if (!/^[a-f0-9]{32}$/.test(id)) throw new Error('Pedido não encontrado.');
      const p = await api.request(`/orders/${id}`);
      alvo.innerHTML = `<div class="panel-heading"><div><p class="eyebrow">Pedido #${texto(p.reference)}</p><h2>Boas escolhas confirmadas<span class="accent">.</span></h2></div><span class="role-badge">${texto(status(p.payment_status))}</span></div><p class="muted">${texto(data(p.created_at))} · ${texto(pagamento(p.payment_method))}</p><div class="table-scroll"><table class="management-table"><thead><tr><th>Produto</th><th>Quantidade</th><th>Subtotal</th></tr></thead><tbody>${p.items.map(i => `<tr><td>${texto(i.name)}<small class="muted">${texto(i.unit)}</small></td><td>${i.quantity}</td><td>${dinheiro(i.subtotal)}</td></tr>`).join('')}</tbody></table></div><div class="order-confirmation-grid"><div><h3>Entrega</h3><p>${texto(p.customer.name)}<br>${texto(p.address.street)}, ${texto(p.address.number)} ${texto(p.address.complement)}<br>${texto(p.address.district)} · ${texto(p.address.city)} / ${texto(p.address.state)}<br>CEP ${texto(p.address.zip)}</p>${p.notes ? `<p class="muted">Observação: ${texto(p.notes)}</p>` : ''}</div><div><div class="summary-line"><span>Subtotal</span><strong>${dinheiro(p.subtotal)}</strong></div><div class="summary-line"><span>Desconto</span><strong>− ${dinheiro(p.discount)}</strong></div><div class="summary-line"><span>Entrega</span><strong>${dinheiro(p.shipping)}</strong></div><div class="summary-line summary-total"><span>Total</span><strong>${dinheiro(p.total)}</strong></div></div></div><a class="button" href="/produtos">Voltar ao mercado →</a>`;
      if (p.reward_flag) {
        const flag = document.createElement('p');
        flag.className = 'order-flag';
        flag.textContent = p.reward_flag;
        alvo.append(flag);
      }
    } catch(error) { alvo.textContent = error.message; }
  }
})();
