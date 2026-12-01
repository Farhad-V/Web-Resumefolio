"""Container-exec-only fixture setup/control; there is no control HTTP route."""
import hashlib
import json
import secrets
import sys
import time
import os
import shutil
from pathlib import Path
from common import ROOT, REPO, OTHER, native, read_policy, write_policy
import concurrency

action = sys.argv[1]
if action == 'health':
    sys.exit(0 if (ROOT / 'ready').exists() else 1)
elif action == 'ledger-setup':
    secret = json.load(sys.stdin)['secret']
    if len(secret) != 64 or (ROOT / 'ledger-secret').exists():
        sys.exit(2)
    (ROOT / 'ledger-secret').write_text(secret)
    (ROOT / 'ledger-secret').chmod(0o600)
elif action == 'ledger-reconcile':
    import gateway
    print(json.dumps({'reconciled': gateway.reconcile()}))
elif action == 'native-setup':
    values = json.load(sys.stdin)
    if any((ROOT / name).exists() for name in ('ledger-secret', 'native-key', 'native-journal')):
        sys.exit(2)
    for field, name in [('ledgerSecret', 'ledger-secret'), ('nativeKey', 'native-key')]:
        value = values[field]
        if not __import__('re').fullmatch('[a-f0-9]{64}', value):
            sys.exit(2)
        (ROOT / name).write_text(value)
        (ROOT / name).chmod(0o600)
    (ROOT / 'native-journal').mkdir(mode=0o700)
elif action == 'native-inspect':
    rows = [json.loads(path.read_text()) for path in (ROOT / 'native-journal').glob('*.json')]
    if not rows or any(row['phase'] != 'closed' for row in rows):
        sys.exit(2)
    print(json.dumps({'operations': len(rows), 'allClosed': True}))
elif action == 'setup':
    policy = read_policy()
    if policy['tokens']:
        sys.exit(2)
    tokens = {name: secrets.token_hex(32) for name in ('read', 'write', 'expired', 'revoked', 'other', 'inflight')}
    for name, value in tokens.items():
        policy['tokens'][hashlib.sha256(value.encode()).hexdigest()] = {
            'expires': int(time.time()) + (-1 if name == 'expired' else 3600),
            'revoked': name == 'revoked', 'repository': OTHER if name == 'other' else REPO,
            'name': name,
            'write': name in ('write', 'inflight')}
    write_policy(policy)
    print(json.dumps({'tokens': tokens, 'certificate': (ROOT / 'ca.crt').read_text(), 'repo': REPO, 'other': OTHER}))
elif action == 'state':
    change = json.load(sys.stdin)
    if set(change) - {'active', 'entitled', 'available', 'read', 'write'} or any(type(v) is not bool for v in change.values()):
        sys.exit(2)
    policy = read_policy()
    policy.update(change)
    write_policy(policy)
elif action == 'revoke-writer':
    policy = read_policy()
    for token in policy['tokens'].values():
        if token['write']:
            token['revoked'] = True
    write_policy(policy)
elif action == 'revoke-inflight':
    policy = read_policy()
    for token in policy['tokens'].values():
        if token['name'] == 'inflight':
            token['revoked'] = True
    write_policy(policy)
elif action == 'arm':
    count = int(sys.argv[2])
    if count not in (1, 2):
        sys.exit(2)
    with concurrency.locked():
        current = concurrency.state()
        if current['leases']:
            raise RuntimeError('Cannot arm while reservations exist')
        current.update(hold=count, capacity=int(sys.argv[3]) * concurrency.GROWTH)
        concurrency.save(current)
elif action == 'await':
    identifiers = concurrency.await_ready(int(sys.argv[2]))
    records = [json.loads((ROOT / ('ready-' + key)).read_text())['updates'] for key in identifiers]
    comparison = len(records) == 2 and all(len(updates) == 1 and updates[0][2] == 'refs/heads/main' for updates in records)
    comparison = comparison and records[0][0][0] == records[1][0][0] and records[0][0][1] != records[1][0][1]
    print(json.dumps({'ready': len(identifiers), 'sameOldDistinctNew': comparison}))
elif action == 'release':
    concurrency.release()
elif action == 'reset':
    with concurrency.locked():
        current = concurrency.state()
        if current['leases']:
            raise RuntimeError('Cannot discard outstanding reservations')
        current.update(hold=0, capacity=2 * concurrency.GROWTH)
        concurrency.save(current)
elif action in ('await-idle', 'await-uncertain'):
    deadline = time.monotonic() + 4
    while True:
        with concurrency.locked():
            leases = concurrency.state()['leases']
        if (action == 'await-idle' and not leases) or (action == 'await-uncertain' and len(leases) == 1 and all(row['state'] == 'uncertain' for row in leases.values())):
            break
        if time.monotonic() >= deadline:
            raise RuntimeError('Native reservation lifecycle did not settle')
        time.sleep(0.02)
elif action == 'kill':
    concurrency.kill_held()
elif action == 'reconcile':
    with concurrency.locked():
        current = concurrency.state()
        for key, lease in list(current['leases'].items()):
            if lease['state'] != 'uncertain' or os.path.exists('/proc/' + str(lease['pid'])):
                raise RuntimeError('Cannot reclaim a live or unattributed receive')
            record = json.loads((ROOT / ('ready-' + key)).read_text())
            path = ROOT / 'repos' / (REPO + '.git') / 'objects'
            target = path / os.path.basename(record['quarantine'])
            if path.is_symlink() or path.parent.is_symlink() or target.is_symlink() or not target.name.startswith('tmp_objdir-incoming-') or not os.path.isabs(record['quarantine']) or target.resolve() != Path(record['quarantine']).resolve() or target.resolve().parent != path.resolve():
                raise RuntimeError('Unowned quarantine target')
            if target.exists():
                shutil.rmtree(target)
            if target.exists():
                raise RuntimeError('Cleanup not confirmed')
            del current['leases'][key]
        concurrency.save(current)
elif action == 'inspect':
    refs = native(['git', '--git-dir=/work/repos/' + REPO + '.git', 'show-ref']).decode().splitlines()
    with concurrency.locked():
        current = concurrency.state()
    isolation = [json.loads(line) for line in (ROOT / 'isolation.jsonl').read_text().splitlines()] if (ROOT / 'isolation.jsonl').exists() else []
    print(json.dumps({'refs': refs, 'invocations': current['invocations'], 'receiveStarts': current['receives'], 'reservations': len(current['leases']),
                      'reservedBytes': sum(row['bytes'] for row in current['leases'].values()),
                      'isolationChecked': len(isolation), 'isolationPassed': bool(isolation) and all(all(row.values()) for row in isolation),
                      'storedBytes': __import__('worker').measure(),
                      'allocatedBytes': sum(item.stat().st_blocks * 512 for item in [ROOT / 'repos' / (REPO + '.git'), *(ROOT / 'repos' / (REPO + '.git')).rglob('*')]),
                      'hookExecuted': (ROOT / 'untrusted-hook-ran').exists()}))
else:
    sys.exit(2)
