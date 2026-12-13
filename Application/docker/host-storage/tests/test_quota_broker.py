"""Real signatures, journals and locks; deterministic OS/quota adapter faults.

These tests do not claim that a fake quota adapter exercises the XFS kernel.
"""
import base64
import copy
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
import uuid
from unittest.mock import patch

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('quota_broker',ROOT/'quota_broker.py')
b=importlib.util.module_from_spec(spec); spec.loader.exec_module(b)
KEY=b'a'*64

class Backend:
 def __init__(self): self.events=[]; self.used=1024; self.hard=1024; self.fail=None
 def event(self,name):
  self.events.append(name)
  if self.fail==name: raise OSError('Injected '+name)
 def verify(self,t): self.event('verify')
 def receive_ready(self,t): self.event('ready')
 def usage(self,t): self.event('usage'); return self.used
 def hard_limit(self,t): self.event('readback'); return self.hard
 def limit(self,t,amount): self.event('quota'); self.hard=amount
 def main_ref(self,t): return None
 def boot_id(self): return 'known-boot'
 def durable(self,t): self.event('fsync')
 def launch(self,t,body,lockfd):
  self.event('launch')
  assert Path('/proc/self/fd/'+str(lockfd)).exists()
  self.used=2048
  return {'exitCode':0,'output':base64.b64encode(b'0000').decode()}

