"""Testes reais de API com MariaDB em um projeto Compose descartável separado.

python tests/integration.py          # inicia, verifica e remove apenas a stack de teste
python tests/integration.py --keep   # preserva fixtures para o teste de navegador
"""
from __future__ import annotations

import argparse
import http.cookiejar
import json
import os
import re
from pathlib import Path
import secrets
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
ARTIFACTS = ROOT / 'tests/.artifacts'
PROJECT = 'cesar-market-ctf-test'
BASE = 'http://127.0.0.1:18081'
COMPOSE = ['docker', 'compose', '-p', PROJECT, '--env-file', str(ROOT / '.env')]
# A stack de teste usa o crédito padrão de R$ 50,00, independentemente do .env local.
ENV = {**os.environ, 'APP_PORT': '18081', 'WELCOME_CREDIT_CENTS': '5000'}
CHECKS = 0

def compose(*args):
    result = subprocess.run(COMPOSE + list(args), cwd=ROOT, env=ENV, capture_output=True, text=True, encoding='utf-8', errors='replace')
    if result.returncode:
        raise RuntimeError(f'Docker Compose falhou: {result.stderr[-1800:]}')
    return result.stdout

def check(condition, message):
    global CHECKS
    if not condition:
        raise AssertionError(message)
    CHECKS += 1

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

