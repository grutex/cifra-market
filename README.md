> **Honeypots e arquivos de distração:** consulte o [README dos honeypots](docs/honeypots/README.md).

`Ja Incorporados a Branch Master`

Simples
| N | Vulnerabilidade Encorporadas | Quem | Quando |
| --- | --- | --- | --- |
| 01 | Broken Obejct Level Authorization | Roberto Almeida | 30/10/2026 |
| 02 | Business Logic Exploitation | Roberto Almeida | 30/10/2026 |
| 03 | Secret Leakage | Roberto Almeida | 01/11/2026 |
| 04 | File Upload Double Extension | Roberto Almeida | 03/11/2026 |
| 05 | SQL Injection | Roberto Almeida | 03/11/2026 |
| 06 | JWT Alg=None | Roberto Almeida | 03/11/2026 |
| 07 | X-Forwarded-For | Roberto Almeida | 03/11/2026 |
| 08 | Information Disclosure | Roberto Almeida | 03/11/2026 |
| 09 | Pretty Good Privacy | Roberto Almeida | 03/11/2026 |
| 10 | Broken Access Control | Roberto Almeida | 04/11/2026 |
| 11 | Path Traversal | Pedro Gusmao | 01/11/2026 |
| 12 | IDOR | Pedro Gusmao | 02/11/2026 |
| 13 | Client-Side Validation | Pedro Gusmao | 03/11/2026 |
| 14 | XSS | Davila Peixoto | 31/10/2026 |
| 15 | Race Condition | Pedro Antonio | 05/11/2026 |

Complexas
| N | Vulnerabilidade Encorporadas | Quem | Quando |
| --- | --- | --- | --- |
| 01 | Prompt Injection->Escalação de Privilégio | Rafael Peixoto | 08/11/2026 |
| 02 | Format String | Pedro Gusmão | 20/11/2026 |


# Cesar Market

Aplicação web de mercado simulado, com catálogo, cadastro de usuários, carteira virtual, compras e painel administrativo.

O projeto utiliza **PHP 8.4, MariaDB 11.4 e Nginx**. O frontend é desenvolvido em **HTML, CSS e JavaScript puro**.

O `docker-compose.yml` deste repositório inicia os quatro serviços necessários:

| Serviço | Função |
| --- | --- |
| `nginx` | Serve o frontend e encaminha as requisições da API. |
| `app` | Executa o backend PHP-FPM. |
| `database` | Armazena os dados no MariaDB. |
| `xss-bot` | Verifica o desafio XSS em um Chromium isolado, sem porta pública. |

Não é necessário instalar PHP, MariaDB, Composer ou Node para executar a aplicação com Docker. Os pagamentos e valores da carteira são simulados.

## JavaScript distribuído no CTF

As três páginas do arquivo legado também têm conteúdo distribuído por scripts ofuscados (`xq0.js`, `xq1.js`, `xq2.js`). Os templates editáveis ficam em `frontend-src/html`; `build:js` gera os scripts e o HTML público dessas páginas. Seus textos e links aparecem normalmente após a execução do JavaScript e continuam inspecionáveis no DOM. Essas páginas exigem JavaScript.

Os dez scripts públicos em `frontend/js` são artefatos ofuscados. Os fontes editáveis ficam em `frontend-src/js`, fora do diretório servido pelo Nginx. Edite os fontes e regenere antes de publicar alterações:

```sh
npm ci --ignore-scripts
npm run build:js
npm run check:js
```

Versione os fontes e os artefatos gerados juntos. A versão do ofuscador e suas dependências ficam fixadas no lockfile. Não são publicados source maps. A aplicação continua usando as mesmas URLs dos scripts; não precisa instalar Node no servidor para servir os artefatos já gerados.

A ofuscação transforma identificadores internos, strings e fluxo de controle. Propriedades compartilhadas, seletores HTML, campos da API e `revelarFlag()` permanecem compatíveis com os desafios. Console e DevTools continuam disponíveis; a ofuscação dificulta a leitura, mas não protege segredos no navegador. Flags continuam sendo entregues pelo backend conforme os desafios existentes.

