"""Opt-in loopback read broker; TLS ingress and host acceptance are operator gates."""
import base64
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import sys


def load(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


BASE = Path(__file__).resolve().parent
quota = load('native_read_quota', BASE.parent / 'host-storage/quota_broker.py')
protocol = load('native_read_protocol', BASE / 'read_protocol.py')


def command(config, repository, operation, reader, private_paths):
    args = ['/usr/bin/systemd-run', '--quiet', '--wait', '--pipe', '--collect', '--unit=rf-git-' + operation,
            '--service-type=exec', '--uid=10003', '--gid=10003']
    properties = ['NoNewPrivileges=yes', 'CapabilityBoundingSet=', 'SystemCallFilter=~ioctl', 'SystemCallErrorNumber=EPERM',
                  'ProtectSystem=strict', 'ProtectHome=yes', 'PrivateDevices=yes', 'RestrictAddressFamilies=AF_UNIX',
                  'AppArmorProfile=projectforge-native-peer-isolation', 'MemoryMax=268435456', 'TasksMax=32',
                  'RuntimeMaxSec=30', 'TimeoutStopSec=5', 'KillMode=control-group', 'ExitType=cgroup',
                  'TemporaryFileSystem=' + str(repository.parent) + ':ro', 'BindReadOnlyPaths=' + str(repository),
                  'WorkingDirectory=' + str(repository), 'InaccessiblePaths=/tmp /var/tmp /dev/shm /var/www /var/lib/mysql /etc/ssl/private ' + ' '.join(map(str, private_paths))]
    for value in properties:
        args.extend(['-p', value])
    wrapper = '''import errno,fcntl,os,sys
from pathlib import Path
r=Path(sys.argv[1]); status=Path('/proc/self/status').read_text()
assert os.geteuid()==10003 and 'CapEff:\\t0000000000000000' in status and 'NoNewPrivs:\\t1' in status and 'Seccomp:\\t2' in status
assert Path('/proc/self/attr/current').read_text().strip()=='projectforge-native-peer-isolation (enforce)'
assert Path.cwd()==r and {p.name for p in r.parent.iterdir()}=={r.name}
assert not any(os.environ.get(k) for k in ('APP_KEY','DB_PASSWORD','IDENTITY_STATUS_SECRET','GIT_BROKER_SIGNING_KEY_FILE'))
fd=os.open(r,os.O_RDONLY|os.O_DIRECTORY)
try:
 try: fcntl.ioctl(fd,0x401c5820,bytes(28))
 except OSError as e: assert e.errno==errno.EPERM
 else: raise ValueError('Native ioctl filter absent')
finally: os.close(fd)
os.execv('/usr/bin/python3',['/usr/bin/python3','-I',sys.argv[2],str(r)])
'''
    args.extend(['/usr/bin/env', '-i', 'PATH=/usr/bin:/bin', 'LANG=C.UTF-8', 'HOME=' + str(repository),
                 '/usr/bin/python3', '-I', '-c', wrapper, str(repository), str(reader)])
    return args


class HostBackend:
    def __init__(self, config, config_path):
        self.config = config
        self.backend = quota.XfsBackend(config['broker'])
        self.journal = quota.Journal(quota.private_file(config['broker']['journal']))
        self.reader = quota.private_file(BASE / 'reader.py')
        quota.require(hashlib.sha256(self.reader.read_bytes()).hexdigest() == config['readerSha256'], 'Read program identity differs')
        self.private_paths = [config_path, config['keyFile'], config['nonceDirectory'], config['broker']['journal']]

    def __call__(self, job):
        with self.journal.lock(job['repositoryId']) as lockfd:
            self.backend.verify(job)
            repository = self.backend.store(job)
            subset = {key: job[key] for key in ('repositoryId', 'operation', 'revision', 'path', 'limit', 'position')}
            result = quota.bounded_native(command(self.config, repository, job['operationId'], self.reader, self.private_paths),
                                          json.dumps(subset, separators=(',', ':')).encode(), lockfd, job['operationId'], output_bytes=16777216)
            quota.require(result['exitCode'] == 0, 'Native read did not complete')
            return base64.b64decode(result['output'], validate=True)


def serve(config_path):
    from http.server import ThreadingHTTPServer
    import resource
    quota.require(os.geteuid() == 0, 'Only the local privileged adapter may serve reads')
    os.umask(0o077)
    config_path = quota.private_file(config_path)
    quota.require(config_path.stat().st_mode & 0o777 == 0o600, 'Private read configuration required')
    config = protocol.parse(config_path.read_bytes())
    key_path = quota.private_file(config['keyFile'])
    quota.require(key_path.stat().st_mode & 0o777 == 0o600, 'Private read key required')
    nonce_directory = quota.private_file(config['nonceDirectory'])
    quota.require(nonce_directory.is_dir() and nonce_directory.stat().st_mode & 0o777 == 0o700, 'Private nonce directory required')
    backend = HostBackend(config, config_path)
    broker = protocol.Broker(key_path.read_bytes().strip(), config['broker']['stores'], protocol.Nonces(nonce_directory / 'reads.sqlite'), backend)
    resource.setrlimit(resource.RLIMIT_AS, (536870912, 536870912))
    ThreadingHTTPServer(('127.0.0.1', 18445), protocol.handler(broker)).serve_forever()


if __name__ == '__main__':
    try:
        if len(sys.argv) != 2:
            raise ValueError
        serve(sys.argv[1])
    except Exception:
        print('Native read broker unavailable.', file=sys.stderr)
        sys.exit(1)
