"""Actual copied trees, metadata and CLI pin checks; no admission/restore writes."""
import copy
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest
import uuid
from unittest.mock import patch

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('recovery_audit',ROOT/'recovery_audit.py')
a=importlib.util.module_from_spec(spec); spec.loader.exec_module(a)

class RecoveryAuditTests(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory(); self.addCleanup(self.tmp.cleanup); self.base=Path(self.tmp.name)
  self.store=self.base/'source'; self.store.mkdir(); (self.store/'refs/heads').mkdir(parents=True)
  (self.store/'refs/heads/main').write_text('d'*40+'\n'); (self.store/'empty').mkdir()
  self.journal=self.base/'journal'; self.journal.mkdir()
  self.op=str(uuid.uuid4()); self.repo=str(uuid.uuid4())
  self.observed={'filesystemUuid':str(uuid.uuid4()),'epoch':str(uuid.uuid4()),'projectId':900041,'bootId':'original-boot','allocatedBytes':8192}
  self.inventory={'v':1,'kind':'forge-recovery-inventory','repositoryId':self.repo,'accountPresent':True,
   'measurementKind':'allocated','usedBytes':4096,'reservedBytes':8192,'admissionEnabled':False,
   'store':{k:v for k,v in self.observed.items() if k!='bootId'},'operations':[{
    'operationId':self.op,'state':'uncertain','version':2,'beforeBytes':4096,'reservedBytes':8192,
    'afterBytes':None,'ticketDigest':'a'*64,**{k:v for k,v in self.observed.items() if k!='bootId'}}]}
  self.row={'operationId':self.op,'repositoryId':self.repo,'ticketDigest':'a'*64,'phase':'running',
   'launchFenceVersion':1,'beforeBytes':4096,'growthBytes':8192,'nonce':'must-not-be-exported',**self.observed}
  self.file=self.journal/(self.op+'.json'); self.file.write_text(json.dumps(self.row))
  self.point=a.capture(self.inventory,self.store,self.journal,self.observed,'b'*40)
 def audit(self,**changes):
  return a.audit(self.point,changes.get('inventory',self.inventory),changes.get('store',self.store),
                 changes.get('journal',self.journal),changes.get('observed',self.observed))
 def test_consistent_point_and_real_tree_copy_never_authorize_admission(self):
  dest=self.base/'restored'; shutil.copytree(self.store,dest)
  before=a.tree(self.store); result=self.audit(store=dest)
  self.assertTrue(result['consistencyMatched']); self.assertEqual(1,result['pendingOperations'])
  self.assertFalse(result['admissionReady']); self.assertFalse(result['actionsApplied']); self.assertTrue(result['requiresIndependentReview'])
  self.assertEqual(before,a.tree(self.store)); self.assertNotIn('nonce',self.point['journals'][self.op])
 def test_missing_journal_and_changed_epoch_or_boot_are_explicit_mismatches(self):
  self.file.unlink()
  result=self.audit(); self.assertIn('missing_operation_journal',result['findings']); self.assertFalse(result['consistencyMatched'])
  self.file.write_text(json.dumps(self.row))
  for field,value in [('epoch',str(uuid.uuid4())),('bootId','new-boot'),('projectId',900042)]:
   with self.subTest(field=field):
    result=self.audit(observed={**self.observed,field:value})
    self.assertFalse(result['consistencyMatched']); self.assertTrue(result['storedContentMatched']); self.assertFalse(result['admissionReady'])
 def test_sql_version_digest_and_reservation_drift_are_detected(self):
  changed=copy.deepcopy(self.inventory); changed['operations'][0]['version']=3
  self.assertIn('sql_snapshot_mismatch',self.audit(inventory=changed)['findings'])
  changed=copy.deepcopy(self.inventory); changed['operations'][0]['ticketDigest']='e'*64
  self.assertIn('ticket_digest_mismatch',self.audit(inventory=changed)['findings'])
  changed=copy.deepcopy(self.inventory); changed['reservedBytes']=0
  self.assertIn('reservation_total_mismatch',self.audit(inventory=changed)['findings'])
  self.assertIn('allocated_bytes_not_covered',self.audit(observed={**self.observed,'allocatedBytes':16384})['findings'])
 def test_missing_binding_or_orphan_journal_cannot_look_consistent(self):
  changed=copy.deepcopy(self.inventory); changed['operations'][0]['ticketDigest']=None
  self.assertIn('native_binding_missing',self.audit(inventory=changed)['findings'])
  other=str(uuid.uuid4()); (self.journal/(other+'.json')).write_text(json.dumps({**self.row,'operationId':other}))
  self.assertIn('orphan_operation_journal',self.audit()['findings'])
 def test_changed_bytes_modes_or_missing_empty_directories_are_detected(self):
  (self.store/'empty').rmdir(); self.assertIn('stored_content_mismatch',self.audit()['findings'])
  (self.store/'empty').mkdir(); (self.store/'refs/heads/main').chmod(0o600)
  self.assertIn('stored_content_mismatch',self.audit()['findings'])
  (self.store/'refs/heads/main').write_text('e'*40+'\n'); self.assertFalse(self.audit()['storedContentMatched'])
 def test_symlinks_hardlinks_fifos_and_byte_budget_are_denied(self):
  link=self.store/'unsafe'; link.symlink_to(self.file)
  with self.assertRaises(a.Denied): self.audit()
  link.unlink(); os.link(self.store/'refs/heads/main',link)
  with self.assertRaises(a.Denied): self.audit()
  link.unlink(); os.mkfifo(link)
  with self.assertRaises(a.Denied): self.audit()
  link.unlink()
  with patch.object(a,'MAX_BYTES',1):
   with self.assertRaises(a.Denied): self.audit()
 def test_admission_enabled_or_settled_without_closed_journal_is_flagged(self):
  changed=copy.deepcopy(self.inventory); changed['admissionEnabled']=True
  self.assertIn('admission_not_paused',self.audit(inventory=changed)['findings'])
  changed=copy.deepcopy(self.inventory); changed['operations'][0].update(state='settled',afterBytes=4096); changed['reservedBytes']=0
  self.assertIn('settlement_journal_mismatch',self.audit(inventory=changed)['findings'])
 def test_cli_requires_an_externally_pinned_manifest_and_never_mutates_sources(self):
  paths={}
  for name,value in [('inventory',self.inventory),('observed',self.observed),('manifest',self.point)]:
   paths[name]=self.base/(name+'.json'); paths[name].write_bytes(a.canonical(value))
  args=[sys.executable,str(ROOT/'recovery_audit.py'),'audit','--inventory',str(paths['inventory']),
   '--observed',str(paths['observed']),'--manifest',str(paths['manifest']),'--store',str(self.store),'--journal',str(self.journal)]
  before=a.tree(self.store)
  result=subprocess.run(args+['--expected-sha256',hashlib.sha256(paths['manifest'].read_bytes()).hexdigest()],capture_output=True,text=True)
  self.assertEqual(0,result.returncode,result.stderr); self.assertFalse(json.loads(result.stdout)['admissionReady'])
  result=subprocess.run(args+['--expected-sha256','0'*64],capture_output=True,text=True)
  self.assertEqual(1,result.returncode); self.assertEqual('',result.stdout); self.assertEqual(before,a.tree(self.store))
 def test_duplicate_json_and_oversized_input_are_denied(self):
  with self.assertRaises(a.Denied): a.parse(b'{"v":1,"v":1}')
  with patch.object(a,'MAX_JSON',1):
   with self.assertRaises(a.Denied): a.parse(b'{}')

if __name__=='__main__': unittest.main()
