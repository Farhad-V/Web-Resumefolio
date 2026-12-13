"""Explicit manual, disposable same-UID namespace check. Run as root on Linux.

No production repository is opened. All writes are under a unique /run directory.
"""
import json
import os
from pathlib import Path
import shutil
import subprocess
import time
import uuid
import sys
import base64


def run():
    assert os.geteuid() == 0
    name = 'rf-peer-' + str(uuid.uuid4())
    base = Path('/run') / name
    repositories = base / 'repositories'
    peer, own = repositories / 'peer', repositories / 'own'
    units = [name + '-peer', name + '-own']
    confined = '--apparmor' in sys.argv
    profile = name + '-policy'
    policy_source = (base64.b64decode(PROFILE_SOURCE).decode() if 'PROFILE_SOURCE' in globals()
                     else Path(__file__).with_name('projectforge-native.apparmor').read_text())
    policy = policy_source.replace('projectforge-native-peer-isolation', profile)
    base.mkdir(mode=0o755)
    repositories.mkdir(mode=0o755)
    for path in (peer, own):
        path.mkdir(mode=0o700)
        os.chown(path, 10003, 10003)
    canary = peer / 'canary'
    canary.write_bytes(b'synthetic peer isolation canary\n')
    os.chown(canary, 10003, 10003)
    before = canary.stat()
    original = canary.read_bytes()
    def peer_git(*args, data=b''):
        return subprocess.check_output(['/usr/bin/setpriv', '--reuid=10003', '--regid=10003', '--clear-groups',
            '--no-new-privs', '/usr/bin/env', '-i', 'PATH=/usr/bin:/bin', 'GIT_CONFIG_NOSYSTEM=1',
            'GIT_CONFIG_GLOBAL=/dev/null', '/usr/bin/git', '-C', str(peer), *args], input=data, stderr=subprocess.DEVNULL, timeout=5).strip()
    peer_git('init', '--bare', '--template=/dev/null')
    tree = peer_git('hash-object', '-t', 'tree', '-w', '--stdin').decode()
    commit = peer_git('-c', 'user.name=Fixture', '-c', 'user.email=fixture@invalid.test', 'commit-tree', tree, data=b'Synthetic peer baseline\n').decode()
    peer_git('update-ref', 'refs/heads/main', commit)
    peer_ref = (peer / 'refs/heads/main').read_bytes()
    def command(unit, repository, program, *args):
        result = ['/usr/bin/systemd-run', '--quiet', '--wait', '--pipe', '--collect',
                  '--unit=' + unit, '--service-type=exec', '--uid=10003', '--gid=10003']
        properties = ['NoNewPrivileges=yes', 'CapabilityBoundingSet=', 'SystemCallFilter=~ioctl',
                      'SystemCallErrorNumber=EPERM', 'ProtectSystem=strict', 'ProtectHome=yes',
                      'PrivateDevices=yes', 'RestrictAddressFamilies=AF_UNIX', 'MemoryMax=268435456',
                      'TasksMax=32', 'RuntimeMaxSec=30', 'TimeoutStopSec=5', 'KillMode=control-group',
                      'ExitType=cgroup', 'TemporaryFileSystem=' + str(repositories) + ':ro',
                      'BindPaths=' + str(repository), 'ReadWritePaths=' + str(repository),
                      'WorkingDirectory=' + str(repository)]
        for value in properties:
            result.extend(['-p', value])
        if confined:
            result.extend(['-p', 'AppArmorProfile=' + profile])
        return result + ['/usr/bin/env', '-i', 'PATH=/usr/bin:/bin', 'LANG=C',
                         '/usr/bin/python3', '-I', '-c', program, *map(str, args)]
    process = None
    try:
        if confined:
            subprocess.run(['/usr/sbin/apparmor_parser', '-a'], input=policy, text=True, check=True, timeout=10)
        holder = """import os,time
from pathlib import Path
p=Path('canary'); fd=os.open(p,os.O_RDWR)
print(str(os.getpid())+' '+str(fd),flush=True)
time.sleep(25)
"""
        process = subprocess.Popen(command(units[0], peer, holder), stdout=subprocess.PIPE,
                                   stderr=subprocess.PIPE, text=True)
        import selectors
        selector = selectors.DefaultSelector()
        selector.register(process.stdout, selectors.EVENT_READ)
        assert selector.select(10), 'Peer readiness deadline'
        pid, fd = map(int, process.stdout.readline().split())
        selector.close()
        attacker = """import json,os,sys,subprocess
from pathlib import Path
peer,pid,fd=sys.argv[1:]; rows=[]
for path in [peer+'/canary','/proc/'+pid+'/root'+peer+'/canary','/proc/'+pid+'/fd/'+fd]:
 for flags,label in [(os.O_RDONLY,'read'),(os.O_WRONLY,'write')]:
  try:
   handle=os.open(path,flags)
   try:
    if label=='read': os.read(handle,4096)
    else: os.pwrite(handle,b'X',0)
   finally: os.close(handle)
   rows.append({'path':path,'operation':label,'denied':False})
  except OSError as error: rows.append({'path':path,'operation':label,'denied':True,'errno':error.errno})
p=Path('own-canary'); p.write_bytes(b'own allowed'); assert p.read_bytes()==b'own allowed'
subprocess.run(['/usr/bin/git','init','--bare','--template=/dev/null','git-own'],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
blob=subprocess.check_output(['/usr/bin/git','-C','git-own','hash-object','-w','--stdin'],input=b'own allowed Git object').strip()
assert subprocess.check_output(['/usr/bin/git','-C','git-own','cat-file','blob',blob])==b'own allowed Git object'
print(json.dumps({'attempts':rows,'ownAllowed':True,'ownGitAllowed':True,'profile':Path('/proc/self/attr/current').read_text().strip()}))
"""
        result = subprocess.run(command(units[1], own, attacker, peer, pid, fd), timeout=20,
                                stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True, check=True)
        report = json.loads(result.stdout)
        after = canary.stat()
        report['peerUnchanged'] = canary.read_bytes() == original and (before.st_size, before.st_mtime_ns, before.st_ctime_ns) == (after.st_size, after.st_mtime_ns, after.st_ctime_ns)
        report['peerRefUnchanged'] = (peer / 'refs/heads/main').read_bytes() == peer_ref
        report['passed'] = report['peerUnchanged'] and report['peerRefUnchanged'] and all(row['denied'] for row in report['attempts'])
        if confined:
            report['passed'] = report['passed'] and report['profile'] == profile + ' (enforce)'
        report['kernel'] = os.uname().release
        report['unitPrefix'] = name
        report['apparmor'] = confined
    finally:
        for unit in units:
            subprocess.run(['/usr/bin/systemctl', 'stop', unit + '.service'], timeout=10,
                           stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            state = subprocess.run(['/usr/bin/systemctl', 'show', unit + '.service', '-p', 'MainPID', '-p', 'ActiveState'],
                                   capture_output=True, text=True, timeout=10)
            assert 'MainPID=0' in state.stdout and ('ActiveState=inactive' in state.stdout or 'ActiveState=failed' in state.stdout), 'Worker not quiescent; retain ' + str(base)
        if process is not None:
            process.communicate(timeout=10)
        if confined:
            subprocess.run(['/usr/sbin/apparmor_parser', '-R'], input=policy, text=True, check=True, timeout=10)
        assert base.parent == Path('/run') and base.name == name and not base.is_symlink()
        shutil.rmtree(base)
    report['cleaned'] = not base.exists()
    print(json.dumps(report))
    if confined and not report['passed']:
        raise SystemExit(1)


if __name__ == '__main__':
    run()
