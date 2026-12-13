"""Durable initialization protocol. No network listener or automatic repair.

The host adapter must confirm quota identity, enforce the fixed native sandbox,
hold the inherited launch fence, and positively observe quiescence. It is not
permitted to substitute logical-byte accounting for allocated kernel usage.
"""
import base64
import hashlib
import hmac
import importlib.util
import json
from pathlib import Path
import time

spec = importlib.util.spec_from_file_location('provision_quota', Path(__file__).resolve().parents[1] / 'host-storage/quota_broker.py')
quota = importlib.util.module_from_spec(spec)
spec.loader.exec_module(quota)
Denied = quota.Denied
MAX_RECORDS = 1000
INITIAL_BYTES = 1048576
INITIAL_INODES = 4096
FIELDS = {'v', 'kind', 'operationId', 'repositoryId', 'filesystemUuid', 'epoch',
          'projectId', 'initialBytes', 'inodeLimit', 'expiresAt', 'nonce'}


def ticket(envelope, key, now):
    quota.require(type(envelope) is dict and set(envelope) == {'payload', 'signature'}, 'Invalid envelope')
    encoded, signature = envelope['payload'], envelope['signature']
    quota.require(type(encoded) is str and len(encoded) <= 8192
                  and type(signature) is str and len(signature) == 64, 'Invalid envelope encoding')
    raw = base64.b64decode(encoded, validate=True)
    quota.require(hmac.compare_digest(signature, hmac.new(key, raw, hashlib.sha256).hexdigest()), 'Invalid signature')
    value = quota.parse(raw)
    quota.require(type(value) is dict and set(value) == FIELDS, 'Invalid provisioning fields')
    quota.require(type(value['v']) is int and value['v'] == 1 and value['kind'] == 'provision', 'Wrong purpose')
    for field in ('operationId', 'repositoryId', 'filesystemUuid', 'epoch'):
        quota.require(quota.canonical_uuid(value[field]), 'Invalid provisioning identity')
    quota.require(type(value['projectId']) is int and 0 < value['projectId'] < 2**32, 'Invalid project')
    quota.require(type(value['initialBytes']) is int and value['initialBytes'] == INITIAL_BYTES
                  and type(value['inodeLimit']) is int and value['inodeLimit'] == INITIAL_INODES, 'Unselected initial allowance')
    quota.require(type(value['expiresAt']) is int and now < value['expiresAt'] <= now + 120, 'Invalid deadline')
    quota.require(type(value['nonce']) is str and len(value['nonce']) == 64
                  and all(c in '0123456789abcdef' for c in value['nonce']), 'Invalid nonce')
    return value, hashlib.sha256(raw).hexdigest()


class Coordinator:
    def __init__(self, key, journal, backend, clock=time.time):
        quota.require(type(key) is bytes and len(key) >= 32, 'Missing provisioning signing key')
        self.key, self.journal, self.backend, self.clock = key, journal, backend, clock

    def receipt(self, row):
        ready = row['phase'] == 'closed'
        result = {field: row[field] for field in ('operationId', 'repositoryId', 'filesystemUuid', 'epoch', 'projectId')}
        result.update(v=1, kind='provision-receipt', ticketDigest=row['ticketDigest'],
                      state='initialized' if ready else 'uncertain', fenced=ready)
        if ready:
            result.update(allocatedBytes=row['allocatedBytes'], inodeLimit=INITIAL_INODES)
        return quota.sign(result, self.key)

    def inspect(self, operation):
        row = self.journal.load(operation)
        quota.require(row.get('kind') == 'provision', 'Wrong journal purpose')
        return self.receipt(row)

    def provision(self, envelope):
        value, digest = ticket(envelope, self.key, int(self.clock()))
        with self.journal.lock(value['repositoryId']) as lockfd:
            with self.journal.gate_lock('admission'):
                rows = list(self.journal.records())
                existing = [row for row in rows if row['operationId'] == value['operationId']]
                if existing:
                    quota.require(len(existing) == 1 and existing[0]['ticketDigest'] == digest, 'Operation inputs changed')
                    return self.receipt(existing[0])
                quota.require(len(rows) < MAX_RECORDS, 'Provisioning journal is full')
                quota.require(not any(row['repositoryId'] == value['repositoryId'] for row in rows),
                              'Repository has already consumed a provisioning identity')
                self.backend.verify_identity(value)
                row = {**value, 'ticketDigest': digest, 'phase': 'intent', 'launchFenceVersion': 1, 'bootId': self.backend.boot_id()}
                self.journal.save(row)
            try:
                # The intent is durable before directory/project/quota side effects.
                self.backend.prepare(value)
                quota.require(self.backend.hard_limit(value) == INITIAL_BYTES
                              and self.backend.inode_limit(value) == INITIAL_INODES, 'Kernel allowance differs')
                quota.require(0 <= self.backend.usage(value) <= INITIAL_BYTES, 'Unexpected initial allocation')
                quota.require(int(self.clock()) < value['expiresAt'], 'Admission expired before initialization')
                row['phase'] = 'launching'
                self.journal.save(row)
                result = self.backend.launch(value, lockfd)
                quota.require(type(result) is dict and result.get('exitCode') == 0, 'Initialization did not complete')
                self.backend.quiesce(value)
                self.backend.verify_initialized(value)
                self.backend.durable(value)
                after = self.backend.usage(value)
                quota.require(type(after) is int and 0 < after <= INITIAL_BYTES and after % 1024 == 0,
                              'Allocated measurement is invalid')
                self.backend.freeze(value, after)
                quota.require(self.backend.hard_limit(value) == after
                              and self.backend.inode_limit(value) == INITIAL_INODES, 'Final kernel fence differs')
                self.backend.durable(value)
                quota.require(self.backend.usage(value) == after, 'Allocation changed after native exit')
                row.update(phase='closed', allocatedBytes=after)
                self.journal.save(row)
            except Exception:
                # Never remove a partial tree, free its SQL reservation, retry Git,
                # or claim quiescence merely because the launch client exited.
                row['phase'] = 'uncertain'
                self.journal.save(row)
            return self.receipt(row)