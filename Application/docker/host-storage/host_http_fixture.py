"""Root-SSH-only lifecycle for an attributed disposable loopback HTTP experiment."""
import base64
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import socket
import subprocess
import sys
import time
import uuid

REPO = '11111111-1111-4111-8111-111111111138'


def command(args, data=None):
    return subprocess.check_output(args, input=data, stderr=subprocess.DEVNULL, timeout=60)


def nginx_configuration(base):
    return f'''pid {base}/private/nginx.pid;
error_log /dev/null;
worker_processes 1;
user www-data;
events {{ worker_connections 32; }}
http {{
 access_log off;
 client_max_body_size 1m;
 client_body_timeout 5s;
 client_header_timeout 5s;
 client_body_temp_path {base}/nginx-body;
 proxy_temp_path {base}/nginx-proxy;
 server {{
  listen 127.0.0.1:8443 ssl;
  server_name git-server;
  ssl_certificate {base}/private/server.crt;
  ssl_certificate_key {base}/private/server.key;
  ssl_protocols TLSv1.2 TLSv1.3;
  if ($http_transfer_encoding != "") {{ return 411; }}
  location / {{
   proxy_pass http://127.0.0.1:18444;
   proxy_http_version 1.1;
   proxy_request_buffering off;
   proxy_buffering off;
   proxy_set_header Connection "";
   proxy_read_timeout 50s;
  }}
 }}
}}
'''


def load_broker(code):
    spec = importlib.util.spec_from_file_location('fixture_http_broker', code / 'quota_broker.py')
    value = importlib.util.module_from_spec(spec); spec.loader.exec_module(value)
    return value


