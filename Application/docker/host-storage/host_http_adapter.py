"""Disposable loopback test receiver. Not a production listener or installer.

Real Forge authority travels through an operator-owned reverse SSH tunnel.
Native receive uses the unchanged Broker/XfsBackend and its systemd sandbox.
"""
import base64
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import threading
import types
import urllib.error
import urllib.request
import uuid

AUTHORITY = 'http://127.0.0.1:18481'
REPO = '11111111-1111-4111-8111-111111111138'
SERIAL = threading.Lock()


def load(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    value = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(value)
    return value


def rpc(action, value, authorization=None, secret=None):
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *_): return None
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect())
    headers = {'Content-Type': 'application/json', 'Accept': 'application/json'}
    if authorization: headers['Authorization'] = authorization
    if secret: headers['X-Git-Ledger-Service'] = secret
    request = urllib.request.Request(AUTHORITY + '/api/git/' + action, json.dumps(value).encode(), headers)
    with opener.open(request, timeout=4) as response:
        raw = response.read(16385)
        if len(raw) > 16384: raise ValueError('Authority response bound')
        return response.status, json.loads(raw)['data'] if raw else None


def advertisement(service, raw):
    if service not in ('git-upload-pack', 'git-receive-pack'): raise ValueError('Invalid service')
    prefix = ('# service=' + service + '\n').encode()
    return f'{len(prefix)+4:04x}'.encode() + prefix + b'0000' + raw


def read_command(repository, service, discovery):
    if service not in ('git-upload-pack', 'git-receive-pack') or (not discovery and service != 'git-upload-pack'):
        raise ValueError('Receive cannot bypass signed admission')
    return ['/usr/bin/git', '-c', 'core.hooksPath=/dev/null', '-c', 'core.fsmonitor=false', '-c', 'gc.auto=0',
            service.removeprefix('git-'), '--stateless-rpc', *(['--advertise-refs'] if discovery else []), str(repository)]