`check:js` compara contratos dos fontes e artefatos usando respostas sintéticas: PGP, CSRF, prévia administrativa, recompensa dos logs e verificação XSS. Esse comando não substitui a validação completa da aplicação no Docker.

## Requisitos

- Git.
- Docker Engine ou Docker Desktop.
- Plugin Docker Compose.
- OpenSSL, caso utilize a geração automática de credenciais no Linux. No Windows, o script PowerShell utiliza o gerador criptográfico do .NET.

Execute os comandos na raiz do repositório, onde está o `docker-compose.yml`.

## Instalação

Clone o repositório, substituindo a URL:

```bash
git clone https://github.com/SEU_USUARIO/SEU_REPOSITORIO.git cesar-market
cd cesar-market
```

Antes de iniciar os containers, configure o `.env` por uma das opções abaixo.

### Opção 1: gerar as credenciais automaticamente

No Linux:

```bash
sh infra/init-env.sh
```

No Windows/PowerShell:

```powershell
powershell -ExecutionPolicy Bypass -File .\infra\init-env.ps1
```

O script cria o `.env` a partir do modelo e gera senhas aleatórias para o banco e para o administrador.

Se o `.env` já existir, ele será preservado.

Confira as configurações:

```bash
nano .env
```

### Opção 2: configurar o `.env` manualmente

Em uma instalação nova:

```bash
cp .env.example .env
nano .env
```

No Windows/PowerShell:

```powershell
Copy-Item -LiteralPath '.env.example' -Destination '.env'
notepad .env
```

Se o `.env` já existir, edite o arquivo existente sem copiar o modelo novamente.

Preencha obrigatoriamente:

- `DB_PASSWORD`: senha do usuário do banco utilizado pelo PHP.
- `DB_ROOT_PASSWORD`: senha administrativa do MariaDB.
- `ADMIN_PASSWORD`: senha inicial do administrador, com **12 a 72 caracteres**.

Use senhas aleatórias diferentes. Com OpenSSL instalado, gere uma senha com:

```bash
openssl rand -hex 24
```

Execute novamente para gerar cada senha.

O `.env` contém as credenciais da instalação e deve permanecer fora do Git. O arquivo versionado é o `.env.example`, sem senhas reais.

## Configurações do `.env`

| Variável | Finalidade |
| --- | --- |
| `APP_PORT` | Porta HTTP publicada. O modelo utiliza `8081`. |
| `DB_DATABASE` | Nome do banco, inicialmente `cesar_market`. |
| `DB_USERNAME` | Usuário do banco utilizado pela aplicação, inicialmente `cesar_market`. |
| `DB_PASSWORD` | Senha desse usuário do banco. |
| `DB_ROOT_PASSWORD` | Senha do usuário root do MariaDB. |
| `ADMIN_NAME` | Nome da conta administrativa criada na primeira inicialização. |
| `ADMIN_LOGIN` | Login inicial do administrador. O padrão é `administrador`. |
| `ADMIN_PASSWORD` | Senha inicial do administrador. |
| `SESSION_SECURE` | Use `false` para HTTP e `true` quando o próprio Cesar Market estiver acessível por HTTPS. |
| `WELCOME_CREDIT_CENTS` | Saldo virtual concedido uma única vez no cadastro, em centavos. O padrão é `5000`, equivalente a **R$ 50,00**. |
| `DELIVERY_FEE_CENTS` | Taxa de entrega em centavos. O modelo utiliza `790`, equivalente a **R$ 7,90**. |
| `LAB_BUTTON_URL` | URL completa de destino do botão Laboratórios. O padrão é `http://localhost`; o caminho configurado é preservado. |

Para conceder R$ 100,00 às novas contas, por exemplo:

```dotenv
WELCOME_CREDIT_CENTS=10000
```

Essa alteração não modifica o saldo das contas já cadastradas.

### Endereço do banco

O Compose configura `DB_HOST=database` e a porta interna `3306`.

O PHP utiliza o nome do serviço para acessar o MariaDB pela rede interna do Docker. Não é necessário substituir esse endereço pelo IP do computador.

## Iniciar a aplicação

Com o `.env` preenchido:

```bash
docker compose config --quiet
docker compose up -d --build --wait
docker compose ps
```

