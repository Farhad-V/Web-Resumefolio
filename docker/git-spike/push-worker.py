"""One detached bounded standard Git client; outputs only a sanitized result file."""
import json
import subprocess
import sys
import os
from common import ROOT, CLEAN

name = sys.argv[1]
if name not in ('race-a', 'race-b', 'inflight', 'quota-a', 'quota-b', 'crash'):
    sys.exit(2)
jobs = json.loads((ROOT / 'jobs.json').read_text())
manifest = json.loads((ROOT / 'manifest.json').read_text())
token = ROOT / ('token-' + name)
token.write_text(manifest['tokens'][jobs[name]['token']])
token.chmod(0o600)
try:
    result = subprocess.run(['/usr/bin/git', '-c', 'credential.helper=', '-c', 'http.followRedirects=false',
                             'push', 'origin', 'HEAD:refs/heads/main'], cwd=ROOT / name,
                            env={**CLEAN, 'GIT_ASKPASS': '/opt/git-spike/askpass.py', 'GIT_TERMINAL_PROMPT': '0',
                                 'GIT_SSL_CAINFO': '/work/ca.crt', 'RF_SPIKE_TOKEN_FILE': str(token)},
                            stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=30)
    outcome = {'code': result.returncode, 'quota': b'429' in result.stderr,
               'conflict': any(value in result.stderr.lower() for value in (b'cannot lock ref', b'failed to update ref', b'is at'))}
except subprocess.TimeoutExpired:
    outcome = {'code': -99, 'quota': False, 'conflict': False}
temporary = ROOT / (name + '-result.next')
temporary.write_text(json.dumps(outcome))
os.replace(temporary, ROOT / (name + '-result.json'))
