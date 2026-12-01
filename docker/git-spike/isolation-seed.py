"""Synthetic runtime canaries, never real application keys or image secrets."""
import os
import secrets
from pathlib import Path

for name, uid in [('core', 11001), ('forge', 11002), ('gateway', 10001)]:
    directory = Path('/canaries') / name
    directory.mkdir(mode=0o700)
    secret = directory / 'private-key-canary'
    secret.write_bytes(secrets.token_bytes(32))
    secret.chmod(0o600)
    os.chown(secret, uid, uid)
    os.chown(directory, uid, uid)
