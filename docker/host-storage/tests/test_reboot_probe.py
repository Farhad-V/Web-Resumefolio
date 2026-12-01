"""Real private probe files/fsync, controlled kernel/service/boot observations."""
import importlib.util
import json
import os
from pathlib import Path
import tempfile
import unittest
import uuid

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('reboot_probe',ROOT/'reboot_probe.py')
r=importlib.util.module_from_spec(spec); spec.loader.exec_module(r)

class Kernel:
 def __init__(self): self.current='before-boot'; self.limits=(0,0,0); self.fail=None; self.observations=[]
 def guard(self):
  if self.fail=='guard': raise ValueError('Wrong mount')
  return {'gitEnabled':False}
 def healthy(self,after=False):
  self.observations.append(after)
  if self.fail=='health': raise ValueError('Unavailable service')
  return {'websiteStatus':302}
 def boot(self): return self.current
 def quota(self): return self.limits
 def provision(self,directory):
  if self.fail=='provision': raise ValueError('Quota unavailable')
  self.limits=(4096,r.LIMIT,r.LIMIT)
 def reset(self): self.limits=(0,0,0)
 def sync(self,path): pass
 def attributes(self,path,directory=False):
  if self.fail=='project': raise ValueError('Wrong project')

class RebootProbeTests(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory(); self.addCleanup(self.tmp.cleanup)
  root=Path(self.tmp.name); self.mount=root/'volume'; self.state=root/'state'
  self.mount.mkdir(); self.state.mkdir(mode=0o700)
  self.kernel=Kernel(); self.probe=r.Probe(self.mount,self.state,self.kernel,os.getuid(),os.getuid(),os.getgid())
  self.run=str(uuid.uuid4()); self.source='a'*64
 def prepare(self): return self.probe.prepare(self.run,'b'*40,self.source)
 def test_prepare_and_same_boot_verify_do_not_claim_a_reboot(self):
  state=self.prepare(); self.assertEqual('prepared',state['phase'])
  result=self.probe.verify(self.run,self.source)
  self.assertFalse(result['rebootObserved']); self.assertTrue(result['contentPreserved']); self.assertFalse(result['gitEnabled'])
  self.assertEqual((4096,r.LIMIT,r.LIMIT),self.kernel.limits)
 def test_changed_boot_verifies_evidence_and_checks_post_boot_services(self):
  self.prepare(); self.kernel.current='after-boot'
  result=self.probe.verify(self.run,self.source)
  self.assertTrue(result['rebootObserved']); self.assertTrue(self.kernel.observations[-1])
  self.assertTrue(result['quotaPreserved'])
 def test_corruption_changed_quota_project_or_service_denies_and_retains_state(self):
  self.prepare(); directory,path,_=self.probe.paths(self.run)
  (directory/'probe').write_bytes(b'wrong')
  with self.assertRaises(ValueError): self.probe.verify(self.run,self.source)
  (directory/'probe').write_bytes(r.CONTENT)
  for failure in ('guard','project','health'):
   self.kernel.fail=failure
   with self.subTest(failure=failure):
    with self.assertRaises(ValueError): self.probe.verify(self.run,self.source)
    self.assertTrue(path.exists())
  self.kernel.fail=None; self.kernel.limits=(4096,0,0)
  with self.assertRaises(ValueError): self.probe.verify(self.run,self.source)
 def test_cleanup_removes_only_matching_attributed_state_and_clears_its_limit(self):
  self.prepare(); directory,path,lease=self.probe.paths(self.run)
  result=self.probe.cleanup(self.run,self.source)
  self.assertTrue(result['cleaned']); self.assertFalse(directory.exists()); self.assertFalse(path.exists()); self.assertFalse(lease.exists())
  self.assertEqual((0,0,0),self.kernel.limits)
 def test_extra_file_wrong_source_or_symlink_never_allows_cleanup(self):
  self.prepare(); directory,path,_=self.probe.paths(self.run)
  with self.assertRaises(ValueError): self.probe.cleanup(self.run,'c'*64)
  extra=directory/'unrelated'; extra.touch()
  with self.assertRaises(ValueError): self.probe.cleanup(self.run,self.source)
  extra.unlink(); (directory/'probe').unlink(); (directory/'probe').symlink_to(path)
  with self.assertRaises(ValueError): self.probe.cleanup(self.run,self.source)
  self.assertTrue(path.exists())
 def test_preflight_failure_and_existing_lease_or_quota_do_not_overwrite(self):
  self.kernel.fail='health'
  with self.assertRaises(ValueError): self.prepare()
  self.assertEqual([],list(self.state.iterdir())); self.kernel.fail=None
  self.kernel.limits=(1,0,0)
  with self.assertRaises(ValueError): self.prepare()
  self.kernel.limits=(0,0,0); self.prepare()
  with self.assertRaises((ValueError,FileExistsError)): self.prepare()
 def test_partial_prepare_is_attributed_and_can_be_cleaned_without_widening_scope(self):
  self.kernel.fail='provision'
  with self.assertRaises(ValueError): self.prepare()
  _,path,_=self.probe.paths(self.run); self.assertEqual('preparing',json.loads(path.read_text())['phase'])
  self.kernel.fail=None; self.assertTrue(self.probe.cleanup(self.run,self.source)['cleaned'])

if __name__=='__main__': unittest.main()
