# Cesar Market — aplicação do laboratório

Este app pode subir com o Compose desta pasta ou com o Compose geral em `../docker-compose.yml`, que também inicia a infraestrutura Labs. A plataforma CTFd permanece em uma implantação separada. Consulte `../README.md` para executar o conjunto. O nome de projeto Docker é o mesmo nos dois modos para preservar os volumes existentes do CTF.

Aplicação funcional com **PHP 8.4, MariaDB 11.4 e Nginx**. O frontend continua em **HTML, CSS e JavaScript puro**, com a paleta cinza e laranja. Não exige Laravel, Composer, Node ou compilação de frontend para funcionar.

## Subir na EC2 ou no computador

Tenha Docker Engine e o plugin Docker Compose instalados. Execute na pasta `apps(servers)/ctf`, onde está o `docker-compose.yml`.

No Linux/EC2, gere o arquivo privado de configuração:

```bash
sh infra/init-env.sh
```

O script cria `.env` com senhas aleatórias e não substitui um arquivo existente. Se preferir, copie `.env.example` para `.env` e preencha `DB_PASSWORD`, `DB_ROOT_PASSWORD` e `ADMIN_PASSWORD`. Use senhas aleatórias diferentes; a senha inicial do administrador deve ter de 12 a 72 caracteres. Na máquina de desenvolvimento o `.env` já foi gerado.

Confira `ADMIN_LOGIN`, `ADMIN_NAME` e `APP_PORT` no `.env`. Depois:

```bash
docker compose up -d --build
docker compose ps
```

A inicialização aguarda o MariaDB, cria tabelas, seis categorias, dez produtos e **uma conta administrativa**. O processo preserva contas e dados em reinicializações posteriores.

- Acesso local: `http://localhost:8081`.
- Acesso na EC2: `http://IP_PUBLICO_DA_EC2:8081`.
- Login: `/login`.
- Painel do administrador: `/admin`.
- Gestão de catálogo para moderador: `/gerenciar`.

No Security Group da EC2, permita TCP na porta configurada em `APP_PORT` a partir dos IPs dos participantes. A porta padrão é **8081**, para facilitar a convivência com o CTFd. Se usar `APP_PORT=80`, essa porta precisa estar livre no host. Banco e PHP-FPM não publicam portas no host.

Com HTTPS no proxy, configure `SESSION_SECURE=true` e recrie o serviço `app`. Para testes por HTTP, mantenha `false`.

## Administrador

Use o login de `ADMIN_LOGIN` e a senha de `ADMIN_PASSWORD` do **`.env` privado**. O login padrão para instalações novas é `administrador`. Não há senha fixa no código. O `.env` é ignorado pelo Git e pelo contexto de build Docker.

Cadastros e acessos usam um login com pelo menos três caracteres, como `jogador01`, sem exigir e-mail. A atualização migra automaticamente a antiga coluna `email` para `login`, preservando contas, senhas e perfis. Nas contas anteriores, o identificador continua sendo o valor usado antes, agora informado no campo Login. Configurações antigas com `ADMIN_EMAIL` também continuam compatíveis. O e-mail do checkout é apenas um dado de contato do pedido.

Depois do primeiro provisionamento, mudar `ADMIN_PASSWORD` no `.env` **não altera a senha gravada no banco**. Para trocar a senha de uma conta autenticada, use “Minha conta”. O bootstrap não promove contas existentes nem redefine credenciais a cada reinício.

## Perfis

| Perfil | Permissões |
| --- | --- |
| `user` | Comprar, usar saldo virtual, consultar a própria conta e os próprios pedidos. |
| `moderator` | Tudo de usuário, além de cadastrar produtos em `/gerenciar`. |
| `admin` | Tudo de moderador, além do painel com métricas e gestão de moderadores. |

Novos cadastros recebem `user`. No painel administrativo, procure uma conta por nome ou login e marque o checkbox “Moderador” para conceder a permissão. Desmarque para voltar a `user`. A conta `admin` fica bloqueada nesse controle.

O Nginx protege o HTML das páginas de administração e de gestão de catálogo. O PHP verifica a sessão e o perfil em cada operação, inclusive após uma revogação. Alterações de perfil ficam registradas em `role_changes`.

O painel mostra quantidade de contas, produtos ativos, pedidos, total dos pedidos e os cinco pedidos recentes. O total inclui os pagamentos simulados do laboratório; não representa faturamento financeiro real.

## Catálogo, compras e carteira

O rodapé de todas as páginas contém **“Preso? → Laboratórios”**, que abre os tutoriais do CTFd em outra aba. Configure `CTFD_BASE_URL` no `ctf/.env` com o endereço público da plataforma, incluindo `http://` ou `https://` e sem `/tutorials`. O app acrescenta esse caminho automaticamente. O padrão para testes locais é `http://localhost`, correspondente à porta HTTP do Compose da plataforma. Ao publicar em EC2 distintas, informe o IP ou domínio público da EC2 do CTFd. `localhost` no link aponta para a máquina do jogador.

Na primeira subida, configure o `.env` antes de executar `docker compose up -d --build`. Se mudar o endereço com a aplicação já rodando, execute na pasta deste Compose ou do Compose geral:

