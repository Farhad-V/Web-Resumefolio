"""Test-only HTTPS -> real SQL ticket -> Broker -> separate native worker.

TransportBackend deliberately models quota readback; it is NOT XfsBackend and
does not prove kernel quotas, launch fencing, host paths or production RPC.
Keys and journals remain in the gateway, outside the native worker namespace.
"""
import base64
import json
import threading
import urllib.error
import uuid
from common import ROOT, REPO
from gateway import open_request
from quota_broker import Broker, Journal, Denied, receive_ref

SERIAL = threading.Lock()
FILESYSTEM = '11111111-1111-4111-8111-111111111141'
EPOCH = '22222222-2222-4222-8222-222222222241'
PROJECT = 900041


def observation():
    with open_request('http://git-worker:8080/measurement', timeout=3) as response:
        value = json.loads(response.read(4096))
    if value.get('cleanupConfirmed') is not True or type(value.get('allocatedBytes')) is not int:
        raise ValueError('Native worker is not clean')
    return value


def sql(action, value, authorization=None):
    headers = {'Content-Type': 'application/json', 'Accept': 'application/json',
               'X-Git-Ledger-Service': (ROOT / 'ledger-secret').read_text()}
    if authorization:
        headers['Authorization'] = authorization
    with open_request('http://identity-forge:8000/api/git/broker/' + action,
                      json.dumps(value).encode(), headers, 4) as response:
        return json.loads(response.read(16384))['data']


class TransportBackend:
    """Explicit fake quota seam around real native Git; never a host adapter."""
    def verify(self, ticket):
        if (ticket['repositoryId'], ticket['filesystemUuid'], ticket['epoch'], ticket['projectId']) != (REPO, FILESYSTEM, EPOCH, PROJECT):
            raise Denied('Fixture binding differs')

    def usage(self, _): return observation()['allocatedBytes']
    def receive_ready(self, _): observation()  # Fixture requires confirmed cleanup; host policy is separate.
    def main_ref(self, _): return observation()['mainRef']
    def boot_id(self): return 'transport-fixture-boot'
    def limit(self, _, value): self.ceiling = value
    def hard_limit(self, _): return self.ceiling
    def durable(self, _): observation()

    def launch(self, ticket, body, lockfd):
        with open_request('http://git-worker:8080/execute', body,
                          {'X-Service': 'git-receive-pack', 'X-Discovery': '0'}) as response:
            raw = response.read(262145)
        if len(raw) > 262144:
            raise ValueError('Native response bound')
        return {'exitCode': 0, 'output': base64.b64encode(raw).decode()}


def execute(handler, body, authorization):
    # Ref-policy denial precedes reservation: a disallowed ref command must not
    # create an otherwise unresolvable SQL reservation or start a native worker.
    try:
        receive_ref(body)
    except Denied:
        return handler.fail(403)
    if not SERIAL.acquire(blocking=False):
        return handler.fail(429)
    try:
        before = observation()['allocatedBytes']
        ticket = sql('admit', {'operationId': str(uuid.uuid4()), 'repositoryId': REPO,
                               'beforeBytes': before, 'growthBytes': 4194304}, authorization)
        key = (ROOT / 'native-key').read_bytes()
        broker = Broker(key, Journal(ROOT / 'native-journal'), TransportBackend())
        result = broker.receive(ticket, body)
        settled = sql('finish', result['receipt'])
        if settled['state'] != 'settled' or not result['native']:
            return handler.fail(503)
        raw = base64.b64decode(result['native']['output'], validate=True)
        handler.send_response(200)
        handler.send_header('Content-Type', 'application/x-git-receive-pack-result')
        handler.send_header('Content-Length', str(len(raw)))
        handler.send_header('Cache-Control', 'no-store')
        handler.end_headers()
        handler.wfile.write(raw)
    except urllib.error.HTTPError as error:
        handler.fail(error.code if error.code in (401, 403, 409, 429, 507) else 503)
    except (OSError, ValueError, KeyError, Denied):
        # A lost acknowledgement/failed native observation retains SQL charge.
        handler.fail(503)
    finally:
        SERIAL.release()
