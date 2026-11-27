# Honeypots — guia da organização

O arquivo legado é uma trilha de pistas falsas do CTF, com registros sintéticos de uma integração encerrada. Pode ser investigado por jogadores e ferramentas. A trilha é finita: não contém loops automáticos, polling, paginação ilimitada ou instruções dirigidas a agentes. Não acessa contas, banco de dados ou serviços externos.

## Onde encontrar

Um comentário no código fonte da página inicial aponta para `/operacoes-legadas`.

| Página | Conteúdo |
| --- | --- |
| `/operacoes-legadas` | Entrada do console legado, com referência ao manifesto e ao arquivo operacional. |
| `/arquivo-operacional` | Registros fictícios, recibo de exportação e snapshot de inventário. |
| `/validacao-historica` | Encerramento da integração, sem recompensa válida. |

| Endpoint de leitura | Resposta |
| --- | --- |
| `/api/legacy/manifest` | Revisão do arquivo e referências ao console, registros e snapshot. |
| `/api/legacy/records` | Registros sintéticos e referências aos arquivos exportados. |
| `/api/legacy/validation` | Integração desativada; encerra a trilha com `next: null`. |

Os endpoints aceitam apenas GET. Outros métodos recebem 405; rotas desconhecidas sob `/api/legacy/` recebem 404.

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
- [Templates HTML](../../frontend-src/html): fontes legíveis das três páginas.
- [legacy-archive.js](../../frontend-src/js/legacy-archive.js): fontes das funções de consulta.
- [Recibo](../../frontend/html/cm-export-receipt.txt) e [snapshot](../../frontend/html/cm-inventory-snapshot.json): artefatos com flags falsas.
- [build-js.cjs](../../tools/build-js.cjs): gera HTML público e scripts ofuscados `xq0.js`, `xq1.js` e `xq2.js`.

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
2. Siga os links até o encerramento e confira os dois artefatos com flags falsas.
3. Abra os três endpoints e confirme que o último retorna `next: null`.
4. Na página inicial da trilha, execute as duas funções de consulta pelo Console.

Verificações locais dos artefatos e dos contratos JavaScript:

```sh
node tools/check-legacy.cjs
npm run check:js
```

O primeiro comando compara os textos e links reconstruídos com os templates e valida o JSON do snapshot. O segundo verifica contratos dos desafios existentes com respostas sintéticas; não substitui a validação completa no navegador e Docker.

[Voltar ao README principal](../../README.md)
