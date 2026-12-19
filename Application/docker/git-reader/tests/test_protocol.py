import hashlib
import hmac
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest

spec = importlib.util.spec_from_file_location('read_protocol', Path(__file__).resolve().parents[1] / 'read_protocol.py')
protocol = importlib.util.module_from_spec(spec)
spec.loader.exec_module(protocol)


class ProtocolTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.key = b'c' * 64
        self.repo = '11111111-1111-4111-8111-111111111138'
        self.store = {'filesystemUuid': '11111111-1111-4111-8111-111111111141', 'epoch': '22222222-2222-4222-8222-222222222241', 'projectId': 900041}
        self.calls = []
        self.broker = protocol.Broker(self.key, {self.repo: self.store}, protocol.Nonces(Path(self.temp.name) / 'reads.sqlite'), lambda job: self.calls.append(job) or b'{"data":{},"position":null}')
        self.job = {'v': 1, 'kind': 'repository-read', 'operationId': '33333333-3333-4333-8333-333333333333', 'actorId': '44444444-4444-4444-8444-444444444444',
                    'repositoryId': self.repo, **self.store, 'expiresAt': 1020, 'nonce': 'd' * 64,
                    'operation': 'files', 'revision': 'a' * 40, 'path': '', 'limit': 25, 'position': None}

    def signed(self, job):
        raw = json.dumps(job, separators=(',', ':')).encode()
        return raw, hmac.new(protocol.signing_key(self.key), raw, hashlib.sha256).hexdigest()

    def test_authentication_context_expiry_and_kind_precede_native_execution(self):
        for change in [{'kind': 'receive'}, {'repositoryId': '55555555-5555-4555-8555-555555555555'}, {'projectId': 99}, {'expiresAt': 1000},
                       {'expiresAt': 1031}, {'operation': 'shell'}, {'command': '/bin/sh'}, {'limit': True}]:
            with self.subTest(change=change), self.assertRaises(protocol.Denied):
                self.broker.read(*self.signed({**self.job, **change}), now=1000)
        raw, _ = self.signed(self.job)
        with self.assertRaises(protocol.Denied):
            self.broker.read(raw, hmac.new(self.key, raw, hashlib.sha256).hexdigest(), now=1000)
        self.assertEqual([], self.calls)

    def test_nonce_replay_stays_denied_after_reopening_the_journal(self):
        request = self.signed(self.job)
        self.broker.read(*request, now=1000)
        self.broker.nonces = protocol.Nonces(Path(self.temp.name) / 'reads.sqlite')
        with self.assertRaises(protocol.Denied):
            self.broker.read(*request, now=1001)
        self.assertEqual(1, len(self.calls))

    def test_duplicate_json_members_never_reach_the_worker(self):
        raw, _ = self.signed(self.job)
        raw = b'{"limit":1,' + raw[1:]
        signature = hmac.new(protocol.signing_key(self.key), raw, hashlib.sha256).hexdigest()
        with self.assertRaises(protocol.Denied):
            self.broker.read(raw, signature, now=1000)
        self.assertEqual([], self.calls)


    def test_signed_reference_discovery(self):
        job = {
            **self.job,
            'operation': 'refs',
            'revision': '',
            'path': '',
            'position': None
        }

        self.broker.read(*self.signed(job), now=1000)

        self.assertEqual(1, len(self.calls))
        self.assertEqual('refs', self.calls[0]['operation'])

    def test_refs_reject_unexpected_parameters(self):
        job = {
            **self.job,
            'operation': 'refs',
            'revision': '',
            'path': '',
            'position': None
        }

        for change in [
            {'revision': 'a' * 40},
            {'path': '../private'},
            {'position': {'after': 'main'}}
        ]:
            with self.subTest(change=change):
                with self.assertRaises(protocol.Denied):
                    self.broker.read(
                        *self.signed({**job, **change}),
                        now=1000
                    )

        self.assertEqual([], self.calls)


if __name__ == '__main__':
    unittest.main()
