"""Purpose-separated, one-use native read admission. No caller-supplied host paths."""
import hashlib
import hmac
import json
from pathlib import Path
import re
import sqlite3
from contextlib import closing
import threading
import time
import uuid

MAX_BYTES = 16 * 1024**2
FIELDS = {'v', 'kind', 'operationId', 'actorId', 'repositoryId', 'filesystemUuid', 'epoch', 'projectId',
          'expiresAt', 'nonce', 'operation', 'revision', 'path', 'limit', 'position'}


class Denied(Exception):
    pass


def require(value):
    if not value:
        raise Denied('Native read admission denied.')


def unique(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result)
        result[key] = value
    return result


def parse(raw):
    return json.loads(raw, object_pairs_hook=unique, parse_constant=lambda _: require(False))


def canonical_uuid(value):
    try:
        return isinstance(value, str) and str(uuid.UUID(value)) == value
    except ValueError:
        return False


def signing_key(key):
    require(isinstance(key, bytes) and re.fullmatch(b'[a-f0-9]{64}', key) is not None)
    return hmac.new(key, b'projectforge-api-read-v1', hashlib.sha256).digest()


class Nonces:
    def __init__(self, path):
        self.path = Path(path)
        require(not self.path.is_symlink() and self.path.parent.is_dir())
        with closing(sqlite3.connect(self.path)) as db, db:
            db.execute('CREATE TABLE IF NOT EXISTS reads (nonce TEXT PRIMARY KEY, expires INTEGER NOT NULL)')
        self.path.chmod(0o600)

    def claim(self, nonce, expires, now):
        try:
            with closing(sqlite3.connect(self.path, timeout=1)) as db, db:
                db.execute('BEGIN IMMEDIATE')
                db.execute('DELETE FROM reads WHERE expires <= ?', (now,))
                require(db.execute('SELECT COUNT(*) FROM reads').fetchone()[0] < 4096)
                db.execute('INSERT INTO reads VALUES (?, ?)', (nonce, expires))
        except sqlite3.IntegrityError:
            raise Denied('Native read admission denied.')


class Broker:
    def __init__(self, key, stores, nonces, backend):
        self.key = signing_key(key)
        self.stores, self.nonces, self.backend = stores, nonces, backend

    def read(self, raw, signature, now=None):
        now = int(time.time()) if now is None else now
        require(isinstance(raw, bytes) and len(raw) <= MAX_BYTES and isinstance(signature, str) and re.fullmatch('[a-f0-9]{64}', signature) is not None)
        require(hmac.compare_digest(hmac.new(self.key, raw, hashlib.sha256).hexdigest(), signature))
        job = parse(raw)
        require(isinstance(job, dict) and set(job) == FIELDS and job['v'] == 1 and type(job['v']) is int and job['kind'] == 'repository-read')
        require(all(canonical_uuid(job[key]) for key in ('operationId', 'actorId', 'repositoryId', 'filesystemUuid', 'epoch')))
        require(type(job['projectId']) is int and 0 < job['projectId'] <= 4294967295)
        store = self.stores.get(job['repositoryId'])
        require(isinstance(store, dict) and all(job[key] == store.get(key) for key in ('filesystemUuid', 'epoch', 'projectId')))
        require(type(job['expiresAt']) is int and now < job['expiresAt'] <= now + 30 and isinstance(job['nonce'], str) and re.fullmatch('[a-f0-9]{64}', job['nonce']) is not None)
        require(job['operation'] in ('files', 'history', 'refs') and type(job['limit']) is int and 1 <= job['limit'] <= 100)
        if job['operation'] == 'refs':
            require(job['revision'] == '' and job['path'] == '' and job['position'] is None)
        else:
            require(isinstance(job['revision'], str) and re.fullmatch('[A-Fa-f0-9]{40}|[A-Fa-f0-9]{64}', job['revision']) is not None)
        require(isinstance(job['path'], str) and len(job['path'].encode('utf-8')) <= 4096 and (job['operation'] != 'history' or job['path'] == ''))
        require(job['position'] is None or isinstance(job['position'], dict))
        self.nonces.claim(job['nonce'], job['expiresAt'], now)
        result = self.backend(job)
        require(isinstance(result, bytes) and len(result) <= MAX_BYTES)
        return result


def handler(broker):
    from http.server import BaseHTTPRequestHandler
    slots = threading.BoundedSemaphore(2)

    class Handler(BaseHTTPRequestHandler):
        def log_message(self, *_):
            pass

        def fail(self, status):
            self.send_response(status)
            self.send_header('Content-Length', '0')
            self.send_header('Cache-Control', 'no-store')
            self.end_headers()

        def do_POST(self):
            if self.path != '/api/read':
                return self.fail(404)
            if not slots.acquire(False):
                return self.fail(429)
            try:
                self.connection.settimeout(10)
                lengths = self.headers.get_all('Content-Length', [])
                signatures = self.headers.get_all('X-Forge-Read-Signature', [])
                require(not self.headers.get('Transfer-Encoding') and len(lengths) == 1 and re.fullmatch('[0-9]{1,8}', lengths[0]) is not None)
                require(len(signatures) == 1 and self.headers.get('Content-Type') == 'application/json' and int(lengths[0]) <= MAX_BYTES)
                raw = self.rfile.read(int(lengths[0]))
                require(len(raw) == int(lengths[0]))
                result = broker.read(raw, signatures[0])
                self.send_response(200)
                self.send_header('Content-Type', 'application/json')
                self.send_header('Content-Length', str(len(result)))
                self.send_header('Cache-Control', 'no-store')
                self.end_headers()
                self.wfile.write(result)
            except Denied:
                self.fail(401)
            except Exception:
                self.fail(503)
            finally:
                slots.release()
    return Handler