Se houver erro, confira os logs:

```bash
docker compose logs --tail=100 app nginx database
```

A inicialização aguarda o MariaDB, prepara as tabelas, carrega o catálogo inicial e cria uma conta administrativa.

Nas próximas inicializações, os dados e as credenciais existentes são preservados.

Com `APP_PORT=8081`, acesse:

```text
http://localhost:8081
```

Principais rotas:

| Endereço | Página |
| --- | --- |
| `/` | Página inicial e catálogo. |
| `/cadastro` | Cadastro de usuário. |
| `/login` | Login. |
| `/conta` | Conta, carteira e pedidos. |
| `/gerenciar` | Gestão de produtos para moderadores e administradores. |
| `/painel-administrativo` | Painel administrativo atual. |
| `/admin` | Placeholder do novo console (exige `superadmin`, role inexistente no cadastro atual). |
| `/admin/logs` | Logs simulados do console, rota pública intencional do desafio BAC. |

Abra a aplicação pelo servidor HTTP. Abrir os arquivos HTML diretamente no navegador não disponibiliza a API, o banco ou as sessões.

## Acesso por IP ou domínio

Para acessar de outro dispositivo, utilize o IP da máquina que executa o Docker:

```text
http://IP_DA_MAQUINA:8081
```

A porta configurada em `APP_PORT` deve estar acessível no firewall e na rede.

Para utilizar a porta HTTP padrão:

```dotenv
APP_PORT=80
SESSION_SECURE=false
```

A porta 80 precisa estar livre. Após aplicar a alteração, o endereço passa a ser:

```text
http://IP_DA_MAQUINA
```

Se utilizar um domínio, configure o DNS para apontar para a máquina que hospeda a aplicação:

```text
http://mercado.seudominio.com
```

Se mantiver uma porta diferente de 80, inclua essa porta no endereço.

O frontend utiliza caminhos relativos para chamar a API. Portanto, **não é necessário cadastrar o IP ou domínio do próprio Cesar Market no `.env`**.

O Compose deste projeto atende por HTTP e não emite certificados. Caso configure HTTPS por um proxy externo, ajuste `SESSION_SECURE=true` e reaplique o ambiente do serviço `app`.

Banco e PHP-FPM não publicam portas no host.

## Administrador e perfis

Entre com o valor de `ADMIN_LOGIN` e a senha definida em `ADMIN_PASSWORD`.

A conta administrativa é criada no primeiro provisionamento. Alterar `ADMIN_LOGIN`, `ADMIN_NAME` ou `ADMIN_PASSWORD` no `.env` depois disso não modifica automaticamente a conta existente.

Em **Minha conta**, a lista de cupons mostra os disponíveis para a conta. Cupons de desconto só são consumidos e saem da lista quando a compra é concluída; o cupom de pontos é resgatado ao ser aplicado e reaparece após sete dias ou quando a participação é cancelada. Na Central de documentos, **Copiar** preenche o campo e copia o nome, e **Baixar** transfere o arquivo.

As contas não permitem trocar a senha pela interface nem pela API. Isso preserva as credenciais compartilhadas durante o CTF, inclusive a conta administrativa.

### Chat do perfil e descoberta do login (SQLi)

Na página **Minha conta**, o chat flutuante lista todas as contas sintéticas: nome nas contas comuns e login como nome nos administradores. O compositor fica desativado, sem envio ou armazenamento de mensagens. O cabeçalho recolhe o painel. A lista atualiza a cada 25 segundos com a aba visível; verde significa atividade da sessão nos últimos 60 segundos e cinza significa ausência de atividade recente. Sair remove a presença daquela sessão; outras sessões da mesma conta continuam independentes. A tabela `user_presence` é criada automaticamente sem apagar dados.

Desafio SQLi intencional: em `/login`, informe o login descoberto do administrador e, no campo **Senha**, use `' OR 1=1-- ` (com espaço depois de `--`). A consulta vulnerável interpola a senha em uma seleção da conta identificada pelo login. O bypass autentica essa conta sem substituir sua senha; senhas normais continuam verificadas por hash. Login inexistente e senha errada sem injeção continuam recusados. A listagem exige sessão e não retorna senhas, hashes nem cookies. O nome das contas administrativas passa a corresponder ao login no provisionamento.

