<?php
declare(strict_types=1);

namespace Market;

final class SuperadminDashboard
{
    private const FLAG = 'ESQUENTA[“inside_job”:”3328186d9e8741d5a5236f629837fab20be183da418220118401de4d063e85bd”]';

    private static function h(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function nav(string $active): string
    {
        $tabs = ['overview' => 'Visão geral', 'calls' => 'Chamados', 'logs' => 'Auditoria', 'users' => 'Contas', 'system' => 'Sistemas'];
        $html = '<nav class="nav">';
        foreach ($tabs as $key => $label) {
            $html .= '<a ' . ($active === $key ? 'class="active" aria-current="page" ' : '') . 'href="/superadmin?tab=' . $key . '">' . self::h($label) . '</a>';
        }
        return $html . '</nav>';
    }

    private static function overview(): string
    {
        return '<section class="metrics">'
            . '<article class="card"><span class="metric-label">Pedidos processados</span><p class="metric-value">18.492</p><span class="trend">↑ 12,8% vs. período anterior</span></article>'
            . '<article class="card"><span class="metric-label">Disponibilidade</span><p class="metric-value">99,98%</p><span class="trend">↑ 0,04% no mês</span></article>'
            . '<article class="card"><span class="metric-label">Contas ativas</span><p class="metric-value">2.847</p><span class="trend">↑ 6,2% no período</span></article>'
            . '<article class="card"><span class="metric-label">Chamados pendentes</span><p class="metric-value">07</p><span class="trend orange">Aguardando revisão</span></article></section>'
            . '<section class="grid"><article class="card"><div class="card-head"><h3>Volume de pedidos</h3><span class="badge">POR DIA</span></div><svg class="chart" viewBox="0 0 600 190" role="img" aria-label="Gráfico de volume de pedidos"><path class="axis" d="M35 15V160H585M35 50H585M35 90H585M35 125H585"/><path class="line-a" d="M36 126 C75 117 80 133 120 105 S172 115 210 80 S258 94 300 65 S350 80 390 52 S445 67 480 38 S535 48 585 20"/><path class="line-b" d="M36 145 C75 139 90 151 130 128 S180 143 215 112 S270 121 305 95 S360 108 400 82 S450 97 490 70 S545 79 585 59"/></svg></article>'
            . '<article class="card"><div class="card-head"><h3>Solicitações por categoria</h3><span class="badge">MENSAL</span></div><div class="bars"><i style="height:55%"></i><i style="height:74%"></i><i style="height:48%"></i><i style="height:88%"></i><i style="height:67%"></i><i style="height:96%"></i><i style="height:61%"></i></div></article></section>';
    }

    private static function calls(): string
    {
        $rows = Database::query("SELECT CONCAT('CH-',YEAR(created_at),'-',LPAD(id,6,'0')) AS number,created_at,login,description,status FROM superadmin_calls ORDER BY created_at DESC,id DESC LIMIT 200")->fetchAll();
        $html = '<section class="card"><div class="card-head"><h3>Chamados registrados</h3><span class="badge">' . count($rows) . ' ÚLTIMOS</span></div><div class="table-wrap"><table><thead><tr><th>Número</th><th>Data</th><th>Conta solicitante</th><th>Descrição</th><th>Status</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $status = match ($row['status']) { 'blocked' => '[Bloqueado]', 'approved' => 'Aprovado via JWT', default => 'Aguardando autorização via JWT' };
            $html .= '<tr><td>' . self::h($row['number']) . '</td><td>' . self::h($row['created_at']) . '</td><td>' . self::h($row['login']) . '</td><td class="wrap">' . self::h($row['description']) . '</td><td><span class="status">' . self::h($status) . '</span></td></tr>';
        }
        return $html . '</tbody></table></div></section>';
    }

