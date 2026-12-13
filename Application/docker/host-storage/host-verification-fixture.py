import base64, ctypes, fcntl, hashlib, importlib.util, json, os, shutil, struct, subprocess, sys, time, zlib
from pathlib import Path
# INPUT is supplied only through SSH stdin by the local supervisor.
M=Path('/srv/projectforge-git')
run=INPUT['run']; repo=INPUT['repositoryId']; epoch=INPUT['epoch']; project=INPUT['projectId']
import uuid
assert str(uuid.UUID(run))==run and str(uuid.UUID(repo))==repo and str(uuid.UUID(epoch))==epoch
assert project==900061
base=Path('/run')/('rf-native-broker-'+run)
hooks=Path('/usr/local/libexec')/('.rf-native-broker-'+run)
lease=Path('/run/rf-native-broker-project-900061.lease')
journal=M/('.verification-broker-'+run)
path=M/'repositories'/(repo+'.git')
other=M/'repositories'/('.private-fixture-'+run)
scenario=INPUT.get('recoveryScenario','none')
assert scenario in ('none','pre-ref','post-ref','hook-denied')
if scenario=='hook-denied': hooks=base/'hooks'
def oid(kind,data): return hashlib.sha1(kind+b' '+str(len(data)).encode()+b'\0'+data).hexdigest()
http_fixture=INPUT.get('httpFixture',False)
assert type(http_fixture) is bool and (not http_fixture or scenario=='none')
blob=b'I38 synthetic native Git fixture\n' if http_fixture else b'Native SQL/quota broker fixture\n'; blobid=oid(b'blob',blob)
tree=(b'100644 README.txt\0' if http_fixture else b'100644 README\0')+bytes.fromhex(blobid); treeid=oid(b'tree',tree)
identity=('author Fixture <fixture@invalid.test> 1700000000 +0000\ncommitter Fixture <fixture@invalid.test> 1700000000 +0000\n\n')
seed=('tree '+treeid+'\n'+identity+'Retained baseline\n').encode(); seedid=oid(b'commit',seed)
commit=('tree '+treeid+'\nparent '+seedid+'\n'+identity+'Synthetic broker admission\n').encode(); commitid=oid(b'commit',commit)

def command(args):
 return subprocess.check_output(args,stderr=subprocess.DEVNULL,text=True,timeout=45).strip()
def quota(allow_absent=False,project_id=project):
 text=command(['/usr/sbin/xfs_quota','-x','-c',f'quota -p -b -v {project_id}',str(M)])
 if allow_absent and not text: return (0,0)
 rows=[line.split() for line in text.splitlines() if line.startswith('/') and line.split()[-1]==str(M)]
 assert len(rows)==1
 return int(rows[0][1].rstrip('*'))*1024,int(rows[0][3])*1024

