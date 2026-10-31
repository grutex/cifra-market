"""Non-destructive XSS verifier checks against the running app (default :8081)."""
import os
import time
import urllib.parse
import integration

integration.BASE = os.environ.get('XSS_TEST_BASE', 'http://127.0.0.1:8081')
first, other = integration.Client(), integration.Client()
first.bootstrap()
other.bootstrap()
assert first.call('/api/challenges/xss') == {'solved': False, 'flag': None}
first.call('/api/products')
assert not any(c.name == 'market_ctf_xss' for c in first.cookies)
first.call('/api/challenges/xss', 'POST', {'path': '/produtos'}, expected=419, token=False)
first.call('/api/challenges/xss', 'POST', {'path': '/produtos', 'solved': True}, expected=422)
for path in ['https://example.com/produtos', '//example.com/produtos', '/api/bootstrap', '/produtos/../api/bootstrap']:
    first.call('/api/challenges/xss', 'POST', {'path': path}, expected=422)
fixed = '/produtos?' + urllib.parse.urlencode({'q': '<img src=x onerror=alert(1)>'})
assert first.call('/api/challenges/xss', 'POST', {'path': fixed}) == {'solved': False, 'flag': None}
first.call('/api/challenges/xss', 'POST', {'path': '/produtos'}, expected=429)
time.sleep(15)
payload = '/produtos?' + urllib.parse.urlencode({'q': '<img src=x onerror=alert(document.cookie)>'})
solved = first.call('/api/challenges/xss', 'POST', {'path': payload})
assert solved['solved'] and solved['flag']
assert first.call('/api/challenges/xss') == {'solved': False, 'flag': None}
assert other.call('/api/challenges/xss') == {'solved': False, 'flag': None}
assert solved['flag'] not in str(other.bootstrap())
assert other.call('/api/challenges/xss', 'POST', {'path': payload}) == solved
first.call('/api/auth/logout', 'POST', {})
assert first.call('/api/challenges/xss') == {'solved': False, 'flag': None}
print('PASS: native cookie alert, invalid alerts/URLs, CSRF, cooldown, fixed flag per successful POST only, no stored flag or flag cookie')
