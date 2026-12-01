"""Private test harness, NOT a production Git ingress or Core authority."""
import base64
import hashlib
import json
import os
import signal
import re
import ssl
import subprocess
import tempfile
import time
import urllib.request
import urllib.error
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from common import ROOT, REPO, CLEAN, native, read_policy, write_policy
import concurrency


def authorize_external(authorization, operation):
    url = os.environ.get('GIT_AUTHORITY_URL')
    if url != 'http://identity-forge:8000/api/git/authorize':
        return 503
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *_):
            return None
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect())
    request = urllib.request.Request(url, data=json.dumps({'repositoryId': REPO, 'operation': operation}).encode(),
                                     headers={'Authorization': authorization, 'Content-Type': 'application/json', 'Accept': 'application/json'})
    try:
        with opener.open(request, timeout=3) as response:
            return 204 if response.status == 204 and response.read(1) == b'' else 503
    except urllib.error.HTTPError as error:
        return error.code if error.code in (401, 403, 404) else 503
    except (OSError, ValueError):
        return 503


def prepare():
    (ROOT / 'repos').mkdir(mode=0o700)
    (ROOT / 'template').mkdir(mode=0o700)
    native(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1',
            '-subj', '/CN=I38 synthetic CA', '-addext', 'basicConstraints=critical,CA:TRUE',
            '-keyout', '/work/ca.key', '-out', '/work/ca.crt'])
    native(['openssl', 'req', '-new', '-newkey', 'rsa:2048', '-nodes', '-subj', '/CN=git-server',
            '-keyout', '/work/server.key', '-out', '/work/server.csr'])
    (ROOT / 'extensions').write_text('subjectAltName=DNS:git-server\nextendedKeyUsage=serverAuth\nbasicConstraints=CA:FALSE\n')
    native(['openssl', 'x509', '-req', '-in', '/work/server.csr', '-CA', '/work/ca.crt',
            '-CAkey', '/work/ca.key', '-CAcreateserial', '-days', '1', '-extfile', '/work/extensions', '-out', '/work/server.crt'])
    (ROOT / 'ca.key').chmod(0o600)
    (ROOT / 'server.key').chmod(0o600)
    repo = '/work/repos/' + REPO + '.git'
    native(['git', 'init', '--bare', '--initial-branch=main', '--template=/work/template', repo])
    native(['git', 'init', '--initial-branch=main', '--template=/work/template', '/work/seed'])
    (ROOT / 'seed/README.txt').write_bytes(b'I38 synthetic native Git fixture\n')
    native(['git', 'add', 'README.txt'], cwd=ROOT / 'seed')
    native(['git', '-c', 'user.name=I38 Fixture', '-c', 'user.email=fixture@invalid.test', 'commit', '-m', 'Synthetic seed'], cwd=ROOT / 'seed')
    native(['git', 'push', repo, 'HEAD:refs/heads/main'], cwd=ROOT / 'seed')
    for key, value in {'http.getanyfile': 'false', 'http.uploadpack': 'true', 'http.receivepack': 'true',
                       'receive.denyNonFastForwards': 'true', 'receive.denyDeletes': 'true',
                       'core.hooksPath': '/opt/git-spike/hooks', 'receive.maxInputSize': '1048576'}.items():
        native(['git', '--git-dir=' + repo, 'config', key, value])
    (ROOT / 'repos' / (REPO + '.git') / 'git-daemon-export-ok').touch()
    hooks = ROOT / 'repos' / (REPO + '.git') / 'hooks'
    hooks.mkdir()
    untrusted = hooks / 'pre-receive'
    untrusted.write_text('#!/bin/sh\ntouch /work/untrusted-hook-ran\nexit 0\n')
    untrusted.chmod(0o755)
    write_policy({'active': True, 'entitled': True, 'available': True, 'read': True, 'write': True, 'tokens': {}})
    (ROOT / 'invocations').write_text('0')
    concurrency.initialize()


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass  # No paths, Authorization values or backend output in diagnostics.

    def fail(self, status):
        self.send_response(status)
        if status == 401:
            self.send_header('WWW-Authenticate', 'Basic realm="I38 synthetic Git"')
        self.send_header('Content-Length', '0')
        self.send_header('Cache-Control', 'no-store')
        self.end_headers()

    def do_GET(self):
        self.execute()

    def do_POST(self):
        self.execute()

    def execute(self):
        self.connection.settimeout(5)
        match = re.fullmatch(r'/git/(' + REPO + r')\.git/(info/refs\?service=git-(upload|receive)-pack|git-(upload|receive)-pack)', self.path)
        if not match:
            return self.fail(404)
        discovery = match[3] is not None
        service = 'git-' + (match[3] or match[4]) + '-pack'
        if self.command != ('GET' if discovery else 'POST'):
            return self.fail(405)
        if any(self.headers.get(name) for name in ('X-Core-User', 'X-Remote-User', 'X-Git-Project-Root', 'X-Forwarded-User')):
            return self.fail(400)
        authorization = self.headers.get_all('Authorization', [])
        try:
            if len(authorization) != 1 or not authorization[0].startswith('Basic '):
                return self.fail(401)
            credential = base64.b64decode(authorization[0][6:], validate=True).decode('ascii')
            if not re.fullmatch(r'git:[a-f0-9]{64}', credential):
                return self.fail(401)
        except (ValueError, UnicodeError):
            return self.fail(401)
        if os.environ.get('GIT_AUTHORITY_URL'):
            status = authorize_external(authorization[0], 'write' if service == 'git-receive-pack' else 'read')
            if status != 204:
                return self.fail(status)
        else:
            policy = read_policy()
            token = policy['tokens'].get(hashlib.sha256(credential[4:].encode()).hexdigest())
            if not token or token['revoked'] or token['expires'] <= time.time():
                return self.fail(401)
            if not policy['available']:
                return self.fail(503)
            if not policy['active'] or not policy['entitled'] or token['repository'] != REPO or not policy['read']:
                return self.fail(403)
            if service == 'git-receive-pack' and (not token['write'] or not policy['write']):
                return self.fail(403)
        body = b''
        if not discovery:
            lengths = self.headers.get_all('Content-Length', [])
            if self.headers.get('Transfer-Encoding') or len(lengths) != 1 or not re.fullmatch(r'[0-9]{1,8}', lengths[0]):
                return self.fail(411)
            length = int(lengths[0])
            if length > 1048576:
                return self.fail(413)
            if self.headers.get('Content-Type') != 'application/x-' + service + '-request':
                return self.fail(415)
            body = self.rfile.read(length)
            if len(body) != length:
                return self.fail(400)
        env = {**CLEAN, 'GIT_PROJECT_ROOT': '/work/repos', 'PATH_INFO': '/' + REPO + '.git/' + ('info/refs' if discovery else service),
               'QUERY_STRING': 'service=' + service if discovery else '', 'REQUEST_METHOD': self.command,
               'CONTENT_TYPE': 'application/x-' + service + '-request', 'CONTENT_LENGTH': str(len(body)),
               'REMOTE_USER': 'synthetic-pat-actor'}
        lease = None
        if not discovery and service == 'git-receive-pack':
            lease = concurrency.reserve()
            if lease is None:
                return self.fail(429)
            env.update(RF_SPIKE_REQUEST=lease[0], RF_SPIKE_HOLD='1' if lease[1] else '0')
        concurrency.invoked()
        killed = False
        process = None
        try:
            with tempfile.TemporaryFile(dir=ROOT) as output:
                process = subprocess.Popen(['/usr/bin/timeout', '--kill-after=1', '20', '/usr/bin/prlimit', '--as=134217728',
                                         '--fsize=4194304', '--nofile=64', '--', '/usr/bin/git', 'http-backend'],
                                        stdin=subprocess.PIPE, stdout=output, stderr=subprocess.DEVNULL, env=env, start_new_session=True)
                if lease:
                    concurrency.started(lease[0], process.pid)
                process.communicate(body, timeout=23)
                killed = process.returncode != 0
                output.seek(0)
                raw = output.read(4194305)
            if process.returncode or len(raw) > 4194304:
                return self.fail(503)
            header, data = raw.split(b'\r\n\r\n', 1)
            headers = dict(line.decode('ascii').split(': ', 1) for line in header.split(b'\r\n'))
            self.send_response(int(headers.get('Status', '200').split()[0]))
            self.send_header('Content-Type', headers.get('Content-Type', 'application/octet-stream'))
            self.send_header('Content-Length', str(len(data)))
            self.send_header('Cache-Control', 'no-store')
            self.end_headers()
            self.wfile.write(data)
        except (OSError, ValueError, subprocess.TimeoutExpired):
            if process and process.poll() is None:
                os.killpg(process.pid, signal.SIGKILL)
                process.wait(timeout=3)
                killed = True
            self.fail(503)
        finally:
            if lease:
                concurrency.finished(lease[0], killed)


if __name__ == '__main__':
    prepare()
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.minimum_version = ssl.TLSVersion.TLSv1_2
    context.load_cert_chain('/work/server.crt', '/work/server.key')
    server = ThreadingHTTPServer(('0.0.0.0', 8443), Handler)
    server.socket = context.wrap_socket(server.socket, server_side=True)
    (ROOT / 'ready').touch()
    server.serve_forever()
