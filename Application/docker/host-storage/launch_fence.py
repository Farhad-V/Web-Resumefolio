#!/usr/bin/python3
"""Keep the inherited repository fence while the launch client is alive.

This helper grants no privilege and is not setuid. The privileged broker validates
its root-owned source hash; the native unit never receives the lock descriptor.
"""
import fcntl
import subprocess
import sys

if __name__ == '__main__':
    descriptor = int(sys.argv[1])
    fcntl.flock(descriptor, fcntl.LOCK_EX | fcntl.LOCK_NB)
    child = subprocess.Popen(sys.argv[2:], close_fds=True)
    sys.exit(child.wait())
