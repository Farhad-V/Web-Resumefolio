"""Typed immutable Git reads. Run only inside the admitted one-repository namespace."""
import datetime
import json
import os
from pathlib import Path
import re
import selectors
import signal
import subprocess
import time
import uuid

MAX_NATIVE = 16 * 1024**2
MAX_PUBLIC = 8 * 1024**2
MAX_STATE = 4 * 1024**2
MAX_PREVIEW = 1024**2


class Problem(Exception):
    def __init__(self, status, code):
        self.status, self.code = status, code


def encoded(value):
    return json.dumps(value, separators=(',', ':'), ensure_ascii=True).encode()


def path_value(value):
    if not isinstance(value, str):
        raise Problem(422, 'validation_failed')
    try:
        raw = value.encode('utf-8', 'strict')
    except UnicodeError:
        raise Problem(422, 'unsupported_path')
    if len(raw) > 4096 or value.startswith('/') or re.match(r'^[A-Za-z]:', value) or '\\' in value or '\0' in value or (value and any(p in ('', '.', '..') for p in value.split('/'))):
        raise Problem(422, 'unsupported_path')
    return value


class Reader:
    def __init__(self, repository):
        self.repository = Path(repository)

    def run(self, args, data=None, allowed_exit=(0,)):
        remaining = self.deadline - time.monotonic()
        if remaining <= 0:
            raise Problem(503, 'dependency_unavailable')
        env = {'PATH': '/usr/bin:/bin', 'LANG': 'C.UTF-8', 'HOME': str(self.repository),
               'GIT_CONFIG_NOSYSTEM': '1', 'GIT_CONFIG_GLOBAL': '/dev/null',
               'GIT_NO_REPLACE_OBJECTS': '1', 'GIT_NO_LAZY_FETCH': '1', 'GIT_LITERAL_PATHSPECS': '1'}
        command = ['/usr/bin/git', '--git-dir=' + str(self.repository), '-c', 'core.hooksPath=/dev/null',
                   '-c', 'core.fsmonitor=false', '-c', 'gc.auto=0', *args]
        process = subprocess.Popen(command, cwd=self.repository, env=env, stdin=subprocess.PIPE if data is not None else subprocess.DEVNULL,
                                   stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, start_new_session=True)
        output = bytearray()
        try:
            if data is not None:
                process.stdin.write(data)
                process.stdin.close()
            with selectors.DefaultSelector() as selector:
                selector.register(process.stdout, selectors.EVENT_READ)
                while True:
                    remaining = self.deadline - time.monotonic()
                    if remaining <= 0 or not selector.select(remaining):
                        raise Problem(503, 'dependency_unavailable')
                    chunk = os.read(process.stdout.fileno(), 65536)
                    if not chunk:
                        break
                    if len(output) + len(chunk) > MAX_NATIVE:
                        raise Problem(503, 'dependency_unavailable')
                    output.extend(chunk)
            if process.wait(timeout=max(.01, self.deadline - time.monotonic())) not in allowed_exit:
                raise Problem(503, 'dependency_unavailable')
            return bytes(output)
        except (OSError, subprocess.SubprocessError):
            raise Problem(503, 'dependency_unavailable')
        finally:
            if process.poll() is None:
                os.killpg(process.pid, signal.SIGKILL)
                process.wait()
            process.stdout.close()

    def oid(self, value):
        return isinstance(value, str) and re.fullmatch('[a-f0-9]{' + str(self.oid_length) + '}', value) is not None

    def meta(self, oid, missing=404):
        result = self.run(['cat-file', '--batch-check=%(objectname) %(objecttype) %(objectsize)'], (oid + '\n').encode()).strip().split(b' ')
        if result == [oid.encode(), b'missing']:
            raise Problem(missing, 'resource_not_found' if missing == 404 else 'dependency_unavailable')
        if len(result) != 3 or result[0] != oid.encode() or result[1] not in (b'blob', b'tree', b'commit', b'tag') or not result[2].isdigit():
            raise Problem(503, 'dependency_unavailable')
        size = int(result[2])
        if size > 9007199254740991:
            raise Problem(503, 'dependency_unavailable')
        return result[1].decode(), size

    def commit(self, oid, missing=503):
        kind, size = self.meta(oid, missing)
        if kind != 'commit':
            raise Problem(404 if missing == 404 else 503, 'resource_not_found' if missing == 404 else 'dependency_unavailable')
        if size > MAX_NATIVE:
            raise Problem(503, 'dependency_unavailable')
        raw = self.run(['cat-file', 'commit', oid])
        header, separator, body = raw.partition(b'\n\n')
        if not separator:
            raise Problem(503, 'dependency_unavailable')
        tree, parents, authored = None, [], None
        for line in header.split(b'\n'):
            if line.startswith(b'tree '):
                tree = line[5:].decode('ascii', 'strict')
            elif line.startswith(b'parent '):
                parents.append(line[7:].decode('ascii', 'strict'))
            elif line.startswith(b'author '):
                match = re.fullmatch(rb'author .*> (-?[0-9]+) ([+-])([0-9]{2})([0-9]{2})', line)
                if match and int(match[3]) <= 23 and int(match[4]) <= 59:
                    try:
                        value = datetime.datetime.fromtimestamp(int(match[1]), datetime.timezone.utc)
                        authored = f'{value.year:04d}-{value.month:02d}-{value.day:02d}T{value.hour:02d}:{value.minute:02d}:{value.second:02d}Z'
                    except (ValueError, OverflowError, OSError):
                        pass
        if not self.oid(tree) or not all(self.oid(p) for p in parents):
            raise Problem(503, 'dependency_unavailable')
        try:
            subject = body.split(b'\n', 1)[0].decode('utf-8', 'strict')
        except UnicodeError:
            raise Problem(503, 'dependency_unavailable')
        return tree, {'id': oid, 'parentIds': sorted(set(parents)), 'subject': subject, 'authoredAt': authored}

    def entries(self, tree, selected=None):
        raw = self.run(['ls-tree', '-z', tree, *(['--', selected] if selected is not None else [])])
        entries = []
        for record in raw.split(b'\0'):
            if not record:
                continue
            metadata, separator, name = record.partition(b'\t')
            fields = metadata.split(b' ')
            if not separator or len(fields) != 3:
                raise Problem(503, 'dependency_unavailable')
            try:
                name = name.decode('utf-8', 'strict')
                mode, kind, oid = (v.decode('ascii', 'strict') for v in fields)
            except UnicodeError:
                raise Problem(422, 'unsupported_path')
            if '/' in name or '\\' in name or '\0' in name or name in ('', '.', '..') or len(name.encode('utf-8')) > 4096 or not self.oid(oid):
                raise Problem(422, 'unsupported_path')
            expected = {'040000': 'tree', '100644': 'blob', '100755': 'blob', '120000': 'blob', '160000': 'commit'}
            if expected.get(mode) != kind:
                raise Problem(422, 'unsupported_path')
            entries.append((name, mode, oid))
        return sorted(entries, key=lambda e: e[0].encode('utf-8'))

    def projection(self, entry, prefix, preview=False):
        name, mode, oid = entry
        path = path_value(prefix + '/' + name if prefix else name)
        kind = {'040000': 'directory', '100644': 'file', '100755': 'file', '120000': 'symlink', '160000': 'submodule'}[mode]
        size, text, state = None, None, 'metadata_only'
        if kind in ('file', 'symlink'):
            object_kind, size = self.meta(oid, 503)
            if object_kind != 'blob':
                raise Problem(503, 'dependency_unavailable')
        if preview and kind == 'file':
            if size > MAX_PREVIEW:
                state = 'too_large'
            else:
                raw = self.run(['cat-file', 'blob', oid])
                if len(raw) != size:
                    raise Problem(503, 'dependency_unavailable')
                try:
                    text = raw.decode('utf-8', 'strict') if b'\0' not in raw else None
                except UnicodeError:
                    text = None
                state = 'inline' if text is not None else 'binary'
        return {'path': path, 'name': name, 'kind': kind, 'objectId': oid, 'sizeBytes': size, 'text': text, 'contentState': state}

    def fits(self, data):
        # Public cursors are bounded URL-safe text. Reserve their complete maximum.
        return len(encoded({'data': data, 'nextCursor': 'x' * 2048})) <= MAX_PUBLIC

    def files(self, job, kind):
        tree = self.commit(job['revision'], 404)[0] if kind == 'commit' else job['revision']
        if kind not in ('commit', 'tree'):
            raise Problem(404, 'resource_not_found')
        path = job['path']
        entry = None
        prefix = ''
        for component in path.split('/') if path else []:
            found = self.entries(tree, component)
            if len(found) != 1 or found[0][0] != component:
                raise Problem(404, 'resource_not_found')
            entry = found[0]
            if entry[1] != '040000':
                if prefix + component != path:
                    raise Problem(404, 'resource_not_found')
                break
            tree = entry[2]
            prefix += component + '/'
        data = {'repositoryId': job['repositoryId'], 'revision': job['revision'], 'path': path,
                'kind': 'file' if entry and entry[1] != '040000' else 'directory', 'entries': []}
        if data['kind'] == 'file':
            if job['position'] is not None:
                raise Problem(422, 'invalid_cursor')
            parent = path.rsplit('/', 1)[0] if '/' in path else ''
            data['entries'] = [self.projection(entry, parent, True)]
            if not self.fits(data):
                raise Problem(422, 'representation_too_large')
            return {'data': data, 'position': None}
        position = job['position']
        if position is not None and (not isinstance(position, dict) or set(position) != {'after'} or not isinstance(position['after'], str)):
            raise Problem(422, 'invalid_cursor')
        after = position['after'].encode('utf-8') if position else None
        candidates = [e for e in self.entries(tree) if after is None or (path + '/' + e[0] if path else e[0]).encode('utf-8') > after]
        next_position = None
        for index, value in enumerate(candidates):
            if len(data['entries']) >= job['limit']:
                next_position = {'after': data['entries'][-1]['path']}
                break
            entry = self.projection(value, path)
            if not self.fits({**data, 'entries': [*data['entries'], entry]}):
                if not data['entries']:
                    raise Problem(422, 'representation_too_large')
                next_position = {'after': data['entries'][-1]['path']}
                break
            data['entries'].append(entry)
        return {'data': data, 'position': next_position}

    def history(self, job, kind):
        if kind != 'commit':
            raise Problem(404, 'resource_not_found')
        position = job['position'] or {'frontier': [job['revision']], 'seen': []}
        if not isinstance(position, dict) or set(position) != {'frontier', 'seen'} or not all(isinstance(position[k], list) and all(self.oid(v) for v in position[k]) for k in ('frontier', 'seen')):
            raise Problem(422, 'invalid_cursor')
        frontier, seen = list(position['frontier']), set(position['seen'])
        data = {'repositoryId': job['repositoryId'], 'revision': job['revision'], 'commits': []}
        while frontier:
            oid = frontier.pop(0)
            if oid in seen:
                continue
            if len(data['commits']) >= job['limit']:
                frontier.insert(0, oid)
                break
            _, commit = self.commit(oid, 404 if oid == job['revision'] else 503)
            if not self.fits({**data, 'commits': [*data['commits'], commit]}):
                frontier.insert(0, oid)
                if not data['commits']:
                    raise Problem(422, 'representation_too_large')
                break
            data['commits'].append(commit)
            seen.add(oid)
            frontier = [p for p in commit['parentIds'] if p not in seen] + frontier
        frontier = [oid for oid in frontier if oid not in seen]
        result = {'frontier': frontier, 'seen': sorted(seen)} if frontier else None
        if result is not None and len(encoded(result)) > MAX_STATE:
            raise Problem(409, 'cursor_unavailable')
        return {'data': data, 'position': result}

    def refs(self, job):
        if job['revision'] != '' or job['path'] != '' or job['position'] is not None:
            raise Problem(422, 'validation_failed')

        head = self.run(
            ['symbolic-ref', '--quiet', 'HEAD'],
            allowed_exit=(0, 1)
        ).strip().decode('utf-8', 'strict')

        if head and not head.startswith('refs/heads/'):
            raise Problem(503, 'dependency_unavailable')

        raw = self.run([
            'for-each-ref',
            '--sort=refname',
            '--format=%(refname)%00%(objectname)%00%(objecttype)',
            'refs/heads/',
            'refs/tags/'
        ])

        branches, tags = [], []
        default_revision = None

        for line in raw.splitlines():
            fields = line.split(b'\0')

            if len(fields) != 3:
                raise Problem(503, 'dependency_unavailable')

            ref, oid, kind = (
                fields[0].decode('utf-8', 'strict'),
                fields[1].decode('ascii', 'strict'),
                fields[2].decode('ascii', 'strict')
            )

            if not self.oid(oid):
                raise Problem(503, 'dependency_unavailable')

            if ref.startswith('refs/heads/'):
                if kind != 'commit':
                    raise Problem(503, 'dependency_unavailable')

                name = ref[len('refs/heads/'):]
                branches.append({'name': name, 'revision': oid})

                if ref == head:
                    default_revision = oid

            elif ref.startswith('refs/tags/'):
                name = ref[len('refs/tags/'):]

                if kind == 'tag':
                    peeled = self.run(
                        ['rev-parse', '--verify', oid + '^{commit}'],
                        allowed_exit=(0, 128)
                    ).strip().decode('ascii', 'strict')
                    revision = peeled if self.oid(peeled) else None
                else:
                    revision = oid if kind == 'commit' else None

                tags.append({
                    'name': name,
                    'objectId': oid,
                    'revision': revision
                })
            else:
                raise Problem(503, 'dependency_unavailable')

            if len(branches) + len(tags) > job['limit']:
                raise Problem(422, 'representation_too_large')

        if not head:
            detached = self.run(
                ['rev-parse', '--verify', 'HEAD'],
                allowed_exit=(0, 128)
            ).strip().decode('ascii', 'strict')

            if self.oid(detached):
                self.commit(detached)
                default_revision = detached
            else:
                raise Problem(503, 'dependency_unavailable')

        data = {
            'repositoryId': job['repositoryId'],
            'defaultBranch': head[len('refs/heads/'):] if head else None,
            'defaultRevision': default_revision,
            'branches': branches,
            'tags': tags
        }

        if not self.fits(data):
            raise Problem(422, 'representation_too_large')

        return {'data': data, 'position': None}

    def read(self, job):
        self.deadline = time.monotonic() + 8
        if not isinstance(job, dict) or set(job) != {'repositoryId', 'operation', 'revision', 'path', 'limit', 'position'} or job.get('operation') not in ('files', 'history', 'refs') or type(job.get('limit')) is not int or not 1 <= job['limit'] <= 100:
            raise Problem(422, 'validation_failed')
        try:
            if str(uuid.UUID(job['repositoryId'])) != job['repositoryId']:
                raise ValueError
        except (ValueError, TypeError, AttributeError):
            raise Problem(422, 'validation_failed')
        path_value(job.get('path', ''))
        revision = job.get('revision')
        if job['operation'] == 'refs':
            if revision != '' or job['path'] != '' or job['position'] is not None:
                raise Problem(422, 'validation_failed')
        elif not isinstance(revision, str) or re.fullmatch(r'[A-Fa-f0-9]{40}|[A-Fa-f0-9]{64}', revision) is None:
            raise Problem(422, 'validation_failed')
        job = {**job, 'revision': revision.lower()}
        if not self.repository.is_dir() or self.repository.is_symlink() or any((self.repository / 'objects/info' / name).exists() for name in ('alternates', 'http-alternates')):
            raise Problem(503, 'dependency_unavailable')
        self.oid_length = {'sha1': 40, 'sha256': 64}.get(self.run(['rev-parse', '--show-object-format']).strip().decode('ascii'), 0)
        if self.oid_length not in (40, 64):
            raise Problem(503, 'dependency_unavailable')
        if job['operation'] == 'refs':
            return self.refs(job)
        if len(job['revision']) != self.oid_length:
            raise Problem(422, 'validation_failed')
        kind, _ = self.meta(job['revision'])
        result = self.files(job, kind) if job['operation'] == 'files' else self.history(job, kind)
        if len(encoded(result)) > MAX_NATIVE:
            raise Problem(503, 'dependency_unavailable')
        return result


