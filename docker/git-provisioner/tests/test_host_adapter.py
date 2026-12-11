"""Read-only launcher contracts and real Git metadata; no host installation."""
import importlib.util
import os
from pathlib import Path
import tempfile
import unittest
import uuid
from unittest.mock import Mock, patch

BASE = Path(__file__).resolve().parents[1]
def load(name, file):
    spec = importlib.util.spec_from_file_location(name, file)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

host = load('host_adapter', BASE / 'host_adapter.py')
worker = load('host_initializer', BASE / 'initialize.py')


class HostAdapterTests(unittest.TestCase):
    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.addCleanup(self.directory.cleanup)
        self.path = Path(self.directory.name) / 'repository.git'
        self.value = {'operationId':str(uuid.uuid4()),'repositoryId':str(uuid.uuid4()),
                      'filesystemUuid':str(uuid.uuid4()),'epoch':str(uuid.uuid4()),'projectId':900100}
        self.adapter = object.__new__(host.HostBackend)
        self.adapter.backend = Mock()
        self.adapter.backend.mount = '/srv/projectforge-git'
        self.adapter.fence = Path('/trusted/launch_fence.py')
        self.adapter.gate = Path('/trusted/native_gate.py')
        self.adapter.initializer = Path('/trusted/initialize.py')
        self.adapter.journal = Path('/private/provision-journal')
        self.adapter.private_paths = ['/private/provision-journal','/private/key']

    def test_fixed_launcher_retains_fence_gate_and_selected_native_boundaries(self):
        args = self.adapter.arguments(self.value, 42)
        self.assertIn('--unit=rf-git-' + self.value['operationId'], args)
        for value in ('--uid=10003','--gid=10003','NoNewPrivileges=yes','CapabilityBoundingSet=',
                      'SystemCallFilter=~ioctl','ExitType=cgroup','KillMode=control-group','RuntimeMaxSec=30',
                      'AppArmorProfile=projectforge-native-peer-isolation','MemoryMax=268435456','TasksMax=32'):
            self.assertIn(value, args)
        self.assertEqual('/trusted/launch_fence.py', args[1])
        self.assertEqual('42', args[2])
        self.assertIn('ExecCondition=+/usr/bin/python3 /trusted/native_gate.py /private/provision-journal ' + self.value['operationId'], args)
        self.assertIn('TemporaryFileSystem=/srv/projectforge-git/repositories:ro', args)
        self.assertIn('/usr/bin/env', args)
        self.assertIn('-i', args)
        self.assertEqual('/trusted/initialize.py', args[-1])

    def test_invalid_quota_readback_prevents_directory_creation(self):
        with patch.object(self.adapter,'path',return_value=self.path), \
             patch.object(self.adapter,'hard_limit',return_value=0), \
             patch.object(self.adapter,'inode_limit',return_value=0):
            with self.assertRaises(host.quota.Denied):
                self.adapter.prepare(self.value)
        self.assertFalse(self.path.exists())

    def test_initialize_policy_checks_actual_bare_git_metadata(self):
        self.path.mkdir()
        worker.create_bare(self.path)
        self.adapter.backend.main_ref.return_value = None
        with patch.object(self.adapter,'path',return_value=self.path):
            self.adapter.verify_initialized(self.value)
            (self.path / 'HEAD').write_text('ref: refs/heads/other\n')
            with self.assertRaises(host.quota.Denied):
                self.adapter.verify_initialized(self.value)

    def test_native_launch_failure_cannot_be_a_successful_report(self):
        with patch.object(host.quota,'bounded_native',return_value={'exitCode':1,'output':''}):
            with self.assertRaises(host.quota.Denied):
                self.adapter.launch(self.value,42)

    def test_host_adapter_refuses_disabled_or_unprivileged_execution(self):
        with self.assertRaises(host.quota.Denied):
            host.HostBackend({'enabled':False},Path('/unused'))


if __name__ == '__main__':
    unittest.main()