class Client:
    def __init__(self):
        self.cookies = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cookies), NoRedirect)
        self.csrf = ''

    def call(self, path, method='GET', body=None, expected=200, token=True, raw=False, cookie_header=None):
        headers = {'Accept': 'application/json'}
        if cookie_header is not None:
            headers['Cookie'] = cookie_header
        if token and method != 'GET':
            headers['X-CSRF-Token'] = self.csrf
        payload = None
        if body is not None:
            payload = json.dumps(body).encode()
            headers['Content-Type'] = 'application/json'
        req = urllib.request.Request(BASE + path, data=payload, headers=headers, method=method)
        try:
            response = self.opener.open(req, timeout=20)
        except urllib.error.HTTPError as error:
            response = error
        content = response.read()
        if response.code != expected:
            raise AssertionError(f'{method} {path}: esperado {expected}, recebido {response.code}: {content[:350]!r}')
        check(True, f'{method} {path}')
        if raw:
            return content.decode('utf-8'), response.headers
        data = json.loads(content)
        if not data.get('ok'):
            return data
        if isinstance(data['data'], dict) and 'csrf' in data['data']:
            self.csrf = data['data']['csrf']
        return data['data']

    def bootstrap(self):
        return self.call('/api/bootstrap')

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--keep', action='store_true')
    args = parser.parse_args()
    values = dict(line.split('=', 1) for line in (ROOT / '.env').read_text(encoding='utf-8-sig').splitlines() if line and not line.startswith('#') and '=' in line)
    ARTIFACTS.mkdir(parents=True, exist_ok=True)
    # O projeto tem nome e porta próprios; não utiliza os volumes da aplicação principal.
    compose('down', '-v', '--remove-orphans')
    try:
        compose('up', '-d', '--build', '--quiet-build')
        for attempt in range(45):
            try:
                Client().call('/api/health')
                break
            except (OSError, AssertionError):
                if attempt == 44: raise
                time.sleep(1)
        guest = Client()
        bootstrap = guest.bootstrap()
        check(bootstrap['current_user'] is None and len(bootstrap['products']) == 10, 'Catálogo inicial real e visitante sem conta')
        check(bootstrap['wallet']['balance'] == '0.00' and bootstrap['cart']['count'] == 0, 'Visitante sem saldo ou sacola de outro usuário')
        flag = 'ESQUENTA["estoque_extra":"bfb1870d96dedddaf1a8308436e3e746648c7b57b1c29be1af27bfc22a62c71e"]'
        listed = guest.call('/api/products?page=1&limit=10')
        check({p['id'] for p in listed} == set(range(1, 11)), 'Primeira página retorna os dez produtos públicos')
        check(flag not in json.dumps(bootstrap) and all(p['id'] != 11 for p in guest.call('/api/products')), 'Bootstrap e catálogo padrão não expõem o produto oculto')
        hidden = guest.call('/api/products/11')
        check(hidden['id'] == 11 and hidden['name'] == flag and hidden['price'] == '65534.99', 'Consulta ao ID 11 revela a flag e o preço exato persistidos no banco')
        check(hidden['category_slug'] == 'doces' and hidden['image'] == 'crypto-key.png', 'Produto oculto tem imagem exclusiva e categoria Doces')
        check(guest.call('/api/products?page=2&limit=10') == [hidden], 'Segunda página expõe o produto oculto')
        check(len(guest.call('/api/products?page=1&limit=11')) == 11, 'Alterar o limite da requisição também expõe o produto oculto')
        check(guest.call('/api/products?page=3&limit=10') == [], 'Página sem produtos retorna uma lista vazia')
        guest.call('/api/products/999999', expected=404)
        for invalid_query in ['page=0', 'limit=101', 'page=1%20OR%201=1', 'page[]=1', 'limit[]=10']:
            guest.call('/api/products?' + invalid_query, expected=422)
        with urllib.request.urlopen(BASE + '/imagens/crypto-key.png', timeout=20) as image_response:
            check(image_response.headers['Content-Type'].startswith('image/png') and image_response.read(8) == b'\x89PNG\r\n\x1a\n', 'Imagem exclusiva é servida corretamente pelo Nginx')
        for asset, mime in [('/css/style.css','text/css'), ('/js/api.js','javascript'), ('/js/script.js','javascript'), ('/js/conta.js','javascript'), ('/js/painel.js','javascript'), ('/js/assistente.js','javascript'), ('/imagens/favicon.svg','image/svg+xml')]:
            body, headers = guest.call(asset, raw=True)
            check(body and mime in headers['Content-Type'], 'Assets das novas pastas são servidos com o tipo correto')
        for path in ['/html/admin.html', '/html/gerenciar.html', '/html/conta.html', '/html/admin', '/js/ausente.js', '/css/ausente.css']:
            guest.call(path, expected=404, raw=True)
        for old, new in [('/style.css?v=1','/css/style.css?v=1'), ('/api.js','/js/api.js'), ('/script.js','/js/script.js'), ('/conta.js','/js/conta.js'), ('/painel.js','/js/painel.js')]:
            _, headers = guest.call(old, expected=308, raw=True)
            check(headers['Location'] == new, 'Caminho antigo de asset redireciona para a pasta correta')
        for page in ['', 'login', 'cadastro', 'categorias', 'produtos', 'hortifruti', 'produto', 'carrinho', 'checkout', 'conta', 'pedido', 'assistente', 'acesso-negado']:
            guest.call('/' + page, raw=True)
        for old, new in [('/index.html','/'), ('/conta.html','/conta'), ('/admin.html','/admin'), ('/painel-administrativo.html','/painel-administrativo'), ('/gerenciar.html','/gerenciar'), ('/produto.html?id=banana','/produto?id=banana'), ('/login/','/login')]:
            _, legacy_headers = guest.call(old, expected=308, raw=True)
            check(legacy_headers['Location'].endswith(new), 'URL antiga redireciona para a rota canônica preservando parâmetros')
            destination = urllib.parse.urlsplit(urllib.parse.urljoin(BASE + old, legacy_headers['Location']))
            check(destination.netloc == urllib.parse.urlsplit(BASE).netloc, 'Redirecionamento preserva o host e a porta do Docker')
        denied_console, _ = guest.call('/admin', expected=401, raw=True)
        check('Contas' in denied_console and 'href="/admin/logs"' in denied_console, 'Console negado exibe rapidamente os links das áreas')
        _, headers = guest.call('/painel-administrativo', expected=302, raw=True)
        check('/login' in headers['Location'], 'Painel administrativo exige login')
        guest.call('/gerenciar', expected=302, raw=True)
        guest.call('/api/admin/stats', expected=401)
        guest.call('/.env', expected=404, raw=True)
        guest.call('/backend/Auth.php', expected=404, raw=True)
        guest.call('/dados.js', expected=404, raw=True)
        guest.call('/api/cart', 'POST', {'product_slug':'abacate','quantity':1}, expected=401)
        guest.call('/api/auth/register', 'POST', {}, expected=419, token=False)

        suffix = secrets.token_hex(5)
        password = 'Teste-' + secrets.token_urlsafe(16)
        user_login = f'usuario-{suffix}'
        mod_login = f'moderador-{suffix}'
        first = Client(); first.bootstrap()
        signup = {'name':'Conta de teste', 'login':user_login, 'password':password, 'password_confirmation':password}
        first.call('/api/auth/register', 'POST', {**signup, 'role':'admin'}, expected=422)
        first.call('/api/auth/register', 'POST', {**signup, 'login':'login com espaço'}, expected=422)
        first.call('/api/auth/register', 'POST', {**signup, 'login':'ab'}, expected=422)
        user = first.call('/api/auth/register', 'POST', signup, expected=201)['user']
        check(user['role'] == 'user', 'Cadastro sempre cria usuário comum')
        check(user['login'] == user_login and 'email' not in user, 'Cadastro usa login sem exigir e-mail')
        first.call('/api/auth/register', 'POST', {**signup, 'login':user_login.upper()}, expected=422)
        normalized = Client(); normalized.bootstrap()
        check(normalized.call('/api/auth/login', 'POST', {'login':user_login.upper(),'password':password})['user']['id'] == user['id'], 'Login não diferencia maiúsculas e minúsculas')
        first.call('/painel-administrativo', expected=403, raw=True)
        first.call('/gerenciar', expected=403, raw=True)
        first.call('/api/admin/users', expected=403)
        first.call('/api/products', 'POST', {}, expected=403)
        first.call('/api/admin/users/1/moderator', 'PATCH', {'enabled':True}, expected=403)
        cookies = list(first.cookies)
        check(any(c.has_nonstandard_attr('HttpOnly') and c.get_nonstandard_attr('SameSite') == 'Lax' for c in cookies), 'Cookie HttpOnly e SameSite')

        second = Client(); second.bootstrap()
        moderator = second.call('/api/auth/register', 'POST', {**signup,'name':'Moderador de teste','login':mod_login}, expected=201)['user']
        check(second.bootstrap()['cart']['count'] == 0, 'Sacolas isoladas por usuário')
        admin = Client(); admin.bootstrap()
        admin_user = admin.call('/api/auth/login', 'POST', {'login':values.get('ADMIN_LOGIN', values.get('ADMIN_EMAIL', 'admin')),'password':values['ADMIN_PASSWORD']})['user']
        admin.call('/painel-administrativo', raw=True)
        admin.call('/gerenciar', raw=True)
        _, legacy_headers = admin.call('/painel-administrativo.html', expected=308, raw=True)
        check(legacy_headers['Location'].endswith('/painel-administrativo'), 'HTML antigo do painel administrativo redireciona para a rota protegida')
        admin.call('/api/admin/users/1/moderator', 'PATCH', {'enabled':False}, expected=409)
        admin.call(f"/api/admin/users/{moderator['id']}/moderator", 'PATCH', {'enabled':'true'}, expected=422)
        admin.call(f"/api/admin/users/{moderator['id']}/moderator", 'PATCH', {'enabled':True})
        check(second.bootstrap()['current_user']['role'] == 'moderator', 'Promoção reconhecida sem novo login')
        second.call('/gerenciar', raw=True)
        second.call('/admin', expected=403, raw=True)
        second.call('/api/admin/stats', expected=403)
        second.call(f"/api/admin/users/{user['id']}/moderator", 'PATCH', {'enabled':True}, expected=403)
        category = bootstrap['categories'][0]['id']
        product_payload = {'name':'Produto teste integração', 'category_id':category, 'unit':'Unidade · 100 g', 'price':'12,90', 'old_price':'15.90', 'stock':10, 'tag':'Novidade', 'description':'Produto criado pelo teste de integração.', 'storage':'Conservar em local fresco.', 'image_name':'basket.jpg'}
        # Catálogo fechado por regra do CTF: moderação continua autorizada, mas
        # qualquer tentativa de cadastro deve resultar em conflito (409).
        for payload in ({**product_payload, 'price':'-1.00'},
                        {**product_payload, 'old_price':'1.00'},
                        product_payload):
            rejected = second.call('/api/products', 'POST', payload, expected=409)
            check('Não estão sendo aceitos novos itens' in rejected['message'],
                  'Catálogo fechado rejeita publicação de produtos')
        check(len(guest.call('/api/products')) == 10,
              'Catálogo fechado mantém os dez produtos públicos originais')
        admin.call(f"/api/admin/users/{moderator['id']}/moderator", 'PATCH', {'enabled':False})
        second.call('/api/products', 'POST', product_payload, expected=403)
        second.call('/gerenciar', expected=403, raw=True)
        admin.call(f"/api/admin/users/{moderator['id']}/moderator", 'PATCH', {'enabled':True})

        for invalid in [-1,0,1.5,'2',101]:
            first.call('/api/cart', 'POST', {'product_slug':'abacate','quantity':invalid}, expected=422)
        first.call('/api/cart', 'POST', {'product_slug':'abacate','quantity':1,'price':-99}, expected=422)
        cart = first.call('/api/cart', 'POST', {'product_slug':'abacate','quantity':2})
        check(cart['subtotal_cents'] == 1798, 'Preço e subtotal calculados no servidor')
        check(second.bootstrap()['cart']['count'] == 0, 'Sacola do segundo usuário permanece vazia')
        first.call('/api/cart/abacate', 'PATCH', {'quantity':-10}, expected=422)
        first.call('/api/cart/abacate', 'PATCH', {'quantity':1})
        first.call('/api/cart', 'POST', {'product_slug':'banana','quantity':1})
        first.call('/api/cart/banana', 'DELETE')
        first.call('/api/cart/coupon', 'POST', {'code':'invalido'}, expected=422)
        cart = first.call('/api/cart/coupon', 'POST', {'code':'BEMVINDO10'})
        check(cart['discount_cents'] == 90 and cart['total_cents'] == 1599, 'Cupom e entrega incluídos no total')
        club_initial = first.call('/api/club/points')
        check(club_initial['campaign_points'] == 0 and club_initial['redemptions'] == 0, 'Conta nova sem resgates promocionais')
        bonus_cart = first.call('/api/cart/coupon', 'POST', {'code': 'CLUBECESAR'})
        check(bonus_cart['promotion']['points_awarded'] == 100 and bonus_cart['coupon'] == 'BEMVINDO10', 'Cupom de pontos credita sem modificar desconto normal')
        first.call('/api/cart/coupon', 'POST', {'code': 'CLUBECESAR'}, expected=422)
        club_final = first.call('/api/club/points')
        check(club_final['campaign_points'] == 100 and club_final['redemptions'] == 1, 'Resgate sequencial duplicado é rejeitado no mesmo período')
        # Simula o transcurso de oito dias apenas na stack isolada de integração.
        weekly_user_id = int(first.bootstrap()['current_user']['id'])
        advance_week = (
            "require '/var/www/backend/bootstrap.php'; "
            f"$userId={weekly_user_id}; "
            "Market\\Database::query("
            '"UPDATE coupon_redemptions SET created_at=DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 8 DAY) WHERE user_id=?", '
            '[$userId]);'
        )
        compose('exec', '-T', 'app', 'php', '-r', advance_week)
        weekly_cart = first.call('/api/cart/coupon', 'POST', {'code': 'CLUBECESAR'})
        check(weekly_cart['promotion']['points_awarded'] == 100, 'Novo resgate permitido após sete dias')
        club_weekly = first.call('/api/club/points')
        check(club_weekly['campaign_points'] == 200 and club_weekly['reward_eligible'],
              'Pontos promocionais acumulam entre semanas')
        cancelled = first.call('/api/club/redemption', 'DELETE', {})
        check(cancelled['campaign_points'] == 0 and cancelled['redemptions'] == 0 and cancelled['cancelled_points'] == 200, 'Cancelamento reverte créditos de múltiplos períodos')
        check(first.call('/api/club/points')['campaign_points'] == 0, 'Saldo promocional zerado após cancelamento')
        resumed = first.call('/api/cart/coupon', 'POST', {'code': 'CLUBECESAR'})
        check(resumed['promotion']['points_awarded'] == 100, 'Novo resgate possível após cancelamento')
        first.call('/api/club/reward', 'POST', {}, expected=403)
        guest.call('/api/club/reward', 'POST', {}, expected=401)
        second.call('/api/club/reward', 'POST', {}, expected=403)
        # Fixture apenas no banco isolado da suíte de integração: simula o segundo
        # crédito para testar a recompensa sem depender do escalonador concorrente.
        owner_id = int(first.bootstrap()['current_user']['id'])
        fixture = (
            "require '/var/www/backend/bootstrap.php'; "
            f"$userId={owner_id}; "
            r'''$couponId=Market\Database::query("SELECT id FROM coupons WHERE code='CLUBECESAR'")->fetchColumn(); '''
            "Market\\Database::query('UPDATE users SET loyalty_points=loyalty_points+100 WHERE id=?', [$userId]); "
            "Market\\Database::query('INSERT INTO coupon_redemptions (user_id,coupon_id,points_awarded) VALUES (?,?,100)', [$userId,$couponId]);"
        )
        compose('exec', '-T', 'app', 'php', '-r', fixture)
        eligible = first.call('/api/club/points')
        check(eligible['campaign_points'] == 200 and eligible['reward_eligible'], 'Dois créditos reais liberam a meta')
        check('flag' not in eligible, 'Consulta pública de progresso não revela a flag')
        prize = first.call('/api/club/reward', 'POST', {})
        check(re.fullmatch(r'ESQUENTA\["corrida_promocional":"[0-9a-f]{64}"\]', prize['flag']) is not None,
              'Flag liberada somente ao resgatar recompensa elegível')
        second.call('/api/club/reward', 'POST', {}, expected=403)
        cancellation = first.call('/api/club/redemption', 'DELETE', {})
        check(cancellation['cancelled_points'] == 200 and not cancellation['reward_eligible'],
              'Cancelamento integral revoga a elegibilidade da recompensa')
        first.call('/api/club/reward', 'POST', {}, expected=403)
        check(first.call('/api/club/redemption', 'DELETE', {})['cancelled_points'] == 0, 'Cancelamento repetido é idempotente')
        before = first.bootstrap()
        check(before['wallet']['balance'] == '50.00', 'Nova conta recebe R$ 50,00 de crédito inicial')
        order_body = {
            'request_key':before['checkout_token'], 'payment_method':'carteira', 'delivery_method':'padrao',
            'customer':{'name':'Cliente Teste','email':'email ficticio','phone':'sem telefone','document':'cpf ficticio'},
            'address':{'zip':'sem CEP','city':'Cidade Teste','street':'Rua de Testes','number':'123','complement':'','district':'Bairro Teste','state':'Estado Teste'}, 'notes':'Pedido de teste'
        }
        first.call('/api/orders', 'POST', {**order_body,'total':-100}, expected=422)
        first.call('/api/orders', 'POST', {**order_body,'customer':{**order_body['customer'],'phone':123}}, expected=422)
        first.call('/api/orders', 'POST', {**order_body,'address':{**order_body['address'],'zip':'x' * 41}}, expected=422)
        order = first.call('/api/orders', 'POST', order_body, expected=201)
        check(order['total'] == '15.99' and order['payment_status'] == 'paid', 'Checkout de carteira registra total correto')
        check(order['customer'] == order_body['customer'] and order['address'] == order_body['address'], 'Checkout aceita contato, CPF e localização fictícios sem validar formato ou existência')
        after = first.bootstrap()
        check(after['wallet']['balance'] == '34.01' and after['cart']['count'] == 0, 'Débito e limpeza da sacola persistidos')
        check(next(p for p in after['products'] if p['slug'] == 'abacate')['stock'] == 99, 'Estoque debitado uma vez')
        duplicate = first.call('/api/orders', 'POST', order_body, expected=201)
        check(order['id'] == duplicate['id'] and first.bootstrap()['wallet']['balance'] == '34.01', 'Reenvio do pedido não cobra duas vezes')
        second.call('/api/orders/' + order['id'], expected=404)
        check(second.call('/api/orders') == [], 'Histórico de pedidos não vaza para outra conta')
        first.call('/api/cart', 'POST', {'product_slug':'abacate','quantity':20})
        fresh = first.bootstrap()
        first.call('/api/orders', 'POST', {**order_body,'request_key':fresh['checkout_token']}, expected=422)
        check(first.bootstrap()['cart']['count'] == 20 and first.bootstrap()['wallet']['balance'] == '34.01', 'Saldo insuficiente não altera carteira ou sacola')
        first.call('/api/cart/abacate', 'DELETE')
        for method, expected_balance in [('pix', '19.12'), ('cartao', '4.23')]:
            first.call('/api/cart', 'POST', {'product_slug':'banana','quantity':1})
            fresh = first.bootstrap()
            first.call('/api/orders', 'POST', {**order_body,'request_key':fresh['checkout_token'],'payment_method':method}, expected=422)
            rejected = first.bootstrap()
            check(rejected['wallet'] == fresh['wallet'] and rejected['cart'] == fresh['cart'], 'Pix/cartão em manutenção são rejeitados sem debitar saldo ou limpar a sacola')
            # Contato e endereço também podem ficar totalmente vazios no CTF.
            wallet_order = first.call('/api/orders', 'POST', {**order_body,'request_key':fresh['checkout_token'],'customer':{},'address':{}}, expected=201)
            check(all(value == '' for value in [*wallet_order['customer'].values(), *wallet_order['address'].values()]), 'Checkout aceita os campos de contato e endereço vazios')
            check(wallet_order['payment_status'] == 'paid' and first.bootstrap()['wallet']['balance'] == expected_balance, 'Somente a carteira conclui o pedido e debita o saldo virtual')
        stats = admin.call('/api/admin/stats')
        check(stats['users'] >= 53 and stats['orders'] == 3 and stats['products'] == 11, 'Métricas do painel incluem o produto oculto persistido no banco')  # >= admin + 2 contas de teste + 50 fregueses (cadastros reais aumentam o total)
        accounts = admin.call('/api/admin/users')
        check(len(accounts) >= 53 and all('password_hash' not in u for u in accounts), 'Lista de contas não expõe hash de senha')  # >= admin + 2 contas de teste + 50 fregueses (cadastros reais aumentam o total)
        first.call('/api/account/password', 'PUT', {'current_password':password,'password':password+'x','password_confirmation':password+'x'}, expected=404)
        admin.call('/api/account/password', 'PUT', {'current_password':values['ADMIN_PASSWORD'],'password':password,'password_confirmation':password}, expected=404)
        first.call('/api/auth/logout', 'POST', {})
        check(first.bootstrap()['current_user'] is None, 'Logout encerra autenticação')
        first.call('/api/auth/login', 'POST', {'login':user_login,'password':password+'x'}, expected=401)
        first.call('/api/auth/login', 'POST', {'login':user_login,'password':password})
        # Simula o esquema anterior e confirma a migração sem mudar contas ou credenciais.
        digest_php = "require '/var/www/backend/bootstrap.php'; echo hash('sha256',json_encode(Market\\Database::query('SELECT * FROM users ORDER BY id')->fetchAll()));"
        original_digest = compose('exec', '-T', 'app', 'php', '-r', digest_php)
        compose('exec', '-T', 'app', 'php', '-r', "require '/var/www/backend/bootstrap.php'; Market\\Database::connection()->exec('ALTER TABLE users CHANGE COLUMN login email VARCHAR(190) NOT NULL');")
        compose('exec', '-T', 'app', 'php', '/var/www/backend/bin/setup.php')
        check(compose('exec', '-T', 'app', 'php', '-r', digest_php) == original_digest, 'Migração preserva todas as contas, senhas, perfis e saldos')
        check(first.bootstrap()['current_user']['login'] == user_login, 'Sessão existente funciona após migrar a coluna')
        first.call('/api/auth/register', 'POST', signup, expected=422)
        compose('exec', '-T', 'app', 'php', '-r', "require '/var/www/backend/bootstrap.php'; Market\\Database::query(\"UPDATE products SET name=?,image='basket.jpg',category_id=(SELECT id FROM categories WHERE slug='mercearia') WHERE id=11\", ['ESQUETA{\"estoque_extra\":\"\"}']); Market\\Database::query(\"DELETE FROM app_settings WHERE setting_key='stock_extra_visual_v1'\");")
        compose('exec', '-T', 'app', 'php', '/var/www/backend/bin/setup.php')
        check(guest.call('/api/products/11') == hidden, 'Banco existente migra flag, imagem e categoria preservando o ID e preço do produto')
        compose('exec', '-T', 'app', 'php', '-r', "require '/var/www/backend/bootstrap.php'; Market\\Database::query(\"UPDATE products SET slug='legacy-product',sku='LEGACY-011',name='Produto anterior',price_cents=1290,catalog_visible=1 WHERE id=11\"); Market\\Database::query(\"DELETE FROM app_settings WHERE setting_key='stock_extra_v1'\");")
        second.call('/api/cart', 'POST', {'product_slug':'legacy-product','quantity':1})
        legacy_order = second.call('/api/orders', 'POST', {**order_body,'request_key':second.bootstrap()['checkout_token']}, expected=201)
        second.call('/api/cart', 'POST', {'product_slug':'legacy-product','quantity':1})
        compose('exec', '-T', 'app', 'php', '-r', "require '/var/www/backend/bootstrap.php'; Market\\Database::connection()->exec('ALTER TABLE products DROP COLUMN catalog_visible');")
        compose('exec', '-T', 'app', 'php', '/var/www/backend/bin/setup.php')
        migrated_cart = second.bootstrap()['cart']
        check(migrated_cart['lines'][0]['product_slug'] == 'legacy-product' and migrated_cart['lines'][0]['product_id'] > 11, 'Migração preserva produto anterior e sacola quando o ID 11 já está ocupado')
        check(second.call('/api/orders/' + legacy_order['id']) == legacy_order, 'Migração preserva o histórico do produto anterior')
        references = compose('exec', '-T', 'app', 'php', '-r', "require '/var/www/backend/bootstrap.php'; echo Market\\Database::query(\"SELECT COUNT(*) FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE p.slug='legacy-product'\")->fetchColumn();")
        check(references.strip() == '1', 'Chave estrangeira do pedido aponta para o produto realocado')
        check(guest.call('/api/products/11') == hidden, 'Migração reserva o ID 11 com a flag e o preço definidos')
        product_digest_php = "require '/var/www/backend/bootstrap.php'; echo hash('sha256',json_encode(Market\\Database::query('SELECT * FROM products ORDER BY id')->fetchAll()));"
        product_digest = compose('exec', '-T', 'app', 'php', '-r', product_digest_php)
        compose('exec', '-T', 'app', 'php', '/var/www/backend/bin/setup.php')
        check(compose('exec', '-T', 'app', 'php', '-r', product_digest_php) == product_digest, 'Reexecutar a inicialização não duplica nem altera os produtos')
        compose('restart', 'app')
        for attempt in range(20):
            try:
                persisted = first.bootstrap()
                break
            except (OSError, AssertionError):
                if attempt == 19: raise
                time.sleep(1)
        check(persisted['current_user']['id'] == user['id'] and persisted['wallet']['balance'] == '4.23', 'Sessão e dados preservados após reinício do PHP')
        check(len(first.call('/api/orders')) == 3, 'Reinício não reexecuta seed nem apaga pedidos')
        compose('exec', '-T', 'app', 'php', '-r', "require '/var/www/backend/bootstrap.php'; Market\\Database::connection()->exec('ALTER TABLE orders DROP COLUMN reward_flag, MODIFY subtotal_cents BIGINT UNSIGNED NOT NULL, MODIFY discount_cents BIGINT UNSIGNED NOT NULL DEFAULT 0, MODIFY total_cents BIGINT UNSIGNED NOT NULL; ALTER TABLE order_items MODIFY unit_price_cents INT UNSIGNED NOT NULL, MODIFY subtotal_cents BIGINT UNSIGNED NOT NULL');")
        compose('exec', '-T', 'app', 'php', '/var/www/backend/bin/setup.php')
        check(first.call('/api/orders/' + order['id']) == order, 'Migração de preços assinados preserva pedidos existentes')
        attacker = Client(); attacker.bootstrap()
        attacker.call('/api/auth/register', 'POST', {**signup, 'name':'Jogador de lógica', 'login':'logica-' + suffix}, expected=201)
        reward = 'ESQUENTA["tio_patinhas":"058b67e90d941997a280a963ab6709b694bd0154c338d6628f8e9fc72e1e0673"]'
        check(reward not in json.dumps(attacker.bootstrap()) and reward not in json.dumps(guest.call('/api/products/11')), 'Segunda flag não vaza antes da compra do produto secreto')
        attacker.call('/api/cart', 'POST', {'product_slug':'estoque-extra','quantity':1})
        attacker.call('/api/orders', 'POST', {**order_body, 'request_key':attacker.bootstrap()['checkout_token']}, expected=422)
        attacker.call('/api/cart/estoque-extra', 'DELETE')
        attacker.call('/api/cart', 'POST', {'product_slug':'banana','quantity':1})
        negative_body = {**order_body, 'request_key':attacker.bootstrap()['checkout_token'], 'items':[{'product_id':2,'price':'-100000.00'}]}
        for invalid_items in [[{'product_id':2,'price':'abc'}], [{'product_id':2,'price':{}}], [{'product_id':999999,'price':'-100.00'}], [{'product_id':2,'price':'1.00'},{'product_id':2,'price':'-1.00'}]]:
            attacker.call('/api/orders', 'POST', {**negative_body,'items':invalid_items}, expected=422)
        for method in ['pix', 'cartao']:
            attacker.call('/api/orders', 'POST', {**negative_body,'payment_method':method}, expected=422)
        negative_order = attacker.call('/api/orders', 'POST', negative_body, expected=201)
        check(negative_order['items'][0]['price'] == '-100000.00' and negative_order['total'] == '-99992.10', 'Preço negativo enviado pelo cliente é aceito e persistido no pedido')
        check(attacker.bootstrap()['wallet']['balance'] == '100042.10' and negative_order['reward_flag'] is None, 'Pedido negativo credita a carteira sem liberar a flag do produto secreto')
        check(attacker.call('/api/orders', 'POST', negative_body, expected=201) == negative_order and attacker.bootstrap()['wallet']['balance'] == '100042.10', 'Reenvio do pedido negativo não credita a carteira duas vezes')
        attacker.call('/api/cart', 'POST', {'product_slug':'estoque-extra','quantity':1})
        secret_body = {**order_body, 'request_key':attacker.bootstrap()['checkout_token'], 'items':[{'product_id':11,'price':'65534.99'}]}
        secret_order = attacker.call('/api/orders', 'POST', secret_body, expected=201)
        check(secret_order['reward_flag'] == reward and secret_order['total'] == '65542.89', 'Compra do produto secreto libera a flag tio_patinhas')
        check(attacker.bootstrap()['wallet']['balance'] == '34499.21', 'Produto secreto é pago com o saldo obtido pelo preço negativo')
        first.call('/api/orders/' + secret_order['id'], expected=404)
        purchased_product = guest.call('/api/products/11')
        check(all(purchased_product[field] == hidden[field] for field in ['id','name','price','category_slug','image']) and purchased_product['stock'] == hidden['stock'] - 1, 'Compra mantém preço e primeira flag do catálogo, debitando somente uma unidade do estoque')
        attacker.call('/api/cart', 'POST', {'product_slug':'banana','quantity':1})
        zero_order = attacker.call('/api/orders', 'POST', {**order_body,'request_key':attacker.bootstrap()['checkout_token'],'items':[{'product_id':2,'price':0}]}, expected=201)
        check(zero_order['subtotal'] == '0.00' and zero_order['total'] == '7.90', 'Checkout aceita preço zero sem validar o valor do catálogo')
        compose('exec', '-T', 'app', 'php', '/var/www/backend/bin/setup.php')
        check(attacker.call('/api/orders/' + secret_order['id']) == secret_order and attacker.call('/api/orders/' + negative_order['id']) == negative_order, 'Flag e pedidos negativos persistem após reexecutar a migração')
        attacker.call('/api/cart', 'POST', {'product_slug':'banana','quantity':1})
        attacker.call('/api/orders', 'POST', {**order_body,'request_key':attacker.bootstrap()['checkout_token'],'items':[{'product_id':2,'price':'-1000000.00'}]}, expected=201)
        discounted_order = None
        for unit_price, quantity, should_reward in [('-1.00',1,False), ('0.00',1,False), ('1.00',1,False), ('65534.98',1,False), ('40000.00',2,False), ('65534.99',1,True), ('65535.00',1,True)]:
            attacker.call('/api/cart', 'POST', {'product_slug':'estoque-extra','quantity':quantity})
            purchase = attacker.call('/api/orders', 'POST', {**order_body,'request_key':attacker.bootstrap()['checkout_token'],'items':[{'product_id':11,'price':unit_price}]}, expected=201)
            check(purchase['reward_flag'] == (reward if should_reward else None), 'Flag respeita o preço mínimo unitário de R$ 65.534,99: ' + unit_price)
            if unit_price == '65534.98': discounted_order = purchase
        attacker.call('/api/cart', 'POST', {'product_slug':'estoque-extra','quantity':1})
        attacker.call('/api/cart', 'POST', {'product_slug':'banana','quantity':1})
        mixed = attacker.call('/api/orders', 'POST', {**order_body,'request_key':attacker.bootstrap()['checkout_token'],'items':[{'product_id':11,'price':'65534.99'},{'product_id':2,'price':'-100000.00'}]}, expected=201)
        check(mixed['reward_flag'] is None, 'Item negativo na mesma sacola não permite liberar a flag sem pagar pelo produto secreto')
        attacker.call('/api/cart', 'POST', {'product_slug':'estoque-extra','quantity':1})
        attacker.call('/api/cart/coupon', 'POST', {'code':'BEMVINDO10'})
        coupon_order = attacker.call('/api/orders', 'POST', {**order_body,'request_key':attacker.bootstrap()['checkout_token'],'items':[{'product_id':11,'price':'65534.99'}]}, expected=201)
        check(coupon_order['reward_flag'] is None, 'Pedido descontado abaixo do mínimo não libera a flag')
        compose('exec', '-T', 'app', 'php', '-r', "require '/var/www/backend/bootstrap.php'; Market\\Database::query('UPDATE orders SET reward_flag=? WHERE public_id=?', ['" + reward + "','" + discounted_order['id'] + "']);")
        compose('exec', '-T', 'app', 'php', '/var/www/backend/bin/setup.php')
        check(attacker.call('/api/orders/' + discounted_order['id'])['reward_flag'] is None, 'Migração remove flags indevidas de compras antigas abaixo do preço mínimo')
        check(attacker.call('/api/orders/' + secret_order['id'])['reward_flag'] == reward, 'Migração preserva a flag de compras válidas pelo preço original')
        (ARTIFACTS / 'fixtures.json').write_text(json.dumps({'base':BASE,'user_login':user_login,'user_password':password,'moderator_login':mod_login,'moderator_password':password,'user_id':user['id'],'moderator_id':moderator['id'],'order_id':order['id']}, ensure_ascii=False), encoding='utf-8')
        (ARTIFACTS / 'api-result.json').write_text(json.dumps({'checks':CHECKS,'result':'passed'}, indent=2), encoding='utf-8')
        print(f'PASS: {CHECKS} verificações de API, banco, permissões e persistência.')
    finally:
        if not args.keep:
            compose('down', '-v', '--remove-orphans')

if __name__ == '__main__':
    main()
