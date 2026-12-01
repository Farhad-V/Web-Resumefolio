import base64, ctypes, fcntl, hashlib, importlib.util, json, os, shutil, struct, subprocess, sys, time, zlib
from pathlib import Path
# INPUT is supplied only through SSH stdin by the local supervisor.
M=Path('/srv/projectforge-git')
run=INPUT['run']; repo=INPUT['repositoryId']; epoch=INPUT['epoch']; project=INPUT['projectId']
import uuid
assert str(uuid.UUID(run))==run and str(uuid.UUID(repo))==repo and str(uuid.UUID(epoch))==epoch
assert project==900061
base=Path('/run')/('rf-native-broker-'+run)
lease=Path('/run/rf-native-broker-project-900061.lease')
journal=M/('.verification-broker-'+run)
path=M/'repositories'/(repo+'.git')
other=M/'repositories'/('.private-fixture-'+run)

def command(args):
 return subprocess.check_output(args,stderr=subprocess.DEVNULL,text=True,timeout=45).strip()
def quota(allow_absent=False):
 text=command(['/usr/sbin/xfs_quota','-x','-c',f'quota -p -b -v {project}',str(M)])
 if allow_absent and not text: return (0,0)
 rows=[line.split() for line in text.splitlines() if line.startswith('/') and line.split()[-1]==str(M)]
 assert len(rows)==1
 return int(rows[0][1].rstrip('*'))*1024,int(rows[0][3])*1024

action=INPUT['action']
assert command(['/usr/bin/findmnt','-rn','-M',str(M),'-o','UUID'])=='e80ea97a-36a7-4111-894b-f57e97e2eb63'
if action=='setup':
 assert not base.exists() and not journal.exists() and not path.exists()
 assert quota(allow_absent=True)==(0,0), 'Synthetic project is already allocated or limited'
 with lease.open('x') as owned: owned.write(run)
 base.mkdir(mode=0o755); (base/'code').mkdir(mode=0o755); (base/'hooks').mkdir(mode=0o755)
 (base/'private').mkdir(mode=0o700); (base/'empty').mkdir(mode=0o755)
 for name,encoded in INPUT['sources'].items():
  assert name in ('quota_broker.py','launch_fence.py','pre-receive')
  target=base/('hooks' if name=='pre-receive' else 'code')/name
  target.write_bytes(base64.b64decode(encoded)); target.chmod(0o755 if name=='pre-receive' else 0o644)
 journal.mkdir(mode=0o700); path.mkdir(mode=0o700); os.chown(path,10003,10003)
 other.mkdir(mode=0o700); os.chown(other,10003,10003)
 (other/'canary').write_text('Synthetic other repository; must be hidden from native namespace.')
 os.chown(other/'canary',10003,10003)
 command(['/usr/sbin/xfs_quota','-x','-c',f'project -s -p {path} {project}','-c',f'limit -p bsoft=512m bhard=512m {project}',str(M)])
 command(['/usr/bin/setpriv','--reuid=10003','--regid=10003','--clear-groups','--no-new-privs',
  '/usr/bin/env','-i','PATH=/usr/bin:/bin','HOME=/nonexistent','GIT_CONFIG_NOSYSTEM=1','GIT_CONFIG_GLOBAL=/dev/null',
  '/usr/bin/git','init','--bare','--initial-branch=main','--template='+str(base/'empty'),str(path)])
 fd=os.open(path,os.O_DIRECTORY); assert ctypes.CDLL(None,use_errno=True).syncfs(fd)==0; os.close(fd)
 before,_=quota()
 command(['/usr/sbin/xfs_quota','-x','-c',f'limit -p bsoft={max(1024,before)} bhard={max(1024,before)} {project}',str(M)])
 (base/'private'/'identity.json').write_text(json.dumps({'repositoryId':repo,'epoch':epoch,'projectId':project}))
 print(json.dumps({'beforeBytes':before,'filesystemUuid':'e80ea97a-36a7-4111-894b-f57e97e2eb63'}))
