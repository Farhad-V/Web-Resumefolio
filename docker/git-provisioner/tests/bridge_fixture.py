"""Synthetic transport: real PHP ticket -> coordinator/Git -> PHP receipt.

Uses deterministic quota adapter faults/measurements, not a kernel quota proof.
"""
import json
from pathlib import Path
import sys
import tempfile

sys.path.insert(0,str(Path(__file__).resolve().parent))
from test_coordinator import Backend, c

request = json.loads(sys.stdin.buffer.read(16384))
with tempfile.TemporaryDirectory() as directory:
    root = Path(directory)
    (root / 'journal').mkdir()
    journal = c.quota.Journal(root / 'journal')
    backend = Backend(root / 'repository.git',journal)
    coordinator = c.Coordinator(b'a' * 64,journal,backend)
    receipt = coordinator.provision(request)
    assert receipt == coordinator.provision(request)
    assert backend.events.count('launch') == 1
    assert (backend.path / 'HEAD').read_bytes() == b'ref: refs/heads/main\n'
    assert list(journal.records())[0]['phase'] == 'closed'
    print(json.dumps(receipt,separators=(',',':')))