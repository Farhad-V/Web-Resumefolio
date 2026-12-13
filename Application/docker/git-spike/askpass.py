#!/usr/bin/python3
"""Synthetic credential delivery: no PAT in URLs or native command arguments."""
import sys
import os
from pathlib import Path
import uuid
path = Path(os.environ.get('RF_SPIKE_TOKEN_FILE', '/work/token'))
root = Path('/work')
run = os.environ.get('RF_SPIKE_HOST_RUN')
if run:
    if str(uuid.UUID(run)) != run: sys.exit(2)
    root = Path('/run') / ('rf-native-broker-' + run) / 'client'
if path.parent != root or not path.name.startswith('token'):
    sys.exit(2)
print('git' if 'username' in sys.argv[1].lower() else path.read_text())