def main(values, run_root=Path('/run')):
    assert os.geteuid() == 0
    run = values['run']; assert str(uuid.UUID(run)) == run and values['repositoryId'] == REPO
    base = run_root / ('rf-native-broker-' + run)
    private = base / 'private'; code = base / 'code'; hooks = Path('/usr/local/libexec') / ('.rf-native-broker-' + run)
    assert base.is_dir() and not base.is_symlink() and (run_root / 'rf-native-broker-project-900061.lease').read_text() == run
    identity = json.loads((private / 'identity.json').read_text())
    assert identity == {'repositoryId': REPO, 'epoch': values['epoch'], 'projectId': 900061}
    config_path = private / 'http-config.json'
    adapter_unit = 'rf-https-' + run; proxy_unit = 'rf-https-proxy-' + run
    action = values['action']
    if action == 'setup':
        assert not config_path.exists()
        for port in (8443, 18444):
            with socket.socket() as test: test.bind(('127.0.0.1', port))
        for name, encoded in values['sources'].items():
            assert name in ('host_http_adapter.py', 'server.py', 'client.py', 'askpass.py')
            target = (hooks if name == 'askpass.py' else code) / name
            assert not target.exists()
            target.write_bytes(base64.b64decode(encoded, validate=True)); target.chmod(0o755 if name == 'askpass.py' else 0o644)
        for key in ('nativeKey', 'ledgerSecret'): assert __import__('re').fullmatch('[a-f0-9]{64}', values[key])
        (private / 'key').write_text(values['nativeKey']); (private / 'key').chmod(0o600)
        (private / 'http-growth').write_text('4194304'); (private / 'http-growth').chmod(0o600)
        journal = Path('/srv/projectforge-git') / ('.verification-broker-' + run)
        hashes = {field: hashlib.sha256(path.read_bytes()).hexdigest() for field, path in [
            ('hookSha256', hooks / 'pre-receive'), ('hookProgramSha256', hooks / 'pre-receive.py'),
            ('fenceSha256', code / 'launch_fence.py'), ('gateSha256', code / 'native_gate.py'), ('workerSha256', code / 'native_worker.py')]}
        broker = {'enabled': True, 'mount': '/srv/projectforge-git', 'journal': str(journal), 'keyFile': str(private / 'key'),
                  'hooksPath': str(hooks), **hashes,
                  'stores': {REPO: {'filesystemUuid': 'e80ea97a-36a7-4111-894b-f57e97e2eb63', 'epoch': values['epoch'], 'projectId': 900061}}}
        config_path.write_text(json.dumps({'base': str(base), 'broker': broker, 'serviceSecret': values['ledgerSecret']})); config_path.chmod(0o600)
        for name in ('nginx-body', 'nginx-proxy'):
            target = base / name; target.mkdir(mode=0o700); os.chown(target, 33, 33)
        client = base / 'client'; client.mkdir(mode=0o700); os.chown(client, 10002, 10002)
        # Generate only fixture TLS material. No root-owned process executes Git.
        command(['/usr/bin/openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1', '-subj', '/CN=I38 host fixture CA',
                 '-addext', 'basicConstraints=critical,CA:TRUE', '-keyout', str(private / 'ca.key'), '-out', str(private / 'ca.crt')])
        command(['/usr/bin/openssl', 'req', '-new', '-newkey', 'rsa:2048', '-nodes', '-subj', '/CN=git-server',
                 '-keyout', str(private / 'server.key'), '-out', str(private / 'server.csr')])
        (private / 'extensions').write_text('subjectAltName=DNS:git-server\nextendedKeyUsage=serverAuth\nbasicConstraints=CA:FALSE\n')
        command(['/usr/bin/openssl', 'x509', '-req', '-in', str(private / 'server.csr'), '-CA', str(private / 'ca.crt'),
                 '-CAkey', str(private / 'ca.key'), '-CAcreateserial', '-days', '1', '-extfile', str(private / 'extensions'), '-out', str(private / 'server.crt')])
        for name in ('server.key', 'ca.key'): (private / name).chmod(0o600)
        nginx = private / 'nginx.conf'; nginx.write_text(nginx_configuration(base))
        command(['/usr/sbin/nginx', '-t', '-c', str(nginx), '-p', str(base)])
        loader = 'import sys; p=sys.argv.pop(1); exec(compile(open(p,"rb").read(),p,"exec"))'
        command(['/usr/bin/systemd-run', '--quiet', '--unit=' + adapter_unit, '-p', 'MemoryMax=268435456', '-p', 'TasksMax=32',
                 '-p', 'RuntimeMaxSec=1800', '-p', 'KillMode=control-group', '/usr/bin/python3', '-I', '-c', loader,
                 str(code / 'host_http_adapter.py'), str(config_path)])
        command(['/usr/bin/systemd-run', '--quiet', '--unit=' + proxy_unit, '-p', 'MemoryMax=134217728', '-p', 'TasksMax=16',
                 '-p', 'RuntimeMaxSec=1800', '-p', 'KillMode=control-group', '/usr/sbin/nginx', '-c', str(nginx), '-p', str(base), '-g', 'daemon off;'])
        for port in (8443, 18444):
            deadline = time.monotonic() + 10
            while True:
                try:
                    with socket.create_connection(('127.0.0.1', port), 1): break
                except OSError:
                    assert time.monotonic() < deadline; time.sleep(0.1)
        return {'certificate': (private / 'ca.crt').read_text()}
    assert config_path.is_file()
    config = json.loads(config_path.read_text())
    assert config['base'] == str(base) and config['broker']['stores'][REPO]['epoch'] == values['epoch']
    if action == 'client':
        payload = values['payload']
        assert payload['phase'] in ('allowed', 'deny', 'restored', 'read_only', 'native_pat_before', 'native_pat_after',
                                    'host_quota_prepare', 'host_quota_denied', 'host_quota_blocked', 'host_quota_retry')
        # Same normal-client journey as CI; resolver overrides are local to this
        # client process. No /etc/hosts, public DNS or system trust change.
        loader = '''import sys,types,socket,json
from pathlib import Path
root=Path(sys.argv[1]); run=sys.argv[2]; script=Path(sys.argv[3]); askpass=sys.argv[4]
original=socket.getaddrinfo
def resolve(host,*args,**kwargs): return original('127.0.0.1' if host in ('git-server','wrong-host') else host,*args,**kwargs)
socket.getaddrinfo=resolve
m=types.ModuleType('common'); m.ROOT=root; m.REPO='11111111-1111-4111-8111-111111111138'; m.OTHER='22222222-2222-4222-8222-222222222238'
m.CLEAN={'PATH':'/usr/bin:/bin','LANG':'C','HOME':str(root),'GIT_CONFIG_NOSYSTEM':'1','GIT_CONFIG_GLOBAL':'/dev/null','RF_SPIKE_HOST_RUN':run,'RF_SPIKE_TOKEN_FILE':str(root/'token'),'RF_SPIKE_ASKPASS':askpass,'GIT_CONFIG_COUNT':'2','GIT_CONFIG_KEY_0':'http.curloptResolve','GIT_CONFIG_VALUE_0':'git-server:8443:127.0.0.1','GIT_CONFIG_KEY_1':'http.curloptResolve','GIT_CONFIG_VALUE_1':'wrong-host:8443:127.0.0.1'}
sys.modules['common']=m
exec(compile(script.read_bytes(),str(script),'exec'))
'''
        args = ['/usr/bin/setpriv', '--reuid=10002', '--regid=10002', '--clear-groups', '--no-new-privs',
                '/usr/bin/python3', '-I', '-c', loader, str(base / 'client'), run, str(code / 'client.py'), str(hooks / 'askpass.py')]
        result = subprocess.run(args, input=json.dumps(payload).encode(), stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=60)
        if result.returncode:
            error = result.stderr.decode(errors='replace').strip()
            if error.startswith('Git fixture failed:') and len(error) <= 180: print(error, file=sys.stderr)
            failure = private / 'http-failure.json'
            if failure.exists(): print('Private host adapter diagnostic: ' + failure.read_text(), file=sys.stderr)
            raise ValueError('Host client outcome denied')
        output = result.stdout
        return json.loads(output)
    b = load_broker(code)
    backend = b.XfsBackend(config['broker']); ticket = {'repositoryId': REPO, **config['broker']['stores'][REPO]}
    journal = b.Journal(config['broker']['journal'])
    if action == 'growth':
        assert values['bytes'] in (1024, 4194304)
        temporary = private / 'http-growth.next'; temporary.write_text(str(values['bytes'])); temporary.chmod(0o600)
        os.replace(temporary, private / 'http-growth')
        return {'configured': True}
    if action == 'reconcile':
        pending = [row for row in journal.records() if row['phase'] != 'closed']
        assert len(pending) == 1
        broker = b.Broker((private / 'key').read_bytes(), journal, backend)
        receipt = broker.reconcile(pending[0]['operationId'])
        return {'receipt': receipt, 'allocatedBytes': backend.usage(ticket)}
    if action == 'observe':
        with journal.lock(REPO):
            backend.verify(ticket)
            rows = list(journal.records())
            return {**json.loads((private / 'http-counts.json').read_text()), 'ref': backend.main_ref(ticket),
                    'allocatedBytes': backend.usage(ticket), 'hardBytes': backend.hard_limit(ticket),
                    'operations': len(rows), 'allClosed': all(row['phase'] == 'closed' for row in rows)}
    assert action == 'stop'
    for unit in (proxy_unit, adapter_unit):
        subprocess.run(['/usr/bin/systemctl', 'stop', unit], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=15, check=False)
        status = command(['/usr/bin/systemctl', 'show', unit, '--property=ActiveState,MainPID,ControlPID,Job']).decode()
        fields = dict(line.split('=', 1) for line in status.splitlines() if '=' in line)
        assert fields.get('ActiveState') in ('inactive', 'failed') and fields.get('MainPID') == '0' and fields.get('ControlPID') == '0' and fields.get('Job') in ('0', '')
    # Confirm every attributed native launch is quiescent before disposal.
    for row in journal.records(): backend.quiesce(row)
    for operation in json.loads((private / 'http-counts.json').read_text())['readOperations']:
        assert str(uuid.UUID(operation)) == operation
        backend.quiesce({'operationId': operation})
    with journal.lock(REPO): pass
    return {'stopped': True}


if __name__ == '__main__':
    try: print(json.dumps(main(INPUT)))
    except Exception:
        print('Host HTTPS fixture denied; preserve attributed state for inspection.', file=sys.stderr)
        sys.exit(1)
