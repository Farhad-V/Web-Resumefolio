import importlib.util
from pathlib import Path
import unittest

spec = importlib.util.spec_from_file_location('host_read_rpc', Path(__file__).resolve().parents[1] / 'host_rpc.py')
host = importlib.util.module_from_spec(spec)
spec.loader.exec_module(host)


class HostLauncherTest(unittest.TestCase):
    def test_selected_namespace_and_peer_properties_remain_in_the_fixed_launch(self):
        repository = Path('/srv/projectforge-git/repositories/11111111-1111-4111-8111-111111111138.git')
        private = [Path('/etc/projectforge/read.json'), Path('/etc/projectforge/read-key'), Path('/var/lib/projectforge/read-nonces')]
        args = host.command({}, repository, '22222222-2222-4222-8222-222222222222', Path('/opt/projectforge/git-reader/reader.py'), private)
        for value in ['--uid=10003', '--gid=10003', 'NoNewPrivileges=yes', 'CapabilityBoundingSet=', 'SystemCallFilter=~ioctl',
                      'RestrictAddressFamilies=AF_UNIX', 'AppArmorProfile=projectforge-native-peer-isolation', 'MemoryMax=268435456',
                      'TasksMax=32', 'RuntimeMaxSec=30', 'KillMode=control-group', 'ExitType=cgroup',
                      'BindReadOnlyPaths=' + str(repository), 'TemporaryFileSystem=' + str(repository.parent) + ':ro']:
            self.assertIn(value, args)
        self.assertFalse(any(value.startswith('BindPaths=') for value in args))
        inaccessible = next(value for value in args if value.startswith('InaccessiblePaths='))
        for path in private:
            self.assertIn(str(path), inaccessible)
        self.assertEqual('-i', args[args.index('/usr/bin/env') + 1])


if __name__ == '__main__':
    unittest.main()
