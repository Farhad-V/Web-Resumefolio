"""Private fixture worker. Only the gateway joins its backend network."""
import json
import os
import signal
import subprocess
import tempfile
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from common import ROOT, REPO, CLEAN, native, write_policy
import concurrency

READ_SLOTS = threading.BoundedSemaphore(2)


def read_job(handler):
    if not READ_SLOTS.acquire(False):
        return handler.fail(429)
    process = None
    try:
        handler.connection.settimeout(10)
        lengths = handler.headers.get_all('Content-Length', [])
        if handler.headers.get('Authorization') or handler.headers.get('X-Git-Ledger-Service') or handler.headers.get('Transfer-Encoding') or len(lengths) != 1 or not lengths[0].isdigit() or len(lengths[0]) > 8 or int(lengths[0]) > 16777216:
            return handler.fail(400)
        raw = handler.rfile.read(int(lengths[0]))
        job = json.loads(raw)
        if len(raw) != int(lengths[0]) or not isinstance(job, dict) or set(job) != {'repositoryId', 'operation', 'revision', 'path', 'limit', 'position'} or job['repositoryId'] != REPO:
            return handler.fail(400)
        repository = ROOT / 'repos' / (REPO + '.git')
        env = {'PATH': '/usr/bin:/bin', 'LANG': 'C.UTF-8', 'HOME': str(repository)}
        with tempfile.TemporaryFile(dir=ROOT) as output:
            process = subprocess.Popen(['/usr/bin/prlimit', '--as=268435456', '--cpu=10', '--fsize=16777216', '--nofile=64', '--',
                                        '/usr/bin/python3', '-I', '/opt/git-reader/reader.py', str(repository)],
                                       cwd=repository, env=env, stdin=subprocess.PIPE, stdout=output, stderr=subprocess.DEVNULL, start_new_session=True)
            process.communicate(raw, timeout=10)
            output.seek(0)
            result = output.read(16777217)
        if process.returncode or len(result) > 16777216:
            return handler.fail(503)
        handler.send_response(200)
        handler.send_header('Content-Type', 'application/json')
        handler.send_header('Content-Length', str(len(result)))
        handler.end_headers()
        handler.wfile.write(result)
    except Exception:
        handler.fail(503)
    finally:
        if process is not None and process.poll() is None:
            os.killpg(process.pid, signal.SIGKILL)
            process.wait()
        READ_SLOTS.release()


def measure():
    root = ROOT / 'repos' / (REPO + '.git')
    total = 0
    for path in root.rglob('*'):
        if path.is_symlink():
            raise ValueError('Symlink in native store')
        if path.is_file():
            total += path.stat().st_size
    return total


def prepare():
    (ROOT / 'repos').mkdir(mode=0o700)
    (ROOT / 'template').mkdir(mode=0o700)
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
        pass

    def fail(self, status):
        self.send_response(status)
        self.send_header('Content-Length', '0')
        self.end_headers()

    def do_GET(self):
        if self.path != '/measurement':
            return self.fail(404)
        with concurrency.locked():
            idle = not concurrency.state()['leases']
            repo = ROOT / 'repos' / (REPO + '.git')
            allocated = sum(item.stat().st_blocks * 512 for item in [repo, *repo.rglob('*')])
            value = {'bytes': measure(), 'allocatedBytes': allocated, 'cleanupConfirmed': idle,
                     'mainRef': (repo / 'refs/heads/main').read_text().strip()}
        data = json.dumps(value).encode()
        self.send_response(200)
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def do_POST(self):
        self.connection.settimeout(5)
        if self.path == '/read':
            return read_job(self)
        if self.path != '/execute' or self.headers.get('Authorization') or self.headers.get('X-Git-Ledger-Service'):
            return self.fail(400)
        discovery = self.headers.get('X-Discovery') == '1'
        service = self.headers.get('X-Service')
        if service not in ('git-upload-pack', 'git-receive-pack') or self.headers.get('X-Discovery') not in ('0', '1'):
            return self.fail(400)
        length = int(self.headers.get('Content-Length', '-1'))
        if not 0 <= length <= 1048576:
            return self.fail(413)
        body = self.rfile.read(length)
        if len(body) != length:
            return self.fail(400)
        env = {**CLEAN, 'GIT_PROJECT_ROOT': '/work/repos', 'PATH_INFO': '/' + REPO + '.git/' + ('info/refs' if discovery else service),
               'QUERY_STRING': 'service=' + service if discovery else '', 'REQUEST_METHOD': 'GET' if discovery else 'POST',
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
            if lease:
                concurrency.finished(lease[0], False)
                lease = None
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
    server = ThreadingHTTPServer(('0.0.0.0', 8080), Handler)
    (ROOT / 'ready').touch()
    server.serve_forever()
