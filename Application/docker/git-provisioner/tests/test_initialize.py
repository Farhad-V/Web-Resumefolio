"""Real bare Git tests on temporary storage; not XFS/AppArmor host acceptance."""
import importlib.util
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest
import uuid
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('initializer', Path(__file__).resolve().parents[1] / 'initialize.py')
worker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)


class InitializerTests(unittest.TestCase):
    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.addCleanup(self.directory.cleanup)
        self.root = Path(self.directory.name)
        self.path = self.root / 'repository.git'
        self.path.mkdir(mode=0o700)

    def config(self, name):
        return subprocess.check_output(['/usr/bin/git', '--git-dir=' + str(self.path),
                                        'config', '--local', '--get', name], text=True).strip()

    def test_real_bare_initialization_has_main_and_no_templates_hooks_or_receive_enablement(self):
        worker.create_bare(self.path)
        self.assertEqual('true', self.config('core.bare'))
        self.assertEqual(b'ref: refs/heads/main\n', (self.path / 'HEAD').read_bytes())
        self.assertEqual('true', self.config('receive.denyDeletes'))
        self.assertEqual('true', self.config('receive.denyNonFastForwards'))
        self.assertEqual('false', self.config('http.receivepack'))
        self.assertEqual('0', self.config('gc.auto'))
        self.assertFalse((self.path / 'hooks').exists())

    def test_hostile_inherited_git_configuration_and_template_are_not_used(self):
        template = self.root / 'template'
        template.mkdir()
        (template / 'unexpected').write_text('must not copy')
        with patch.dict(os.environ, {'GIT_TEMPLATE_DIR': str(template), 'GIT_CONFIG_COUNT': '1',
                                    'GIT_CONFIG_KEY_0': 'http.receivepack', 'GIT_CONFIG_VALUE_0': 'true'}):
            worker.create_bare(self.path)
        self.assertFalse((self.path / 'unexpected').exists())
        self.assertEqual('false', self.config('http.receivepack'))

    def test_partial_or_existing_repository_is_retained_and_never_initialized_again(self):
        retained = self.path / 'partial'
        retained.write_bytes(b'preserve')
        with self.assertRaises(worker.Denied):
            worker.create_bare(self.path)
        self.assertEqual(b'preserve', retained.read_bytes())
        retained.unlink()
        worker.create_bare(self.path)
        before = (self.path / 'config').read_bytes()
        with self.assertRaises(worker.Denied):
            worker.create_bare(self.path)
        self.assertEqual(before, (self.path / 'config').read_bytes())

    def test_symlink_directory_cannot_redirect_native_creation(self):
        link = self.root / 'link.git'
        link.symlink_to(self.path, target_is_directory=True)
        with self.assertRaises(worker.Denied):
            worker.create_bare(link)
        self.assertEqual([], list(self.path.iterdir()))

    def test_unprotected_runtime_is_denied_before_creating_git_files(self):
        with self.assertRaises(worker.Denied):
            worker.runtime(self.path, 900100)
        self.assertEqual([], list(self.path.iterdir()))

    def test_input_rejects_paths_wrong_purposes_duplicates_and_unbounded_fields(self):
        value = {'v': 1, 'kind': 'initialize', 'repositoryId': str(uuid.uuid4()), 'projectId': 900100}
        self.assertEqual(value, worker.job(json.dumps(value).encode()))
        bad = [{**value, 'repositoryId': '../../other'}, {**value, 'kind': 'receive'},
               {**value, 'projectId': True}, {**value, 'projectId': 0},
               {**value, 'path': '/var/www'}, {**value, 'repositoryId': value['repositoryId'].upper()}]
        for item in bad:
            with self.assertRaises((worker.Denied, ValueError)):
                worker.job(json.dumps(item).encode())
        with self.assertRaises(worker.Denied):
            worker.job(b'{"v":1,"v":1}')
        with self.assertRaises(worker.Denied):
            worker.job(b' ' * 8193)

    def test_git_failure_keeps_partial_files_and_does_not_report_success(self):
        def partial(*args):
            (self.path / 'partial').write_text('retain')
            raise subprocess.CalledProcessError(1, 'git')
        with patch.object(worker, 'git', side_effect=partial):
            with self.assertRaises(subprocess.CalledProcessError):
                worker.create_bare(self.path)
        self.assertEqual('retain', (self.path / 'partial').read_text())


if __name__ == '__main__':
    unittest.main()