action=INPUT['action']
assert command(['/usr/bin/findmnt','-rn','-M',str(M),'-o','UUID'])=='e80ea97a-36a7-4111-894b-f57e97e2eb63'
if action=='setup':
 assert not base.exists() and not journal.exists() and not path.exists() and not hooks.exists()
 assert quota(allow_absent=True)==(0,0), 'Synthetic project is already allocated or limited'
 assert 'projectforge-native-peer-isolation ' not in Path('/sys/kernel/security/apparmor/profiles').read_text(), 'Peer policy already loaded; do not replace it'
 with lease.open('x') as owned: owned.write(run)
 base.mkdir(mode=0o755); (base/'code').mkdir(mode=0o755); hooks.mkdir(mode=0o755)
 (base/'private').mkdir(mode=0o700); (base/'empty').mkdir(mode=0o755)
 for name,encoded in INPUT['sources'].items():
  assert name in ('quota_broker.py','launch_fence.py','native_gate.py','native_worker.py','recovery_audit.py','pre-receive','pre-receive.py','projectforge-native.apparmor')
  target=(hooks if name.startswith('pre-receive') else base/'code')/name
  target.write_bytes(base64.b64decode(encoded)); target.chmod(0o755 if name=='pre-receive' else 0o644)
 command(['/usr/sbin/apparmor_parser','-a',str(base/'code'/'projectforge-native.apparmor')])
 if scenario=='pre-ref':
  # Test-only barrier follows all actual policy checks. Production hook unchanged.
  with (hooks/'pre-receive.py').open('a') as hook:
   hook.write("\nimport time\n(repo/'.fixture-hook-ready').touch()\ntime.sleep(120)\n")
 journal.mkdir(mode=0o700); path.mkdir(mode=0o700); os.chown(path,10003,10003)
 other.mkdir(mode=0o700); os.chown(other,10003,10003)
 (other/'canary').write_text('Synthetic other repository; must be hidden from native namespace.')
 os.chown(other/'canary',10003,10003)
 command(['/usr/sbin/xfs_quota','-x','-c',f'project -s -p {path} {project}','-c',f'limit -p bsoft=512m bhard=512m isoft=100000 ihard=100000 {project}',str(M)])
 command(['/usr/bin/setpriv','--reuid=10003','--regid=10003','--clear-groups','--no-new-privs',
  '/usr/bin/env','-i','PATH=/usr/bin:/bin','HOME=/nonexistent','GIT_CONFIG_NOSYSTEM=1','GIT_CONFIG_GLOBAL=/dev/null',
  '/usr/bin/git','init','--bare','--initial-branch=main','--template='+str(base/'empty'),str(path)])
 # Fixed trusted seed data, not a client pack interpreted by root.
 for kind,data in [(b'blob',blob),(b'tree',tree),(b'commit',seed)]:
  value=oid(kind,data); location=path/'objects'/value[:2]/value[2:]
  location.parent.mkdir(exist_ok=True)
  location.write_bytes(zlib.compress(kind+b' '+str(len(data)).encode()+b'\0'+data))
 (path/'refs/heads/main').write_text(seedid+'\n')
 # An untrusted empty module would shadow pathlib and break the trusted helpers
 # if their -c loaders did not exclude the repository from Python import paths.
 (path/'pathlib.py').touch()
 if scenario=='pre-ref': (path/'.fixture-interrupt-before').touch()
 for item in path.rglob('*'): os.chown(item,10003,10003)
 fd=os.open(path,os.O_DIRECTORY); assert ctypes.CDLL(None,use_errno=True).syncfs(fd)==0; os.close(fd)
 before,_=quota()
 command(['/usr/sbin/xfs_quota','-x','-c',f'limit -p bsoft={max(1024,before)} bhard={max(1024,before)} {project}',str(M)])
 (base/'private'/'identity.json').write_text(json.dumps({'repositoryId':repo,'epoch':epoch,'projectId':project}))
 print(json.dumps({'beforeBytes':before,'filesystemUuid':'e80ea97a-36a7-4111-894b-f57e97e2eb63','scenario':scenario}))
