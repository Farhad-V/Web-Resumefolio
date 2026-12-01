"""Container-exec-only fixture setup/control; there is no control HTTP route."""
import hashlib
import json
import secrets
import sys
import time
from common import ROOT, REPO, OTHER, native, read_policy, write_policy

action = sys.argv[1]
if action == 'health':
    sys.exit(0 if (ROOT / 'ready').exists() else 1)
elif action == 'setup':
    policy = read_policy()
    if policy['tokens']:
        sys.exit(2)
    tokens = {name: secrets.token_hex(32) for name in ('read', 'write', 'expired', 'revoked', 'other')}
    for name, value in tokens.items():
        policy['tokens'][hashlib.sha256(value.encode()).hexdigest()] = {
            'expires': int(time.time()) + (-1 if name == 'expired' else 3600),
            'revoked': name == 'revoked', 'repository': OTHER if name == 'other' else REPO,
            'write': name == 'write'}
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
elif action == 'inspect':
    refs = native(['git', '--git-dir=/work/repos/' + REPO + '.git', 'show-ref']).decode().splitlines()
    print(json.dumps({'refs': refs, 'invocations': int((ROOT / 'invocations').read_text()),
                      'hookExecuted': (ROOT / 'untrusted-hook-ran').exists()}))
else:
    sys.exit(2)
