#!/usr/bin/python3
"""Synthetic credential delivery: no PAT in URLs or native command arguments."""
import sys
from pathlib import Path
print('git' if 'username' in sys.argv[1].lower() else Path('/work/token').read_text())