elif action in ('execute','execute-crash','inspect','execute-pre-ref','execute-post-ref','execute-hook-denied','pending','reconcile','backup-rehearsal'):
 assert lease.read_text()==run
 identity=json.loads((base/'private'/'identity.json').read_text()); assert identity=={'repositoryId':repo,'epoch':epoch,'projectId':project}
 keyfile=base/'private'/'key'
 if action in ('inspect','pending','reconcile','backup-rehearsal'): key=keyfile.read_bytes()
 else:
  key=INPUT['key'].encode(); assert len(key)==64
  keyfile.write_bytes(key); keyfile.chmod(0o600)
 spec=importlib.util.spec_from_file_location('fixture_quota_broker',base/'code'/'quota_broker.py')
 b=importlib.util.module_from_spec(spec); spec.loader.exec_module(b)
 config={'enabled':True,'mount':str(M),'journal':str(journal),'keyFile':str(keyfile),'hooksPath':str(hooks),
  'hookSha256':hashlib.sha256((hooks/'pre-receive').read_bytes()).hexdigest(),
  'hookProgramSha256':hashlib.sha256((hooks/'pre-receive.py').read_bytes()).hexdigest(),
  'fenceSha256':hashlib.sha256((base/'code'/'launch_fence.py').read_bytes()).hexdigest(),
  'gateSha256':hashlib.sha256((base/'code'/'native_gate.py').read_bytes()).hexdigest(),
  'workerSha256':hashlib.sha256((base/'code'/'native_worker.py').read_bytes()).hexdigest(),
  'stores':{repo:{'filesystemUuid':'e80ea97a-36a7-4111-894b-f57e97e2eb63','epoch':epoch,'projectId':project}}}
 if action=='backup-rehearsal':
  assert scenario=='post-ref' and INPUT['inventory']==INPUT['backupInventory']
  operation=(base/'private'/'operation').read_text()
  broker=b.Broker(key,b.Journal(journal),b.XfsBackend(config)); row=broker.journal.load(operation)
  directory=M/('.verification-backup-'+run); restored=M/'repositories'/('.restore-fixture-'+run)
  assert not directory.exists() and not restored.exists() and quota(allow_absent=True,project_id=900062)==(0,0)
  directory.mkdir(mode=0o700)
  # This is a fixed, tiny, attributed test restore. It is not a production
  # restore command, archive extractor, backup destination or retention policy.
  try:
   audit_spec=importlib.util.spec_from_file_location('fixture_recovery_audit',base/'code'/'recovery_audit.py')
   audit=importlib.util.module_from_spec(audit_spec); audit_spec.loader.exec_module(audit)
   with broker.journal.lock(repo):
    broker.backend.quiesce(row); broker.backend.verify(row); broker.backend.durable(row)
    observed={**config['stores'][repo],'bootId':broker.backend.boot_id(),'allocatedBytes':quota()[0]}
    point=audit.capture(INPUT['inventory'],path,journal,observed,INPUT['revision'])
    assert point['captureFindings']==[] and point['pendingOperations']==1
    assert sum(value.get('size',0) for value in point['files'].values())<=1048576
    original=audit.audit(point,INPUT['inventory'],path,journal,observed)
    assert original['consistencyMatched'] and not original['admissionReady']
    shutil.copytree(path,directory/'repository',copy_function=shutil.copyfile)
    shutil.copytree(journal,directory/'journal')
    for name,value in [('manifest',point),('inventory',INPUT['inventory']),('observed',observed)]:
     target=directory/(name+'.json'); target.write_bytes(audit.canonical(value)); target.chmod(0o600)
    manifest_sha=hashlib.sha256((directory/'manifest.json').read_bytes()).hexdigest()
    restored.mkdir(mode=0o700)
    command(['/usr/sbin/xfs_quota','-x','-c',f'project -s -p {restored} 900062','-c','limit -p bsoft=1m bhard=1m 900062',str(M)])
    shutil.copytree(directory/'repository',restored,dirs_exist_ok=True,copy_function=shutil.copyfile)
    for relative,metadata in point['files'].items():
     target=restored/relative
     assert target.resolve().is_relative_to(restored) and not target.is_symlink()
     os.chown(target,metadata['uid'],metadata['gid']); os.chmod(target,metadata['mode'])
    broker.backend.project_tree(restored,900062)
    fd=os.open(restored,os.O_DIRECTORY); assert ctypes.CDLL(None,use_errno=True).syncfs(fd)==0; os.close(fd)
    current={**observed,'epoch':str(uuid.uuid4()),'projectId':900062,'allocatedBytes':quota(project_id=900062)[0]}
    (directory/'restored-observed.json').write_bytes(audit.canonical(current))
    def cli(observation,pin=manifest_sha):
     args=['/usr/bin/python3','-I',str(base/'code'/'recovery_audit.py'),'audit','--inventory',str(directory/'inventory.json'),
      '--store',str(restored),'--journal',str(directory/'journal'),'--observed',str(observation),
      '--manifest',str(directory/'manifest.json'),'--expected-sha256',pin]
     result=subprocess.run(args,capture_output=True,text=True,timeout=30)
     return result.returncode,(json.loads(result.stdout) if result.stdout else None)
    status,result=cli(directory/'restored-observed.json')
    assert status==2 and result['storedContentMatched'] and result['sqlSnapshotMatched'] and result['journalSnapshotMatched']
    assert 'observed_store_identity_mismatch' in result['findings'] and not result['admissionReady']
    # Actual Git integrity/usability runs unprivileged in a read-only namespace.
    args=['/usr/bin/systemd-run','--quiet','--wait','--pipe','--unit=rf-restore-verify-'+run,'--service-type=exec','--uid=10003','--gid=10003']
    for prop in ['NoNewPrivileges=yes','CapabilityBoundingSet=','SystemCallFilter=~ioctl','SystemCallErrorNumber=EPERM',
     'ProtectSystem=strict','ProtectHome=yes','PrivateDevices=yes','RestrictAddressFamilies=AF_UNIX',
     'MemoryMax=268435456','TasksMax=32','RuntimeMaxSec=30','TimeoutStopSec=5','ExitType=cgroup','KillMode=control-group',
     'TemporaryFileSystem='+str(restored.parent)+':ro','BindReadOnlyPaths='+str(restored),'WorkingDirectory='+str(restored),
     'InaccessiblePaths=/tmp /var/tmp /dev/shm /var/www /var/lib/mysql /etc/ssl/private -/run/secrets']:
     args.extend(['-p',prop])
    args.extend(['/usr/bin/env','-i','PATH=/usr/bin:/bin','HOME='+str(restored),'GIT_CONFIG_NOSYSTEM=1',
     'GIT_CONFIG_GLOBAL=/dev/null','GIT_OPTIONAL_LOCKS=0','/usr/bin/git','-c','core.hooksPath=/dev/null',
     '-c','core.fsmonitor=false','-c','gc.auto=0','fsck','--full','--no-reflogs'])
    command(args)
    assert audit.tree(restored)==point['files'] and (restored/'refs/heads/main').read_text().strip()==commitid
    missing=directory/'journal'/(operation+'.json'); saved=missing.read_bytes(); missing.unlink()
    _,negative=cli(directory/'restored-observed.json'); assert 'missing_operation_journal' in negative['findings']
    missing.write_bytes(saved)
    trap=restored/'pathlib.py'; trap.write_bytes(b'corrupted fixture')
    _,negative=cli(directory/'restored-observed.json'); assert 'stored_content_mismatch' in negative['findings']
    trap.write_bytes(b'')
    changed_boot={**observed,'bootId':'simulated-other-boot'}
    (directory/'other-boot.json').write_bytes(audit.canonical(changed_boot))
    _,negative=cli(directory/'other-boot.json'); assert 'boot_changed' in negative['findings']
    status,negative=cli(directory/'restored-observed.json','0'*64); assert status==1 and negative is None
    assert audit.tree(path)==point['files'] and broker.journal.load(operation)==row
    assert audit.tree(restored)==point['files']
    proof={'backupRehearsalPassed':True,'sourceUnchanged':True,'restoredGitFsckPassed':True,'epochMismatchDenied':True,
     'lostJournalDenied':True,'wrongPinDenied':True,'changedBootSimulatedOnly':True,'admissionReady':False,
     'sourceAllocatedBytes':observed['allocatedBytes'],'restoredAllocatedBytes':current['allocatedBytes']}
   print(json.dumps(proof))
  finally:
   assert directory.is_dir() and not directory.is_symlink() and directory.parent==M
   if restored.exists():
    assert not restored.is_symlink() and restored.parent==M/'repositories' and restored.stat().st_dev==M.stat().st_dev
    assert subprocess.run(['/usr/bin/systemctl','is-active','--quiet','rf-restore-verify-'+run+'.service']).returncode!=0
    shutil.rmtree(restored)
   shutil.rmtree(directory)
   command(['/usr/sbin/xfs_quota','-x','-c','limit -p bsoft=0 bhard=0 900062',str(M)])
   command(['/usr/local/libexec/projectforge-verify-storage'])
  sys.exit(0)
 if action in ('inspect','pending','reconcile'):
  operation=(base/'private'/'operation').read_text()
  broker=b.Broker(key,b.Journal(journal),b.XfsBackend(config))
  if action=='pending':
   receipt=broker.inspect(operation)
   assert json.loads(base64.b64decode(receipt['payload']))['state']=='uncertain'
   assert b.XfsBackend(config).main_ref({'repositoryId':repo,**config['stores'][repo]})==commitid
   print(json.dumps({'receipt':receipt,'interrupted':True})); sys.exit(0)
  if action=='reconcile':
   retained=INPUT.get('retainedArtifacts',False)
   assert type(retained) is bool and (not retained or scenario=='pre-ref')
   if retained:
    broker.backend.quiesce(broker.journal.load(operation))
    artifact=path/'refs/heads/main.lock'; assert not artifact.exists()
    artifact.write_bytes(b'Retained synthetic lock; no automatic deletion\n'); os.chown(artifact,10003,10003)
    quarantine=path/'objects'/('incoming-retained-'+run); assert not quarantine.exists()
    quarantine.mkdir(); os.chown(quarantine,10003,10003)
    artifact=quarantine/'payload'; artifact.write_bytes(b'Retained synthetic quarantine\n'); os.chown(artifact,10003,10003)
   def snapshot(): return {str(p.relative_to(path)):hashlib.sha256(p.read_bytes()).hexdigest() for p in path.rglob('*') if p.is_file()}
   before_snapshot=snapshot()
   receipt=broker.reconcile(operation); value=json.loads(base64.b64decode(receipt['payload']))
   assert value['state']=='closed' and value['fenced']
   expected='unchanged' if scenario in ('pre-ref','hook-denied') else 'target-ref-observed'
   assert value['recoveryOutcome']==expected and value['refBefore']==seedid
   assert value['refAfter']==(seedid if scenario in ('pre-ref','hook-denied') else commitid)
   assert snapshot()==before_snapshot, 'Recovery modified retained refs or payloads'
   if retained:
    try: broker.backend.receive_ready(broker.journal.load(operation))
    except b.Denied as error: assert 'Retained lock or quarantine' in str(error)
    else: raise AssertionError('Retained state allowed another writer')
   # Exercise a late queued unit through the actual ExecCondition, deliberately
   # bypassing Broker.receive in this root-owned test only. Its permit is revoked.
   original=b.bounded_native
   def delayed(args,body,fd,op):
    args=[('--unit=rf-git-delayed-'+op) if arg=='--unit=rf-git-'+op else arg for arg in args]
    return original(args,body,fd,'delayed-'+op)
   row=broker.journal.load(operation)
   captured=bytearray(); original_read=os.read
   def observe(fd,size):
    chunk=original_read(fd,size); captured.extend(chunk)
    assert len(captured)<=262144
    return chunk
   with broker.journal.lock(repo) as fd:
    b.bounded_native=delayed; os.read=observe
    try: denied=b.XfsBackend(config).launch(row,(base/'private'/'request').read_bytes(),fd)
    finally: b.bounded_native=original; os.read=original_read
   assert denied['exitCode']==1 and denied['output']=='' and b'Native start permit denied.' in captured, 'Late start was not denied by its root gate'
   assert snapshot()==before_snapshot
   assert broker.reconcile(operation)==receipt
   used,hard=quota(); assert used==value['afterBytes'] and hard==max(1024,used)
   print(json.dumps({'receipt':receipt,'afterBytes':used,'nativeChecks':12,'recoveryOutcome':expected,'lateStartDenied':True,'retainedArtifactsDenied':retained})); sys.exit(0)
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
 (base/'private'/'expected-commit').write_text(commitid)
 raw=bytearray(b'PACK'+struct.pack('>II',2,3))
 for kind,data in [(3,blob),(2,tree),(1,commit)]:
  size=len(data); first=(kind<<4)|(size&15); size>>=4
  raw.append(first|(128 if size else 0))
  while size:
   part=size&127; size>>=7; raw.append(part|(128 if size else 0))
  raw.extend(zlib.compress(data))
 raw.extend(hashlib.sha1(raw).digest())
 line=(seedid+' '+commitid+' refs/heads/main\0report-status\n').encode()
 body=('%04x'%(len(line)+4)).encode()+line+b'0000'+bytes(raw)
 broker=b.Broker(key,b.Journal(journal),b.XfsBackend(config))
 (base/'private'/'request').write_bytes(body)
 if action=='execute-hook-denied':
  assert not os.access(hooks/'pre-receive',os.X_OK), 'Expected noexec fixture hook'
  before_snapshot={str(p.relative_to(path)):hashlib.sha256(p.read_bytes()).hexdigest() for p in path.rglob('*') if p.is_file()}
  result=broker.receive(ticket,body)
  assert result['native']['exitCode']==1 and result['native']['output']==''
  assert json.loads(base64.b64decode(result['receipt']['payload']))['state']=='uncertain'
  assert {str(p.relative_to(path)):hashlib.sha256(p.read_bytes()).hexdigest() for p in path.rglob('*') if p.is_file()}==before_snapshot
  print(json.dumps({'receipt':result['receipt'],'hookDeniedBeforeGit':True})); sys.exit(0)
 if action=='execute-post-ref':
  original=broker.backend.launch
  def lose_ack(ticket,body,fd):
   result=original(ticket,body,fd)
   assert result['exitCode']==0 and b'ok refs/heads/main' in base64.b64decode(result['output'])
   os._exit(74)  # Actual receive exited; no sync/measure/close receipt yet.
  broker.backend.launch=lose_ack
 if action=='execute-pre-ref':
  assert scenario=='pre-ref', 'Wrong fixture scenario: '+scenario
  import signal
  child=os.fork()
  if child==0:
   unexpected=broker.receive(ticket,body)
   (base/'private'/'unexpected-result').write_text(json.dumps(unexpected['native']))
   os._exit(1)
  try:
   deadline=time.monotonic()+10
   while not (path/'.fixture-hook-ready').exists() and time.monotonic()<deadline: time.sleep(.02)
   if not (path/'.fixture-hook-ready').exists():
    resultfile=base/'private'/'unexpected-result'
    if resultfile.exists(): print('Fixture native result: '+resultfile.read_text()[:2000],file=sys.stderr)
    raise AssertionError('Native pre-ref barrier absent')
   os.kill(child,signal.SIGKILL); os.waitpid(child,0); child=None
   try: broker.reconcile(operation)
   except b.Denied: pass
   else: raise AssertionError('Live launch fence did not block recovery')
   assert (path/'refs/heads/main').read_text().strip()==seedid
  finally:
   if child is not None: os.kill(child,signal.SIGKILL); os.waitpid(child,0)
   subprocess.run(['/usr/bin/systemctl','stop','rf-git-'+operation+'.service'],check=False,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=15)
  deadline=time.monotonic()+5
  while True:
   try:
    with broker.journal.lock(repo): pass
    break
   except b.Denied:
    assert time.monotonic()<deadline; time.sleep(.02)
  print(json.dumps({'receipt':broker.inspect(operation),'interrupted':True,'liveRecoveryDenied':True})); sys.exit(0)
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
  assert subprocess.run(['/usr/bin/systemctl','is-active','--quiet','rf-git-delayed-'+operation+'.service']).returncode!=0
 lock=journal/(repo+'.lock')
 with lock.open('a') as f: fcntl.flock(f,fcntl.LOCK_EX|fcntl.LOCK_NB)
 assert path.resolve()==path and path.stat().st_dev==M.stat().st_dev
 assert other.is_dir() and not other.is_symlink() and (other/'canary').read_text()=='Synthetic other repository; must be hidden from native namespace.'
 assert hooks.is_dir() and not hooks.is_symlink() and (hooks.parent==Path('/usr/local/libexec') or hooks==base/'hooks') and hooks.stat().st_uid==0
 command(['/usr/sbin/apparmor_parser','-R',str(base/'code'/'projectforge-native.apparmor')])
 shutil.rmtree(path); shutil.rmtree(other); shutil.rmtree(journal)
 if hooks.parent==Path('/usr/local/libexec'): shutil.rmtree(hooks)
 shutil.rmtree(base)
 command(['/usr/sbin/xfs_quota','-x','-c',f'limit -p bsoft=0 bhard=0 isoft=0 ihard=0 {project}',str(M)])
 command(['/usr/local/libexec/projectforge-verify-storage'])
 lease.unlink()
 print(json.dumps({'cleaned':True}))
else: raise AssertionError('Unknown fixture action')