elif action in ('execute','execute-crash','inspect'):
 assert lease.read_text()==run
 identity=json.loads((base/'private'/'identity.json').read_text()); assert identity=={'repositoryId':repo,'epoch':epoch,'projectId':project}
 keyfile=base/'private'/'key'
 if action=='inspect': key=keyfile.read_bytes()
 else:
  key=INPUT['key'].encode(); assert len(key)==64
  keyfile.write_bytes(key); keyfile.chmod(0o600)
 spec=importlib.util.spec_from_file_location('fixture_quota_broker',base/'code'/'quota_broker.py')
 b=importlib.util.module_from_spec(spec); spec.loader.exec_module(b)
 config={'enabled':True,'mount':str(M),'journal':str(journal),'keyFile':str(keyfile),'hooksPath':str(base/'hooks'),
  'hookSha256':hashlib.sha256((base/'hooks'/'pre-receive').read_bytes()).hexdigest(),
  'fenceSha256':hashlib.sha256((base/'code'/'launch_fence.py').read_bytes()).hexdigest(),
  'stores':{repo:{'filesystemUuid':'e80ea97a-36a7-4111-894b-f57e97e2eb63','epoch':epoch,'projectId':project}}}
 if action=='inspect':
  operation=(base/'private'/'operation').read_text()
  broker=b.Broker(key,b.Journal(journal),b.XfsBackend(config))
  receipt=broker.inspect(operation)
  value=json.loads(base64.b64decode(receipt['payload'])); assert value['state']=='closed' and value['fenced']
  assert (path/'refs/heads/main').read_text().strip()==(base/'private'/'expected-commit').read_text()
  used,hard=quota(); assert used==value['afterBytes'] and hard==max(1024,used)
  assert subprocess.run(['/usr/bin/systemctl','is-active','--quiet','rf-git-'+operation+'.service']).returncode!=0
  print(json.dumps({'receipt':receipt,'afterBytes':used,'projectHardBytes':hard,'nativeChecks':8,'recoveredAfterBrokerExit':True}))
  sys.exit(0)
 ticket=INPUT['ticket']; payload=json.loads(base64.b64decode(ticket['payload'])); operation=payload['operationId']
 (base/'private'/'operation').write_text(operation)
 # Three real objects and a standard receive command for one synthetic main ref.
 def oid(kind,data): return hashlib.sha1(kind+b' '+str(len(data)).encode()+b'\0'+data).hexdigest()
 blob=b'Native SQL/quota broker fixture\n'; blobid=oid(b'blob',blob)
 tree=b'100644 README\0'+bytes.fromhex(blobid); treeid=oid(b'tree',tree)
 commit=('tree '+treeid+'\nauthor Fixture <fixture@invalid.test> 1700000000 +0000\ncommitter Fixture <fixture@invalid.test> 1700000000 +0000\n\nSynthetic broker admission\n').encode()
 commitid=oid(b'commit',commit)
 (base/'private'/'expected-commit').write_text(commitid)
 raw=bytearray(b'PACK'+struct.pack('>II',2,3))
 for kind,data in [(3,blob),(2,tree),(1,commit)]:
  size=len(data); first=(kind<<4)|(size&15); size>>=4
  raw.append(first|(128 if size else 0))
  while size:
   part=size&127; size>>=7; raw.append(part|(128 if size else 0))
  raw.extend(zlib.compress(data))
 raw.extend(hashlib.sha1(raw).digest())
 line=('0'*40+' '+commitid+' refs/heads/main\0report-status\n').encode()
 body=('%04x'%(len(line)+4)).encode()+line+b'0000'+bytes(raw)
 broker=b.Broker(key,b.Journal(journal),b.XfsBackend(config))
 result=broker.receive(ticket,body)
 receipt=json.loads(base64.b64decode(result['receipt']['payload']))
 if action=='execute-crash' and receipt['state']=='closed': os._exit(73)
 if receipt['state']!='closed':
  print(json.dumps({'stage':'uncertain','receipt':result['receipt'],'native':result['native']})); sys.exit(1)
 native=base64.b64decode(result['native']['output'])
 assert result['native']['exitCode']==0 and b'unpack ok' in native and b'ok refs/heads/main' in native
 # Inspect cannot start Git; replay is rejected by a fresh process facade.
 inspected=b.Broker(key,b.Journal(journal),b.XfsBackend(config)).inspect(operation)
 assert inspected==result['receipt']
 try: b.Broker(key,b.Journal(journal),b.XfsBackend(config)).receive(ticket,body)
 except b.Denied: pass
 else: raise AssertionError('Durable replay fence failed')
 used,hard=quota()
 assert used==receipt['afterBytes'] and hard==max(1024,used)
 print(json.dumps({'receipt':result['receipt'],'afterBytes':used,'projectHardBytes':hard,
  'nativeChecks':8,'replayDenied':True,'gitRefReported':'refs/heads/main'}))
elif action=='cleanup':
 assert lease.read_text()==run
 assert base.is_dir() and not base.is_symlink() and journal.is_dir() and not path.is_symlink()
 identity=json.loads((base/'private'/'identity.json').read_text()); assert identity['repositoryId']==repo
 if (base/'private'/'operation').exists():
  operation=(base/'private'/'operation').read_text(); assert str(uuid.UUID(operation))==operation
  active=subprocess.run(['/usr/bin/systemctl','is-active','--quiet','rf-git-'+operation+'.service']).returncode
  assert active!=0
 lock=journal/(repo+'.lock')
 with lock.open('a') as f: fcntl.flock(f,fcntl.LOCK_EX|fcntl.LOCK_NB)
 assert path.resolve()==path and path.stat().st_dev==M.stat().st_dev
 assert other.is_dir() and not other.is_symlink() and (other/'canary').read_text()=='Synthetic other repository; must be hidden from native namespace.'
 shutil.rmtree(path); shutil.rmtree(other); shutil.rmtree(journal); shutil.rmtree(base)
 command(['/usr/sbin/xfs_quota','-x','-c',f'limit -p bsoft=0 bhard=0 {project}',str(M)])
 command(['/usr/local/libexec/projectforge-verify-storage'])
 lease.unlink()
 print(json.dumps({'cleaned':True}))
else: raise AssertionError('Unknown fixture action')
