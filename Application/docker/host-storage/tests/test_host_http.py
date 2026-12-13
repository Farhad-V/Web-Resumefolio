import contextlib
import importlib.util
import json
from pathlib import Path
import tempfile
import types
import unittest
from unittest.mock import patch
import uuid


def load(name):
    path = Path(__file__).resolve().parents[1] / (name + '.py')
    spec = importlib.util.spec_from_file_location(name, path)
    result = importlib.util.module_from_spec(spec); spec.loader.exec_module(result)
    return result


adapter = load('host_http_adapter')
fixture = load('host_http_fixture')


class HostHttpTest(unittest.TestCase):
    def test_native_service_command_cannot_bypass_receive_admission(self):
        with self.assertRaises(ValueError): adapter.read_command('/fixed/repository', 'git-receive-pack', False)
        with self.assertRaises(ValueError): adapter.read_command('/fixed/repository', 'git-shell', True)
        args = adapter.read_command('/fixed/repository', 'git-upload-pack', False)
        self.assertEqual(args[-3:], ['upload-pack', '--stateless-rpc', '/fixed/repository'])
        self.assertIn('core.hooksPath=/dev/null', args)

    def test_advertisement_has_protocol_service_packet_and_flush_before_native_refs(self):
        value = adapter.advertisement('git-upload-pack', b'native-reference-packets')
        length = int(value[:4], 16)
        self.assertEqual(value[4:length], b'# service=git-upload-pack\n')
        self.assertEqual(value[length:], b'0000native-reference-packets')
        with self.assertRaises(ValueError): adapter.advertisement('git-shell', b'')

    def test_proxy_only_listens_on_loopback_and_does_not_buffer_git_bodies_to_disk(self):
        config = fixture.nginx_configuration('/fixed/fixture')
        self.assertEqual([row.strip() for row in config.splitlines() if row.strip().startswith('listen ')], ['listen 127.0.0.1:8443 ssl;'])
        self.assertIn('proxy_pass http://127.0.0.1:18444;', config)
        self.assertIn('proxy_request_buffering off;', config)
        self.assertIn('client_max_body_size 1m;', config)
        self.assertNotIn('/etc/nginx', config)

    def stop_case(self, active=False, lease_mismatch=False, growth=None):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory); run = str(uuid.uuid4()); epoch = str(uuid.uuid4())
            base = root / ('rf-native-broker-' + run); private = base / 'private'; private.mkdir(parents=True)
            (root / 'rf-native-broker-project-900061.lease').write_text('wrong-owner' if lease_mismatch else run)
            (private / 'identity.json').write_text(json.dumps({'repositoryId': fixture.REPO, 'epoch': epoch, 'projectId': 900061}))
            (private / 'http-config.json').write_text(json.dumps({'base': str(base), 'broker': {'journal': '/attributed/journal', 'stores': {fixture.REPO: {'epoch': epoch}}}}))
            operation = str(uuid.uuid4()); read = str(uuid.uuid4())
            (private / 'http-counts.json').write_text(json.dumps({'readOperations': [read]}))
            (private / 'http-growth').write_text('4194304')
            quiesced = []
            backend = types.SimpleNamespace(quiesce=lambda row: quiesced.append(row['operationId']))
            journal = types.SimpleNamespace(records=lambda: iter([{'operationId': operation}]), lock=lambda _: contextlib.nullcontext())
            broker = types.SimpleNamespace(XfsBackend=lambda _: backend, Journal=lambda _: journal)
            state = b'ActiveState=active\nMainPID=1\nControlPID=0\nJob=0\n' if active else b'ActiveState=inactive\nMainPID=0\nControlPID=0\nJob=0\n'
            with patch.object(fixture.os, 'geteuid', return_value=0, create=True), patch.object(fixture, 'load_broker', return_value=broker), patch.object(fixture, 'command', return_value=state), patch.object(fixture.subprocess, 'run'):
                values = {'run': run, 'repositoryId': fixture.REPO, 'epoch': epoch, 'action': 'growth' if growth is not None else 'stop', 'bytes': growth}
                if growth is not None:
                    if growth == 1024:
                        self.assertEqual(fixture.main(values, root), {'configured': True})
                        self.assertEqual((private / 'http-growth').read_text(), '1024')
                    else:
                        with self.assertRaises(AssertionError): fixture.main(values, root)
                        self.assertEqual((private / 'http-growth').read_text(), '4194304')
                    self.assertEqual(quiesced, [])
                elif active or lease_mismatch:
                    with self.assertRaises(AssertionError): fixture.main(values, root)
                    self.assertEqual(quiesced, [])
                else:
                    self.assertEqual(fixture.main(values, root), {'stopped': True})
                    self.assertEqual(quiesced, [operation, read])
                self.assertTrue(private.exists(), 'Stop verification never deletes attributed evidence itself')

    def test_active_listener_prevents_cleanup_disposition(self): self.stop_case(active=True)
    def test_wrong_lease_prevents_any_cleanup_disposition(self): self.stop_case(lease_mismatch=True)
    def test_stopped_listeners_require_quiescence_of_every_receive_and_read(self): self.stop_case()
    def test_only_reviewed_fault_allowance_can_be_selected(self): self.stop_case(growth=1024)
    def test_arbitrary_allowance_is_denied_without_mutation(self): self.stop_case(growth=536870912)