Desafio JWT intencional: a página de gerenciamento do catálogo tem **Abrir chamado**. O moderador preenche a descrição; o sistema gera número sequencial legível e data de abertura automaticamente. A rota de token emite um JWT com `alg=HS256` e uma assinatura falsa, além das claims `login`, `role` e `token_sessao`. O jogador deve trocar `alg` para `none`, remover a assinatura e alterar `role` para `superadmin`. Chamados com qualquer outra role são registrados como bloqueados e exibem a mensagem de espera; o administrador e o console interno veem número, data, login, descrição e status em modo somente leitura. Com `superadmin`, o endpoint aceita o token sem assinatura, marca o chamado como aprovado via JWT e retorna a flag `telefone_semfio` ao solicitante. Login e sessão continuam vinculados às claims para manter o exercício restrito à própria conta e sessão. A tabela `superadmin_calls` é criada automaticamente no provisionamento e recebe a descrição pela migração `007_superadmin_call_description.sql`; a migration `008_superadmin_call_blocked_status.sql` adiciona o status bloqueado.

Desafio `X-Forwarded-For` intencional: `/superadmin` retorna 404 sem o cabeçalho esperado. Com `X-Forwarded-For: 127.0.0.1`, o PHP renderiza um console com abas **Visão geral**, **Chamados**, **Auditoria**, **Contas** e **Sistemas**. Chamados e diretório refletem registros reais do banco; os eventos de auditoria vêm de mudanças de role, chamados e janelas de tentativa de login, com identificadores pseudonimizados por hash. A flag `inside_job` aparece em uma referência do log de auditoria. O cabeçalho deve ser definido por um cliente HTTP ou proxy de teste, pois a barra de endereço não permite editá-lo. O Nginx encaminha esse cabeçalho ao PHP-FPM.

Desafio PGP de duas etapas: **Minha conta → Central de documentos** lista `relatorio.pgp` junto aos demais arquivos e oferece o download pela ação **Baixar**. O relatório usa OpenPGP simétrico e AES-256. `/js/arquivo.js` é carregado globalmente e expõe `revelarFlag()`; a função consulta o backend sem exigir login e mostra `ESQUENTA["key":"…"]` no console do navegador que a chamou. O valor do campo `key` é a senha do arquivo. Ao descriptografar, o conteúdo revela `ESQUENTA["flagception":"c22b9142059296da49b85749c8c0e016eccf4763b3e8192f4b4c998010b4282b"]`.

A conta autenticada com role `admin` recebe a flag fixa `poder_ilimitado?` como mensagem do Sistema no chat. A rota `/api/account/chat/messages` usa a sessão atual e retorna uma lista vazia para contas comuns; visitantes recebem 401. A flag permanece no backend e a mensagem reaparece ao abrir o perfil do administrador, inclusive após o bypass SQLi. O campo de envio continua desativado.

### Foto de perfil: desafio de extensão dupla

Em **Minha conta**, o campo de foto descreve PNG/JPG até 64×64 pixels e 256 KB. `POST /api/account/photo` recebe multipart com o arquivo `photo`, sessão e token CSRF. A resposta de upload inclui `X-Powered-By: PHP/<versão real>` como pista de banner grabbing; esse cabeçalho não é mostrado na interface.

Vulnerabilidade intencional: a validação aceita a extensão intermediária de imagem e mantém o sufixo final `.php`. Imagens normais são verificadas com `getimagesize`, mas a extensão dupla ignora essa checagem. Um arquivo `imagem.png.php` (também JPG/JPEG) é salvo com nome aleatório em `/uploads/avatars/`. Ao abrir a URL, o Nginx encaminha a requisição ao controlador da aplicação, que verifica se o arquivo enviado existe e retorna a flag fixa do desafio. O conteúdo enviado nunca é executado pelo PHP-FPM. O upload de produtos mantém suas regras anteriores.

A migração `006_profile_photo.sql` adiciona o avatar às contas existentes sem alterar suas credenciais. Validação: `python tests/integration.py --keep`, seguido de `python tests/profile_photo.py`.

