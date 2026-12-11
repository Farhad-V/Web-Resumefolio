"""Opt-in root adapter; no listener, automatic installer or automatic repair.

Assignment is a root-owned repository/filesystem/epoch/project map. Native Git
runs only as UID 10003 under the existing fixed peer-isolation profile and gate.
"""
import base64
import configparser
import fcntl
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import stat
import struct
import sys

BASE = Path(__file__).resolve().parent
spec = importlib.util.spec_from_file_location('host_provision_protocol', BASE / 'coordinator.py')
protocol = importlib.util.module_from_spec(spec)
spec.loader.exec_module(protocol)
quota = protocol.quota


class HostBackend:
    def __init__(self, config, config_path):
        quota.require(os.geteuid() == 0 and config.get('enabled') is True, 'Provisioner disabled or not privileged')
        self.config = config
        quota.require(config['provisionJournal'] != config['broker']['journal'], 'Provisioning needs its own journal')
        self.journal = quota.private_file(config['provisionJournal'])
        quota.require(self.journal.is_dir() and stat.S_IMODE(self.journal.stat().st_mode) == 0o700, 'Private provisioning journal required')
        key_path = quota.private_file(config['keyFile'])
        quota.require(stat.S_IMODE(key_path.stat().st_mode) == 0o600, 'Private provisioning key required')
        self.key = key_path.read_bytes().strip()
        quota.require(len(self.key) == 64 and all(c in b'0123456789abcdef' for c in self.key), 'Wrong provisioning key')
        self.initializer = quota.private_file(BASE / 'initialize.py')
        quota.require(hashlib.sha256(self.initializer.read_bytes()).hexdigest() == config['initializerSha256'], 'Initializer source differs')
        broker = {**config['broker'], 'journal': str(self.journal)}
        self.backend = quota.XfsBackend(broker)
        self.private_paths = [str(config_path), str(key_path), str(self.journal), config['broker']['journal']]
        self.fence = BASE.parent / 'host-storage/launch_fence.py'
        self.gate = BASE.parent / 'host-storage/native_gate.py'
        seen = set()
        for repository, store in broker['stores'].items():
            quota.require(quota.canonical_uuid(repository) and quota.canonical_uuid(store['filesystemUuid'])
                          and quota.canonical_uuid(store['epoch']) and type(store['projectId']) is int
                          and 0 < store['projectId'] < 2**32, 'Invalid assigned store')
            identity = (store['filesystemUuid'], store['projectId'])
            quota.require(identity not in seen, 'Project identity reused')
            seen.add(identity)

    def path(self, value):
        quota.require(quota.canonical_uuid(value['repositoryId']), 'Invalid repository')
        return Path(self.backend.mount) / 'repositories' / (value['repositoryId'] + '.git')

    def verify_identity(self, value):
        config = self.backend.config
        quota.require(config.get('enabled') is True and self.backend.mount == '/srv/projectforge-git', 'Wrong storage mount')
        assigned = config['stores'].get(value['repositoryId'])
        quota.require(assigned == {field: value[field] for field in ('filesystemUuid','epoch','projectId')}, 'Unassigned storage identity')
        self.backend.command(['/usr/local/libexec/projectforge-verify-storage'])
        fs = quota.parse(self.backend.command(['/usr/bin/findmnt','--json','--mountpoint',self.backend.mount,'--output','UUID,FSTYPE']))['filesystems']
        quota.require(len(fs) == 1 and fs[0]['uuid'] == value['filesystemUuid'] and fs[0]['fstype'] == 'xfs', 'Wrong filesystem')
        parent = quota.private_file(self.path(value).parent)
        quota.require(parent.is_dir() and not self.path(value).exists() and not self.path(value).is_symlink(), 'Repository already exists')
        for source, field in ((self.fence,'fenceSha256'),(self.gate,'gateSha256')):
            quota.require(hashlib.sha256(quota.private_file(source).read_bytes()).hexdigest() == config[field], 'Launch source differs')
        quota.require(self.backend.usage(value) == 0, 'Project allocation is not empty')
        quota.require(self.inode_row(value)[1].rstrip('*') == '0', 'Project inodes are not empty')

    def boot_id(self): return self.backend.boot_id()
    def hard_limit(self, value): return self.backend.hard_limit(value)
    def usage(self, value): return self.backend.usage(value)
    def inode_row(self, value):
        raw = self.backend.command(['/usr/sbin/xfs_quota','-x','-c',f'quota -p -i -v {value["projectId"]}',self.backend.mount])
        rows = [line.split() for line in raw.splitlines() if line.startswith('/') and line.split()[-1] == self.backend.mount]
        quota.require(len(rows) == 1, 'Inode measurement failed')
        return rows[0]

    def inode_limit(self, value): return int(self.inode_row(value)[3])

    def prepare(self, value):
        path = self.path(value)
        # Set nonzero hard limits before assigning ownership or launching Git.
        self.backend.limit(value, protocol.INITIAL_BYTES)
        self.backend.command(['/usr/sbin/xfs_quota','-x','-c',f'limit -p isoft={protocol.INITIAL_INODES} ihard={protocol.INITIAL_INODES} {value["projectId"]}', self.backend.mount])
        quota.require(self.hard_limit(value) == protocol.INITIAL_BYTES and self.inode_limit(value) == protocol.INITIAL_INODES, 'Initial quota readback differs')
        path.mkdir(mode=0o700)
        fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
        try:
            attributes = bytearray(28)
            fcntl.ioctl(fd, 0x801c581f, attributes, True)
            flags, extent, nextents, _, cow, padding = struct.unpack('=IIIII8s', attributes)
            fcntl.ioctl(fd, 0x401c5820, struct.pack('=IIIII8s', flags | 0x200, extent, nextents, value['projectId'], cow, padding))
        finally:
            os.close(fd)
        self.backend.project_tree(path, value['projectId'])
        os.chown(path, 10003, 10003, follow_symlinks=False)
        self.backend.verify(value)
        self.backend.durable(value)

    def arguments(self, value, lockfd):
        path = self.path(value)
        args = [sys.executable,str(self.fence),str(lockfd),'/usr/bin/systemd-run','--quiet','--wait','--pipe',
                '--unit=rf-git-' + value['operationId'],'--service-type=exec','--uid=10003','--gid=10003']
        properties = ['ExecCondition=+/usr/bin/python3 ' + str(self.gate) + ' ' + str(self.journal) + ' ' + value['operationId'],
                      'Restart=no','TimeoutStartSec=10','ExitType=cgroup','KillMode=control-group','RuntimeMaxSec=30','TimeoutStopSec=5',
                      'MemoryMax=268435456','TasksMax=32','LimitNOFILE=64','NoNewPrivileges=yes','CapabilityBoundingSet=',
                      'SystemCallFilter=~ioctl','SystemCallErrorNumber=EPERM','ProtectSystem=strict','ProtectHome=yes',
                      'PrivateDevices=yes','RestrictAddressFamilies=AF_UNIX','AppArmorProfile=projectforge-native-peer-isolation',
                      'InaccessiblePaths=/tmp /var/tmp /dev/shm /var/www /var/lib/mysql /etc/ssl/private ' + ' '.join(self.private_paths),
                      'TemporaryFileSystem=' + str(path.parent) + ':ro','BindPaths=' + str(path),'ReadWritePaths=' + str(path),
                      'WorkingDirectory=' + str(path)]
        for item in properties: args.extend(['-p',item])
        args.extend(['/usr/bin/env','-i','PATH=/usr/bin:/bin','LANG=C.UTF-8','HOME=' + str(path),
                     '/usr/bin/python3','-I',str(self.initializer)])
        return args

    def launch(self, value, lockfd):
        # Verify the same quota/project/source binding immediately before native launch.
        self.backend.verify(value)
        body = json.dumps({'v':1,'kind':'initialize','repositoryId':value['repositoryId'],'projectId':value['projectId']},separators=(',',':')).encode()
        result = quota.bounded_native(self.arguments(value, lockfd),body,lockfd,value['operationId'])
        quota.require(result['exitCode'] == 0, 'Native initializer failed')
        report = quota.parse(base64.b64decode(result['output'],validate=True))
        quota.require(report == {'v':1,'kind':'initialized','repositoryId':value['repositoryId'],'projectId':value['projectId']}, 'Initializer report differs')
        return result

    def quiesce(self, value): self.backend.quiesce(value)
    def durable(self, value): self.backend.durable(value)
    def freeze(self, value, amount): self.backend.limit(value, amount)

    def verify_initialized(self, value):
        self.backend.verify(value)
        path = self.path(value)
        self.backend.receive_ready(value)
        quota.require((path / 'HEAD').read_bytes() == b'ref: refs/heads/main\n' and self.backend.main_ref(value) is None,
                      'Unexpected initial ref')
        quota.require(not (path / 'hooks').exists() and not (path / 'objects/info/alternates').exists(), 'Unexpected hook or alternate')
        raw = (path / 'config').read_bytes()
        quota.require(len(raw) <= 16384, 'Oversized initial config')
        config = configparser.ConfigParser(interpolation=None, strict=True)
        config.read_string(raw.decode('utf-8'))
        quota.require(config.getboolean('core','bare') and config.getboolean('receive','denyDeletes')
                      and config.getboolean('receive','denyNonFastForwards') and not config.getboolean('http','receivepack'),
                      'Initial Git policy differs')


def main():
    quota.require(os.geteuid() == 0 and len(sys.argv) == 3 and sys.argv[2] in ('provision','inspect'), 'Fixed root invocation required')
    path = quota.private_file(sys.argv[1])
    quota.require(stat.S_IMODE(path.stat().st_mode) == 0o600, 'Private host configuration required')
    config = quota.parse(path.read_bytes())
    backend = HostBackend(config, path)
    coordinator = protocol.Coordinator(backend.key, quota.Journal(backend.journal), backend)
    raw = sys.stdin.buffer.read(16385)
    quota.require(len(raw) <= 16384, 'Input bound exceeded')
    value = quota.parse(raw)
    result = coordinator.provision(value) if sys.argv[2] == 'provision' else coordinator.inspect(value['operationId'])
    print(json.dumps(result,separators=(',',':')))


if __name__ == '__main__':
    try:
        main()
    except Exception:
        print('Provisioning refused; preserve journal and reserved capacity.',file=sys.stderr)
        sys.exit(2)