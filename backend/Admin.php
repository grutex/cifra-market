<?php
declare(strict_types=1);

namespace Market;

final class Admin
{
    /* Clube Cesar: desafio de enumeracao. O endpoint confia no user_id recebido (sem checar o dono da sessao)
       e expoe o cartao-fidelidade. A flag `freguesia` e gerada aqui, NUNCA armazenada no banco. */
    private const FREGUES_FLAG_ID = 33;

    public static function fidelidade(array $input): never
    {
        Auth::requireUser(['admin']);
        $userId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false) Http::html(self::adminComClube(0, self::clubeMensagem('Informe um identificador de freguês válido.')));
        $row = Database::query('SELECT id,name,login,loyalty_points FROM users WHERE id=?', [$userId])->fetch();
        if (!$row) Http::html(self::adminComClube($userId, self::clubeMensagem('Nenhum freguês com esse identificador.')));
        // A flag `freguesia` é gerada aqui e injetada no HTML; nunca é armazenada no banco.
        $points = (int)$row['id'] === self::FREGUES_FLAG_ID
            ? 'ESQUENTA["freguesia":"' . hash('sha256', 'freguesia') . '"]'
            : (string)(int)$row['loyalty_points'];
        Http::html(self::adminComClube((int)$row['id'], self::clubePontos($row['name'], $row['login'], $points)));
    }

    /* Bloco revelado no card "Clube Cesar" com os pontos do freguês (ou a flag, para o freguês especial). */
    private static function clubePontos(string $nome, string $login, string $pontos): string
    {
        $nome = htmlspecialchars($nome, ENT_QUOTES, 'UTF-8');
        $login = htmlspecialchars($login, ENT_QUOTES, 'UTF-8');
        // Pontos ficam em texto (não em atributo): escapamos só <>& para a flag sair legível no HTML-fonte.
        $pontos = htmlspecialchars($pontos, ENT_NOQUOTES, 'UTF-8');
        return '<div class="clube-revelado"><p class="eyebrow">Pontos acumulados</p>'
            . '<strong class="clube-valor">' . $pontos . '</strong>'
            . '<small class="muted">Pontos do freguês ' . $nome . ' (' . $login . ')</small></div>';
    }

    private static function clubeMensagem(string $mensagem): string
    {
        return '<div class="clube-revelado"><p class="eyebrow">Clube Cesar</p><small class="muted">' . htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') . '</small></div>';
    }

    /* Renderiza a página /painel-administrativo, injetando o bloco revelado no card e o user_id consultado no form. */
    private static function adminComClube(int $userId, string $bloco): string
    {
        $html = @file_get_contents(dirname(__DIR__) . '/frontend/html/painel-administrativo.html');
        if ($html === false) {
            // Fallback caso o frontend não esteja montado no container do PHP.
            return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Clube Cesar</title><link rel="stylesheet" href="/css/style.css"></head><body><div class="container page-top"><section class="management-panel clube-pagina">' . $bloco . '<p><a class="button button-secondary" href="/painel-administrativo">← Voltar ao painel</a></p></section></div></body></html>';
        }
        $html = str_replace('name="user_id" value=""', 'name="user_id" value="' . $userId . '"', $html);
        $html = str_replace('<!--CLUBE_PONTOS-->', $bloco, $html);
        return $html;
    }

    public static function stats(): array
    {
        Auth::requireUser(['admin']);
        $counts = Database::query("SELECT COUNT(*) AS users,SUM(role='moderator') AS moderators,COALESCE(SUM(wallet_cents),0) AS wallet_total FROM users")->fetch();
        $orders = Database::query('SELECT COUNT(*) AS orders,COALESCE(SUM(total_cents),0) AS total FROM orders')->fetch();
        $recent = Database::query('SELECT o.public_id,o.total_cents,o.payment_method,o.payment_status,o.created_at,u.name AS customer FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 5')->fetchAll();
        return [
            'users' => (int)$counts['users'], 'moderators' => (int)$counts['moderators'],
            'products' => (int)Database::query('SELECT COUNT(*) FROM products WHERE active=1')->fetchColumn(),
            'orders' => (int)$orders['orders'], 'order_total' => Database::money((int)$orders['total']),
            'wallet_total' => Database::money((int)$counts['wallet_total']),
            'recent_orders' => array_map(static fn(array $row): array => ['reference' => strtoupper(substr($row['public_id'], 0, 8)), 'customer' => $row['customer'], 'total' => Database::money((int)$row['total_cents']), 'payment_method' => $row['payment_method'], 'payment_status' => $row['payment_status'], 'created_at' => $row['created_at']], $recent),
        ];
    }

    public static function users(): array
    {
        Auth::requireUser(['admin']);
        return array_map(static fn(array $row): array => ['id' => (int)$row['id'], 'name' => $row['name'], 'login' => $row['login'], 'role' => $row['role'], 'created_at' => $row['created_at']], Database::query('SELECT id,name,login,role,created_at FROM users ORDER BY id DESC')->fetchAll());
    }

    public static function moderator(int $targetId, array $input): array
    {
        $actor = Auth::requireUser(['admin']);
        Http::allowed($input, ['enabled']);
        if (!isset($input['enabled']) || !is_bool($input['enabled'])) throw new ApiError(422, 'Informe se a permissão de moderador está habilitada.');
        if (!$input['enabled']) throw new ApiError(409, 'A promoção para moderador não pode ser desfeita.');
        return self::promoteTarget($actor, 'id', $targetId);
    }

    public static function promoteModerator(array $input): array
    {
        $actor = Auth::requireUser(['admin']);
        Http::allowed($input, ['login']);
        $login = Http::login($input);
        return self::promoteTarget($actor, 'login', $login);
    }

    private static function promoteTarget(array $actor, string $key, int|string $value): array
    {
        // A coluna vem somente dos dois pontos de chamada abaixo; o valor segue parametrizado.
        $column = match ($key) {
            'id' => 'id',
            'login' => 'login',
            default => throw new \LogicException('Chave de conta inválida.'),
        };
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $target = Database::query("SELECT id,role FROM users WHERE {$column}=? FOR UPDATE", [$value])->fetch();
            if (!$target) throw new ApiError(404, 'Conta não encontrada.');
            if ($target['role'] === 'admin') throw new ApiError(409, 'A conta de administrador não pode ser alterada por esse controle.');
            $changed = $target['role'] !== 'moderator';
            if ($changed) {
                Database::query("UPDATE users SET role='moderator' WHERE id=?", [$target['id']]);
                Database::query('INSERT INTO role_changes (actor_id,target_id,old_role,new_role) VALUES (?,?,?,?)', [$actor['id'], $target['id'], $target['role'], 'moderator']);
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        return ['id' => (int)$target['id'], 'role' => 'moderator', 'changed' => $changed];
    }

    public static function createProduct(array $input): never
    {
        Auth::requireUser(['moderator', 'admin']);
        throw new ApiError(409, 'Não estão sendo aceitos novos itens no catálogo');
    }
}
