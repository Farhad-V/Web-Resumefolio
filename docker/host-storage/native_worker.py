#!/usr/bin/python3
"""Fail closed before Git can silently ignore an inaccessible/noexec hook."""
import errno
import fcntl
import os
from pathlib import Path
import stat
import sys

def verify(hooks,repository):
    status=Path('/proc/self/status').read_text()
    if os.geteuid()!=10003 or 'CapEff:\t0000000000000000' not in status or 'NoNewPrivs:\t1' not in status or 'Seccomp:\t2' not in status:
        raise ValueError('Native credentials/sandbox differ')
    verify_peer_policy()
    repo=Path(repository); hook=Path(hooks)/'pre-receive'
    if Path.cwd()!=repo or {p.name for p in repo.parent.iterdir()}!={repo.name}:
        raise ValueError('Private repository namespace missing')
    metadata=hook.lstat()
    if not stat.S_ISREG(metadata.st_mode) or metadata.st_uid!=0 or metadata.st_mode&0o022 or not os.access(hook,os.R_OK|os.X_OK):
        raise ValueError('Required ref hook cannot execute')
    policy=hook.with_name('pre-receive.py'); metadata=policy.lstat()
    if not stat.S_ISREG(metadata.st_mode) or metadata.st_uid!=0 or metadata.st_mode&0o022 or not os.access(policy,os.R_OK):
        raise ValueError('Required ref policy cannot be read')
    if any(os.environ.get(key) for key in ('APP_KEY','DB_PASSWORD','GIT_BROKER_SIGNING_KEY_FILE','IDENTITY_STATUS_SECRET')):
        raise ValueError('Application credentials reached native work')
    if os.environ.get('GIT_CONFIG_NOSYSTEM')!='1' or os.environ.get('GIT_CONFIG_GLOBAL')!='/dev/null':
        raise ValueError('Native configuration environment differs')
    probe=repo/('.broker-sandbox-'+str(os.getpid()))
    fd=os.open(probe,os.O_CREAT|os.O_EXCL|os.O_RDWR|os.O_NOFOLLOW,0o600)
    try:
        try: fcntl.ioctl(fd,0x401c5820,bytes(28))
        except OSError as error:
            if error.errno!=errno.EPERM: raise ValueError('Unexpected ioctl result') from error
        else: raise ValueError('Project mutation syscall is available')
    finally:
        os.close(fd); probe.unlink()

def verify_peer_policy():
    if Path('/proc/self/attr/current').read_text().strip() != 'projectforge-native-peer-isolation (enforce)':
        raise ValueError('Enforced native peer-process policy missing')

def command(hooks,repository):
    return ['/usr/bin/git','-c','core.hooksPath='+hooks,'-c','core.fsmonitor=false','-c','gc.auto=0',
            '-c','receive.denyDeletes=true','-c','receive.denyNonFastForwards=true',
            'receive-pack','--stateless-rpc',repository]

if __name__=='__main__':
    try:
        if len(sys.argv)!=3: raise ValueError('Fixed native arguments required')
        verify(sys.argv[1],sys.argv[2])
        os.execv('/usr/bin/git',command(sys.argv[1],sys.argv[2]))
    except Exception:
        print('Native sandbox or required ref hook denied before Git start.',file=sys.stderr)
        sys.exit(1)
