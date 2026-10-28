"""Testes reais de API com MariaDB em um projeto Compose descartável separado.

python tests/integration.py          # inicia, verifica e remove apenas a stack de teste
python tests/integration.py --keep   # preserva fixtures para o teste de navegador
"""
from __future__ import annotations

import argparse
import http.cookiejar
import json
import os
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

    def call(self, path, method='GET', body=None, expected=200, token=True, raw=False):
        headers = {'Accept': 'application/json'}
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
        for asset, mime in [('/css/style.css','text/css'), ('/js/api.js','javascript'), ('/js/script.js','javascript'), ('/js/conta.js','javascript'), ('/js/painel.js','javascript'), ('/imagens/favicon.svg','image/svg+xml')]:
            body, headers = guest.call(asset, raw=True)
            check(body and mime in headers['Content-Type'], 'Assets das novas pastas são servidos com o tipo correto')
        for path in ['/html/admin.html', '/html/gerenciar.html', '/html/conta.html', '/html/admin', '/js/ausente.js', '/css/ausente.css']:
            guest.call(path, expected=404, raw=True)
        for old, new in [('/style.css?v=1','/css/style.css?v=1'), ('/api.js','/js/api.js'), ('/script.js','/js/script.js'), ('/conta.js','/js/conta.js'), ('/painel.js','/js/painel.js')]:
            _, headers = guest.call(old, expected=308, raw=True)
            check(headers['Location'] == new, 'Caminho antigo de asset redireciona para a pasta correta')
        for page in ['', 'login', 'cadastro', 'categorias', 'produtos', 'hortifruti', 'produto', 'carrinho', 'checkout', 'conta', 'pedido', 'acesso-negado']:
            guest.call('/' + page, raw=True)
        for old, new in [('/index.html','/'), ('/conta.html','/conta'), ('/admin.html','/admin'), ('/gerenciar.html','/gerenciar'), ('/produto.html?id=banana','/produto?id=banana'), ('/login/','/login')]:
            _, legacy_headers = guest.call(old, expected=308, raw=True)
            check(legacy_headers['Location'].endswith(new), 'URL antiga redireciona para a rota canônica preservando parâmetros')
            destination = urllib.parse.urlsplit(urllib.parse.urljoin(BASE + old, legacy_headers['Location']))
            check(destination.netloc == urllib.parse.urlsplit(BASE).netloc, 'Redirecionamento preserva o host e a porta do Docker')
        _, headers = guest.call('/admin', expected=302, raw=True)
        check('/login' in headers['Location'], 'HTML do painel exige login')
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
        first.call('/admin', expected=403, raw=True)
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
        admin.call('/admin', raw=True)
        admin.call('/gerenciar', raw=True)
        _, legacy_headers = admin.call('/admin.html', expected=308, raw=True)
        check(legacy_headers['Location'].endswith('/admin'), 'HTML antigo do admin redireciona para a rota protegida')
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
        second.call('/api/products', 'POST', {**product_payload,'price':'-1.00'}, expected=422)
        second.call('/api/products', 'POST', {**product_payload,'old_price':'1.00'}, expected=422)
        created = second.call('/api/products', 'POST', product_payload, expected=201)
        check(created['price'] == '12.90' and created['stock'] == 10, 'Moderador publica produto com preço em centavos')
        check(any(p['slug'] == created['slug'] for p in guest.call('/api/products')), 'Produto publicado disponível ao visitante')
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
        check(stats['users'] == 3 and stats['orders'] == 3 and stats['products'] == 11, 'Métricas do painel refletem dados reais')
        accounts = admin.call('/api/admin/users')
        check(len(accounts) == 3 and all('password_hash' not in u for u in accounts), 'Lista de contas não expõe hash de senha')
        first.call('/api/account/password', 'PUT', {'current_password':'errada','password':password,'password_confirmation':password}, expected=422)
        first.call('/api/account/password', 'PUT', {'current_password':password,'password':password+'x','password_confirmation':password+'x'})
        first.call('/api/auth/logout', 'POST', {})
        check(first.bootstrap()['current_user'] is None, 'Logout encerra autenticação')
        first.call('/api/auth/login', 'POST', {'login':user_login,'password':password}, expected=401)
        first.call('/api/auth/login', 'POST', {'login':user_login,'password':password+'x'})
        # Simula o esquema anterior e confirma a migração sem mudar contas ou credenciais.
        digest_php = "require '/var/www/backend/bootstrap.php'; echo hash('sha256',json_encode(Market\\Database::query('SELECT * FROM users ORDER BY id')->fetchAll()));"
        original_digest = compose('exec', '-T', 'app', 'php', '-r', digest_php)
        compose('exec', '-T', 'app', 'php', '-r', "require '/var/www/backend/bootstrap.php'; Market\\Database::connection()->exec('ALTER TABLE users CHANGE COLUMN login email VARCHAR(190) NOT NULL');")
        compose('exec', '-T', 'app', 'php', '/var/www/backend/bin/setup.php')
        check(compose('exec', '-T', 'app', 'php', '-r', digest_php) == original_digest, 'Migração preserva todas as contas, senhas, perfis e saldos')
        check(first.bootstrap()['current_user']['login'] == user_login, 'Sessão existente funciona após migrar a coluna')
        first.call('/api/auth/register', 'POST', signup, expected=422)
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
        (ARTIFACTS / 'fixtures.json').write_text(json.dumps({'base':BASE,'user_login':user_login,'user_password':password+'x','moderator_login':mod_login,'moderator_password':password,'user_id':user['id'],'moderator_id':moderator['id'],'order_id':order['id']}, ensure_ascii=False), encoding='utf-8')
        (ARTIFACTS / 'api-result.json').write_text(json.dumps({'checks':CHECKS,'result':'passed'}, indent=2), encoding='utf-8')
        print(f'PASS: {CHECKS} verificações de API, banco, permissões e persistência.')
    finally:
        if not args.keep:
            compose('down', '-v', '--remove-orphans')

if __name__ == '__main__':
    main()
