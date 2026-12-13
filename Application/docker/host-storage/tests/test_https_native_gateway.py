"""Transport failure tests. Real HTTPS/native/MySQL coverage is the Compose journey."""
import base64
import hashlib
import hmac
import importlib.util
import json
from pathlib import Path
import sys
import tempfile
import time
import types
import unittest
from unittest.mock import patch
import uuid

SOURCE = Path(__file__).resolve().parents[2] / 'git-spike' / 'native_gateway.py'
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
spec = importlib.util.spec_from_file_location('fixture_native_gateway', SOURCE)
gateway = importlib.util.module_from_spec(spec)
with patch.dict(sys.modules, {'common': types.SimpleNamespace(ROOT=Path('/unused'), REPO='11111111-1111-4111-8111-111111111138'),
                              'gateway': types.SimpleNamespace(open_request=None)}):
    spec.loader.exec_module(gateway)


class Handler:
    def __init__(self):
        import io
        self.wfile = io.BytesIO()
        self.status = None
    def fail(self, status): self.status = status
    def send_response(self, status): self.status = status
    def send_header(self, *_): pass
    def end_headers(self): pass


class NativeTransportTest(unittest.TestCase):
    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.root = Path(self.directory.name)
        (self.root / 'native-key').write_text('a' * 64)
        (self.root / 'native-journal').mkdir()
        self.handler = Handler()
        self.calls = []
        self.ticket = {'v': 1, 'kind': 'receive', 'operationId': str(uuid.uuid4()), 'repositoryId': gateway.REPO,
                       'filesystemUuid': gateway.FILESYSTEM, 'epoch': gateway.EPOCH, 'projectId': gateway.PROJECT,
                       'beforeBytes': 4096, 'growthBytes': 4194304, 'expiresAt': int(time.time()) + 119, 'nonce': 'b' * 64}
        command = b'1' * 40 + b' ' + b'2' * 40 + b' refs/heads/main\x00report-status\n'
        self.body = f'{len(command)+4:04x}'.encode() + command + b'0000PACK'
        self.stack = __import__('contextlib').ExitStack()
        self.stack.enter_context(patch.object(gateway, 'ROOT', self.root))
        self.stack.enter_context(patch.object(gateway, 'observation', return_value={'allocatedBytes': 4096, 'mainRef': '1' * 40}))
        self.stack.enter_context(patch.object(gateway, 'sql', side_effect=self.sql))
        self.launch = self.stack.enter_context(patch.object(gateway.TransportBackend, 'launch', return_value={'exitCode': 0, 'output': base64.b64encode(b'0000').decode()}))

    def tearDown(self):
        self.stack.close()
        self.directory.cleanup()

    def sql(self, action, value, authorization=None):
        self.calls.append((action, value, authorization))
        if action == 'admit':
            self.ticket['operationId'] = value['operationId']
            raw = json.dumps(self.ticket, separators=(',', ':')).encode()
            return {'payload': base64.b64encode(raw).decode(), 'signature': hmac.new(b'a' * 64, raw, hashlib.sha256).hexdigest()}
        raw = base64.b64decode(value['payload'])
        self.assertEqual(value['signature'], hmac.new(b'a' * 64, raw, hashlib.sha256).hexdigest())
        return {'state': 'settled' if json.loads(raw)['state'] == 'closed' else 'uncertain'}

    def test_signed_sql_to_broker_round_trip_and_no_pat_forwarded_to_finish_or_native(self):
        gateway.execute(self.handler, self.body, 'Basic synthetic')
        self.assertEqual(self.handler.status, 200)
        self.assertEqual(self.handler.wfile.getvalue(), b'0000')
        self.assertEqual([row[0] for row in self.calls], ['admit', 'finish'])
        self.assertEqual(self.calls[0][2], 'Basic synthetic')
        self.assertIsNone(self.calls[1][2])
        self.assertNotIn('Basic synthetic', repr(self.launch.call_args))

    def test_disallowed_ref_never_reserves_or_launches(self):
        gateway.execute(self.handler, self.body.replace(b'refs/heads/main', b'refs/tags/main'), 'Basic synthetic')
        self.assertEqual(self.handler.status, 403)
        self.assertEqual(self.calls, [])
        self.launch.assert_not_called()

    def test_concurrent_ingress_denied_before_reservation(self):
        with gateway.SERIAL:
            gateway.execute(self.handler, self.body, 'Basic synthetic')
        self.assertEqual(self.handler.status, 429)
        self.assertEqual(self.calls, [])

    def test_wrong_store_binding_retains_admitted_charge_and_never_launches(self):
        self.ticket['projectId'] += 1
        gateway.execute(self.handler, self.body, 'Basic synthetic')
        self.assertEqual(self.handler.status, 503)
        self.assertEqual([row[0] for row in self.calls], ['admit'])
        self.launch.assert_not_called()

    def test_failed_native_result_is_uncertain_not_success_or_released_capacity(self):
        self.launch.side_effect = OSError('Synthetic native observation loss')
        gateway.execute(self.handler, self.body, 'Basic synthetic')
        self.assertEqual(self.handler.status, 503)
        receipt = json.loads(base64.b64decode(self.calls[-1][1]['payload']))
        self.assertEqual(receipt['state'], 'uncertain')
        self.assertFalse(receipt['fenced'])
        self.assertEqual(self.handler.wfile.getvalue(), b'')
