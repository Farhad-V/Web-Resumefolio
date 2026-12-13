"""Fixture broker: credentials/TLS stay here; native Git runs in another container.

The private HTTP backend is a test network boundary, not deployment-grade RPC.
No expiry releases SQL reservations. Unknown outcomes require explicit reconciliation.
"""
import json
import os
import uuid
import urllib.request
import urllib.error
from common import ROOT, REPO


def open_request(url, data=None, headers=None, timeout=26):
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *_):
            return None
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect())
    return opener.open(urllib.request.Request(url, data=data, headers=headers or {}), timeout=timeout)


def measurement(require_clean=True):
    with open_request('http://git-worker:8080/measurement', timeout=3) as response:
        value = json.loads(response.read(4096))
    if type(value.get('bytes')) is not int or value['bytes'] < 0 or (require_clean and value.get('cleanupConfirmed') is not True):
        raise ValueError('Worker not idle/clean')
    return value['bytes']


def ledger(action, operation, **values):
    url = os.environ.get('GIT_LEDGER_URL')
    if url != 'http://identity-forge:8000/api/git/storage':
        raise ValueError('Unexpected ledger endpoint')
    authorization = values.pop('authorization', None)
    headers = {'Content-Type': 'application/json', 'Accept': 'application/json',
               'X-Git-Ledger-Service': (ROOT / 'ledger-secret').read_text()}
    if authorization:
        headers['Authorization'] = authorization
    with open_request(url, json.dumps({'action': action, 'operationId': operation, **values}).encode(), headers, 4) as response:
        result = json.loads(response.read(4096))['data']
    if result['operationId'] != operation or result['state'] not in ('reserved', 'uncertain', 'settled'):
        raise ValueError('Unexpected ledger response')
    return result


def save(operation, value):
    path = ROOT / ('ledger-' + operation + '.json')
    temporary = path.with_suffix('.next')
    temporary.write_text(json.dumps(value))
    temporary.chmod(0o600)
    os.replace(temporary, path)


def reconcile():
    # Container-exec-only operation, after native control confirms dead owned
    # processes and removes only their contained quarantine directories.
    after = measurement()
    count = 0
    for path in ROOT.glob('ledger-*.json'):
        row = json.loads(path.read_text())
        if row['state'] == 'settled':
            continue
        result = ledger('settle', row['operationId'], expectedVersion=row['version'],
                        afterBytes=after, cleanupConfirmed=True)
        save(row['operationId'], result)
        count += 1
    return count


def execute(handler, discovery, service, body, authorization):
    if os.environ.get('GIT_NATIVE_FIXTURE') == 'true' and not discovery and service == 'git-receive-pack':
        from native_gateway import execute as native_execute
        return native_execute(handler, body, authorization)
    operation = None
    row = None
    native_started = False
    try:
        if os.environ.get('GIT_LEDGER_URL') and not discovery and service == 'git-receive-pack':
            before = measurement(require_clean=False)
            operation = str(uuid.uuid4())
            # Journal intent before any external side effect. A lost reserve
            # response retains its charge and can be reconciled by operation ID.
            row = {'operationId': operation, 'version': 1, 'state': 'reserved'}
            save(operation, row)
            row = ledger('reserve', operation, repositoryId=REPO, beforeBytes=before,
                         growthBytes=4194304, authorization=authorization)
            save(operation, row)
            if not row['created'] or row['state'] != 'reserved':
                return handler.fail(409)
        native_started = True
        with open_request('http://git-worker:8080/execute', body,
                          {'X-Service': service, 'X-Discovery': '1' if discovery else '0'}) as response:
            data = response.read(4194305)
            status = response.status
            content_type = response.headers.get('Content-Type', 'application/octet-stream')
        if len(data) > 4194304:
            raise ValueError('Native output bound')
        if operation:
            row = ledger('settle', operation, expectedVersion=row['version'], afterBytes=measurement(), cleanupConfirmed=True)
            save(operation, row)
        handler.send_response(status)
        handler.send_header('Content-Type', content_type)
        handler.send_header('Content-Length', str(len(data)))
        handler.send_header('Cache-Control', 'no-store')
        handler.end_headers()
        handler.wfile.write(data)
    except (OSError, ValueError, KeyError) as error:
        if operation and native_started:
            try:
                row = ledger('uncertain', operation, expectedVersion=row['version'])
                save(operation, row)
            except (OSError, ValueError, KeyError):
                pass  # SQL charge survives a lost acknowledgement/service outage.
        elif operation and isinstance(error, urllib.error.HTTPError) and error.code in (401, 403, 404, 409, 422, 429, 507):
            (ROOT / ('ledger-' + operation + '.json')).unlink(missing_ok=True)
        status = error.code if isinstance(error, urllib.error.HTTPError) and error.code in (401, 403, 409, 429, 507) else 503
        handler.fail(status)
