"""Deterministic real-client race/recovery probes. No credentials in diagnostics."""
import json
import subprocess
import sys
import time
import base64
import ssl
import urllib.request
import urllib.error
from common import ROOT, CLEAN, REPO

checks = 0
manifest = json.loads((ROOT / 'manifest.json').read_text())
jobs = json.loads((ROOT / 'jobs.json').read_text()) if (ROOT / 'jobs.json').exists() else {}
url = 'https://git-server:8443/git/' + REPO + '.git'


def must(ok, label):
    global checks
    checks += 1
    if not ok:
        raise AssertionError(label)


def git(args, cwd=ROOT, token='write', success=True):
    secret = ROOT / 'token-control'
    secret.write_text(manifest['tokens'][token])
    secret.chmod(0o600)
    result = subprocess.run(['/usr/bin/git', '-c', 'credential.helper=', '-c', 'http.followRedirects=false', *args], cwd=cwd,
                            env={**CLEAN, 'GIT_ASKPASS': '/opt/git-spike/askpass.py', 'GIT_TERMINAL_PROMPT': '0',
                                 'RF_SPIKE_TOKEN_FILE': str(secret), 'GIT_SSL_CAINFO': '/work/ca.crt'},
                            stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=30)
    must((result.returncode == 0) == success, 'Native client outcome: ' + args[0])
    return result


def prepare(name, token='write'):
    git(['clone', url, str(ROOT / name)], token=token)
    directory = ROOT / name
    git(['config', 'user.name', 'I38 concurrency fixture'], directory)
    git(['config', 'user.email', 'fixture@invalid.test'], directory)
    (directory / (name + '.txt')).write_text('Synthetic ' + name + '\n')
    git(['add', name + '.txt'], directory)
    git(['commit', '-m', 'Synthetic ' + name], directory)
    jobs[name] = {'head': git(['rev-parse', 'HEAD'], directory).stdout.decode().strip(), 'token': token}
    (ROOT / 'jobs.json').write_text(json.dumps(jobs))


def start(name):
    subprocess.Popen(['/usr/bin/python3', '/opt/git-spike/push-worker.py', name], env=CLEAN,
                     stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)


def result(name):
    deadline = time.monotonic() + 28
    path = ROOT / (name + '-result.json')
    while not path.exists():
        if time.monotonic() >= deadline:
            raise AssertionError('Push worker deadline')
        time.sleep(0.02)
    value = json.loads(path.read_text())
    must(value['code'] != -99, 'Native push did not time out')
    return value


def remote():
    refs = git(['ls-remote', url, 'refs/heads/main']).stdout.decode().split()
    must(len(refs) == 2 and refs[1] == 'refs/heads/main', 'Exact main ref observed')
    return refs[0]


def remember(head):
    manifest['head'] = head
    (ROOT / 'manifest.json').write_text(json.dumps(manifest))


def discovery_status(token):
    authorization = base64.b64encode(('git:' + manifest['tokens'][token]).encode()).decode()
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(context=ssl.create_default_context(cafile='/work/ca.crt')))
    try:
        with opener.open(urllib.request.Request(url + '/info/refs?service=git-upload-pack', headers={'Authorization': 'Basic ' + authorization}), timeout=5) as response:
            return response.status
    except urllib.error.HTTPError as error:
        return error.code


try:
    phase = sys.argv[1]
    if phase.endswith('-prepare'):
        kind = phase.removesuffix('-prepare')
        for name in {'race': ['race-a', 'race-b'], 'quota': ['quota-a', 'quota-b'], 'inflight': ['inflight'], 'crash': ['crash']}[kind]:
            prepare(name, 'inflight' if kind == 'inflight' else 'write')
    elif phase.endswith('-start'):
        kind = phase.removesuffix('-start')
        for name in {'race': ['race-a', 'race-b'], 'quota': ['quota-a', 'quota-b'], 'inflight': ['inflight'], 'crash': ['crash']}[kind]:
            start(name)
    elif phase == 'race-result':
        outcomes = {name: result(name) for name in ('race-a', 'race-b')}
        winners = [name for name, value in outcomes.items() if value['code'] == 0]
        must(len(winners) == 1, 'Exactly one concurrent ref update committed')
        loser = next(name for name in outcomes if name not in winners)
        must(outcomes[loser]['conflict'], 'Loser was rejected by native ref compare/update')
        head = remote()
        must(head == jobs[winners[0]]['head'], 'Remote ref equals the winning native commit')
        remember(head)
    elif phase == 'inflight-result':
        value = result('inflight')
        must(value['code'] == 0, 'Observed initial-admission policy permits already-admitted receive')
        head = remote()
        must(head == jobs['inflight']['head'], 'In-flight revoked PAT committed the identified admitted revision')
        denial = git(['ls-remote', url], token='inflight', success=False)
        must(discovery_status('inflight') == 401, 'Subsequent revoked-PAT discovery returns 401')
        remember(head)
        print('Observed: already-admitted receive committed after PAT revocation; subsequent operation denied.', file=sys.stderr)
    elif phase == 'quota-wait':
        deadline = time.monotonic() + 12
        while time.monotonic() < deadline:
            found = [ROOT / (name + '-result.json') for name in ('quota-a', 'quota-b') if (ROOT / (name + '-result.json')).exists()]
            if found:
                break
            time.sleep(0.02)
        must(len(found) == 1 and json.loads(found[0].read_text())['quota'], 'Competing temporary reservation denied before release')
    elif phase == 'quota-result':
        values = {name: result(name) for name in ('quota-a', 'quota-b')}
        winner = [name for name, value in values.items() if value['code'] == 0]
        must(len(winner) == 1, 'Only the reserved receive committed')
        loser = next(name for name in values if name not in winner)
        must(values[loser]['quota'], 'Competing receive denied by reservation admission')
        remember(remote())
        jobs['quota-loser'] = loser
        (ROOT / 'jobs.json').write_text(json.dumps(jobs))
    elif phase == 'quota-retry':
        directory = ROOT / jobs['quota-loser']
        git(['fetch', 'origin'], directory)
        git(['rebase', 'origin/main'], directory)
        git(['push', 'origin', 'HEAD:refs/heads/main'], directory)
        head = git(['rev-parse', 'HEAD'], directory).stdout.decode().strip()
        must(remote() == head, 'After confirmed release a rebased retry commits exactly once')
        remember(head)
    elif phase == 'crash-result':
        value = result('crash')
        must(value['code'] != 0, 'Killed native group reports failure')
        must(remote() == manifest['head'], 'Killed before ref update leaves exact old ref')
    elif phase == 'crash-blocked':
        value = git(['push', 'origin', 'HEAD:refs/heads/main'], ROOT / 'crash', success=False)
        must(b'429' in value.stderr, 'Uncertain cleanup retains temporary reservation')
    elif phase == 'crash-retry':
        must(remote() == manifest['head'], 'Reconcile actual ref before retrying killed operation')
        git(['push', 'origin', 'HEAD:refs/heads/main'], ROOT / 'crash')
        must(remote() == jobs['crash']['head'], 'Known-no-effect operation retries after confirmed cleanup')
        remember(jobs['crash']['head'])
    else:
        raise AssertionError('Unknown phase')
    print(json.dumps({'phase': phase, 'checks': checks}))
except Exception as error:
    print('Concurrency fixture failed: ' + (str(error) if isinstance(error, AssertionError) else type(error).__name__), file=sys.stderr)
    sys.exit(1)
