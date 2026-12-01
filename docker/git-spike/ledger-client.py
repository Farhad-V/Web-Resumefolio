"""Initialize a real standard client without exporting any broker credential."""
import json
import sys
import socket
import subprocess
from common import ROOT, CLEAN, REPO

value = json.load(sys.stdin)
(ROOT / 'manifest.json').write_text(json.dumps(value))
(ROOT / 'manifest.json').chmod(0o600)
(ROOT / 'ca.crt').write_text(value['certificate'])
try:
    socket.getaddrinfo('git-worker', 8080)
except socket.gaierror:
    pass
else:
    raise AssertionError('Client can resolve private worker network')
secret = ROOT / 'token-control'
secret.write_text(value['tokens']['write'])
secret.chmod(0o600)
result = subprocess.run(['/usr/bin/git', '-c', 'credential.helper=', '-c', 'http.followRedirects=false',
                         'ls-remote', 'https://git-server:8443/git/' + REPO + '.git', 'refs/heads/main'],
                        env={**CLEAN, 'GIT_ASKPASS': '/opt/git-spike/askpass.py', 'GIT_TERMINAL_PROMPT': '0',
                             'RF_SPIKE_TOKEN_FILE': str(secret), 'GIT_SSL_CAINFO': '/work/ca.crt'},
                        stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=15)
refs = result.stdout.decode().split()
if result.returncode or len(refs) != 2 or refs[1] != 'refs/heads/main':
    raise AssertionError('Expected TLS-authenticated native main ref')
value['head'] = refs[0]
(ROOT / 'manifest.json').write_text(json.dumps(value))
print('Ledger client TLS setup and worker-network denial passed.')
