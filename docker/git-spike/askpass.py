#!/usr/bin/python3
"""Synthetic credential delivery: no PAT in URLs or native command arguments."""
import sys
import os
from pathlib import Path
path = Path(os.environ.get('RF_SPIKE_TOKEN_FILE', '/work/token'))
if path.parent != Path('/work') or not path.name.startswith('token'):
    sys.exit(2)
print('git' if 'username' in sys.argv[1].lower() else path.read_text())
