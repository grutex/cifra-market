# Desafio CTF — corrida promocional (Clube Cesar)

**Classificação sugerida:** média. **Ambiente:** Cesar Market intencionalmente vulnerável, executado na stack Docker isolada do CTF. **Branch de desenvolvimento:** `pedro-race-condition`.

## Contexto e regras de negócio

O mercado mantém um programa de fidelidade. O código `CLUBECESAR`, digitado no resumo do pedido, rende **100 pontos a cada sete dias por conta**. O intervalo é contado a partir de cada resgate: após sete dias, um novo resgate é permitido. Os pontos obtidos permanecem acumulados entre os períodos. Com **200 pontos da campanha**, o cliente pode desbloquear uma recompensa especial em **Minha conta → Clube Cesar**.

Os pontos **não** são os mesmos do saldo da carteira (`wallet_cents`), nem o desconto de `BEMVINDO10`. O sistema mantém `loyalty_points` do usuário, mas a elegibilidade da recompensa depende apenas dos créditos registrados para `CLUBECESAR` em `coupon_redemptions` (`campaign_points`). Isso impede que pontos sintéticos de outra flag ou o saldo da carteira liberem esta recompensa.

> **Atenção à duração do evento:** após sete dias, um jogador pode legitimamente obter um segundo resgate e chegar à recompensa sem explorar a corrida. Esta configuração foi pensada para um evento com duração **inferior a sete dias**. Para eventos mais longos, os organizadores precisam ajustar a duração da campanha ou a regra de premiação antes do início do CTF. Não apresentar esse atalho como uma resolução de segurança.

## Falha intencional e alcance

A verificação de quantos resgates ocorreram nos **últimos sete dias** é feita **fora da transação** que soma os pontos e registra um resgate. Dessa forma, requisições concorrentes podem observar o mesmo contador ainda dentro do limite (TOCTOU) e registrar múltiplos créditos no mesmo período. O `UPDATE` incremental do saldo e o `INSERT` do histórico ocorrem na transação, garantindo que os créditos aceitos sejam persistidos. Não há um detector artificial de ataque; o prêmio é liberado exclusivamente quando os pontos registrados alcançam a meta.

O bloqueio da sessão PHP é liberado após autenticação/CSRF antes da aplicação do cupom para permitir concorrência entre requisições da mesma conta. A vulnerabilidade está limitada ao resgate do cupom de pontos: checkout, carteira e cupons comuns não devem ser alterados por este desafio.

Um cancelamento legítimo (`DELETE /api/club/redemption`) estorna **todos** os pontos acumulados com essa campanha e apaga o respectivo histórico, permitindo nova participação. Isso viabiliza novas tentativas sem criar contas. Não existe ganho de pontos por cancelar e resgatar sequencialmente.

## Pistas e experiência do jogador

- A página **Minha conta** anuncia os 100 pontos por período e a recompensa de 200 pontos.
- Um registro em **Administração → Avisos da equipe técnica** menciona divergências ocasionais nos créditos e a dificuldade de reproduzir o relato. A pista **não** descreve condição de corrida, paralelismo, TOCTOU ou quantas requisições enviar.
- O painel administrativo é uma **pista opcional**: a exploração da promoção não exige privilégios administrativos, mas a descoberta dessa pista pode depender de outro desafio.
- Quando uma tentativa registra apenas um resgate, o jogador pode cancelar a participação, recuperar o estado inicial e investigar novamente. A falha é intermitente; execução correta não garante sucesso na primeira rodada.

## Validação local

Requisitos: Docker Compose funcional e `http://localhost:8081` disponível.

```bash
docker compose up -d --build --wait
python3 tests/integration.py
python3 tests/coupon_race_pilot.py --parallel 6 --trials 10
```

A integração verifica o resgate sequencial, o bloqueio no mesmo período, a renovação após sete dias (simulando a passagem do tempo **somente no banco descartável de testes**), o estorno, permissões, isolamento por conta e a recompensa. O teste concorrente utiliza contas de teste e pode não reproduzir a falha em uma execução curta.

Para verificação manual com Burp Repeater **somente na aplicação local**:

1. Usar uma conta de teste autenticada e resgate zerado.
2. Interceptar o `POST /api/cart/coupon` de `CLUBECESAR` e encaminhar a cópia ao Repeater; descartar o envio original antes de desligar a interceptação.
3. Enviar um grupo de requisições equivalentes em paralelo. Quando apenas uma for aceita, cancelar a participação e reutilizar o grupo enquanto sessão e CSRF estiverem válidos.
4. Confirmar, em **Minha conta**, o registro de 200 pontos da campanha e a apresentação da recompensa. **Não** alterar o banco para demonstrar o caminho do jogador.

Observado na validação inicial: seis requisições por rodada, com sucesso ocasional (dois resgates aceitos, 200 pontos). A frequência varia com agendamento e infraestrutura, portanto não deve ser anunciada como taxa fixa.

## Organização e flag

A flag tem nome `corrida_promocional`, é gerada **uma única vez por banco** na inicialização (`backend/bin/setup.php`), persiste em `app_settings` e só é retornada no `POST /api/club/reward` a uma conta que já possua 200 pontos da campanha. Contas inelegíveis recebem 403. A solicitação do prêmio **não** debita os pontos; cancelar a participação revoga o acesso.

Para cadastrar a flag no CTFd, **somente na stack definitiva do evento**, recuperar o valor diretamente do banco por meio do container `app`:

```bash
docker compose exec -T app php -r 'require "/var/www/backend/bootstrap.php"; echo Market\Database::query("SELECT setting_value FROM app_settings WHERE setting_key=?", ["club_race_flag"])->fetchColumn(), PHP_EOL;'
```

Não divulgar o valor no Git, no README público ou nos testes. Não executar `docker compose down -v` na stack definitiva: isso removeria o banco e criaria outra flag na próxima inicialização.

## Integração com a equipe

Antes da entrega, atualizar `origin/main` e integrar a branch **sem commitar na `main`**, resolver eventuais conflitos e executar novamente os testes. Alterações importantes para conferir após a integração: rotas do carrinho, sessão/CSRF, migrações de `coupons` e `coupon_redemptions`, interface administrativa e suíte de integração. A equipe deve revisar os artefatos antes do merge.
