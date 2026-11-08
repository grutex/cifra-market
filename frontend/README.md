# Frontend do Cesar Market

HTML, CSS e JavaScript puro, sem templates Jinja, framework ou etapa de build. A paleta mantém o fundo `#1a1a1a`, cards `#121212` e laranja `#ff7a1a`.

As telas agora dependem da API PHP e do MariaDB. Inicie o Docker Compose na pasta superior e acesse `http://localhost:8081`. Abrir por `file://` ou por um servidor apenas estático não executa contas e compras.

| Arquivo | Responsabilidade |
| --- | --- |
| `html/index.html`, `html/categorias.html`, `html/produtos.html`, `html/hortifruti.html` | Vitrine, departamentos, busca e filtros. |
| `html/produto.html?id=slug` | Detalhes de um produto e inclusão na sacola. |
| `html/carrinho.html`, `html/checkout.html`, `html/pedido.html?id=identificador` | Sacola, entrega, pagamento e confirmação. |
| `html/login.html`, `html/cadastro.html`, `html/conta.html` | Acesso, cadastro, saldo e histórico. |
| `html/painel-administrativo.html` | Painel exclusivo do administrador. |
| `html/admin.html` | Placeholder do novo console, com acesso exigindo a role inexistente `superadmin`. |
| `html/admin-logs.html` | Logs simulados do desafio BAC, servidos publicamente em `/admin/logs`. |
| `html/admin-access-preview.html` | Prévia breve dos nomes das áreas exibida após a checagem de acesso negar entrada no console. |
| `html/gerenciar.html` | Cadastro de produtos por moderadores e administradores. |
| `html/acesso-negado.html` | Mensagem para uma conta sem a permissão necessária. |
| `css/style.css` | Estilos de todas as páginas e ajustes para celular. |
| `js/api.js` | Requisições HTTP, token CSRF e carregamento inicial da API. |
| `js/script.js` | Componentes compartilhados, catálogo, sacola e checkout. |
| `js/conta.js` | Login, cadastro e pedidos da conta. |
| `js/painel.js` | Formulário de produtos, métricas e promoção irreversível de moderadores. |
| `imagens/` | Fotos, favicon e créditos. |

O antigo `dados.js` foi substituído pela API. Os dados iniciais foram preservados em `../infra/database/catalogo.json`; as mudanças posteriores são gravadas no banco.

A página **Todos os produtos** busca a listagem paginada na rota `/api/products?page=1&limit=10`; os parâmetros `page` e `limit` da URL da página são repassados à API. Os demais componentes utilizam os produtos visíveis retornados pelo bootstrap da API. Nomes longos quebram linha nos cards, e flags podem ser selecionadas integralmente com um clique.

O checkout já abre com contato e endereço fictícios preenchidos. Os campos são editáveis e opcionais, sem validação de formato ou existência de CPF, telefone, e-mail, CEP, cidade ou estado. Permanecem apenas os limites de tamanho e tipo de texto. Novas contas recebem R$ 50,00 de crédito virtual por padrão; contas existentes mantêm o saldo atual.

O checkout envia `items` com `product_id` e `price` por item. A API aceita os preços informados pelo cliente, inclusive negativos; um total negativo credita a carteira. A flag do produto secreto exige preço unitário de pelo menos R$ 65.534,99 e débito total suficiente para cobrir esse valor por unidade, sendo exibida no pedido e ao consultar seu histórico.

O servidor valida as permissões das páginas de gestão e de todas as operações da API. Somente a carteira movimenta saldo virtual e pode concluir compras. Pix e cartão permanecem visíveis, acinzentados e desabilitados, com uma faixa diagonal de manutenção; a API também rejeita esses meios de pagamento. Consulte o `../README.md` para configurar e operar os containers.

## Rotas no navegador

Os nomes dos arquivos acima são internos. Na navegação, use `/`, `/categorias`, `/produtos`, `/hortifruti`, `/produto?id=slug`, `/carrinho`, `/checkout`, `/pedido?id=identificador`, `/login`, `/cadastro`, `/conta`, `/painel-administrativo`, `/admin`, `/admin/logs` e `/gerenciar`. O Nginx resolve esses caminhos e redireciona as URLs antigas com `.html`.

## Estrutura de pastas

```text
frontend/
  html/       páginas HTML
  js/         scripts da interface e acesso à API
  css/        estilos compartilhados
  imagens/    fotos, favicon e créditos
  README.md
```

Os HTMLs carregam `/css/style.css` e os scripts em `/js/`. Imagens usam `/imagens/` e requisições ao backend continuam em `/api/`. O Nginx usa `html/` como raiz das páginas e mantém as URLs públicas sem extensão. A pasta física `/html/` não é exposta pelo servidor. `/painel-administrativo` exige `admin`; `/admin` e as demais rotas `/admin/` exigem `superadmin`, role que não existe nos perfis atuais. Somente `/admin/logs` é pública como parte do desafio BAC. Os caminhos antigos dos scripts e do CSS redirecionam para as novas pastas.
