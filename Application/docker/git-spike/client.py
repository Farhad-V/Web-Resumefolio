"""Real standard-client journey; emits labels/counts only, never native diagnostics."""
import base64
import json
import ssl
import subprocess
import sys
import urllib.error
import urllib.request
from common import ROOT, CLEAN, REPO, OTHER

checks = 0


def must(ok, label):
    global checks
    checks += 1
    if not ok:
        raise AssertionError(label)


def git(args, *, token='write', cwd=ROOT, success=True, env=None):
    (ROOT / 'token').write_text(manifest['tokens'].get(token, token))
    (ROOT / 'token').chmod(0o600)
    process = subprocess.run(['/usr/bin/git', '-c', 'credential.helper=', '-c', 'http.followRedirects=false',
                              '-c', 'protocol.allow=never', '-c', 'protocol.https.allow=always', *args], cwd=cwd,
                             env={**CLEAN, 'GIT_ASKPASS': CLEAN.get('RF_SPIKE_ASKPASS', '/opt/git-spike/askpass.py'), 'GIT_TERMINAL_PROMPT': '0',
                                  'GIT_SSL_CAINFO': str(ROOT / 'ca.crt'), **(env or {})},
                             stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=15)
    must((process.returncode == 0) == success, 'Native Git expected outcome: ' + args[0])
    return process


def request(path, token='write', *, method='GET', headers=None, body=None):
    values = {} if token is None else {'Authorization': 'Basic ' + base64.b64encode(('git:' + manifest['tokens'].get(token, token)).encode()).decode()}
    values.update(headers or {})
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(context=ssl.create_default_context(cafile=str(ROOT / 'ca.crt'))))
    try:
        with opener.open(urllib.request.Request('https://git-server:8443' + path, data=body, headers=values, method=method), timeout=5) as response:
            return response.status
    except urllib.error.HTTPError as error:
        return error.code


def deny_surfaces(token, status):
    for service in ('upload', 'receive'):
        must(request(base + '/info/refs?service=git-' + service + '-pack', token) == status, 'Denied discovery ' + service)
        must(request(base + '/git-' + service + '-pack', token, method='POST',
                     headers={'Content-Type': 'application/x-git-' + service + '-pack-request'}, body=b'0000') == status,
             'Denied service ' + service)


