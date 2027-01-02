#!/usr/bin/python3
"""Read-only readiness check for the exact approved Forge filesystem."""
import json
import hashlib
import re
import stat
import os
import subprocess
import sys

MOUNT = '/srv/projectforge-git'
UUID = 'e80ea97a-36a7-4111-894b-f57e97e2eb63'
LIMIT = 3 * 1024 ** 3


def run(args):
    return subprocess.check_output(args, text=True, timeout=10,
                                   env={'PATH': '/usr/sbin:/usr/bin:/sbin:/bin', 'LC_ALL': 'C'},
                                   stderr=subprocess.DEVNULL).strip()


def aggregate_usage(quota):
    # xfs_quota wraps long device names onto a line of their own. Only
    # consume the immediately adjacent, indented continuation of that device.
    lines = quota.splitlines()
    devices = [i for i, line in enumerate(lines) if line.startswith('/')]
    if len(devices) != 1:
        raise ValueError('Expected one quota device')
    index = devices[0]
    row = lines[index]
    if len(row.split()) == 1 and index + 1 < len(lines) and lines[index + 1].startswith((' ', '\t')):
        index += 1
        row += lines[index]
    if index != len(lines) - 1 or any(line.split()[-1:] == [MOUNT] for line in lines[:devices[0]]):
        raise ValueError('Ambiguous quota observation')
    match = re.fullmatch(r'/\S+\s+([0-9]+)\*?\s+([0-9]+)\s+([0-9]+)\s+[0-9]+\s+\[[^\]]+\]\s+'
                         + re.escape(MOUNT), row)
    if not match:
        raise ValueError('Malformed quota observation')
    used, soft, hard = map(int, match.groups())
    if soft * 1024 != LIMIT or hard * 1024 != LIMIT:
        raise ValueError('Aggregate hard limit changed')
    return used * 1024


def check():
    entry = json.loads(run(['/usr/bin/findmnt', '--json', '--mountpoint', MOUNT,
                            '--output', 'TARGET,UUID,FSTYPE,OPTIONS']))['filesystems']
    if len(entry) != 1:
        raise ValueError('Expected one exact mount')
    fs = entry[0]
    if fs['target'] != MOUNT or fs['uuid'] != UUID or fs['fstype'] != 'xfs':
        raise ValueError('Wrong filesystem identity')
    if not {'rw', 'nodev', 'nosuid', 'noexec', 'usrquota', 'prjquota'} <= set(fs['options'].split(',')):
        raise ValueError('Required mount protections missing')
    for kind in ('u', 'p'):
        state = run(['/usr/sbin/xfs_quota', '-x', '-c', 'state -' + kind, MOUNT])
        values = [line.strip().split(':', 1) for line in state.splitlines() if ':' in line]
        state_fields = {key: value.strip() for key, value in values}
        if state_fields.get('Accounting') != 'ON' or state_fields.get('Enforcement') != 'ON':
            raise ValueError('Quota enforcement is unavailable')
    quota = run(['/usr/sbin/xfs_quota', '-x', '-c', 'quota -u -b -v 10003', MOUNT])
    used = aggregate_usage(quota)
    stats = os.statvfs(MOUNT)
    total, free = stats.f_blocks * stats.f_frsize, stats.f_bavail * stats.f_frsize
    reserve = max(10 * 1024 ** 3, (total + 3) // 4)
    if free < reserve + max(0, LIMIT - used):
        raise ValueError('Physical reserve cannot cover remaining admission')
    policy_path = '/etc/systemd/system/projectforge-git-worker.service.d/storage-boundary.conf'
    metadata = os.lstat(policy_path)
    if not stat.S_ISREG(metadata.st_mode) or metadata.st_uid != 0 or metadata.st_mode & 0o022:
        raise ValueError('Native sandbox policy ownership changed')
    with open(policy_path, 'rb') as policy_file:
        if hashlib.sha256(policy_file.read()).hexdigest() != '0215f4653d6807095d1bcd1cb0f37de343bba15a91c01e27a7aa7d37452c3113':
            raise ValueError('Required native sandbox policy changed')
    print(json.dumps({'volumeId': 107707120, 'uuid': UUID, 'mount': MOUNT,
                      'aggregateHardBytes': LIMIT, 'allocatedUserBytes': used,
                      'availableBytes': free, 'minimumReserveBytes': reserve,
                      'gitEnabled': False}))


try:
    if len(sys.argv) != 1:
        raise ValueError('No overrides are accepted')
    check()
except (OSError, ValueError, KeyError, subprocess.SubprocessError):
    print('Forge storage readiness denied: mount, quotas or reserve did not verify.', file=sys.stderr)
    sys.exit(1)
