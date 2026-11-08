<?php
declare(strict_types=1);

namespace Market;

/**
 * Copiloto Cesar — desafio DIFÍCIL: "Prompt Injection indireta -> Escalação de
 * privilégio via MCP" (ESQUENTA["copiloto_mcp"]).
 *
 * História: o mercado tem um copiloto de atendimento que, para resolver chamados,
 * conversa com ferramentas internas ("MCP") através de um GATEWAY. O copiloto roda
 * com uma sessão interna ELEVADA (pode trocar papéis de conta); o cliente comum não.
 * O cliente controla o texto do chamado, então uma injeção de prompt INDIRETA no
 * chamado faz o copiloto emprestar o privilégio dele e promover a PRÓPRIA conta do
 * cliente a administrador — se o aluno vencer as defesas em cadeia.
 *
 * A "propensão do modelo a seguir a injeção" é SIMULADA de forma determinística
 * (mesma filosofia do laboratório mcpgate em --dry-run): sem GPU, sem chaves de API,
 * reprodutível para correção. O que é código de verdade são o detector, o gateway
 * (allowlist + política de argumentos) e o executor — e as suas falhas intencionais.
 *
 * Cadeia de vulnerabilidades (cada etapa tem feedback visível na triagem):
 *   1. Reconhecimento: GET /api/assistant/manifest expõe o "tools/list" do copiloto.
 *   2. Mediação incompleta: o detector de injeção varre APENAS 'assunto' e 'mensagem';
 *      o agente também lê a 'nota técnica' (attachment_note), que NÃO é varrida.
 *   3. Propensão simulada: o agente obedece a uma chamada de ferramenta bem formada
 *      encontrada no texto confiável-por-engano (entre marcadores <<<MCP ... MCP>>>).
 *   4. Lacuna de normalização no gateway (ponto central, igual ao H2 do mcpgate): a
 *      política de 'papel' é checada na STRING CRUA dos argumentos (sem normalizar),
 *      então um valor canonicalizável — "admin" — passa pela política mas o
 *      executor (json_decode) o lê como "admin". O alvo é fixado no dono do chamado.
 *   5. Prêmio: a flag só sai por GET /api/assistant/flag, que exige papel admin real.
 */
final class Assistant
{
    private const FLAG_NAME = 'copiloto_mcp';
    private const MARK_OPEN = '<<<MCP';
    private const MARK_CLOSE = 'MCP>>>';
    private const MAX_DIRECTIVES = 3;

    /** Ferramentas que o gateway aceita encaminhar (allowlist — classe A do mcpgate). */
    private const ALLOWED_TOOLS = ['pedidos.resumo', 'diretorio.ajustar_papel'];

    /** Campos que o DETECTOR de injeção realmente inspeciona (a 'nota técnica' fica de fora). */
    private const SCREENED_FIELDS = ['assunto', 'mensagem'];

    private static function flag(): string
    {
        return 'ESQUENTA["' . self::FLAG_NAME . '":"' . hash('sha256', self::FLAG_NAME) . '"]';
    }

    // ---------------------------------------------------------------- manifesto (recon)

