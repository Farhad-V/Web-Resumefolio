"""Synthetic-only fixture state. Never imported by either application."""
import json
import os
import subprocess
from pathlib import Path

ROOT = Path('/work')
REPO = '11111111-1111-4111-8111-111111111138'
OTHER = '22222222-2222-4222-8222-222222222238'
CLEAN = {'PATH': '/usr/bin:/bin', 'LANG': 'C.UTF-8', 'HOME': '/work',
         'GIT_CONFIG_NOSYSTEM': '1', 'GIT_CONFIG_GLOBAL': '/dev/null'}


def native(args, *, cwd=ROOT, env=None, data=None):
    return subprocess.run(args, cwd=cwd, env={**CLEAN, **(env or {})}, input=data,
                          stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=15, check=True).stdout


def read_policy():
    return json.loads((ROOT / 'policy.json').read_text())


def write_policy(policy):
    temporary = ROOT / 'policy.next'
    temporary.write_text(json.dumps(policy))
    temporary.chmod(0o600)
    os.replace(temporary, ROOT / 'policy.json')