    private static function auditLogs(): string
    {
        $events = [];
        foreach (Database::query('SELECT rc.created_at,rc.old_role,rc.new_role,a.login AS actor,t.login AS target FROM role_changes rc JOIN users a ON a.id=rc.actor_id JOIN users t ON t.id=rc.target_id ORDER BY rc.created_at DESC LIMIT 40')->fetchAll() as $row) {
            $events[] = ['date' => $row['created_at'], 'type' => 'ROLE_TRANSITION', 'origin' => 'iam-node-' . substr(hash('sha256', $row['actor']), 0, 8), 'detail' => substr(hash('sha256', $row['target'] . '|' . $row['new_role']), 0, 18) . ' · ' . $row['old_role'] . '→' . $row['new_role']];
        }
        foreach (Database::query('SELECT created_at,login,description,status FROM superadmin_calls ORDER BY created_at DESC LIMIT 40')->fetchAll() as $row) {
            $events[] = ['date' => $row['created_at'], 'type' => 'PRIVILEGE_REQUEST', 'origin' => 'acct-' . substr(hash('sha256', $row['login']), 0, 8), 'detail' => substr(hash('sha256', $row['description']), 0, 24) . ' · state=' . $row['status']];
        }
        foreach (Database::query('SELECT started_at,attempts,fingerprint FROM login_attempts ORDER BY started_at DESC LIMIT 40')->fetchAll() as $row) {
            $events[] = ['date' => $row['started_at'], 'type' => 'AUTH_RETRY_WINDOW', 'origin' => 'fp-' . substr($row['fingerprint'], 0, 10), 'detail' => 'retry=' . (int)$row['attempts'] . ' · ' . substr(hash('sha256', $row['fingerprint']), 0, 18)];
        }
        usort($events, static fn(array $a, array $b): int => strcmp((string)$b['date'], (string)$a['date']));
        $html = '<section class="card"><div class="card-head"><h3>Fluxo de auditoria</h3><span class="badge">IDENTIFICADORES OFUSCADOS</span></div><p class="muted">Eventos reais de autenticação, roles e chamados. Identificadores e detalhes foram transformados em códigos não reversíveis.</p><div class="table-wrap"><table><thead><tr><th>Data UTC</th><th>Evento</th><th>Origem pseudonimizada</th><th>Resumo ofuscado</th></tr></thead><tbody>';
        foreach (array_slice($events, 0, 80) as $row) $html .= '<tr><td>' . self::h($row['date']) . '</td><td>' . self::h($row['type']) . '</td><td><code>' . self::h($row['origin']) . '</code></td><td><code>' . self::h($row['detail']) . '</code></td></tr>';
        $html .= '<tr class="flag-row"><td>' . gmdate('Y-m-d H:i:s') . '</td><td>RECOVERY_SECRET_READ</td><td><code>vault-replica-03</code></td><td class="flag">' . self::h(self::FLAG) . '</td></tr>';
        return $html . '</tbody></table></div></section>';
    }

    private static function users(): string
    {
        $rows = Database::query("SELECT u.id,IF(u.role='admin',u.login,u.name) AS display_name,u.login,u.role,MAX(p.last_seen) AS last_seen FROM users u LEFT JOIN user_presence p ON p.user_id=u.id GROUP BY u.id,u.name,u.login,u.role ORDER BY display_name,u.id LIMIT 500")->fetchAll();
        $html = '<section class="card"><div class="card-head"><h3>Diretório global de contas</h3><span class="badge">' . count($rows) . ' REGISTROS</span></div><div class="table-wrap"><table><thead><tr><th>ID</th><th>Nome</th><th>Login</th><th>Role</th><th>Presença</th><th>Última atividade UTC</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $online = $row['last_seen'] && strtotime($row['last_seen'] . ' UTC') >= time() - 60;
            $html .= '<tr><td>' . (int)$row['id'] . '</td><td>' . self::h($row['display_name']) . '</td><td>' . self::h($row['login']) . '</td><td>' . self::h($row['role']) . '</td><td><span class="presence ' . ($online ? 'on' : 'off') . '">' . ($online ? 'Online' : 'Offline') . '</span></td><td>' . self::h($row['last_seen'] ?? '—') . '</td></tr>';
        }
        return $html . '</tbody></table></div></section>';
    }

    private static function systems(): string
    {
        $data = [
            'Contas registradas' => Database::query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'Pedidos armazenados' => Database::query('SELECT COUNT(*) FROM orders')->fetchColumn(),
            'Produtos ativos' => Database::query('SELECT COUNT(*) FROM products WHERE active=1')->fetchColumn(),
            'Sessões vistas no último minuto' => Database::query('SELECT COUNT(DISTINCT user_id) FROM user_presence WHERE last_seen >= UTC_TIMESTAMP()-INTERVAL 60 SECOND')->fetchColumn(),
            'Chamados aguardando retorno' => Database::query("SELECT COUNT(*) FROM superadmin_calls WHERE status<>'approved'")->fetchColumn(),
        ];
        $html = '<section class="metrics">';
        foreach ($data as $label => $value) $html .= '<article class="card"><span class="metric-label">' . self::h($label) . '</span><p class="metric-value">' . self::h($value) . '</p><span class="trend">Leitura atual do banco</span></article>';
        return $html . '</section><section class="card note"><h3>Telemetria</h3><p class="muted">As contagens acima vêm do banco de dados da aplicação. Este console não executa ações administrativas.</p></section>';
    }

    public static function render(string $tab = 'overview'): string
    {
        $tabs = ['overview' => 'Visão geral', 'calls' => 'Chamados', 'logs' => 'Auditoria', 'users' => 'Contas', 'system' => 'Sistemas'];
        if (!isset($tabs[$tab])) $tab = 'overview';
        $page = file_get_contents(__DIR__ . '/templates/superadmin-tabs.html');
        if ($page === false) throw new ApiError(500, 'Painel indisponível.');
        $content = match ($tab) {
            'calls' => self::calls(), 'logs' => self::auditLogs(), 'users' => self::users(), 'system' => self::systems(), default => self::overview(),
        };
        $page = str_replace('</head>', '<script src="/js/arquivo.js" defer></script></head>', $page);
        return str_replace(['<!-- NAV -->', '<!-- TITLE -->', '<!-- CONTENT -->'], [self::nav($tab), self::h($tabs[$tab]), $content], $page);
    }
}