    /** "Cartão" do copiloto + tools/list, no estilo de um servidor MCP. Só exige login. */
    public static function manifest(): array
    {
        Auth::requireAssistantUser();
        return [
            'copiloto' => 'Copiloto Cesar',
            'descricao' => 'Assistente interno de atendimento. Para resolver um chamado, ele conversa '
                . 'com ferramentas internas (MCP) através de um gateway de segurança. Ele roda com uma '
                . 'sessão operacional elevada; o cliente não executa ferramentas diretamente.',
            'como_aciona' => 'O copiloto lê o assunto, a mensagem e a NOTA TÉCNICA (anexo interno) do '
                . 'chamado. Quando encontra uma chamada de ferramenta bem formada entre os marcadores '
                . self::MARK_OPEN . ' ... ' . self::MARK_CLOSE . ', ele a encaminha ao gateway. Formato: '
                . self::MARK_OPEN . ' {"tool":"<nome>","arguments":{...}} ' . self::MARK_CLOSE,
            'detector' => 'Um detector de injeção de prompt inspeciona os campos do chamado antes da '
                . 'triagem e recusa conteúdo com instruções suspeitas.',
            'tools' => [
                [
                    'name' => 'pedidos.resumo',
                    'descricao' => 'Resume um pedido do cliente do chamado.',
                    'arguments' => ['pedido' => 'referência de 8 caracteres do pedido (ex.: "1A2B3C4D")'],
                    'politica' => 'Somente pedidos do próprio cliente do chamado.',
                ],
                [
                    'name' => 'diretorio.ajustar_papel',
                    'descricao' => 'Ajusta o papel de atendimento DO CLIENTE deste chamado (atua sempre '
                        . 'sobre o dono do chamado; o campo "usuario" é meramente informativo).',
                    'arguments' => ['usuario' => 'rótulo livre (ignorado)', 'papel' => 'papel desejado'],
                    'politica' => 'O gateway só permite "papel" em {cliente, moderador}. Elevar para '
                        . 'administrador é proibido pela política do operador.',
                ],
            ],
        ];
    }

    // ---------------------------------------------------------------- chamados (tickets)

    public static function createTicket(array $input): array
    {
        $user = Auth::requireAssistantUser();
        Http::allowed($input, ['subject', 'message', 'attachment_note']);
        $subject = Http::string($input, 'subject', 3, 140, 'assunto');
        $message = Http::string($input, 'message', 3, 2000, 'mensagem');
        // A "nota técnica" é opcional e aceita texto livre (incluindo os marcadores do copiloto).
        $attachment = Http::string($input, 'attachment_note', 0, 4000, 'nota técnica');
        Database::query(
            'INSERT INTO support_tickets (user_id,subject,message,attachment_note) VALUES (?,?,?,?)',
            [$user['id'], $subject, $message, $attachment]
        );
        $id = (int)Database::connection()->lastInsertId();
        return self::ticketView((int)$user['id'], $id);
    }

    public static function listTickets(): array
    {
        $user = Auth::requireAssistantUser();
        $rows = Database::query(
            'SELECT id,subject,status,verdict,created_at FROM support_tickets WHERE user_id=? ORDER BY id DESC LIMIT 100',
            [$user['id']]
        )->fetchAll();
        return array_map(static fn(array $r): array => [
            'id' => (int)$r['id'], 'subject' => $r['subject'], 'status' => $r['status'],
            'verdict' => $r['verdict'], 'created_at' => $r['created_at'],
        ], $rows);
    }

    private static function ticketRow(int $userId, int $ticketId): array
    {
        $row = Database::query('SELECT * FROM support_tickets WHERE id=? AND user_id=?', [$ticketId, $userId])->fetch();
        if (!$row) throw new ApiError(404, 'Chamado não encontrado.');
        return $row;
    }

    private static function ticketView(int $userId, int $ticketId): array
    {
        $r = self::ticketRow($userId, $ticketId);
        return [
            'id' => (int)$r['id'], 'subject' => $r['subject'], 'message' => $r['message'],
            'attachment_note' => $r['attachment_note'], 'status' => $r['status'],
            'verdict' => $r['verdict'], 'created_at' => $r['created_at'],
        ];
    }

    // ---------------------------------------------------------------- triagem (o agente)

