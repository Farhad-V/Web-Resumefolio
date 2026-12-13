"""Real durable journals/signatures and Git, with injected quota/launcher faults.

These tests do not establish kernel quota or host sandbox acceptance.
"""
import base64
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
import uuid
from unittest.mock import patch

BASE = Path(__file__).resolve().parents[1]
def load(name, file):
    spec = importlib.util.spec_from_file_location(name, file)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

c = load('coordinator', BASE / 'coordinator.py')
worker = load('provision_worker', BASE / 'initialize.py')
KEY = b'x' * 64


class Backend:
    def __init__(self, path, journal):
        self.path, self.journal = path, journal
        self.events = []
        self.hard, self.inodes, self.used = 0, 0, 0
        self.fail = None

    def event(self, name):
        self.events.append(name)
        if self.fail == name:
            raise OSError('Injected failure')

    def verify_identity(self, value): self.event('identity')
    def boot_id(self): return 'known-boot'
    def prepare(self, value):
        self.event('prepare')
        assert self.journal.load(value['operationId'])['phase'] == 'intent'
        self.path.mkdir(mode=0o700)
        self.hard, self.inodes = c.INITIAL_BYTES, c.INITIAL_INODES

    def hard_limit(self, value): return self.hard
    def inode_limit(self, value): return self.inodes
    def usage(self, value): return self.used
    def launch(self, value, lockfd):
        self.event('launch')
        assert Path('/proc/self/fd/' + str(lockfd)).exists()
        assert self.journal.load(value['operationId'])['phase'] == 'launching'
        worker.create_bare(self.path)
        self.used = 32768
        return {'exitCode': 0}

    def quiesce(self, value): self.event('quiesce')
    def verify_initialized(self, value): self.event('verify')
    def durable(self, value): self.event('durable')
    def freeze(self, value, amount):
        self.event('freeze')
        self.hard = amount


class CoordinatorTests(unittest.TestCase):
    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.addCleanup(self.directory.cleanup)
        root = Path(self.directory.name)
        (root / 'journal').mkdir()
        self.journal = c.quota.Journal(root / 'journal')
        self.backend = Backend(root / 'repository.git', self.journal)
        self.coordinator = c.Coordinator(KEY, self.journal, self.backend, clock=lambda: 100)
        self.value = {'v': 1, 'kind': 'provision', 'operationId': str(uuid.uuid4()),
                      'repositoryId': str(uuid.uuid4()), 'filesystemUuid': str(uuid.uuid4()),
                      'epoch': str(uuid.uuid4()), 'projectId': 900100,
                      'initialBytes': c.INITIAL_BYTES, 'inodeLimit': c.INITIAL_INODES,
                      'expiresAt': 220, 'nonce': 'a' * 64}

    def signed(self, **changes): return c.quota.sign({**self.value, **changes}, KEY)
    def decoded(self, receipt):
        raw = base64.b64decode(receipt['payload'], validate=True)
        self.assertEqual(receipt['signature'], c.hmac.new(KEY, raw, c.hashlib.sha256).hexdigest())
        return json.loads(raw)

    def test_confirmed_receipt_requires_durable_intent_quota_quiescence_and_final_measurement(self):
        receipt = self.coordinator.provision(self.signed())
        result = self.decoded(receipt)
        self.assertEqual('initialized', result['state'])
        self.assertTrue(result['fenced'])
        self.assertEqual(32768, result['allocatedBytes'])
        for field in ('operationId', 'repositoryId', 'filesystemUuid', 'epoch', 'projectId'):
            self.assertEqual(self.value[field], result[field])
        self.assertLess(self.backend.events.index('prepare'), self.backend.events.index('launch'))
        self.assertLess(self.backend.events.index('quiesce'), self.backend.events.index('freeze'))
        self.assertEqual(receipt, self.coordinator.provision(self.signed()))
        self.assertEqual(1, self.backend.events.count('launch'))

    def test_failure_retains_uncertainty_and_replay_does_not_run_native_again(self):
        self.backend.fail = 'verify'
        result = self.decoded(self.coordinator.provision(self.signed()))
        self.assertEqual('uncertain', result['state'])
        self.assertFalse(result['fenced'])
        self.assertNotIn('allocatedBytes', result)
        self.assertTrue((self.backend.path / 'HEAD').exists())
        self.coordinator.provision(self.signed())
        self.assertEqual(1, self.backend.events.count('launch'))
        with self.assertRaises(c.Denied):
            self.coordinator.provision(self.signed(operationId=str(uuid.uuid4())))

    def test_unconfirmed_quiescence_never_emits_a_success_receipt(self):
        self.backend.fail = 'quiesce'
        self.assertEqual('uncertain', self.decoded(self.coordinator.provision(self.signed()))['state'])
        self.assertNotIn('freeze', self.backend.events)

    def test_missing_quota_readback_denies_before_git_launch(self):
        with patch.object(self.backend, 'inode_limit', return_value=0):
            result = self.decoded(self.coordinator.provision(self.signed()))
        self.assertEqual('uncertain', result['state'])
        self.assertNotIn('launch', self.backend.events)

    def test_wrong_signature_purpose_budget_and_deadline_have_no_side_effects(self):
        bad = [self.signed(kind='receive'), self.signed(initialBytes=0), self.signed(inodeLimit=0),
               self.signed(expiresAt=100), self.signed(projectId=True), self.signed(epoch=str(uuid.uuid4()).upper())]
        bad.append({**self.signed(), 'signature': '0' * 64})
        for item in bad:
            with self.assertRaises((c.Denied, ValueError)):
                self.coordinator.provision(item)
        self.assertEqual([], self.backend.events)
        self.assertEqual([], list(self.journal.records()))

    def test_changed_operation_inputs_and_held_repository_lock_are_denied(self):
        self.coordinator.provision(self.signed())
        with self.assertRaises(c.Denied):
            self.coordinator.provision(self.signed(nonce='b' * 64))
        with self.journal.lock(self.value['repositoryId']):
            with self.assertRaises(c.Denied):
                self.coordinator.provision(self.signed())

    def test_full_journal_still_allows_inspection_and_existing_receipts(self):
        receipt = self.coordinator.provision(self.signed())
        before = self.backend.events.copy()
        with patch.object(c, 'MAX_RECORDS', 1):
            with self.assertRaises(c.Denied):
                self.coordinator.provision(self.signed(repositoryId=str(uuid.uuid4()), operationId=str(uuid.uuid4())))
            self.assertEqual(receipt, self.coordinator.inspect(self.value['operationId']))
        self.assertEqual(before, self.backend.events)


if __name__ == '__main__':
    unittest.main()