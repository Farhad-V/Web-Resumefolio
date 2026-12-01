"""Read-only guard contracts; these tests never touch a host mount or quota."""
import contextlib
import copy
import hashlib
import io
import json
from pathlib import Path
import runpy
import stat
import subprocess
import sys
import types
import unittest
from unittest.mock import patch, mock_open

ROOT=Path(__file__).resolve().parents[1]
GIB=1024**3

class StorageGuardTests(unittest.TestCase):
 def setUp(self):
  self.mount={'target':'/srv/projectforge-git','uuid':'e80ea97a-36a7-4111-894b-f57e97e2eb63','fstype':'xfs',
              'options':'rw,nodev,nosuid,noexec,usrquota,prjquota'}
  self.states={'u':('ON','ON'),'p':('ON','ON')}
  self.quota='/dev/sdb 0 3145728 3145728 00 [--------] /srv/projectforge-git'
  self.policy=(ROOT/'worker-storage-boundary.conf').read_bytes()
  self.owner=0; self.mode=stat.S_IFREG|0o644
  self.free=19*GIB; self.total=20*GIB; self.calls=[]
 def execute(self):
  def query(args,**kwargs):
   self.calls.append(args)
   if args[0]=='/usr/bin/findmnt': return json.dumps({'filesystems':[self.mount]})
   command=args[3]
   if command.startswith('state -'):
    accounting,enforcement=self.states[command[-1]]
    return 'Accounting: '+accounting+'\nEnforcement: '+enforcement
   if command=='quota -u -b -v 10003': return self.quota
   raise AssertionError('Guard attempted an unexpected/non-read-only command')
  out=io.StringIO(); err=io.StringIO(); status=0
  with patch('subprocess.check_output',side_effect=query), \
       patch('os.statvfs',return_value=types.SimpleNamespace(f_blocks=self.total,f_bavail=self.free,f_frsize=1),create=True), \
       patch('os.lstat',return_value=types.SimpleNamespace(st_mode=self.mode,st_uid=self.owner)), \
       patch('builtins.open',mock_open(read_data=self.policy)), patch.object(sys,'argv',['verify-storage']), \
       contextlib.redirect_stdout(out),contextlib.redirect_stderr(err):
   try: runpy.run_path(str(ROOT/'verify-storage.py'),run_name='__main__')
   except SystemExit as error: status=error.code
  return status,out.getvalue(),err.getvalue()
 def denied(self):
  status,out,err=self.execute()
  self.assertEqual(1,status); self.assertEqual('',out); self.assertIn('readiness denied',err)
 def test_valid_read_only_observation_reports_selected_limits(self):
  status,out,err=self.execute(); self.assertEqual(0,status); self.assertEqual('',err)
  value=json.loads(out); self.assertEqual(3*GIB,value['aggregateHardBytes'])
  self.assertEqual(10*GIB,value['minimumReserveBytes']); self.assertFalse(value['gitEnabled'])
  self.assertEqual(4,len(self.calls))
 def test_wrong_uuid_is_denied(self): self.mount['uuid']='other'; self.denied()
 def test_parent_fallback_mount_is_denied(self): self.mount['target']='/'; self.denied()
 def test_other_filesystem_is_denied(self): self.mount['fstype']='ext4'; self.denied()
 def test_each_mount_protection_is_required(self):
  for option in self.mount['options'].split(','):
   with self.subTest(option=option):
    original=self.mount['options']; self.mount['options']=','.join(x for x in original.split(',') if x!=option)
    self.denied(); self.mount['options']=original
 def test_accounting_and_enforcement_are_required_for_both_classes(self):
  for kind in ('u','p'):
   for values in [('OFF','ON'),('ON','OFF')]:
    with self.subTest(kind=kind,values=values):
     self.states[kind]=values; self.denied(); self.states[kind]=('ON','ON')
 def test_unlimited_or_changed_aggregate_limits_are_denied(self):
  for value in (0,3145727,3145729):
   with self.subTest(value=value):
    self.quota=f'/dev/sdb 0 {value} {value} 00 [--------] /srv/projectforge-git'; self.denied()
 def test_insufficient_physical_headroom_is_denied(self):
  self.free=13*GIB-1; self.denied()
 def test_remaining_admission_is_covered_at_boundary(self):
  self.free=13*GIB; self.assertEqual(0,self.execute()[0])
 def test_untrusted_or_changed_policy_is_denied(self):
  for owner,mode in [(10003,stat.S_IFREG|0o644),(0,stat.S_IFREG|0o664),(0,stat.S_IFLNK|0o777)]:
   with self.subTest(owner=owner,mode=mode): self.owner=owner; self.mode=mode; self.denied()
  self.owner=0; self.mode=stat.S_IFREG|0o644; self.policy+=b'changed'; self.denied()
 def test_live_snapshot_hashes_match_versioned_sources(self):
  data=json.loads((ROOT/'observed-host.json').read_text())['configuration_sha256']
  for source,target in [('verify-storage.py','/usr/local/libexec/projectforge-verify-storage'),
                        ('worker-storage-boundary.conf','/etc/systemd/system/projectforge-git-worker.service.d/storage-boundary.conf'),
                        ('projectforge-storage-verify.service','/etc/systemd/system/projectforge-storage-verify.service')]:
   with self.subTest(source=source): self.assertEqual(data[target],hashlib.sha256((ROOT/source).read_bytes()).hexdigest())

if __name__=='__main__': unittest.main()
