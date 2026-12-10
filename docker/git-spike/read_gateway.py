"""Synthetic transport adapter for the signed read protocol; never a host launcher."""
import importlib.util
import json
import threading
from common import ROOT, REPO
from gateway import open_request

spec = importlib.util.spec_from_file_location('fixture_read_protocol', '/opt/git-reader/read_protocol.py')
protocol = importlib.util.module_from_spec(spec)
spec.loader.exec_module(protocol)
LOCK = threading.Lock()
SLOTS = threading.BoundedSemaphore(2)
BROKER = None


def broker():
    global BROKER
    with LOCK:
        if BROKER is None:
            store = {'filesystemUuid': '11111111-1111-4111-8111-111111111141', 'epoch': '22222222-2222-4222-8222-222222222241', 'projectId': 900041}

            def native(job):
                subset = {key: job[key] for key in ('repositoryId', 'operation', 'revision', 'path', 'limit', 'position')}
                with open_request('http://git-worker:8080/read', json.dumps(subset, separators=(',', ':')).encode(), {'Content-Type': 'application/json'}, 10) as response:
                    result = response.read(protocol.MAX_BYTES + 1)
                protocol.require(len(result) <= protocol.MAX_BYTES)
                return result
            BROKER = protocol.Broker((ROOT / 'native-key').read_bytes(), {REPO: store}, protocol.Nonces(ROOT / 'read-nonces.sqlite'), native)
        return BROKER


def execute(handler):
    if not SLOTS.acquire(False):
        return handler.fail(429)
    try:
        handler.connection.settimeout(10)
        lengths = handler.headers.get_all('Content-Length', [])
        signatures = handler.headers.get_all('X-Forge-Read-Signature', [])
        protocol.require(not handler.headers.get('Authorization') and not handler.headers.get('Transfer-Encoding') and len(lengths) == 1 and lengths[0].isdigit()
                         and len(lengths[0]) <= 8 and int(lengths[0]) <= protocol.MAX_BYTES and len(signatures) == 1 and handler.headers.get('Content-Type') == 'application/json')
        raw = handler.rfile.read(int(lengths[0]))
        protocol.require(len(raw) == int(lengths[0]))
        result = broker().read(raw, signatures[0])
        handler.send_response(200)
        handler.send_header('Content-Type', 'application/json')
        handler.send_header('Content-Length', str(len(result)))
        handler.send_header('Cache-Control', 'no-store')
        handler.end_headers()
        handler.wfile.write(result)
    except protocol.Denied:
        handler.fail(401)
    except Exception:
        handler.fail(503)
    finally:
        SLOTS.release()
