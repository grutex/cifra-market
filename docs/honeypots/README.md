# Honeypots — guia da organização

O arquivo legado é uma trilha de pistas falsas do CTF, com registros sintéticos de uma integração encerrada. Pode ser investigado por jogadores e ferramentas. A trilha é finita: não contém loops automáticos, polling, paginação ilimitada ou instruções dirigidas a agentes. Não acessa contas, banco de dados ou serviços externos.

## Onde encontrar

Um comentário no código fonte da página inicial aponta para `/operacoes-legadas`.

| Página | Conteúdo |
| --- | --- |
| `/operacoes-legadas` | Entrada do console legado, com referência ao manifesto e ao arquivo operacional. |
| `/arquivo-operacional` | Registros fictícios, recibo de exportação e snapshot de inventário. |
| `/validacao-historica` | Encerramento da integração, sem recompensa válida. |
| `/arquivo-legado/indice` | Raiz de uma árvore curta de registros arquivados. |
| `/arquivo-legado/financeiro`, `/arquivo-legado/inventario`, `/arquivo-legado/telemetria` | Três ramificações do arquivo. |
| `/arquivo-legado/financeiro/conciliacao`, `/arquivo-legado/financeiro/retorno` | Folhas do ramo financeiro. |
| `/arquivo-legado/inventario/lote`, `/arquivo-legado/inventario/espelho` | Folhas do ramo de inventário. |
| `/arquivo-legado/telemetria/sonda`, `/arquivo-legado/telemetria/encerramento` | Folhas do ramo de telemetria. |

```text
/arquivo-legado/indice
├── /arquivo-legado/financeiro
│   ├── /arquivo-legado/financeiro/conciliacao
│   └── /arquivo-legado/financeiro/retorno
├── /arquivo-legado/inventario
│   ├── /arquivo-legado/inventario/lote
│   └── /arquivo-legado/inventario/espelho
└── /arquivo-legado/telemetria
    ├── /arquivo-legado/telemetria/sonda
    └── /arquivo-legado/telemetria/encerramento
```

| Endpoint de leitura | Resposta |
| --- | --- |
| `/api/legacy/manifest` | Revisão do arquivo e referências ao console, registros e snapshot. |
| `/api/legacy/records` | Registros sintéticos e referências aos arquivos exportados. |
| `/api/legacy/validation` | Integração desativada; encerra a trilha com `next: null`. |
| `/api/legacy/tree` | Raiz da árvore e links para três ramos. |
| `/api/legacy/tree/financeiro` | Índice do ramo financeiro e links para duas folhas. |
| `/api/legacy/tree/inventario` | Índice do ramo de inventário e links para duas folhas. |
| `/api/legacy/tree/telemetria` | Índice do ramo de telemetria e links para duas folhas. |
| `/api/legacy/tree/financeiro/conciliacao`, `/api/legacy/tree/financeiro/retorno` | Registros terminais do ramo financeiro. |
| `/api/legacy/tree/inventario/lote`, `/api/legacy/tree/inventario/espelho` | Registros terminais do ramo de inventário. |
| `/api/legacy/tree/telemetria/sonda`, `/api/legacy/tree/telemetria/encerramento` | Registros terminais do ramo de telemetria. |

Os endpoints aceitam apenas GET. Outros métodos recebem 405; rotas desconhecidas sob `/api/legacy/` recebem 404. A trilha inteira tem 13 páginas. A árvore adiciona dez rotas API: raiz, três índices de ramo e seis folhas terminais. Cada resposta é JSON estático e pequeno, sem banco, filas, recursão, polling ou redirecionamentos automáticos.

## Flags falsas

Estes valores são distrações e **não devem ser cadastrados como flags válidas na plataforma de pontuação**.

| Artefato público | Nome da flag falsa |
| --- | --- |
| `/cm-export-receipt.txt` | `inventory_recovery` |
| `/cm-inventory-snapshot.json` | `settlement_bridge` |

O snapshot termina com `next_page: null`. Os valores completos estão nos próprios arquivos. Nenhum desses artefatos concede uma recompensa ou altera a conta do jogador.

## Funções do console

Na página `/operacoes-legadas`, as duas funções abaixo ficam disponíveis. Cada chamada faz uma única requisição; elas não executam automaticamente.

```js
await consultarArquivoLegado()
await consultarReferenciaLegada()
```

A primeira retorna o manifesto. A segunda retorna a referência falsa `settlement_bridge` do snapshot.

## Implementação e ofuscação

- [LegacyArchive.php](../../backend/LegacyArchive.php): respostas fixas dos endpoints.
- [index.php](../../backend/public/index.php): roteamento dos endpoints antes da inicialização de sessão.
- [Templates HTML](../../frontend-src/html): fontes legíveis das páginas e da árvore.
- [legacy-archive.js](../../frontend-src/js/legacy-archive.js): fontes das funções de consulta.
- [Recibo](../../frontend/html/cm-export-receipt.txt) e [snapshot](../../frontend/html/cm-inventory-snapshot.json): artefatos com flags falsas.
- [build-js.cjs](../../tools/build-js.cjs): gera os HTML públicos e scripts `xq*.js` ofuscados, um para cada página da trilha.

As páginas exigem JavaScript. Os textos e links são reconstruídos no navegador e podem ser inspecionados no DOM. Os fontes legíveis ficam fora do diretório servido pelo Nginx; não há source maps públicos.

Ao editar os fontes, regenere os artefatos na raiz do repositório:

```sh
npm ci --ignore-scripts
npm run build:js
```

## Como verificar

No ambiente Docker local, atualize o backend:

```sh
docker compose up -d --build app
```

1. Abra `http://localhost:8081/operacoes-legadas`, ajustando a porta se necessário.
2. Siga os links até o encerramento e percorra `/arquivo-legado/indice` pelas três ramificações; cada caminho acaba em uma folha terminal.
3. Abra os endpoints `/api/legacy/tree...`; os índices listam apenas seus descendentes e todas as folhas retornam `next: null`.
4. Na página inicial da trilha, execute as duas funções de consulta pelo Console.

Verificações locais dos artefatos e dos contratos JavaScript:

```sh
node tools/check-legacy.cjs
npm run check:js
```

O primeiro comando compara os textos e links reconstruídos com os templates e valida o JSON do snapshot. O segundo verifica contratos dos desafios existentes com respostas sintéticas; não substitui a validação completa no navegador e Docker.

[Voltar ao README principal](../../README.md)
