#!/usr/bin/python3
"""Image-owned ref policy. Repository hooks are never executed."""
import errno,fcntl,os,re,sys
from pathlib import Path
status=Path('/proc/self/status').read_text()
if os.geteuid()!=10003 or 'CapEff:\t0000000000000000' not in status or 'NoNewPrivs:\t1' not in status or 'Seccomp:\t2' not in status: sys.exit(1)
if Path('/proc/self/attr/current').read_text().strip()!='projectforge-native-peer-isolation (enforce)': sys.exit(1)
repo=Path(os.environ['HOME'])
if Path.cwd()!=repo or {p.name for p in repo.parent.iterdir()}!={repo.name}: sys.exit(1)
if any(os.environ.get(key) for key in ('APP_KEY','DB_PASSWORD','GIT_BROKER_SIGNING_KEY_FILE','IDENTITY_STATUS_SECRET')): sys.exit(1)
probe=Path(os.environ['GIT_QUARANTINE_PATH'])/'broker-sandbox-probe'
fd=os.open(probe,os.O_CREAT|os.O_EXCL|os.O_RDWR|os.O_NOFOLLOW,0o600)
try:
    try: fcntl.ioctl(fd,0x401c5820,bytes(28))
    except OSError as error:
        if error.errno!=errno.EPERM: sys.exit(1)
    else: sys.exit(1)
finally:
    os.close(fd); probe.unlink()

lines=sys.stdin.buffer.read(8193)
if len(lines)>8192: sys.exit(1)
updates=lines.decode('ascii').splitlines()
if len(updates)!=1: sys.exit(1)
parts=updates[0].split(' ')
if len(parts)!=3 or parts[2]!='refs/heads/main' or not all(re.fullmatch('[a-f0-9]{40}',value) for value in parts[:2]) or parts[1]=='0'*40: sys.exit(1)
