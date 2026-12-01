import errno, fcntl, hashlib, json, os, struct, subprocess, zlib
from pathlib import Path
BASE=Path('/srv/projectforge-git/verification-107707120')
MIB=1024**2
checks=0

def must(condition, label):
 global checks
 checks+=1
 if not condition: raise AssertionError(label)

def git(args, cwd, data=None, success=True):
 env={'PATH':'/usr/bin:/bin','HOME':'/nonexistent','LANG':'C','LC_ALL':'C',
      'GIT_CONFIG_NOSYSTEM':'1','GIT_CONFIG_GLOBAL':'/dev/null',
      'GIT_AUTHOR_NAME':'Storage verification','GIT_AUTHOR_EMAIL':'fixture@invalid.test',
      'GIT_COMMITTER_NAME':'Storage verification','GIT_COMMITTER_EMAIL':'fixture@invalid.test'}
 result=subprocess.run(['/usr/bin/git',*args],cwd=cwd,env=env,input=data,
                       stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=45)
 must((result.returncode==0)==success,'Native Git outcome: '+args[0])
 return result

def pack(count):
 raw=bytearray(b'PACK'+struct.pack('>II',2,count))
 for n in range(count):
  raw.extend(bytes([0x38])+zlib.compress(n.to_bytes(8,'big')))
 raw.extend(hashlib.sha1(raw).digest())
 return bytes(raw)

must(os.getuid()==10003,'Dedicated native UID')
status=Path('/proc/self/status').read_text()
must('CapEff:\t0000000000000000' in status,'No effective capabilities')
must('NoNewPrivs:\t1' in status,'No new privileges')
must('Seccomp:\t2' in status,'Seccomp filter installed')
for path in [BASE/'private-canary'/'key',Path('/var/www'),Path('/var/lib/mysql'),Path('/etc/ssl/private')]:
 try:
  fd=os.open(path,os.O_RDONLY); os.close(fd)
 except PermissionError: pass
 else: raise AssertionError('Sandbox did not deny private path')
 checks+=1

# Actual native loose-object expansion from a valid compact pack.
native=BASE/'native'
git(['init','--bare','--initial-branch=main','--template='+str(BASE/'empty-template'),str(native)],BASE)
blob=git(['hash-object','-w','--stdin'],native,b'committed baseline\n').stdout.strip()
tree=git(['mktree'],native,b'100644 blob '+blob+b'\tREADME\n').stdout.strip()
commit=git(['commit-tree',tree.decode(),'-m','Retained baseline'],native).stdout.strip()
git(['update-ref','refs/heads/main',commit.decode()],native)
git(['unpack-objects'],native,pack(50))
failed=git(['unpack-objects'],native,pack(10000),success=False)
must(any(message in failed.stderr for message in (b'Disk quota exceeded', b'No space left on device')),'Native allocation denied at the project ceiling; identical pack passed the larger-quota control')
must(git(['rev-parse','refs/heads/main'],native).stdout.strip()==commit,'Committed ref remains unchanged')
git(['cat-file','-e',commit.decode()+'^{commit}'],native)

# A file owner cannot move an inode outside its project quota.
probe=BASE/'repo0'/'project-boundary'
fd=os.open(probe,os.O_CREAT|os.O_EXCL|os.O_RDWR,0o600)
# Root independently verifies inheritance before/after this sandbox. All native
# ioctl calls are denied, including the project-ID-changing ioctl demonstrated
# to succeed under UID/capability isolation alone.
try: fcntl.ioctl(fd,0x401c5820,bytes(28))
except OSError as error: must(error.errno==errno.EPERM,'Project escape ioctl denied by seccomp')
else: raise AssertionError('Native sandbox permitted project-ID mutation')
os.close(fd)

# Inode exhaustion uses an intentionally lower synthetic project budget.
created=0
for n in range(100):
 try:
  fd=os.open(BASE/'inodes'/('entry-'+str(n)),os.O_CREAT|os.O_EXCL|os.O_WRONLY,0o600); os.close(fd)
  created+=1
 except OSError as error:
  must(error.errno in (errno.EDQUOT,errno.ENOSPC),'Project inode exhaustion returns quota/space denial')
  break
else: raise AssertionError('Inode quota did not stop creation')
must(0<created<32,'Directory plus files obey the synthetic inode ceiling')

# Multiple files cannot bypass a project hard limit. Different projects then
# compete for the same UID's aggregate allocation budget.
project_denials=0
allocated=0
for project in range(7):
 for number in range(10):
  fd=None
  try:
   fd=os.open(BASE/('repo'+str(project))/('allocation-'+str(number)),os.O_CREAT|os.O_EXCL|os.O_RDWR,0o600)
   os.posix_fallocate(fd,0,64*MIB)
   allocated+=64*MIB
  except OSError as error:
   must(error.errno in (errno.EDQUOT,errno.ENOSPC),'Project block exhaustion returns quota/space denial')
   project_denials+=1
   break
  finally:
   if fd is not None: os.close(fd)
 else: raise AssertionError('Project ceiling was bypassed')
 if project==0: must(0<allocated<=512*MIB,'First project is bounded by 512 MiB')
fd=None
try:
 fd=os.open(BASE/'aggregate'/'additional-allocation',os.O_CREAT|os.O_EXCL|os.O_RDWR,0o600)
 os.posix_fallocate(fd,0,128*MIB)
except OSError as error: must(error.errno==errno.EDQUOT,'Empty project denied by aggregate UID limit')
else: raise AssertionError('Aggregate quota was bypassed')
finally:
 if fd is not None: os.close(fd)
must(allocated<3*1024**3,'Successful allocations remain below aggregate hard ceiling')
print(json.dumps({'checks':checks,'nativePackExpansionDenied':True,'committedRefPreserved':True,
 'projectEscapeDenied':True,'inodeFilesCreated':created,'projectDenials':project_denials,
 'successfulFileAllocationBytes':allocated,'aggregateDenied':True}))