class QuotaBrokerTests(unittest.TestCase):
 def setUp(self):
  self.directory=tempfile.TemporaryDirectory(); self.addCleanup(self.directory.cleanup)
  self.backend=Backend(); self.journal=b.Journal(self.directory.name)
  self.broker=b.Broker(KEY,self.journal,self.backend,clock=lambda:100)
  line=('0'*40+' '+'d'*40+' refs/heads/main\0report-status\n').encode()
  self.body=('%04x'%(len(line)+4)).encode()+line+b'0000PACK'
  self.ticket={'v':1,'kind':'receive','operationId':str(uuid.uuid4()),'repositoryId':str(uuid.uuid4()),
   'filesystemUuid':str(uuid.uuid4()),'epoch':str(uuid.uuid4()),'projectId':900041,
   'beforeBytes':1024,'growthBytes':4096,'expiresAt':220,'nonce':'b'*64}
 def signed(self,changes=None): return b.sign({**self.ticket,**(changes or {})},KEY)
 def receipt(self,result):
  e=result['receipt']; raw=base64.b64decode(e['payload'])
  self.assertEqual(e['signature'],b.hmac.new(KEY,raw,b.hashlib.sha256).hexdigest())
  return json.loads(raw)
 def test_valid_reservation_sets_and_verifies_quota_before_one_native_launch(self):
  result=self.broker.receive(self.signed(),self.body)
  self.assertEqual('closed',self.receipt(result)['state']); self.assertTrue(self.receipt(result)['fenced'])
  self.assertEqual(2048,self.receipt(result)['afterBytes'])
  self.assertLess(self.backend.events.index('quota'),self.backend.events.index('launch'))
  self.assertLess(self.backend.events.index('readback'),self.backend.events.index('launch'))
  self.assertEqual(2048,self.backend.hard)
  row=list(self.journal.records())[0]; self.assertEqual('closed',row['phase']); self.assertEqual('known-boot',row['bootId'])
 def test_full_journal_denies_new_admission_before_native_or_quota_side_effects(self):
  first=self.broker.receive(self.signed(),self.body)['receipt']
  self.backend.events.clear()
  for _ in range(999):
   operation=str(uuid.uuid4())
   (Path(self.directory.name)/(operation+'.json')).write_text(json.dumps({'operationId':operation,'repositoryId':str(uuid.uuid4()),'phase':'closed'}))
  with self.assertRaisesRegex(b.Denied,'Journal admission capacity'):
   self.broker.receive(self.signed({'operationId':str(uuid.uuid4())}),self.body)
  self.assertEqual([],self.backend.events)
  self.assertEqual(1000,len(list(self.journal.records())))
  self.assertEqual(first,self.broker.inspect(self.ticket['operationId']))
  self.assertEqual(first,self.broker.reconcile(self.ticket['operationId']))
 def test_oversized_journal_record_is_not_read_as_an_unbounded_root_payload(self):
  operation=str(uuid.uuid4())
  (Path(self.directory.name)/(operation+'.json')).write_bytes(b' '*16385)
  with self.assertRaisesRegex(b.Denied,'Journal record size'):
   self.journal.load(operation)
 def test_concurrent_repositories_cannot_take_the_same_last_journal_slot(self):
  import threading
  barrier=threading.Barrier(2); outcomes=[]
  def receive():
   ticket=self.signed({'repositoryId':str(uuid.uuid4()),'operationId':str(uuid.uuid4())})
   barrier.wait(timeout=3)
   try: outcomes.append(self.receipt(self.broker.receive(ticket,self.body))['state'])
   except b.Denied: outcomes.append('denied')
  with patch.object(b,'MAX_JOURNAL_RECORDS',1):
   threads=[threading.Thread(target=receive) for _ in range(2)]
   for thread in threads: thread.start()
   for thread in threads: thread.join(timeout=5); self.assertFalse(thread.is_alive())
  self.assertCountEqual(['closed','denied'],outcomes)
  self.assertEqual(1,self.backend.events.count('launch'))
 def test_inode_policy_denies_unlimited_excessive_or_overused_projects(self):
  backend=b.XfsBackend({'mount':'/srv/projectforge-git'})
  for used,hard,allowed in [(10,100000,True),(10,32,True),(10,0,False),(10,100001,False),(33,32,False)]:
   with self.subTest(used=used,hard=hard), patch.object(backend,'command',return_value=f'/srv/projectforge-git {used} 0 {hard} 00 0 /srv/projectforge-git'):
    if allowed: backend.verify_inode_limit(self.ticket)
    else:
     with self.assertRaises(b.Denied): backend.verify_inode_limit(self.ticket)
 def test_retained_lock_and_quarantine_deny_receive_without_deleting_bytes(self):
  root=Path(self.directory.name)/'repo'; (root/'refs/heads').mkdir(parents=True); (root/'objects').mkdir()
  backend=b.XfsBackend({'mount':'/srv/projectforge-git'})
  with patch.object(backend,'store',return_value=root):
   backend.receive_ready(self.ticket)
   for artifact in (root/'refs/heads/main.lock',root/'objects/incoming-retained'):
    artifact.write_bytes(b'retained synthetic state')
    with self.assertRaisesRegex(b.Denied,'Retained lock or quarantine'): backend.receive_ready(self.ticket)
    self.assertEqual(b'retained synthetic state',artifact.read_bytes())
    artifact.unlink()
 def test_replay_is_denied_even_by_a_fresh_broker_instance(self):
  envelope=self.signed(); self.broker.receive(envelope,self.body)
  reopened=b.Broker(KEY,b.Journal(self.directory.name),self.backend,clock=lambda:101)
  with self.assertRaises(b.Denied): reopened.receive(envelope,self.body)
  self.assertEqual(1,self.backend.events.count('launch'))
  events=list(self.backend.events); receipt=reopened.inspect(self.ticket['operationId'])
  self.assertEqual('closed',json.loads(base64.b64decode(receipt['payload']))['state'])
  self.assertEqual(events,self.backend.events)
 def test_bad_signatures_and_expired_or_oversized_tickets_have_no_side_effects(self):
  envelopes=[{**self.signed(),'signature':'0'*64},self.signed({'expiresAt':100}),
   self.signed({'expiresAt':221}),self.signed({'kind':'read'}),self.signed({'growthBytes':0}),
   self.signed({'growthBytes':4097}),self.signed({'beforeBytes':512*1024**2}),
   self.signed({'projectId':True}),self.signed({'nonce':'bad'})]
  for envelope in envelopes:
   with self.subTest(envelope=envelope):
    with self.assertRaises(b.Denied): self.broker.receive(envelope,self.body)
  self.assertEqual([],self.backend.events); self.assertEqual([],list(self.journal.records()))
 def test_duplicate_json_fields_are_refused(self):
  raw=b'{"v":1,"v":1}'
  envelope={'payload':base64.b64encode(raw).decode(),'signature':b.hmac.new(KEY,raw,b.hashlib.sha256).hexdigest()}
  with self.assertRaises(b.Denied): self.broker.receive(envelope,self.body)
  self.assertEqual([],self.backend.events)
 def test_baseline_drift_refuses_quota_changes(self):
  self.backend.used=2048
  with self.assertRaises(b.Denied): self.broker.receive(self.signed(),self.body)
  self.assertNotIn('quota',self.backend.events); self.assertEqual([],list(self.journal.records()))
 def test_quota_fault_and_launch_fault_remain_durably_uncertain(self):
  for stage in ['quota','readback','launch','fsync']:
   with self.subTest(stage=stage):
    self.backend=Backend(); self.backend.fail=stage
    with tempfile.TemporaryDirectory() as path:
     broker=b.Broker(KEY,b.Journal(path),self.backend,clock=lambda:100)
     self.assertEqual('uncertain',self.receipt(broker.receive(self.signed(),self.body))['state'])
     row=list(b.Journal(path).records())[0]; self.assertEqual('uncertain',row['phase'])
     with self.assertRaises(b.Denied): broker.receive(self.signed({'operationId':str(uuid.uuid4())}),self.body)
     if stage in ('quota','readback'): self.assertNotIn('launch',self.backend.events)
 def test_quota_readback_mismatch_never_launches(self):
  self.backend.hard_limit=lambda t:1024
  self.assertEqual('uncertain',self.receipt(self.broker.receive(self.signed(),self.body))['state'])
  self.assertNotIn('launch',self.backend.events)
 def test_journal_failure_before_side_effects_prevents_native_start(self):
  with patch.object(self.journal,'save',side_effect=OSError('fsync failed')):
   with self.assertRaises(OSError): self.broker.receive(self.signed(),self.body)
  self.assertNotIn('quota',self.backend.events); self.assertNotIn('launch',self.backend.events)
 def test_closed_record_failure_cannot_return_a_fenced_receipt(self):
  original=self.journal.save
  def save(row):
   if row['phase']=='closed': raise OSError('closing fsync failed')
   original(row)
  with patch.object(self.journal,'save',side_effect=save):
   value=self.receipt(self.broker.receive(self.signed(),self.body))
  self.assertEqual('uncertain',value['state']); self.assertFalse(value['fenced'])
 def test_zero_usage_never_selects_an_unlimited_xfs_limit(self):
  def launch(t,body,fd): self.backend.events.append('launch'); self.backend.used=0; return {'exitCode':0,'output':''}
  self.backend.launch=launch
  self.assertEqual('closed',self.receipt(self.broker.receive(self.signed(),self.body))['state'])
  self.assertEqual(1024,self.backend.hard)
 def test_real_repository_lock_excludes_a_competing_broker(self):
  with self.journal.lock(self.ticket['repositoryId']):
   with self.assertRaises(b.Denied): self.broker.receive(self.signed(),self.body)
  self.assertEqual([],self.backend.events)
 def test_native_output_overflow_stops_only_the_fixed_unit_and_reaps_client(self):
  with self.journal.lock(self.ticket['repositoryId']) as descriptor:
   with patch.object(b.subprocess,'run') as stop:
    with self.assertRaises(b.Denied):
     b.bounded_native([sys.executable,'-c','import os;os.write(1,b"x"*300000)'],b'',descriptor,self.ticket['operationId'])
   self.assertEqual(['/usr/bin/systemctl','stop','rf-git-'+self.ticket['operationId']+'.service'],stop.call_args.args[0])
 def test_launcher_uses_one_repository_namespace_and_no_inherited_environment(self):
  backend=b.XfsBackend({'mount':'/srv/projectforge-git','journal':'/srv/projectforge-git/.broker-journal','hooksPath':'/usr/local/libexec/projectforge-quota-hooks'})
  path=Path('/srv/projectforge-git/repositories')/(self.ticket['repositoryId']+'.git')
  with patch.object(backend,'store',return_value=path),patch.object(b,'bounded_native',return_value={'exitCode':0}) as launch:
   backend.launch(self.ticket,b'0000',7)
  args=launch.call_args.args[0]
  for required in ['SystemCallFilter=~ioctl','NoNewPrivileges=yes','CapabilityBoundingSet=',
                   'ExitType=cgroup','RuntimeMaxSec=30','TemporaryFileSystem='+str(path.parent)+':ro',
                   'BindPaths='+str(path),'ReadWritePaths='+str(path),str(ROOT/'native_worker.py')]:
   self.assertIn(required,args)
  self.assertEqual('-i',args[args.index('/usr/bin/env')+1])
  self.assertEqual('-I',args[args.index(str(ROOT/'native_worker.py'))-3])
  self.assertEqual(7,launch.call_args.args[2])
 def test_child_launch_fence_survives_parent_process_death(self):
  # The same inherited-open-description helper used by the production
  # launcher stays alive while its client is queued, even after broker SIGKILL.
  lock=Path(self.directory.name)/'launch.lock'; ready=Path(self.directory.name)/'ready'; release=Path(self.directory.name)/'release'
  parent_code="""import fcntl,os,subprocess,sys,time
f=open(sys.argv[1],'a');fcntl.flock(f,fcntl.LOCK_EX)
p=subprocess.Popen([sys.executable,sys.argv[4],str(f.fileno()),sys.executable,'-c',\"from pathlib import Path;import sys,time;Path(sys.argv[1]).touch();\\nwhile not Path(sys.argv[2]).exists(): time.sleep(.01)\",sys.argv[2],sys.argv[3]],pass_fds=(f.fileno(),),start_new_session=True)
print(p.pid,flush=True)
time.sleep(30)
"""
  parent=subprocess.Popen([sys.executable,'-c',parent_code,str(lock),str(ready),str(release),str(ROOT/'launch_fence.py')],stdout=subprocess.PIPE,text=True)
  child=None
  try:
   child=int(parent.stdout.readline())
   import time
   deadline=time.monotonic()+5
   while not ready.exists() and time.monotonic()<deadline: time.sleep(.01)
   self.assertTrue(ready.exists()); parent.kill(); parent.wait(timeout=3)
   with lock.open('a') as file:
    with self.assertRaises(BlockingIOError): b.fcntl.flock(file,b.fcntl.LOCK_EX|b.fcntl.LOCK_NB)
   release.touch()
   deadline=time.monotonic()+5
   released=False
   while time.monotonic()<deadline:
    with lock.open('a') as file:
     try: b.fcntl.flock(file,b.fcntl.LOCK_EX|b.fcntl.LOCK_NB); released=True; break
     except BlockingIOError: time.sleep(.01)
   self.assertTrue(released)
  finally:
   release.touch()
   if parent.poll() is None: parent.kill(); parent.wait(timeout=3)
   if parent.stdout: parent.stdout.close()

if __name__=='__main__': unittest.main()
