"""Profile upload CTF regression checks against integration.py --keep fixtures."""
import base64
import json
import urllib.request
import urllib.parse
from pathlib import Path
import integration

fixtures = json.loads((Path(__file__).parent / '.artifacts/fixtures.json').read_text(encoding='utf-8'))
integration.BASE = fixtures['base']
client = integration.Client()
client.bootstrap()
client.call('/api/auth/login', 'POST', {'login': fixtures['user_login'], 'password': fixtures['user_password']})

def upload(actor, filename, data, expected=200, csrf=True):
    boundary = 'profile-ctf-test-boundary'
    body = (f'--{boundary}\r\nContent-Disposition: form-data; name="photo"; filename="{filename}"\r\nContent-Type: image/png\r\n\r\n'.encode()
            + data + f'\r\n--{boundary}--\r\n'.encode())
    headers = {'Content-Type': f'multipart/form-data; boundary={boundary}'}
    if csrf:
        headers['X-CSRF-Token'] = actor.csrf
    request = urllib.request.Request(integration.BASE + '/api/account/photo', body, headers)
    try:
        response = actor.opener.open(request, timeout=20)
    except urllib.error.HTTPError as error:
        response = error
    assert response.code == expected, (response.code, response.read()[:200])
    payload = json.load(response)
    if expected == 200:
        assert response.headers['X-Powered-By'].startswith('PHP/')
        return payload['data']['avatar_url']

png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0QAAAABJRU5ErkJggg==')
url = upload(client, 'photo.png', png)
assert client.opener.open(integration.BASE + url).read() == png
assert client.bootstrap()['current_user']['avatar_url'] == url
first_url = url
replaced = upload(client, 'other.png', png)
assert urllib.parse.urlsplit(replaced).path == urllib.parse.urlsplit(first_url).path
assert replaced != first_url
upload(client, 'photo.png', png, 419, csrf=False)
guest = integration.Client()
guest.bootstrap()
upload(guest, 'photo.png', png, 401)
upload(client, 'photo.png', b'not an image', 422)
upload(client, 'photo.php', b'<?php echo "bad"; ?>', 422)
upload(client, 'photo.svg', b'<svg></svg>', 422)
upload(client, 'photo.png', png[:16] + (65).to_bytes(4, 'big') + png[20:], 422)
upload(client, 'photo.png', b'x' * 262145, 422)
url = upload(client, 'photo.png.php', b'<?php echo "PROFILE_PHP_EXECUTED"; ?>')
assert urllib.parse.urlsplit(url).path.endswith('.png.php')
assert urllib.parse.urlsplit(url).path.split('/')[-1].split('.')[0] == urllib.parse.urlsplit(first_url).path.split('/')[-1].split('.')[0]
challenge_response = client.opener.open(integration.BASE + url).read()
assert challenge_response.startswith(b'ESQUENTA:')
assert b'PROFILE_PHP_EXECUTED' not in challenge_response
missing_path = urllib.parse.urlsplit(url).path.replace(urllib.parse.urlsplit(url).path.split('/')[-1].split('.')[0], '0' * 32)
client.call(missing_path, expected=404, raw=True)
client.call(urllib.parse.urlsplit(first_url).path, expected=404, raw=True)
assert client.bootstrap()['current_user']['avatar_url'] == url
other = integration.Client()
other.bootstrap()
other.call('/api/auth/login', 'POST', {'login':fixtures['moderator_login'], 'password':fixtures['moderator_password']})
other_url = upload(other, 'photo.png', png)
assert urllib.parse.urlsplit(other_url).path != urllib.parse.urlsplit(first_url).path
final_url = upload(client, 'final.png', png)
client.call(urllib.parse.urlsplit(url).path, expected=404, raw=True)
assert client.bootstrap()['current_user']['avatar_url'] == final_url
assert other.bootstrap()['current_user']['avatar_url'] == other_url
assert guest.bootstrap()['current_user'] is None
print('PASS: stable account photo ID, replacement/deletion, account isolation, cache version, persistence, double-extension flag without PHP execution, limits, CSRF and authentication')