if __name__ == '__main__':
    import resource
    import sys
    try:
        if len(sys.argv) != 2 or os.geteuid() != 10003 or Path.cwd() != Path(sys.argv[1]) or {p.name for p in Path.cwd().parent.iterdir()} != {Path.cwd().name}:
            raise Problem(503, 'dependency_unavailable')
        if any(os.environ.get(key) for key in ('APP_KEY', 'DB_PASSWORD', 'IDENTITY_STATUS_SECRET', 'GIT_BROKER_SIGNING_KEY_FILE')):
            raise Problem(503, 'dependency_unavailable')
        resource.setrlimit(resource.RLIMIT_AS, (268435456, 268435456))
        resource.setrlimit(resource.RLIMIT_CPU, (10, 10))
        raw = sys.stdin.buffer.read(MAX_NATIVE + 1)
        if len(raw) > MAX_NATIVE:
            raise Problem(413, 'payload_too_large')
        result = Reader(Path(sys.argv[1])).read(json.loads(raw))
        sys.stdout.buffer.write(encoded(result))
    except Problem as error:
        sys.stdout.buffer.write(encoded({'error': {'status': error.status, 'code': error.code}}))
    except Exception:
        sys.stdout.buffer.write(encoded({'error': {'status': 503, 'code': 'dependency_unavailable'}}))