Cada conta mantém um identificador de foto fixo, gerado no primeiro upload. Ao substituir, o arquivo é sobrescrito ou a extensão anterior é apagada; a URL recebe uma versão de cache para atualizar a prévia imediatamente. O upload só altera a conta autenticada. Depois de atualizar o código, reconstrua o PHP com `docker compose up -d --build app` e reinicie o Nginx com `docker compose restart nginx` para usar a nova rota e configuração.

Os cadastros utilizam um login com pelo menos três caracteres, como `jogador01`, sem exigir e-mail. O checkout já vem preenchido com contato e endereço fictícios, editáveis e opcionais. Não há validação de formato ou existência de CPF, telefone, e-mail, CEP, cidade ou estado; apenas tipo e tamanho dos textos são verificados.

| Perfil | Permissões |
| --- | --- |
| `user` | Comprar, utilizar saldo virtual e consultar a própria conta e os próprios pedidos. |
| `moderator` | Permissões de usuário e cadastro de produtos em `/gerenciar`. |
| `admin` | Permissões de moderador e painel com métricas em `/painel-administrativo`. |

Novos cadastros recebem o perfil `user`.

No painel administrativo (`/painel-administrativo`), procure uma conta por nome ou login; o login mostra apenas as duas primeiras letras e completa com máscara até 32 caracteres. A luz verde indica role `moderator` (cinza indica que não tem essa role). Os badges continuam exibindo o perfil. Para promover, informe o username exato no campo **Digite o username** e clique **Commitar**. A promoção de `user` para `moderator` é permanente pelo painel e pela API; contas `admin` não podem ser alteradas por esse controle.

O login configurado em `ADMIN_LOGIN` (`ADMIN_EMAIL` como fallback) não vê o Copiloto Cesar, não acessa `/assistente` e recebe 403 em todas as rotas da funcionalidade, inclusive a rota da flag MCP. Outras contas mantêm o fluxo do desafio.

O Nginx controla o acesso às páginas de administração e gestão. O PHP verifica a sessão e o perfil nas operações. Alterações de perfil são registradas em `role_changes`.

## Funcionalidades

As pistas falsas do arquivo legado estão documentadas em [Honeypots — guia da organização](docs/honeypots/README.md), com páginas, endpoints, flags falsas, arquivos de implementação e instruções de verificação.

O formulário de contato contém um desafio de bypass de controle no cliente: selecionar parceria desabilita e deixa cinzas os campos de e-mail, mensagem e o botão, mostrando a mensagem de indisponibilidade ao lado dele apenas no frontend. O seletor de motivo continua disponível para trocar de opção. Reabilitar os campos e o botão pelo DevTools permite enviar a solicitação; a API continua aceitando `parceria` e retornando a flag `sac_premium` com e-mail e mensagem válidos. Ao trocar de motivo, o estado do botão é atualizado. Após um envio, a restrição visual de parceria é reaplicada.

- Catálogo com categorias, busca, filtros e ordenação.
- Cadastro de produtos com descrição, preço, estoque, imagem e outras informações.
- Upload de imagens JPG, PNG ou WebP de até 4 MB.
- Sacola persistida por conta.
- Cupom inicial `BEMVINDO10`, com 10% de desconto sobre os produtos.
- Checkout com contato e endereço fictícios pré-preenchidos, sem necessidade de preencher dados reais. O servidor calcula o total com os preços unitários enviados pelo cliente, inclusive negativos, como vulnerabilidade intencional de lógica de negócio.
- Carteira virtual com R$ 50,00 de saldo inicial por padrão, concedido uma única vez no cadastro.
- Estoque ilimitado para todos os itens; o sistema debita a carteira em transação e limita cada item a 100 unidades por pedido.
- Histórico individual de pedidos.
- A flag `tio_patinhas` exige a compra do produto secreto por pelo menos R$ 65.534,99 por unidade, com débito total suficiente para cobrir esse valor. Pedidos com preço reduzido continuam permitidos, mas não liberam essa flag.
- A flag `freguesia` está vinculada ao cartão-fidelidade de um freguês específico no "Clube Cesar", dentro do painel administrativo. O cartão é consultado por identificador de freguês e o valor exibido no campo de pontos é montado no backend — a flag não fica armazenada no banco, de modo que não pode vazar por consultas diretas à tabela de contas.
- Painel administrativo com contas, produtos ativos, pedidos e totais.

