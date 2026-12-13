"""Fixed native initializer. Only an attributed, quota-fenced launcher may call it.

No listener, directory creation, quota changes, SQL activation or repair path.
Interrupted or pre-existing content requires reconciliation, never an init retry.
"""
import fcntl
import json
import os
from pathlib import Path
import stat
import subprocess
import sys
import uuid

ROOT = Path('/srv/projectforge-git/repositories')
PROFILE = 'projectforge-native-peer-isolation (enforce)'


class Denied(Exception):
    pass


def require(value):
    if not value:
        raise Denied('Native repository initialization denied')


def unique(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result)
        result[key] = value
    return result


def job(raw):
    require(len(raw) <= 8192)
    value = json.loads(raw, object_pairs_hook=unique)
    require(type(value) is dict and set(value) == {'v', 'kind', 'repositoryId', 'projectId'})
    require(type(value['v']) is int and value['v'] == 1 and value['kind'] == 'initialize')
    require(type(value['repositoryId']) is str and str(uuid.UUID(value['repositoryId'])) == value['repositoryId'])
    require(type(value['projectId']) is int and 0 < value['projectId'] < 2**32)
    return value


def runtime(path, project):
    require(os.geteuid() == 10003 and os.getegid() == 10003)
    status = Path('/proc/self/status').read_text()
    require('CapEff:\t0000000000000000' in status and 'NoNewPrivs:\t1' in status and 'Seccomp:\t2' in status)
    require(Path('/proc/self/attr/current').read_text().strip() == PROFILE)
    require(path.parent == ROOT and Path.cwd() == path and path.resolve() == path)
    require({entry.name for entry in path.parent.iterdir()} == {path.name})
    for parent in path.parents:
        metadata = parent.lstat()
        require(stat.S_ISDIR(metadata.st_mode) and not stat.S_ISLNK(metadata.st_mode)
                and metadata.st_uid == 0 and not metadata.st_mode & 0o022)
    metadata = path.lstat()
    require(stat.S_ISDIR(metadata.st_mode) and metadata.st_uid == 10003 and metadata.st_gid == 10003
            and stat.S_IMODE(metadata.st_mode) == 0o700)
    for name in ('APP_KEY', 'DB_PASSWORD', 'IDENTITY_STATUS_SECRET', 'GIT_BROKER_SIGNING_KEY_FILE'):
        require(not os.environ.get(name))
    fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        # The privileged adapter reads project attributes; native ioctl is blocked.
        require(type(project) is int and 0 < project < 2**32)

        # Match the enforced receive/read policy: native code cannot change project identity.
        try:
            fcntl.ioctl(fd, 0x401c5820, bytes(28))
        except OSError as error:
            import errno
            require(error.errno == errno.EPERM)
        else:
            raise Denied('Native project mutation is not blocked')
    finally:
        os.close(fd)


def git(path, *arguments):
    return subprocess.run(['/usr/bin/git', *arguments], cwd=path, check=True,
                          stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL,
                          stderr=subprocess.DEVNULL, timeout=10,
                          env={'PATH': '/usr/bin:/bin', 'LANG': 'C.UTF-8', 'LC_ALL': 'C.UTF-8',
                               'HOME': str(path), 'GIT_CONFIG_NOSYSTEM': '1',
                               'GIT_CONFIG_GLOBAL': '/dev/null', 'GIT_TERMINAL_PROMPT': '0'})


def create_bare(path):
    """Called after runtime/quota checks by the launcher; tests exercise Git separately."""
    metadata = path.lstat()
    require(stat.S_ISDIR(metadata.st_mode) and not stat.S_ISLNK(metadata.st_mode))
    require(not any(path.iterdir()))
    git(path, 'init', '--bare', '--template=', '--initial-branch=main', '.')
    # Never install a caller-supplied template, hook or alternate object store.
    require((path / 'HEAD').read_bytes() == b'ref: refs/heads/main\n')
    require(not (path / 'hooks').exists() and not (path / 'objects/info/alternates').exists())
    git(path, 'config', '--local', 'receive.denyDeletes', 'true')
    git(path, 'config', '--local', 'receive.denyNonFastForwards', 'true')
    git(path, 'config', '--local', 'gc.auto', '0')
    git(path, 'config', '--local', 'maintenance.auto', 'false')
    # The privileged adapter must bind the image-owned hook and confirm its hash
    # before any receiving transport is enabled. An initialized store is not active.
    git(path, 'config', '--local', 'http.receivepack', 'false')
    count = 0
    for root, directories, files in os.walk(path, followlinks=False):
        for name in directories + files:
            count += 1
            require(count <= 512)
            item = Path(root) / name
            require(not item.is_symlink())
            require(item.stat().st_dev == metadata.st_dev)
            fd = os.open(item, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
            try:
                require(stat.S_ISREG(os.fstat(fd).st_mode) or stat.S_ISDIR(os.fstat(fd).st_mode))
                os.fsync(fd)
            finally:
                os.close(fd)
    fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def main():
    require(len(sys.argv) == 1)
    value = job(sys.stdin.buffer.read(8193))
    path = ROOT / (value['repositoryId'] + '.git')
    runtime(path, value['projectId'])
    create_bare(path)
    print(json.dumps({'v': 1, 'kind': 'initialized', 'repositoryId': value['repositoryId'],
                      'projectId': value['projectId']}))


if __name__ == '__main__':
    try:
        main()
    except Exception:
        print('Native repository initialization denied; retain state for reconciliation.', file=sys.stderr)
        sys.exit(2)