try:
    incoming = json.load(sys.stdin)
    phase = incoming.pop('phase')
    if phase == 'allowed':
        (ROOT / 'manifest.json').write_text(json.dumps(incoming))
        (ROOT / 'manifest.json').chmod(0o600)
        (ROOT / 'ca.crt').write_text(incoming['certificate'])
    manifest = json.loads((ROOT / 'manifest.json').read_text())
    base = '/git/' + REPO + '.git'
    url = 'https://git-server:8443' + base
    if phase == 'allowed':
        for endpoint, settings in [(url, {'GIT_SSL_CAINFO': '/etc/ssl/certs/ca-certificates.crt'}),
                                   (url.replace('git-server', 'wrong-host'), {})]:
            result = git(['ls-remote', endpoint], success=False, env=settings)
            must(b'certificate' in result.stderr.lower(), 'TLS trust/hostname failure is a certificate rejection')
        git(['clone', url, str(ROOT / 'reader')], token='read')
        must((ROOT / 'reader/README.txt').read_bytes() == b'I38 synthetic native Git fixture\n', 'Clone exact seed bytes')
        git(['clone', url, str(ROOT / 'writer')])
        initial = git(['rev-parse', 'HEAD'], cwd=ROOT / 'writer').stdout.strip()
        (ROOT / 'writer/README.txt').write_bytes(b'I38 synthetic native Git fixture\nfast-forward\n')
        git(['add', 'README.txt'], cwd=ROOT / 'writer')
        git(['-c', 'user.name=I38 Fixture', '-c', 'user.email=fixture@invalid.test', 'commit', '-m', 'Fast forward'], cwd=ROOT / 'writer')
        git(['push', 'origin', 'HEAD:refs/heads/main'], cwd=ROOT / 'writer')
        head = git(['rev-parse', 'HEAD'], cwd=ROOT / 'writer').stdout.strip()
        must(head != initial, 'Push changed native object identity')
        git(['fetch', 'origin'], token='read', cwd=ROOT / 'reader')
        must(git(['rev-parse', 'origin/main'], token='read', cwd=ROOT / 'reader').stdout.strip() == head, 'Fetch exact pushed ref')
        must(git(['show', 'origin/main:README.txt'], token='read', cwd=ROOT / 'reader').stdout == (ROOT / 'writer/README.txt').read_bytes(), 'Fetch exact pushed bytes')
        git(['pull', '--ff-only', 'origin', 'main'], token='read', cwd=ROOT / 'reader')
        must(git(['rev-parse', 'HEAD'], token='read', cwd=ROOT / 'reader').stdout.strip() == head, 'Pull integrates the exact pushed commit')
        must((ROOT / 'reader/README.txt').read_bytes() == (ROOT / 'writer/README.txt').read_bytes(), 'Pull working tree matches exact pushed bytes')
        for service in ('info/refs?service=git-receive-pack', 'git-receive-pack'):
            must(request(base + '/' + service, 'read', method='GET' if service.startswith('info') else 'POST',
                         headers={'Content-Type': 'application/x-git-receive-pack-request'}, body=None if service.startswith('info') else b'0000') == 403, 'Read PAT cannot receive')
        git(['push', 'origin', 'HEAD:refs/heads/topic'], token='read', cwd=ROOT / 'writer', success=False)
        for token in (None, 'f' * 64, 'expired', 'revoked', 'other', 'browser-cookie', 'oauth-token', 'actor-jwt'):
            deny_surfaces(token, 401 if token != 'other' else 403)
        for path in (base + '/HEAD', base + '/objects/info/packs', base + '/info/refs',
                     '/git/' + OTHER + '.git/info/refs?service=git-upload-pack',
                     '/git/../' + REPO + '.git/info/refs?service=git-upload-pack',
                     base + '/%2e%2e/HEAD', '/cgi-bin/git-http-backend/' + REPO + '.git/HEAD'):
            must(request(path) == 404, 'Unselected/dumb/path entry denied')
        for header in ('X-Core-User', 'X-Remote-User', 'X-Git-Project-Root', 'X-Forwarded-User'):
            must(request(base + '/info/refs?service=git-upload-pack', headers={header: 'spoofed'}) == 400, 'Spoofed authority/header denied')
        must(request(base + '/git-upload-pack', method='GET') == 405, 'Service method enforced')
        must(request(base + '/git-upload-pack', method='POST', body=b'0000') == 415, 'Service media type enforced')
        must(request(base + '/git-receive-pack', method='POST', body=b'', headers={
            'Content-Type': 'application/x-git-receive-pack-request', 'Content-Length': '1048577'}) == 413,
             'Oversized declared pack rejected before receipt')
        must(request(base + '/git-receive-pack', method='POST', body=b'', headers={
            'Content-Type': 'application/x-git-receive-pack-request', 'Transfer-Encoding': 'chunked'}) in (400, 411),
             'Unselected chunked receipt rejected')
        git(['push', 'origin', ':refs/heads/main'], cwd=ROOT / 'writer', success=False)
        git(['push', 'origin', 'HEAD:refs/tags/forbidden'], cwd=ROOT / 'writer', success=False)
        git(['push', '--atomic', 'origin', 'HEAD:refs/heads/topic', 'HEAD:refs/tags/forbidden'], cwd=ROOT / 'writer', success=False)
        must(b'refs/heads/topic' not in git(['ls-remote', url]).stdout, 'Rejected atomic mixed push leaves no partial topic')
        git(['checkout', '--orphan', 'rewrite'], cwd=ROOT / 'writer')
        git(['-c', 'user.name=I38 Fixture', '-c', 'user.email=fixture@invalid.test', 'commit', '-m', 'Unrelated root'], cwd=ROOT / 'writer')
        git(['push', '--force', 'origin', 'HEAD:refs/heads/main'], cwd=ROOT / 'writer', success=False)
        refs = git(['ls-remote', url]).stdout
        must(head + b'\trefs/heads/main' in refs and b'refs/tags/forbidden' not in refs, 'Rejected refs remain unchanged')
        manifest['head'] = head.decode()
        (ROOT / 'manifest.json').write_text(json.dumps(manifest))
    elif phase == 'deny':
        deny_surfaces('write', incoming['status'])
        git(['ls-remote', url], success=False)
    elif phase == 'host_quota_prepare':
        git(['checkout', '-B', 'quota-case', manifest['head']], cwd=ROOT / 'writer')
        content = b''.join(__import__('hashlib').sha256(str(index).encode()).digest() for index in range(1024))
        (ROOT / 'writer/quota.bin').write_bytes(content)
        git(['add', 'quota.bin'], cwd=ROOT / 'writer')
        git(['-c', 'user.name=I38 Fixture', '-c', 'user.email=fixture@invalid.test', 'commit', '-m', 'Quota boundary'], cwd=ROOT / 'writer')
        manifest['quotaHead'] = git(['rev-parse', 'HEAD'], cwd=ROOT / 'writer').stdout.strip().decode()
        (ROOT / 'manifest.json').write_text(json.dumps(manifest))
    elif phase in ('host_quota_denied', 'host_quota_blocked'):
        git(['push', 'origin', 'HEAD:refs/heads/main'], cwd=ROOT / 'writer', success=False)
        must(manifest['head'].encode() + b'\trefs/heads/main' in git(['ls-remote', url]).stdout, 'Quota-denied ref remains unchanged')
    elif phase == 'host_quota_retry':
        git(['push', 'origin', 'HEAD:refs/heads/main'], cwd=ROOT / 'writer')
        must(manifest['quotaHead'].encode() + b'\trefs/heads/main' in git(['ls-remote', url]).stdout, 'Same quota commit accepted with sufficient allowance')
        git(['fetch', 'origin'], token='read', cwd=ROOT / 'reader')
        must(git(['show', 'origin/main:quota.bin'], token='read', cwd=ROOT / 'reader').stdout == (ROOT / 'writer/quota.bin').read_bytes(), 'Fetched quota control bytes match')
    elif phase == 'native_pat_before':
        must(manifest['head'].encode() + b'\trefs/heads/main' in git(['ls-remote', url], token='native-revocable').stdout, 'Live PAT admitted before owner revocation')
    elif phase == 'native_pat_after':
        deny_surfaces('native-revocable', 401)
        git(['ls-remote', url], token='native-revocable', success=False)
    elif phase == 'generation':
        deny_surfaces('read', 403)
        git(['ls-remote', url], token='read', success=False)
    elif phase == 'read_only':
        must(request(base + '/info/refs?service=git-upload-pack') == 200, 'Current read grant retained')
        must(request(base + '/info/refs?service=git-receive-pack') == 403, 'Revoked write grant denies discovery')
        must(request(base + '/git-receive-pack', method='POST', headers={'Content-Type': 'application/x-git-receive-pack-request'}, body=b'0000') == 403, 'Revoked write grant denies service')
    elif phase == 'restored':
        must(manifest['head'].encode() + b'\trefs/heads/main' in git(['ls-remote', url]).stdout, 'Restored synthetic authority reads unchanged ref')
    else:
        raise AssertionError('Unknown phase')
    print(json.dumps({'phase': phase, 'checks': checks}))
except Exception as error:
    # Native stderr can contain credentials and filesystem paths. Never echo it.
    print('Git fixture failed: ' + (str(error) if isinstance(error, AssertionError) else type(error).__name__), file=sys.stderr)
    sys.exit(1)