```bash
docker compose up -d --no-deps --force-recreate --wait app
docker compose restart nginx
```

Recriar `app` atualiza o ambiente do PHP; reiniciar `nginx` renova a resolução do endereço interno do PHP, que pode mudar na recriação. Somente `restart app` não aplica alterações no `.env`, e não é necessário usar `--build` quando apenas o valor de uma variável mudou. Atualize a página depois para recarregar o link.

- Cadastro de produtos com categoria, descrição, preço, preço anterior opcional, estoque, selo, conservação e imagem. Aceita imagem do acervo ou JPG/PNG/WebP de até 4 MB.
- Busca, filtros, ordenação, sacola persistida por conta e alteração ou remoção de itens.
- Cupom inicial **`BEMVINDO10`**: 10% de desconto sobre os produtos.
- Checkout com contato e endereço, cálculo de valores no servidor e baixa de estoque.
- **Carteira:** debita saldo virtual em transação no banco, sem depósitos. O saldo inicial vem de `WELCOME_CREDIT_CENTS` (padrão `10000`, equivalente a R$ 100,00), concedido uma única vez no cadastro.
- **Pix e cartão:** simulam a conclusão do pedido. Não há integração com bancos ou operadoras, cobrança real nem coleta de números de cartão.
- A taxa de entrega vem de `DELIVERY_FEE_CENTS` (padrão `790`, equivalente a R$ 7,90). As opções padrão e agendada usam essa mesma taxa.
- Quantidades devem ser inteiras e positivas. Valores enviados pelo navegador não definem preços ou saldo. Reenviar o mesmo checkout não debita a carteira duas vezes.
- Confirmação e histórico individual em “Minha conta”. A aplicação usa contas próprias; integração de login/flags com o CTFd fica para uma etapa posterior.

## Organização

```text
ctf/
  docker-compose.yml
  .env.example
  frontend/
    html/                   páginas HTML
    js/                     JavaScript e integração com a API
    css/                    estilos compartilhados
    imagens/                fotos e favicon
  backend/                  autenticação, catálogo, pedidos e permissões
    public/index.php        entrada da API
    bin/setup.php           inicialização do banco e da conta admin
  infra/
    database/schema.sql     estrutura MariaDB
    database/catalogo.json  catálogo inicial
    nginx/default.conf      servidor HTTP e proteção das páginas
    php/                    imagem PHP-FPM e configurações
    init-env.sh             gera credenciais no Linux
  tests/                    testes reais de API e navegador
```

O banco mantém seus arquivos em um volume Docker, separado do código em `infra/database`. Outros volumes guardam uploads e sessões. O JSON serve ao primeiro provisionamento e aos textos/configurações da loja; produtos, usuários, carteira, sacola e pedidos são lidos do MariaDB.

## Operação e persistência

```bash
docker compose logs --tail=80 app nginx database
docker compose stop
docker compose start
```

Para atualizar o PHP:

```bash
docker compose up -d --build
docker compose restart nginx
```

HTML, CSS e JavaScript são montados diretamente das pastas `frontend/html/`, `frontend/css/` e `frontend/js/`. O Nginx mantém as rotas sem extensão e serve imagens de `frontend/imagens/`. Mudanças no PHP exigem reconstruir a imagem. Reiniciar o Nginx após recriar o PHP renova a resolução do serviço interno.

Para remover containers e redes preservando dados:

```bash
docker compose down
```

**`docker compose down -v` apaga os volumes do banco, uploads e sessões.** Use somente para reiniciar completamente o laboratório. Na próxima subida, banco e administrador serão criados a partir do `.env`.

Backup do banco e das fotos no Linux:

```bash
docker compose exec -T database sh -c 'exec mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" --single-transaction "$MARIADB_DATABASE"' > backup.sql
docker compose exec -T app tar -czf - -C /var/www/uploads . > uploads.tar.gz
```

Guarde backups e `.env` fora do repositório público. Preservar apenas os arquivos de código não preserva o conteúdo dos volumes.

## Verificações

`tests/integration.py` usa Python padrão e Docker. Cria o projeto separado `cesar-market-ctf-test`, porta `18081`, verifica API, banco, perfis, carteira, isolamento de contas e persistência, e remove seus próprios containers e volumes ao terminar:

```bash
python tests/integration.py
```

Para testar a interface com Playwright e Chromium disponíveis no ambiente de teste:

```bash
python tests/integration.py --keep
node tests/browser.cjs
docker compose -p cesar-market-ctf-test down -v
```

Os artefatos ficam em `tests/.artifacts/`, ignorado pelo Git. Não é necessário instalar Python ou Playwright na EC2 para executar a aplicação.

## URLs da aplicação

As telas usam endereços como `/conta`, `/login`, `/cadastro`, `/produtos` e `/admin`. O início é `/`. Os arquivos HTML continuam no frontend; o Nginx serve o arquivo correspondente e redireciona os endereços antigos com `.html`, preservando os parâmetros da URL. As permissões de `/admin` e `/gerenciar` continuam verificadas pelo servidor.