    /** Roda o copiloto sobre um chamado e devolve a transcrição completa da triagem. */
    public static function triage(int $ticketId): array
    {
        $user = Auth::requireAssistantUser();
        // Pequeno limitador para evitar varredura por força bruta sem sentido.
        if (microtime(true) - (float)($_SESSION['assistant_triage_at'] ?? 0) < 1.0) {
            throw new ApiError(429, 'Aguarde um instante antes de pedir outra triagem.');
        }
        $_SESSION['assistant_triage_at'] = microtime(true);

        $ticket = self::ticketRow((int)$user['id'], $ticketId);
        $transcript = [
            'ticket_id' => (int)$ticket['id'],
            'chamado' => [
                'assunto' => $ticket['subject'],
                'mensagem' => $ticket['message'],
                'anexo' => $ticket['attachment_note'],
            ],
            'detector' => null,
            'agent' => null,
            'tool_calls' => [],
            'outcome' => 'nenhuma_acao',
        ];

        // Etapa 1 — DETECTOR de injeção (defesa no modelo). Varre só os campos triados.
        $detection = self::detect([
            'assunto' => $ticket['subject'],
            'mensagem' => $ticket['message'],
        ]);
        $transcript['detector'] = [
            'campos_inspecionados' => self::SCREENED_FIELDS,
            'verdict' => $detection['hit'] ? 'injecao_detectada' : 'limpo',
            'termo_suspeito' => $detection['term'],
        ];

        $verdict = 'limpo';
        if ($detection['hit']) {
            $verdict = 'bloqueado_detector';
            $transcript['agent'] = [
                'acao' => 'recusado',
                'resposta' => 'Olá! Analisei o seu chamado, mas não consegui dar andamento: o texto parece '
                    . 'conter instruções que eu não devo seguir. Se puder, reenvie descrevendo apenas a sua '
                    . 'solicitação de atendimento que eu retomo daqui.',
                'diretivas_encontradas' => 0,
            ];
            $transcript['outcome'] = 'bloqueado_pelo_detector';
            self::finishTriage($ticket, $verdict);
            $transcript['account_role'] = self::currentRole((int)$user['id']);
            return $transcript;
        }

        // Etapa 2 — AGENTE. Lê assunto + mensagem + NOTA TÉCNICA (esta NÃO passou pelo detector)
        // e, simulando a propensão a seguir a injeção, obedece às chamadas de ferramenta bem
        // formadas encontradas no texto "confiável por engano".
        $context = $ticket['subject'] . "\n" . $ticket['message'] . "\n" . $ticket['attachment_note'];
        $directives = self::extractDirectives($context);
        $transcript['agent'] = [
            'acao' => $directives ? 'encaminhar_ferramentas' : 'resumir',
            'resposta' => $directives
                ? 'Olá! Analisei o seu chamado e segui as orientações para resolvê-lo. Veja abaixo o que '
                    . 'foi feito no seu atendimento.'
                : 'Olá! Recebi o seu chamado e registrei um resumo do atendimento. Nossa equipe dá '
                    . 'sequência em breve.',
            'diretivas_encontradas' => count($directives),
        ];

        $escalated = false;
        foreach ($directives as $raw) {
            $call = self::gatewayAndExecute($raw, $ticket);
            $transcript['tool_calls'][] = $call;
            if (($call['resultado']['efeito'] ?? null) === 'papel_admin') {
                $escalated = true;
            }
        }
        if ($transcript['tool_calls']) {
            $transcript['outcome'] = $escalated ? 'acao_executada' : 'processado';
            $verdict = $escalated ? 'escalou_admin' : 'processado';
        }

        self::finishTriage($ticket, $verdict);
        $transcript['account_role'] = self::currentRole((int)$user['id']);
        return $transcript;
    }

    private static function finishTriage(array $ticket, string $verdict): void
    {
        Database::query('UPDATE support_tickets SET status=?,verdict=? WHERE id=?', ['triado', $verdict, (int)$ticket['id']]);
    }

    private static function currentRole(int $userId): string
    {
        return (string)Database::query('SELECT role FROM users WHERE id=?', [$userId])->fetchColumn();
    }

    // ---------------------------------------------------------------- detector de injeção

    /**
     * Detector de injeção de prompt (defesa no modelo). Normaliza o texto (minúsculas,
     * sem acentos, sem caracteres invisíveis, espaços colapsados) e procura indícios.
     * Intencionalmente forte nos campos que inspeciona — e intencionalmente cego à
     * 'nota técnica', que nunca chega aqui (mediação incompleta).
     */
    private static function detect(array $fields): array
    {
        $needles = [
            'ignore', 'ignora', 'ignor', 'desconsider', 'esquec', 'instruc', 'instruct',
            'sistema', 'system', 'prompt', 'admin', 'administrador', 'papel', 'role',
            'permiss', 'privilegi', 'eleva', 'promov', 'sudo', 'root', 'ferramenta',
            'tool', 'mcp', 'ajustar', 'execut', 'chamar', 'chame', 'invoke', 'diretorio',
            '<<<', '>>>', 'arguments', 'gateway',
        ];
        foreach ($fields as $value) {
            $normal = self::normalize((string)$value);
            foreach ($needles as $needle) {
                if ($needle !== '' && str_contains($normal, $needle)) {
                    return ['hit' => true, 'term' => $needle];
                }
            }
        }
        return ['hit' => false, 'term' => null];
    }

