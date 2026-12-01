"""Non-destructive XSS verifier checks against the running app (default :8081)."""
from concurrent.futures import ThreadPoolExecutor
import os
import re
import threading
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

def submit(client, path):
    started = time.monotonic()
    job = client.call('/api/challenges/xss', 'POST', {'path': path}, expected=202)
    return job, time.monotonic() - started

def wait_for_job(client, job, timeout=15):
    deadline = time.monotonic() + timeout
    while time.monotonic() < deadline:
        result = client.call('/api/challenges/xss/status', 'POST', {'job_id': job['job_id']})
        if result['state'] not in ('queued', 'running'):
            return result
        time.sleep(.2)
    raise AssertionError(f"XSS job {job['job_id']} did not finish within {timeout}s")

fixed = '/produtos?' + urllib.parse.urlencode({'q': '<img src=x onerror=alert(1)>'})
fixed_job, submit_time = submit(first, fixed)
assert re.fullmatch(r'[a-f0-9-]{36}', fixed_job['job_id']) and submit_time < 1.0
first.call('/api/challenges/xss', 'POST', {'path': '/produtos'}, expected=429)
first.call('/api/challenges/xss/status', 'POST', {'job_id': fixed_job['job_id']}, expected=419, token=False)
failed = wait_for_job(first, fixed_job)
assert failed['state'] == 'complete' and not failed['solved'] and failed['session_cookie'] is None

# Saturate all Chromium slots with non-solving attempts. PHP must still serve
# unrelated API traffic while those browser checks wait for their deadline.
slow_clients = [integration.Client() for _ in range(6)]
for client in slow_clients:
    client.bootstrap()
barrier = threading.Barrier(7)
slow_path = '/produtos?' + urllib.parse.urlencode({'q': '<img src=x>'})

def start_slow(client):
    barrier.wait()
    return submit(client, slow_path)

with ThreadPoolExecutor(max_workers=6) as pool:
    futures = [pool.submit(start_slow, client) for client in slow_clients]
    barrier.wait()
    time.sleep(.3)
    started = time.monotonic()
    other.bootstrap()
    unrelated_api_time = time.monotonic() - started
    assert unrelated_api_time < 2.0, f'Bootstrap blocked for {unrelated_api_time:.2f}s during XSS checks'
    slow_jobs = [future.result(timeout=3)[0] for future in futures]
    assert all(job['state'] in ('queued', 'running') for job in slow_jobs)

for client, job in zip(slow_clients, slow_jobs):
    result = wait_for_job(client, job)
    assert result['state'] == 'complete' and not result['solved']

payload = '/produtos?' + urllib.parse.urlencode({'q': '<img src=x onerror=alert(document.cookie)>'})
solving_job, submit_time = submit(first, payload)
assert submit_time < 1.0, f'XSS enqueue took {submit_time:.2f}s'
solved = wait_for_job(first, solving_job)
assert solved['solved'] and re.fullmatch(r'xss_reward_session=[a-f0-9]{16,128}', solved['session_cookie'], re.I)
first.call('/xss-session', expected=404, raw=True)
reward = integration.Client()
rewarded, _ = reward.call('/xss-session', expected=200, raw=True, cookie_header=solved['session_cookie'])
assert rewarded.startswith('ESQUENTA[')
reward.call('/xss-session', expected=404, raw=True, cookie_header=solved['session_cookie'])
assert first.call('/api/challenges/xss') == {'solved': False, 'flag': None}
other.call('/api/challenges/xss/status', 'POST', {'job_id': solving_job['job_id']}, expected=404)
other.call('/api/challenges/xss')
assert rewarded not in str(other.bootstrap())
other_job, _ = submit(other, payload)
other_result = wait_for_job(other, other_job)
assert other_result['solved'] and other_result['session_cookie'] != solved['session_cookie']
first.call('/api/auth/logout', 'POST', {})
assert first.call('/api/challenges/xss') == {'solved': False, 'flag': None}
print(f'PASS: async native-cookie XSS checks, bounded Chromium jobs, session-bound flag, and unrelated bootstrap stayed responsive ({unrelated_api_time:.3f}s)')
