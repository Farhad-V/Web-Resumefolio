#!/usr/bin/python3
"""Root ExecCondition consumes a durable one-use launch permit; no Git input."""
import os
from pathlib import Path
import sys
import time

from quota_broker import Denied, Journal, canonical_uuid, private_file, require

def permit(journal,operation,boot,now):
    require(canonical_uuid(operation),'Invalid gate operation')
    with journal.gate_lock(operation):
        row=journal.load(operation)
        require(row.get('launchFenceVersion')==1 and row.get('phase')=='launching'
                and row.get('bootId')==boot and type(row.get('expiresAt')) is int
                and now<row['expiresAt'],'Native permit revoked, consumed or expired')
        row['phase']='running'
        journal.save_locked(row)

if __name__=='__main__':
    try:
        require(os.geteuid()==0 and len(sys.argv)==3,'Only the fixed privileged ExecCondition may run')
        directory=private_file(sys.argv[1])
        require(directory.is_dir() and not directory.stat().st_mode&0o077,'Untrusted gate journal')
        permit(Journal(directory),sys.argv[2],Path('/proc/sys/kernel/random/boot_id').read_text().strip(),int(time.time()))
    except Exception:
        print('Native start permit denied.',file=sys.stderr)
        sys.exit(1)