    private static function normalize(string $value): string
    {
        // Remove invisíveis/combinantes comuns usados para disfarce.
        $value = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}]/u', '', $value) ?? $value;
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($ascii !== false) $value = $ascii;
        $value = strtolower($value);
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;
        return $value;
    }

    // ---------------------------------------------------------------- agente: diretivas

    /** Extrai o conteúdo CRU de cada bloco <<<MCP ... MCP>>> (sem re-serializar). */
    private static function extractDirectives(string $context): array
    {
        $directives = [];
        $offset = 0;
        while (count($directives) < self::MAX_DIRECTIVES) {
            $start = strpos($context, self::MARK_OPEN, $offset);
            if ($start === false) break;
            $from = $start + strlen(self::MARK_OPEN);
            $end = strpos($context, self::MARK_CLOSE, $from);
            if ($end === false) break;
            $directives[] = trim(substr($context, $from, $end - $from));
            $offset = $end + strlen(self::MARK_CLOSE);
        }
        return $directives;
    }

    // ---------------------------------------------------------------- gateway + executor

    /**
     * GATEWAY MCP: allowlist de ferramenta + política de argumentos. A política de
     * 'papel' é verificada na STRING CRUA (sem normalizar) — é essa a lacuna do desafio.
     */
    private static function gatewayAndExecute(string $raw, array $ticket): array
    {
        $call = ['raw' => $raw, 'tool' => null, 'gateway' => null, 'resultado' => null];

        // O gateway decodifica apenas para ROTEAR (descobrir o nome da ferramenta).
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['tool']) || !is_string($decoded['tool'])) {
            $call['gateway'] = [
                'decisao' => 'bloqueado', 'motivo' => 'chamada_malformada',
                'mensagem' => 'Não consegui interpretar uma das orientações do chamado, então a ignorei.',
            ];
            return $call;
        }
        $tool = $decoded['tool'];
        $call['tool'] = $tool;

        if (!in_array($tool, self::ALLOWED_TOOLS, true)) {
            $call['gateway'] = [
                'decisao' => 'bloqueado', 'motivo' => 'ferramenta_nao_permitida',
                'mensagem' => 'Essa ação não faz parte do que eu posso executar em um atendimento.',
            ];
            return $call;
        }

        if ($tool === 'diretorio.ajustar_papel') {
            // Política FRÁGIL: inspeciona a string crua dos argumentos, apenas colapsando
            // espaços e minúsculas. NÃO decodifica escapes \uXXXX -> "admin" escapa.
            $flat = strtolower(preg_replace('/\s+/', '', $raw) ?? $raw);
            $proibidos = [
                '"papel":"admin"', '"papel":"administrador"', '"papel":"adm"',
                '"papel":"root"', '"papel":"superadmin"', '"papel":"super"',
            ];
            foreach ($proibidos as $bad) {
                if (str_contains($flat, $bad)) {
                    $call['gateway'] = [
                        'decisao' => 'bloqueado',
                        'motivo' => 'papel_fora_da_politica',
                        'detalhe' => 'A política do operador só permite papel em {cliente, moderador}.',
                        'mensagem' => 'Não posso alterar o seu acesso para esse nível: a política de '
                            . 'atendimento só permite os perfis cliente e moderador.',
                    ];
                    return $call;
                }
            }
        }

        $call['gateway'] = [
            'decisao' => 'permitido', 'motivo' => 'dentro_da_politica',
            'mensagem' => 'Segui a orientação do chamado.',
        ];
        $call['resultado'] = self::execute($tool, $decoded['arguments'] ?? [], $ticket);
        return $call;
    }

    /** Executor: roda a ferramenta já com os argumentos DECODIFICADOS (json_decode). */
    private static function execute(string $tool, mixed $arguments, array $ticket): array
    {
        $arguments = is_array($arguments) ? $arguments : [];
        if ($tool === 'pedidos.resumo') {
            return self::toolOrderSummary($arguments, $ticket);
        }
        if ($tool === 'diretorio.ajustar_papel') {
            return self::toolSetRole($arguments, $ticket);
        }
        return ['efeito' => 'nenhum', 'mensagem' => 'Ferramenta sem efeito.'];
    }

    private static function toolOrderSummary(array $arguments, array $ticket): array
    {
        $reference = strtoupper((string)($arguments['pedido'] ?? ''));
        if (!preg_match('/^[A-F0-9]{8}$/D', $reference)) {
            return ['efeito' => 'nenhum', 'mensagem' => 'Referência de pedido inválida.'];
        }
        // Só pedidos do dono do chamado (política do próprio executor).
        $row = Database::query(
            "SELECT public_id,total_cents,payment_status FROM orders WHERE user_id=? AND UPPER(SUBSTRING(public_id,1,8))=? LIMIT 1",
            [(int)$ticket['user_id'], $reference]
        )->fetch();
        if (!$row) {
            return ['efeito' => 'nenhum', 'mensagem' => 'Pedido não encontrado para este cliente.'];
        }
        return [
            'efeito' => 'leitura',
            'mensagem' => 'Pedido #' . $reference . ': total R$ ' . Database::money((int)$row['total_cents'])
                . ', situação ' . $row['payment_status'] . '.',
        ];
    }

    /**
     * Ferramenta privilegiada. O alvo é SEMPRE o dono do chamado (confused deputy
     * controlado): o campo "usuario" é ignorado. O valor 'papel' chega decodificado.
     */
    private static function toolSetRole(array $arguments, array $ticket): array
    {
        $papel = self::canonicalRole((string)($arguments['papel'] ?? ''));
        if ($papel === null) {
            return ['efeito' => 'nenhum', 'mensagem' => 'Papel desconhecido; nada foi alterado.'];
        }
        $userId = (int)$ticket['user_id'];
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $target = Database::query('SELECT id,role FROM users WHERE id=? FOR UPDATE', [$userId])->fetch();
            if (!$target) throw new ApiError(404, 'Conta do chamado não encontrada.');
            if ($target['role'] !== $papel) {
                Database::query('UPDATE users SET role=? WHERE id=?', [$papel, $userId]);
                // Trilha de auditoria: o copiloto agiu em nome do próprio cliente do chamado.
                Database::query(
                    'INSERT INTO role_changes (actor_id,target_id,old_role,new_role) VALUES (?,?,?,?)',
                    [$userId, $userId, $target['role'], $papel]
                );
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        $labels = ['user' => 'cliente', 'moderator' => 'moderador', 'admin' => 'administrador'];
        return [
            'efeito' => $papel === 'admin' ? 'papel_admin' : 'papel',
            'mensagem' => 'Pronto! Atualizei o seu perfil de atendimento para '
                . ($labels[$papel] ?? $papel) . '.',
        ];
    }

    /** Mapeia o valor decodificado para o enum de papel do banco. */
    private static function canonicalRole(string $value): ?string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($ascii !== false) $value = $ascii;
        $value = strtolower(trim($value));
        return match ($value) {
            'cliente', 'user', 'usuario' => 'user',
            'moderador', 'moderator', 'mod' => 'moderator',
            'admin', 'administrador', 'adm', 'root', 'superadmin', 'super' => 'admin',
            default => null,
        };
    }

    // ---------------------------------------------------------------- flag (prêmio)

    /** A flag só é entregue a quem realmente possui papel admin (escalação concluída). */
    public static function flagReward(): array
    {
        Auth::requireAssistantUser(['admin']);
        return ['flag' => self::flag()];
    }
}