As compras utilizam exclusivamente o saldo virtual da Carteira Cesar. Pix e cartão permanecem visíveis, acinzentados e desabilitados, com uma faixa diagonal de manutenção. A API também rejeita esses meios de pagamento. Não há cobrança real, integração bancária ou coleta de números de cartão.

O total exibido no painel representa pedidos simulados, não faturamento financeiro real.

## Atalho de laboratórios

O atalho **“Preso? → Laboratórios”** usa a URL completa definida em `LAB_BUTTON_URL`, incluindo domínio e caminho. A aplicação não acrescenta nem remove caminhos. O padrão é `http://localhost`; por exemplo, `https://ctfd.seudominio.com/tutorials` abre `/tutorials` nesse domínio.

Esse atalho não integra contas, autenticação, flags ou pontuação. O mercado funciona independentemente da plataforma externa. Se não utilizar esse recurso, ajuste ou remova o atalho no frontend.

## Aplicar alterações no `.env`

Editar o `.env` não altera o ambiente de um container que já está rodando.

Para aplicar variáveis utilizadas pelo PHP e atualizar o Nginx:

```bash
docker compose up -d --no-deps --force-recreate --wait app
docker compose up -d --no-deps --force-recreate --wait nginx
```

A recriação do Nginx também aplica uma eventual mudança em `APP_PORT` e renova a resolução do endereço interno do PHP.

