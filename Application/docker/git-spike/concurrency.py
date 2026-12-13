"""Bounded fixture scheduling/accounting, not the production Forge quota ledger."""
import contextlib
import fcntl
import json
import os
import signal
import time
from pathlib import Path
from common import ROOT

GROWTH = 4 * 1024 * 1024


@contextlib.contextmanager
def locked():
    with (ROOT / 'schedule.lock').open('a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        yield


def state():
    return json.loads((ROOT / 'schedule.json').read_text())


def save(value):
    temporary = ROOT / 'schedule.next'
    temporary.write_text(json.dumps(value))
    os.replace(temporary, ROOT / 'schedule.json')


def initialize():
    save({'next': 0, 'hold': 0, 'capacity': 2 * GROWTH, 'leases': {}, 'invocations': 0, 'receives': 0})


def reserve():
    with locked():
        current = state()
        if sum(item['bytes'] for item in current['leases'].values()) + GROWTH > current['capacity']:
            return None
        current['next'] += 1
        identifier = str(current['next'])
        hold = current['hold'] > 0
        if hold:
            current['hold'] -= 1
        current['leases'][identifier] = {'bytes': GROWTH, 'pid': None, 'state': 'reserved', 'hold': hold}
        save(current)
        return identifier, hold


def started(identifier, pid):
    with locked():
        current = state()
        current['leases'][identifier].update(pid=pid, state='running')
        current['receives'] += 1
        save(current)


def invoked():
    with locked():
        current = state()
        current['invocations'] += 1
        save(current)


def finished(identifier, killed):
    with locked():
        current = state()
        if killed:
            current['leases'][identifier]['state'] = 'uncertain'
        else:
            del current['leases'][identifier]
        save(current)


def pause_hook(identifier, updates):
    # Native Git creates this path; no HTTP value selects the cleanup target.
    temporary = ROOT / ('ready-next-' + identifier)
    temporary.write_text(json.dumps({'quarantine': os.environ['GIT_QUARANTINE_PATH'], 'updates': updates}))
    os.replace(temporary, ROOT / ('ready-' + identifier))
    deadline = time.monotonic() + 16
    while not (ROOT / ('release-' + identifier)).exists():
        if time.monotonic() >= deadline:
            raise RuntimeError('Fixture barrier deadline')
        time.sleep(0.02)


def await_ready(count):
    deadline = time.monotonic() + 14
    while time.monotonic() < deadline:
        with locked():
            current = state()
            identifiers = [key for key, lease in current['leases'].items() if lease['hold']]
        if len(identifiers) == count and all((ROOT / ('ready-' + key)).exists() for key in identifiers):
            return identifiers
        time.sleep(0.02)
    raise RuntimeError('Native receives did not reach barriers')


def release():
    with locked():
        current = state()
        for key, lease in current['leases'].items():
            if lease['hold']:
                (ROOT / ('release-' + key)).touch()


def kill_held():
    with locked():
        current = state()
        held = [lease for key, lease in current['leases'].items() if lease['hold'] and (ROOT / ('ready-' + key)).exists()]
        if len(held) != 1 or held[0]['state'] != 'running' or not held[0]['pid']:
            raise RuntimeError('No unique owned native group')
        os.killpg(held[0]['pid'], signal.SIGKILL)


def isolation():
    status = Path('/proc/self/status').read_text()
    checks = {'uid': os.geteuid() == 10003, 'environment': not any(os.environ.get(key) for key in (
        'APP_KEY', 'DB_PASSWORD', 'IDENTITY_STATUS_SECRET', 'IDENTITY_PRIVATE_KEY_FILE', 'GIT_LEDGER_URL', 'GIT_LEDGER_SECRET_FILE', 'GIT_AUTHORITY_URL', 'GIT_BROKER_SIGNING_KEY_FILE')),
        'capabilities': 'CapEff:\t0000000000000000' in status, 'noNewPrivileges': 'NoNewPrivs:\t1' in status,
        'mounts': not any(Path(path).exists() for path in ('/run/secrets/app_key', '/run/secrets/db_password', '/run/secrets/identity_status', '/work/server.key', '/work/ca.key', '/work/ledger-secret', '/run/secrets/git_ledger', '/run/secrets/native_broker', '/work/native-key', '/work/native-journal'))}
    for name, uid in [('core', 11001), ('forge', 11002), ('gateway', 10001)]:
        directory = Path('/canaries') / name
        checks[name + 'Owner'] = directory.stat().st_uid == uid
        try:
            (directory / 'private-key-canary').read_bytes()
            checks[name + 'Denied'] = False
        except PermissionError:
            checks[name + 'Denied'] = True
    with (ROOT / 'isolation.jsonl').open('a') as output:
        output.write(json.dumps(checks) + '\n')
    if not all(checks.values()):
        raise RuntimeError('Native secret isolation failed')
