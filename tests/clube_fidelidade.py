"""Verificações do desafio Clube Cesar (flag `freguesia`) contra a aplicação em execução (padrão :8081).

python tests/clube_fidelidade.py
CLUBE_TEST_BASE=http://127.0.0.1:18081 python tests/clube_fidelidade.py   # stack de integration.py --keep

Cria uma conta comum descartável; não altera fregueses nem o administrador.
"""
import hashlib
import os
import secrets
import integration

integration.BASE = os.environ.get('CLUBE_TEST_BASE', 'http://127.0.0.1:8081')
values = dict(line.split('=', 1) for line in (integration.ROOT / '.env').read_text(encoding='utf-8-sig').splitlines() if line and not line.startswith('#') and '=' in line)
FLAG = 'ESQUENTA["freguesia":"' + hashlib.sha256(b'freguesia').hexdigest() + '"]'
FLAG_ID = 33

def clube(client, query, expected=200):
    return client.call('/painel-administrativo/fidelidade' + query, expected=expected, raw=True)

guest = integration.Client(); guest.bootstrap()
body, _ = clube(guest, f'?user_id={FLAG_ID}', expected=401)
assert FLAG not in body

user = integration.Client(); user.bootstrap()
password = 'Teste-' + secrets.token_urlsafe(16)
user.call('/api/auth/register', 'POST', {'name': 'Conta de teste', 'login': f'clube-{secrets.token_hex(5)}', 'password': password, 'password_confirmation': password}, expected=201)
body, _ = clube(user, f'?user_id={FLAG_ID}', expected=403)
assert FLAG not in body

admin = integration.Client(); admin.bootstrap()
admin_user = admin.call('/api/auth/login', 'POST', {'login': values.get('ADMIN_LOGIN', values.get('ADMIN_EMAIL', 'admin')), 'password': values['ADMIN_PASSWORD']})['user']
assert admin_user['id'] == 1
page, _ = admin.call('/painel-administrativo', raw=True)
assert 'action="/painel-administrativo/fidelidade"' in page and 'name="user_id" value=""' in page and FLAG not in page

body, headers = clube(admin, '?user_id=1')
assert headers['Content-Type'].startswith('text/html') and 'no-store' in headers['Cache-Control']
assert 'name="user_id" value="1"' in body and 'Pontos acumulados' in body and FLAG not in body

# Enumeração sobre as contas fixas semeadas (admin id 1 + fregueses 2..51, sempre contíguas).
# Cadastros reais recebem ids >= 52, fora deste intervalo e sem a flag — então o teste é estável.
hits = []
for user_id in range(1, 52):
    body, _ = clube(admin, f'?user_id={user_id}')
    assert f'name="user_id" value="{user_id}"' in body and 'Pontos acumulados' in body
    if FLAG in body: hits.append(user_id)
assert hits == [FLAG_ID], hits

for query in ['', '?user_id=', '?user_id=0', '?user_id=-1', '?user_id=abc', '?user_id=33.0', '?user_id[]=33']:
    body, _ = clube(admin, query)
    assert 'Informe um identificador de freguês válido.' in body and FLAG not in body, query
body, _ = clube(admin, '?user_id=999999')
assert 'Nenhum freguês com esse identificador.' in body and FLAG not in body

# A flag é gerada na resposta: não aparece nas APIs do painel nem na página /painel-administrativo.
assert FLAG not in str(admin.call('/api/admin/users')) and FLAG not in str(admin.call('/api/admin/stats'))
print('PASS: rota exige admin, flag só no user_id 33 (1..51), ids inválidos/inexistentes sem flag, flag fora do banco e das APIs')