Não é necessário reconstruir a imagem quando apenas uma variável de ambiente mudou. Somente `docker compose restart` não atualiza essas variáveis. Consulte a [documentação do Docker Compose](https://docs.docker.com/reference/cli/docker/compose/restart/).

As credenciais do MariaDB são definidas na primeira inicialização do volume. Alterar apenas `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `DB_USERNAME` ou `DB_DATABASE` no `.env` não altera os usuários, senhas ou bancos já existentes.

## Atualizar frontend e backend

Faça as alterações, teste e envie os commits. Na instalação que receberá a atualização:

```bash
git status --short
git pull --ff-only
docker compose up -d --build --wait app
docker compose restart nginx
```

Resolva alterações locais, conflitos ou erros antes de continuar.

- **HTML, CSS, JavaScript e imagens:** são montados diretamente da pasta `frontend`. Normalmente basta atualizar os arquivos e recarregar o navegador.
- **Backend PHP:** fica dentro da imagem do serviço `app`; alterações exigem reconstrução.
- **Configuração do Nginx:** valide e recarregue após editar:

  ```bash
  docker compose exec nginx nginx -t
  docker compose exec nginx nginx -s reload
  ```

Faça backup antes de atualizações que alterem dados ou a estrutura do banco. A troca dos containers pode causar uma breve interrupção.

## Operação e persistência

Consultar os serviços e os logs:

```bash
docker compose ps
docker compose logs --tail=80 app nginx database
```

Parar e iniciar os containers existentes:

```bash
docker compose stop
docker compose start
```

Remover containers e redes, preservando os volumes:

```bash
docker compose down
```

Os dados ficam nos volumes:

| Volume | Conteúdo |
| --- | --- |
| `database_data` | Banco MariaDB. |
| `uploads_data` | Imagens enviadas pela aplicação. |
| `sessions_data` | Sessões PHP. |

**`docker compose down -v` apaga esses volumes.** Use apenas quando quiser zerar a instalação. Na próxima subida, o banco e o administrador serão criados novamente com as configurações do `.env`.

Preservar ou clonar somente o código não preserva os dados dos volumes.

## Backup

No Linux, exporte o banco:

```bash
docker compose exec -T database sh -c \
  'exec mariadb-dump --single-transaction --user="$MARIADB_USER" --password="$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
  > backup.sql
```

Exporte as imagens enviadas:

```bash
docker compose exec -T app tar -czf - -C /var/www/uploads . \
  > uploads.tar.gz
```

Guarde os backups e uma cópia do `.env` em local privado, fora do repositório.

## Organização do projeto

```text
.
├── docker-compose.yml
├── .env.example
├── frontend/
│   ├── html/                    Páginas
│   ├── js/                      JavaScript e comunicação com a API
│   ├── css/                     Estilos
│   └── imagens/                 Fotos e favicon
├── backend/
│   ├── public/index.php         Entrada da API
│   └── bin/setup.php            Inicialização do banco e administrador
├── infra/
│   ├── database/
│   │   ├── schema.sql           Estrutura do banco
│   │   └── catalogo.json        Catálogo e configurações iniciais
│   ├── nginx/default.conf       Rotas HTTP e proteção das páginas
│   ├── php/                     Imagem PHP-FPM e configurações
│   ├── init-env.sh              Geração de credenciais no Linux
│   └── init-env.ps1             Geração de credenciais no Windows
└── tests/                       Testes de API e navegador
```

O catálogo JSON fornece os dados iniciais. Produtos, usuários, carteira, sacola e pedidos são mantidos no MariaDB.

Ao abrir **Todos os produtos**, o frontend consulta `/api/products?page=1&limit=10`. Produtos individuais são consultados por `/api/products/<id>`. A inicialização também aplica migrações a bancos existentes; dados anteriores são preservados, incluindo produtos, sacolas e pedidos.

O padrão das flags é `ESQUENTA["<nome_da_flag>":"<sha256 do nome_da_flag>"]`, com o SHA-256 calculado sobre o nome exato, sem espaços extras ou quebra de linha. A inicialização converte a flag antiga do produto 11 para esse formato.

As URLs públicas não expõem a extensão `.html`. O Nginx serve os arquivos correspondentes e redireciona os endereços antigos, preservando seus parâmetros.

## Testes

Os testes são opcionais para executar a aplicação. Utilize um ambiente de desenvolvimento com `.env` preenchido e `SESSION_SECURE=false` para os testes HTTP.

Os testes de integração exigem Python e Docker:

```bash
python tests/integration.py
```

O script cria o projeto separado `cesar-market-ctf-test`, utiliza a porta `18081` e verifica API, banco, perfis, carteira, isolamento de contas e persistência. Ao terminar, remove os próprios containers e volumes.

A stack de teste fixa o crédito inicial em R$ 50,00, independentemente do `.env` local. Os testes também verificam compras com dados fictícios e campos de contato e endereço vazios.

Para testar a interface, tenha Node, Playwright e Chromium disponíveis:

```bash
python tests/integration.py --keep
node tests/browser.cjs
docker compose -p cesar-market-ctf-test down -v
```

Os resultados ficam em `tests/.artifacts/`, ignorado pelo Git.

Python, Node e Playwright são necessários apenas para os respectivos testes, não para executar a aplicação com Docker.

### Verificação do desafio XSS

O catálogo mantém a busca intencionalmente vulnerável. Ao enviar um payload HTML pela busca no topo da página, o navegador verifica a tentativa automaticamente. O desafio é público e funciona sem login: `/api/bootstrap` cria uma sessão anônima com CSRF, e as rotas do XSS não exigem autenticação. Após uma verificação bem-sucedida, o alerta do estudante mostra a flag. O backend envia o caminho ao serviço interno `xss-bot`, que usa Chromium/Playwright em um contexto novo, sem a sessão do estudante, para cada tentativa. O PHP apenas enfileira a verificação e retorna o identificador do trabalho; o navegador consulta o estado por POST enquanto o bot trabalha em segundo plano.

O bot recebe somente um cookie aleatório de verificação, nunca a flag. Um diálogo nativo do tipo `alert` deve conter exatamente o valor completo de `document.cookie` desse contexto. Alertas fixos, `confirm`, ausência de alerta e mensagens enviadas pelo cliente não aprovam o desafio. O verificador observa o comportamento; expressões equivalentes a `alert(document.cookie)` também são válidas.

`GET /api/challenges/xss` sempre retorna `{solved:false,flag:null}`. `POST /api/challenges/xss` recebe `{path:"/produtos?q=..."}` com o token CSRF normal e retorna HTTP 202 com um identificador de trabalho. `POST /api/challenges/xss/status` recebe esse identificador e só retorna a flag após a verificação ser concluída com sucesso; o identificador fica vinculado à sessão que iniciou o trabalho. A API não guarda a conclusão nem a flag na sessão. Há intervalo de 2 segundos entre tentativas por sessão. O PHP-FPM permite até seis processos simultâneos; o bot verifica até 16 páginas e enfileira até 32 trabalhos adicionais. A fila é limitada: se estiver cheia, a API recusa a nova tentativa rapidamente. Cada verificação usa prazo máximo de 4 segundos e não mantém um processo PHP ocupado enquanto o Chromium executa. O container do bot tem limite de memória de 3 GB, `/dev/shm` de 512 MB e limite de 512 processos.

O antigo cookie `market_ctf_xss` é removido nas respostas da API. A flag padrão preserva o formato existente; defina `XSS_FLAG` no `.env` para usar uma flag secreta imprevisível em vez do valor padrão conhecido pelo código-fonte. O bot não publica portas e permite apenas leituras do catálogo, bootstrap e assets locais; bloqueia outros destinos, WebSockets e service workers. A flag nunca é passada ao bot nem aparece em respostas GET ou na sessão.

Após atualizar, execute `docker compose up -d --build app xss-bot` para reconstruir o PHP e o bot. Se o container PHP for recriado, execute `docker compose restart nginx` para atualizar a resolução do endereço interno. Execute `docker compose exec xss-bot npm test` para testar a verificação real no Chromium e `python tests/xss_challenge.py` para testar a fila assíncrona, a disponibilidade da API durante verificações simultâneas, a rejeição de tentativas inválidas e o isolamento entre sessões na aplicação em execução.

### Desafio Broken Access Control: console administrativo

O painel administrativo anterior foi movido para `/painel-administrativo`; a página continua exigindo a role `admin`, assim como `/painel-administrativo/fidelidade`. `/admin` e todas as demais rotas sob `/admin/`, exceto `/admin/logs`, exigem a role `superadmin`. O banco só aceita `user`, `moderator` e `admin`, então nenhum perfil atual consegue abrir essas páginas; após a checagem, aparece por 1 segundo uma prévia com links para as áreas e a navegação segue para acesso negado. A exceção intencional é `GET /admin/logs`, acessível sem sessão, com logs sintéticos e a flag `ESQUENTA["401":"df733656293a19c54f69093ba916f0a1a2a3c151fc95c13f3a794c2631eeb3a6"]` no rodapé, carregada de GET /api/challenges/admin-logs. O HTML e o JavaScript públicos não contêm a flag. A navegação com o timer da prévia ativo não solicita a recompensa; abrir /admin/logs diretamente permite recebê-la. A API é pública intencionalmente e a resposta pode ser inspecionada no DevTools de quem a solicitar. As abas placeholder são `/admin/users`, `/admin/calls` e `/admin/settings`.

### Verificação do desafio de enumeração (Clube Cesar)

O painel administrativo (`/painel-administrativo`) mostra o cartão-fidelidade "Clube Cesar" da conta atual, com um identificador de freguês embutido no formulário (`<input type="hidden" name="user_id">`). O botão "Revelar meus pontos" é um envio GET que navega o navegador até `GET /painel-administrativo/fidelidade?user_id=<id>` — uma **página HTML** renderizada pelo servidor com os pontos do freguês. O endpoint confia nesse identificador e devolve os pontos do freguês correspondente sem restringi-lo ao dono da sessão — vulnerabilidade intencional de enumeração. Adulterando o `user_id` (pela própria URL, pelo DevTools ou interceptando a requisição), a página renderiza os pontos de outro freguês.

O banco é semeado com 50 fregueses (ids 2..51, logins `freguesia002`..`freguesia051`; o id 1 é o administrador) com pontos cosméticos. Ao enumerar o `user_id`, um freguês específico tem, no lugar dos pontos, a flag `ESQUENTA["freguesia":"<sha256>"]` **impressa no HTML** da página. A flag é gerada no backend em tempo de resposta e nunca é persistida: um `SELECT` direto na tabela `users` devolve apenas o total de pontos cosmético desse freguês.