def serve(config_file):
    config = json.loads(Path(config_file).read_text())
    base = Path(config['base']); private = base / 'private'; code = base / 'code'
    b = load('host_http_broker', code / 'quota_broker.py')
    backend = b.XfsBackend(config['broker'])
    broker = b.Broker((private / 'key').read_bytes(), b.Journal(config['broker']['journal']), backend)
    identity = {'repositoryId': REPO, **config['broker']['stores'][REPO]}
    repository = backend.store(identity)
    counts = {'invocations': 0, 'receives': 0, 'reads': 0, 'readOperations': []}

    def save():
        temporary = private / 'http-counts.next'
        temporary.write_text(json.dumps(counts)); os.replace(temporary, private / 'http-counts.json')
    save()

    def authorize(authorization, operation):
        try:
            status, _ = rpc('authorize', {'repositoryId': REPO, 'operation': operation}, authorization)
            return 204 if status == 204 else 503
        except urllib.error.HTTPError as error:
            return error.code if error.code in (401, 403, 404) else 503
        except (OSError, ValueError, KeyError): return 503

    def read(service, discovery, body):
        # A read-only native namespace must not expose another repository or keys.
        with broker.journal.lock(REPO) as lockfd:
            backend.verify(identity)
            operation = str(uuid.uuid4())
            args = ['/usr/bin/systemd-run', '--quiet', '--wait', '--pipe', '--collect',
                    '--unit=rf-git-' + operation, '--service-type=exec', '--uid=10003', '--gid=10003']
            for value in ['NoNewPrivileges=yes', 'CapabilityBoundingSet=', 'SystemCallFilter=~ioctl', 'SystemCallErrorNumber=EPERM',
                          'ProtectSystem=strict', 'ProtectHome=yes', 'PrivateDevices=yes', 'RestrictAddressFamilies=AF_UNIX',
                          'AppArmorProfile=projectforge-native-peer-isolation',
                          'MemoryMax=268435456', 'TasksMax=32', 'RuntimeMaxSec=30', 'TimeoutStopSec=5', 'KillMode=control-group',
                          'ExitType=cgroup', 'TemporaryFileSystem=' + str(repository.parent) + ':ro',
                          'BindReadOnlyPaths=' + str(repository), 'WorkingDirectory=' + str(repository),
                          'InaccessiblePaths=/tmp /var/tmp /dev/shm /var/www /var/lib/mysql /etc/ssl/private ' + str(private) + ' ' + config['broker']['journal']]:
                args.extend(['-p', value])
            wrapper = '''import errno,fcntl,os,sys
from pathlib import Path
r=Path(sys.argv[1]); status=Path('/proc/self/status').read_text()
assert os.geteuid()==10003 and 'CapEff:\\t0000000000000000' in status and 'NoNewPrivs:\\t1' in status and 'Seccomp:\\t2' in status
assert Path('/proc/self/attr/current').read_text().strip()=='projectforge-native-peer-isolation (enforce)'
assert Path.cwd()==r and {p.name for p in r.parent.iterdir()}=={r.name}
assert not any(os.environ.get(k) for k in ('APP_KEY','DB_PASSWORD','IDENTITY_STATUS_SECRET','GIT_BROKER_SIGNING_KEY_FILE','GIT_ASKPASS'))
fd=os.open(r,os.O_RDONLY|os.O_DIRECTORY)
try:
 try: fcntl.ioctl(fd,0x401c5820,bytes(28))
 except OSError as e: assert e.errno==errno.EPERM
 else: raise ValueError('Native ioctl filter absent')
finally: os.close(fd)
os.execv('/usr/bin/git',sys.argv[2:])
'''
            args.extend(['/usr/bin/env', '-i', 'PATH=/usr/bin:/bin', 'LANG=C', 'HOME=' + str(repository),
                         'GIT_CONFIG_NOSYSTEM=1', 'GIT_CONFIG_GLOBAL=/dev/null', '/usr/bin/python3', '-I', '-c', wrapper,
                         str(repository), *read_command(repository, service, discovery)])
            counts['invocations'] += 1; counts['reads'] += 1; counts['readOperations'].append(operation); save()
            result = b.bounded_native(args, body, lockfd, operation)
            if result['exitCode'] != 0: raise ValueError('Native read failed')
            raw = base64.b64decode(result['output'], validate=True)
            return advertisement(service, raw) if discovery else raw

    def execute(handler, discovery, service, body, authorization):
        if not SERIAL.acquire(blocking=False): return handler.fail(429)
        try:
            if discovery or service == 'git-upload-pack':
                raw = read(service, discovery, body)
            else:
                try: b.receive_ref(body)
                except b.Denied: return handler.fail(403)
                before = backend.usage(identity)
                growth = int((private / 'http-growth').read_text())
                if growth not in (1024, 4194304): raise ValueError('Unapproved fixture allowance')
                _, ticket = rpc('broker/admit', {'operationId': str(uuid.uuid4()), 'repositoryId': REPO,
                                                 'beforeBytes': before, 'growthBytes': growth}, authorization, config['serviceSecret'])
                counts['invocations'] += 1; counts['receives'] += 1; save()
                result = broker.receive(ticket, body)
                _, settled = rpc('broker/finish', result['receipt'], secret=config['serviceSecret'])
                if settled['state'] != 'settled' or not result['native'] or result['native']['exitCode'] != 0:
                    return handler.fail(503)
                raw = base64.b64decode(result['native']['output'], validate=True)
            handler.send_response(200)
            handler.send_header('Content-Type', 'application/x-' + service + ('-advertisement' if discovery else '-result'))
            handler.send_header('Content-Length', str(len(raw))); handler.send_header('Cache-Control', 'no-store')
            handler.end_headers(); handler.wfile.write(raw)
        except urllib.error.HTTPError as error:
            handler.fail(error.code if error.code in (401, 403, 409, 429, 507) else 503)
        except Exception as error:
            # Unknown native/SQL outcomes retain their journal/reservation.
            diagnostic = {'type': type(error).__name__, 'reason': str(error) if isinstance(error, b.Denied) else None}
            (private / 'http-failure.json').write_text(json.dumps(diagnostic))
            handler.fail(503)
        finally: SERIAL.release()

    common = types.ModuleType('common')
    common.ROOT, common.REPO = private, REPO
    common.native, common.read_policy, common.write_policy = None, None, None
    sys.modules['common'] = common
    gateway = types.ModuleType('gateway'); gateway.execute = execute; sys.modules['gateway'] = gateway
    server = load('host_http_server', code / 'server.py')
    server.authorize_external = authorize
    os.environ['GIT_AUTHORITY_URL'] = AUTHORITY
    from http.server import ThreadingHTTPServer
    ThreadingHTTPServer(('127.0.0.1', 18444), server.Handler).serve_forever()


if __name__ == '__main__':
    if os.geteuid() != 0 or len(sys.argv) != 2: sys.exit(2)
    serve(sys.argv[1])
