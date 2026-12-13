"""Non-destructive accounting of an interrupted native receive, never replay."""
import base64
import importlib.util
import json
from pathlib import Path
import tempfile
import sys
import unittest
import uuid
from unittest.mock import patch

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('recovery_broker',ROOT/'quota_broker.py')
b=importlib.util.module_from_spec(spec); spec.loader.exec_module(b)
sys.path.insert(0,str(ROOT))
import native_gate as gate
import native_worker as worker

class Backend:
 def __init__(self): self.events=[]; self.used=8192; self.hard=20480; self.ref='a'*40; self.fail=None
 def event(self,name):
  self.events.append(name)
  if self.fail==name: raise OSError('Injected '+name)
 def verify(self,row): self.event('verify')
 def boot_id(self): return 'same-boot'
 def quiesce(self,row): self.event('stop')
 def durable(self,row): self.event('sync')
 def usage(self,row): self.event('measure'); return self.used
 def hard_limit(self,row): self.event('readback'); return self.hard
 def limit(self,row,value): self.event('quota'); self.hard=value
 def main_ref(self,row): self.event('ref'); return self.ref
 def launch(self,*args): raise AssertionError('Recovery must never replay Git')

class NativeRecoveryTests(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory(); self.addCleanup(self.tmp.cleanup)
  self.journal=b.Journal(self.tmp.name); self.backend=Backend()
  self.row={'v':1,'kind':'receive','operationId':str(uuid.uuid4()),'repositoryId':str(uuid.uuid4()),
   'filesystemUuid':str(uuid.uuid4()),'epoch':str(uuid.uuid4()),'projectId':900041,
   'beforeBytes':4096,'growthBytes':16384,'expiresAt':220,'nonce':'b'*64,'ticketDigest':'c'*64,
   'bootId':'same-boot','phase':'running','launchFenceVersion':1,'refBefore':'a'*40,'refTarget':'d'*40}
  self.journal.save(self.row)
  self.broker=b.Broker(b'a'*64,self.journal,self.backend,clock=lambda:300)
 def receipt(self):
  return json.loads(base64.b64decode(self.broker.reconcile(self.row['operationId'])['payload']))
 def test_unchanged_ref_and_all_leftover_allocation_are_retained_without_replay(self):
  receipt=self.receipt()
  self.assertEqual('closed',receipt['state']); self.assertTrue(receipt['fenced'])
  self.assertEqual(8192,receipt['afterBytes']); self.assertEqual('unchanged',receipt['recoveryOutcome'])
  self.assertEqual(8192,self.backend.hard)
  saved=list(self.journal.records())[0]; self.assertEqual('closed',saved['phase'])
  self.assertLess(self.backend.events.index('stop'),self.backend.events.index('quota'))
  events=list(self.backend.events)
  self.assertEqual(receipt,self.receipt()); self.assertEqual(events,self.backend.events)
 def test_target_ref_is_observed_and_preserved_after_lost_native_ack(self):
  self.backend.ref='d'*40
  self.assertEqual('target-ref-observed',self.receipt()['recoveryOutcome'])
  self.assertEqual('d'*40,self.backend.ref)
 def test_foreign_ref_denies_settlement_and_keeps_revocation(self):
  self.backend.ref='e'*40
  with self.assertRaises(b.Denied): self.receipt()
  self.assertEqual('reconciling',list(self.journal.records())[0]['phase'])
  self.assertNotIn('quota',self.backend.events)
  self.assertEqual('uncertain',json.loads(base64.b64decode(self.broker.inspect(self.row['operationId'])['payload']))['state'])
 def test_changed_boot_and_legacy_unfenced_launches_are_never_adopted(self):
  for change in ({'bootId':'different-boot'},{'launchFenceVersion':None}):
   with self.subTest(change=change):
    self.journal.save({**self.row,**change})
    with self.assertRaises(b.Denied): self.receipt()
    self.assertEqual([],self.backend.events)
 def test_active_launch_fence_denies_recovery_before_any_side_effect(self):
  with self.journal.lock(self.row['repositoryId']):
   with self.assertRaises(b.Denied): self.receipt()
  self.assertEqual([],self.backend.events)
 def test_revocation_is_durable_before_the_worker_stop(self):
  def stop(row):
   self.assertEqual('reconciling',list(self.journal.records())[0]['phase'])
   raise OSError('Stop unavailable')
  self.backend.quiesce=stop
  with self.assertRaises(OSError): self.receipt()
  self.assertNotIn('quota',self.backend.events)
 def test_failed_fence_sync_or_quota_never_produces_a_closed_receipt(self):
  for failure in ('stop','sync','quota','readback'):
   with self.subTest(failure=failure):
    self.journal.save(self.row); self.backend=Backend(); self.broker.backend=self.backend; self.backend.fail=failure
    with self.assertRaises(OSError): self.receipt()
    self.assertEqual('reconciling',list(self.journal.records())[0]['phase'])
 def test_over_allocation_or_quota_mismatch_retains_the_operation(self):
  self.backend.used=21504
  with self.assertRaises(b.Denied): self.receipt()
  self.assertNotIn('quota',self.backend.events)
  self.backend.used=8192; self.backend.hard_limit=lambda row:20480
  with self.assertRaises(b.Denied): self.receipt()
  self.assertEqual('reconciling',list(self.journal.records())[0]['phase'])
 def test_missing_journal_and_failed_revocation_save_have_no_worker_effect(self):
  with self.assertRaises(b.Denied): self.broker.reconcile(str(uuid.uuid4()))
  with patch.object(self.journal,'save',side_effect=OSError('fsync failure')):
   with self.assertRaises(OSError): self.receipt()
  self.assertEqual([],self.backend.events)
 def test_failed_closed_save_can_be_reconciled_again_without_native_replay(self):
  original=self.journal.save
  def save(row):
   if row['phase']=='closed': raise OSError('Close fsync failed')
   original(row)
  with patch.object(self.journal,'save',side_effect=save):
   with self.assertRaises(OSError): self.receipt()
  self.assertEqual('reconciling',list(self.journal.records())[0]['phase'])
  self.assertEqual('closed',self.receipt()['state'])
 def test_gate_consumes_once_and_denies_revoked_expired_or_changed_boot(self):
  self.row['phase']='launching'; self.journal.save(self.row)
  gate.permit(self.journal,self.row['operationId'],'same-boot',100)
  self.assertEqual('running',self.journal.load(self.row['operationId'])['phase'])
  with self.assertRaises(gate.Denied): gate.permit(self.journal,self.row['operationId'],'same-boot',100)
  for phase,boot,now in [('reconciling','same-boot',100),('closed','same-boot',100),
                         ('launching','different-boot',100),('launching','same-boot',220)]:
   self.journal.save({**self.row,'phase':phase})
   with self.subTest(phase=phase,boot=boot,now=now):
    with self.assertRaises(gate.Denied): gate.permit(self.journal,self.row['operationId'],boot,now)
 def test_revocation_and_start_gate_serialize_on_the_same_real_lock(self):
  import threading
  self.row['phase']='launching'; self.journal.save(self.row)
  entered=threading.Event(); errors=[]
  def delayed():
   entered.set()
   try: gate.permit(self.journal,self.row['operationId'],'same-boot',100)
   except Exception as error: errors.append(type(error).__name__)
  with self.journal.gate_lock(self.row['operationId']):
   worker=threading.Thread(target=delayed); worker.start(); self.assertTrue(entered.wait(2))
   self.journal.save_locked({**self.row,'phase':'reconciling'})
  worker.join(timeout=3); self.assertFalse(worker.is_alive()); self.assertEqual(['Denied'],errors)
 def test_ref_parser_denies_multi_ref_delete_and_unbounded_commands(self):
  line=('a'*40+' '+'d'*40+' refs/heads/main\0report-status\n').encode()
  command=('%04x'%(len(line)+4)).encode()+line
  self.assertEqual(('a'*40,'d'*40),b.receive_ref(command+b'0000PACK'))
  for value in (b'0000',command+command+b'0000PACK',command.replace(b'd'*40,b'0'*40)+b'0000',
                command.replace(b'refs/heads/main',b'refs/heads/evil')+b'0000'):
   with self.subTest(value=value):
    with self.assertRaises(b.Denied): b.receive_ref(value)
 def test_root_ref_observation_reads_loose_or_packed_without_executing_git(self):
  directory=Path(self.tmp.name)/'repo'; (directory/'refs/heads').mkdir(parents=True)
  backend=b.XfsBackend({'mount':'/srv/projectforge-git'})
  with patch.object(backend,'store',return_value=directory):
   self.assertIsNone(backend.main_ref(self.row))
   (directory/'packed-refs').write_text('# pack-refs with: peeled\n'+'a'*40+' refs/heads/main\n')
   self.assertEqual('a'*40,backend.main_ref(self.row))
   (directory/'refs/heads/main').write_text('d'*40+'\n')
   self.assertEqual('d'*40,backend.main_ref(self.row))
   (directory/'refs/heads/main').write_text('ref: refs/heads/evil\n')
   with self.assertRaises(b.Denied): backend.main_ref(self.row)
 def test_unit_stop_requires_no_job_pids_or_populated_cgroup(self):
  import types
  backend=b.XfsBackend({'mount':'/srv/projectforge-git'})
  good='LoadState=loaded\nActiveState=inactive\nSubState=dead\nMainPID=0\nControlPID=0\nControlGroup=\nJob=0\n'
  def observed(text,stop=0):
   return patch.object(b.subprocess,'run',side_effect=[types.SimpleNamespace(returncode=stop),types.SimpleNamespace(returncode=0,stdout=text)])
  with observed(good): backend.quiesce(self.row)
  for field,value in [('ActiveState','active'),('MainPID','123'),('ControlPID','123'),('Job','99'),('LoadState','masked')]:
   altered=good.replace(next(line for line in good.splitlines() if line.startswith(field+'=')),field+'='+value)
   with self.subTest(field=field),observed(altered):
    with self.assertRaises(b.Denied): backend.quiesce(self.row)
  with observed(good,1):
   with self.assertRaises(b.Denied): backend.quiesce(self.row)
  with observed(good.replace('LoadState=loaded','LoadState=not-found'),5): backend.quiesce(self.row)
 def test_native_wrapper_denies_an_unexecutable_hook_before_any_git_or_probe(self):
  import stat,types
  directory=Path(self.tmp.name)/'namespace/repo'; directory.mkdir(parents=True)
  hook=Path(self.tmp.name)/'hooks'; hook.mkdir(); (hook/'pre-receive').touch()
  status='CapEff:\t0000000000000000\nNoNewPrivs:\t1\nSeccomp:\t2\n'
  with patch.object(worker.os,'geteuid',return_value=10003),patch.object(Path,'read_text',return_value=status), patch.object(worker,'verify_peer_policy'), \
       patch.object(Path,'cwd',return_value=directory),patch.object(Path,'lstat',return_value=types.SimpleNamespace(st_mode=stat.S_IFREG|0o755,st_uid=0)), \
       patch.object(worker.os,'access',return_value=False),patch.object(worker.os,'open') as opened:
   with self.assertRaisesRegex(ValueError,'cannot execute'): worker.verify(str(hook),str(directory))
   opened.assert_not_called()
 def test_native_wrapper_keeps_ref_policy_and_no_automatic_gc_in_fixed_command(self):
  args=worker.command('/trusted/hooks','/trusted/repository')
  self.assertEqual('/usr/bin/git',args[0]); self.assertEqual('/trusted/repository',args[-1])
  for required in ('core.hooksPath=/trusted/hooks','core.fsmonitor=false','gc.auto=0',
                   'receive.denyDeletes=true','receive.denyNonFastForwards=true','receive-pack','--stateless-rpc'):
   self.assertIn(required,args)

if __name__=='__main__': unittest.main()
