"""Authenticated acceptance workload for a local, disposable MyScent installation."""
import collections
import concurrent.futures
import csv
import http.cookiejar
import json
import math
import os
import pathlib
import re
import secrets
import statistics
import threading
import time
from urllib.parse import urlencode, urlsplit
from urllib.request import build_opener, HTTPCookieProcessor, Request

base = os.environ['MYSCENT_LOAD_URL'].rstrip('/')
if urlsplit(base).hostname not in {'localhost', '127.0.0.1'}:
    raise SystemExit('Load tests require a local test endpoint.')
offer = int(os.environ['MYSCENT_LOAD_OFFER'])
password = pathlib.Path(os.environ['MYSCENT_LOAD_PASSWORD_FILE']).read_text().strip()
out = pathlib.Path(os.environ['MYSCENT_LOAD_OUTPUT'])
duration = int(os.environ.get('MYSCENT_LOAD_SECONDS', '600'))
users = 20
warmup = int(os.environ.get('MYSCENT_LOAD_WARMUP', '15'))
barrier = threading.Barrier(users, timeout=60)
clock = {}


def start():
    clock['from'] = time.monotonic() + warmup
    clock['until'] = clock['from'] + duration


barrier = threading.Barrier(users, action=start, timeout=60)


def field(page, key):
    return re.search(r'name="' + key + '" value="([^"]+)', page)[1]


def actor(index):
    client = build_opener(HTTPCookieProcessor(http.cookiejar.CookieJar()))
    samples = []

    def req(path, data=None, headers=None, category=None, check=None):
        begun = time.monotonic()
        result = ''
        error = ''
        try:
            request = Request(base + path, urlencode(data).encode() if data else None, headers or {})
            with client.open(request, timeout=20) as response:
                result = response.read().decode()
            if check and not check(result):
                error = 'unexpected response'
        except Exception as exc:
            error = type(exc).__name__
        if category and clock['from'] <= begun < clock['until']:
            samples.append((category, round((time.monotonic() - begun) * 1000, 3), error))
        return result if not error else ''

    landing = req('/account.php')
    account = req('/account.php', dict(csrf=field(landing, 'csrf'), action='login',
                                      email=f'load-{index}@example.test', password=password))
    if 'Мой профиль' not in account:
        raise RuntimeError(f'Test login failed for worker {index}')
    csrf = field(account, 'csrf')
    barrier.wait()
    while time.monotonic() < clock['until']:
        req('/', category='catalog', check=lambda html: 'data-name=' in html)
        req('/?aroma=4', category='detail', check=lambda html: 'Ambragio' in html)
        added = req('/cart.php', dict(csrf=csrf, action='add', offer=offer),
                    {'X-Cart-View': 'count'}, 'cart_add',
                    lambda html: json.loads(html).get('count') == 1)
        if added:
            cart = req('/cart.php', category='cart_open', check=lambda html: 'name="snapshot"' in html)
            if cart:
                # The handler redirects after the commit. The resulting order history is part of the measured HTTP flow.
                req('/cart.php', dict(csrf=csrf, action='checkout', name='Покупатель',
                                      phone='79990000000', address='Проверочный адрес', method='Самовывоз',
                                      request_key=field(cart,'request_key'), snapshot=field(cart,'snapshot')),
                    category='checkout', check=lambda html: 'Заказ оформлен' in html)
        time.sleep(1.0)
    return samples


with concurrent.futures.ThreadPoolExecutor(max_workers=users) as pool:
    rows = [row for result in pool.map(actor,range(users)) for row in result]
groups = collections.defaultdict(list)
for route, ms, error in rows:
    groups[route].append((ms,error))
out.mkdir(parents=True,exist_ok=True)
with (out/'load-samples.csv').open('w',newline='') as file:
    writer=csv.writer(file)
    writer.writerow(['route','ms','error'])
    writer.writerows(rows)
metrics={}
for route, values in sorted(groups.items()):
    ok=sorted(ms for ms,error in values if not error)
    metrics[route]={'requests':len(values),'errors':len(values)-len(ok)}
    if ok:
        metrics[route].update(mean_ms=round(statistics.mean(ok),2),
                              p95_ms=round(ok[math.ceil(.95*len(ok))-1],2), max_ms=max(ok))
report={'duration_seconds':duration,'warmup_seconds':warmup,'users':users,'total':len(rows),
        'errors':sum(bool(row[2]) for row in rows),'routes':metrics}
(out/'load-summary.json').write_text(json.dumps(report,indent=2)+'\n')
print(json.dumps(report,indent=2))
