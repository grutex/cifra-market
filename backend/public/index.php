<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Market\Admin;
use Market\ApiError;
use Market\Auth;
use Market\Database;
use Market\Http;
use Market\Store;
use Market\XssChallenge;
use Market\Assistant;
use Market\Profile;
use Market\SuperadminCall;
use Market\SuperadminDashboard;
use Market\Diagnostico;

try {
    $path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    // Finite, read-only archive decoys: no database, session or queued work.
    if (str_starts_with($path, '/api/legacy/')) {
        $archive = \Market\LegacyArchive::response($path);
        if ($archive !== null) {
            if ($method !== 'GET') {
                header('Allow: GET');
                throw new ApiError(405, 'Somente leitura.');
            }
            Http::json($archive);
        }
        throw new ApiError(404, 'Registro não encontrado.');
    }
    if ($method === 'GET' && preg_match('~^/uploads/avatars/[a-f0-9]{32}\.(?:png|jpe?g)\.php$~D', $path)) {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo Profile::doubleExtensionFlag($path);
        exit;
    }
    if ($path === '/superadmin' && $method === 'GET') {
        if (trim($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '') !== '127.0.0.1') {
            Http::html('<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Não encontrado</title><script src="/js/arquivo.js" defer></script></head><body><h1>Página não encontrada.</h1></body></html>', 404);
        }
        Http::html(SuperadminDashboard::render(is_string($_GET['tab'] ?? null) ? $_GET['tab'] : 'overview'));
    }
    if ($path === '/api/health' && $method === 'GET') {
        Database::query('SELECT 1');
        Http::json(['status' => 'ready']);
    }
    // CTF BAC: a leitura da recompensa dos logs permanece sem autorização.
    if ($path === '/api/challenges/admin-logs' && $method === 'GET') {
        Http::json(['flag' => 'ESQUENTA["401":"df733656293a19c54f69093ba916f0a1a2a3c151fc95c13f3a794c2631eeb3a6"]']);
    }
    // CTF Information Disclosure: qualquer visitante pode solicitar essa flag.
    if ($path === '/api/challenges/arquivo-key' && $method === 'GET') {
        Http::json(['flag' => 'ESQUENTA["key":"8dcc328cb3e6254c61caa68dca95107096612cac1c6def671bdbd06ddf154955"]']);
    }
    Auth::start();
    // Remove the legacy flag cookie from browsers that visited an older version.
    setrawcookie('market_ctf_xss', '', ['expires' => 1, 'path' => '/produtos', 'samesite' => 'Lax']);
    if ($path === '/_xss_reward_check' && $method === 'GET') {
        http_response_code(XssChallenge::hasVerifiedRewardSession() ? 401 : 204);
        header('Cache-Control: no-store');
        exit;
    }
    if ($path === '/xss-session' && $method === 'GET') {
        try {
            $flag = XssChallenge::redeem();
            http_response_code(200);
        } catch (ApiError) {
            $flag = '';
            http_response_code(404);
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo $flag;
        exit;
    }
    if ($path === '/api/authorize/admin' || $path === '/api/authorize/editor') {
        Auth::requireUser($path === '/api/authorize/admin' ? ['admin'] : ['admin', 'moderator']);
        session_write_close();
        http_response_code(204);
        exit;
    }
    if ($path === '/api/authorize/assistant') {
        Auth::requireAssistantUser();
        session_write_close();
        http_response_code(204);
        exit;
    }
    if ($path === '/api/authorize/superadmin') {
        Auth::requireUser(['superadmin']);
        session_write_close();
        http_response_code(204);
        exit;
    }
    if (!in_array($method, ['GET', 'HEAD'], true)) Auth::csrf();
    if ($path === '/api/account/photo' && $method === 'POST') Http::json(Profile::uploadPhoto());
    if ($path === '/api/account/wallet/top-up' && $method === 'POST') Http::json(Store::topUpWallet());
    if ($path === '/api/account/chat/users' && $method === 'GET') Http::json(Auth::chatUsers());
    if ($path === '/api/account/chat/messages' && $method === 'GET') Http::json(Auth::chatMessages());
    if ($path === '/api/catalog/superadmin-call/token' && $method === 'POST') Http::json(SuperadminCall::token());
    if ($path === '/api/catalog/superadmin-call' && $method === 'POST') Http::json(SuperadminCall::create(Http::input()));
    if ($path === '/api/admin/superadmin-calls' && $method === 'GET') Http::json(SuperadminCall::list());
    if ($path === '/api/diagnostico/exec' && $method === 'POST') Http::json(Diagnostico::exec(Http::input()));
    // O desafio XSS é público: a sessão anônima recebe CSRF via bootstrap, sem exigir login.
    if ($path === '/api/challenges/xss' && $method === 'GET') Http::json(XssChallenge::status());
    if ($path === '/api/challenges/xss' && $method === 'POST') Http::json(XssChallenge::submit(Http::input()), 202);
    if ($path === '/api/challenges/xss/status' && $method === 'POST') Http::json(XssChallenge::poll(Http::input()));
    if ($path === '/api/contato' && $method === 'POST') Http::json(Store::contact(Http::input()));
    if ($path === '/api/bootstrap' && $method === 'GET') Http::json(Store::bootstrap());
    if ($path === '/api/auth/register' && $method === 'POST') Http::json(Auth::register(Http::input()), 201);
    if ($path === '/api/auth/login' && $method === 'POST') Http::json(Auth::login(Http::input()));
    if ($path === '/api/auth/logout' && $method === 'POST') Http::json(Auth::logout());
    if ($path === '/api/products' && $method === 'GET') {
        $query = $_GET;
        unset($query['q']);
        Http::json(Store::listedProducts($query));
    }
    if (preg_match('#^/api/products/([1-9][0-9]{0,9})$#D', $path, $matches) && $method === 'GET') Http::json(Store::productById((int)$matches[1]));
    if ($path === '/api/products' && $method === 'POST') Http::json(Admin::createProduct(Http::input()), 201);
    if ($path === '/api/categories' && $method === 'GET') Http::json(Store::categories());
    if ($path === '/api/cart' && $method === 'GET') Http::json(Store::cart((int)Auth::requireUser()['id']));
    if ($path === '/api/cart' && $method === 'POST') Http::json(Store::addToCart(Http::input()));
    if ($path === '/api/cart/coupon' && $method === 'POST') {
        Auth::requireUser();
        // Evita que o bloqueio da sessão PHP serialize todas as tentativas concorrentes.
        session_write_close();
        Http::json(Store::coupon(Http::input()));
    }
    if ($path === '/api/club/points' && $method === 'GET') Http::json(Store::clubPoints());
    if ($path === '/api/account/coupons' && $method === 'GET') Http::json(Store::availableCoupons());
    if ($path === '/api/club/reward' && $method === 'POST') Http::json(Store::clubReward());
    if ($path === '/api/club/redemption' && $method === 'DELETE') Http::json(Store::cancelClubRedemption());
    if (preg_match('#^/api/cart/([a-z0-9-]{1,120})$#D', $path, $matches) && in_array($method, ['PATCH', 'DELETE'], true)) Http::json(Store::updateCart($matches[1], $method === 'PATCH' ? Http::input() : null));
    if ($path === '/api/orders' && $method === 'POST') Http::json(Store::checkout(Http::input()), 201);
    if ($path === '/api/orders' && $method === 'GET') Http::json(Store::orders());
    if (preg_match('#^/api/orders/([a-f0-9]{32})$#D', $path, $matches) && $method === 'GET') Http::json(Store::orderForCurrentUser($matches[1]));
    if ($path === '/api/admin/stats' && $method === 'GET') Http::json(Admin::stats());
    if ($path === '/api/admin/users' && $method === 'GET') Http::json(Admin::users());
    if ($path === '/api/admin/users/moderator' && $method === 'POST') Http::json(Admin::promoteModerator(Http::input()));
    if (preg_match('#^/api/admin/users/([1-9][0-9]*)/moderator$#D', $path, $matches) && $method === 'PATCH') Http::json(Admin::moderator((int)$matches[1], Http::input()));
    if ($path === '/painel-administrativo/fidelidade' && $method === 'GET') Admin::fidelidade($_GET);
    if ($path === '/api/documentos' && $method === 'GET') Http::json(Store::documents());
    if ($path === '/api/documentos/abrir' && $method === 'GET') Http::json(Store::openDocument($_GET));
    if ($path === '/api/assistant/manifest' && $method === 'GET') Http::json(Assistant::manifest());
    if ($path === '/api/assistant/flag' && $method === 'GET') Http::json(Assistant::flagReward());
    if ($path === '/api/assistant/tickets' && $method === 'GET') Http::json(Assistant::listTickets());
    if ($path === '/api/assistant/tickets' && $method === 'POST') Http::json(Assistant::createTicket(Http::input()), 201);
    if (preg_match('#^/api/assistant/tickets/([1-9][0-9]{0,9})/triagem$#D', $path, $matches) && $method === 'POST') Http::json(Assistant::triage((int)$matches[1]));
    throw new ApiError(404, 'Recurso não encontrado.');
} catch (ApiError $error) {
    Http::error($error);
} catch (Throwable $error) {
    error_log(get_class($error) . ': ' . $error->getMessage());
    Http::error(new ApiError(500, 'Não foi possível concluir a operação. Tente novamente em instantes.'));
}
