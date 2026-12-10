"""Disabled-by-default privileged local admission broker. No listener or installer.

Only an authenticated reservation can reach a fixed native receive. Persistent
intents fence duplicates; uncertainty never frees SQL capacity or retries Git.
"""
import base64
import contextlib
import fcntl
import hashlib
import hmac
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
import tempfile
import time
import uuid

MAX_REPOSITORY = 512 * 1024**2
MAX_BODY = 64 * 1024**2
MAX_JOURNAL_RECORDS = 1000
MAX_JOURNAL_RECORD_BYTES = 16384
MAX_REPOSITORY_INODES = 100000
TICKET_FIELDS = {'v','kind','operationId','repositoryId','filesystemUuid','epoch','projectId',
                 'beforeBytes','growthBytes','expiresAt','nonce'}

class Denied(Exception):
    pass

def require(value, message):
    if not value:
        raise Denied(message)

def unique_object(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, 'Duplicate JSON field')
        result[key] = value
    return result

def parse(raw):
    return json.loads(raw, object_pairs_hook=unique_object,
                      parse_constant=lambda _: (_ for _ in ()).throw(Denied('Non-finite JSON')))

def canonical_uuid(value):
    return isinstance(value,str) and str(uuid.UUID(value)) == value

def sign(value, key):
    raw=json.dumps(value,separators=(',',':'),ensure_ascii=True).encode()
    return {'payload':base64.b64encode(raw).decode(),
            'signature':hmac.new(key,raw,hashlib.sha256).hexdigest()}

def verify(envelope, key, now):
    require(isinstance(envelope,dict) and set(envelope)=={'payload','signature'},'Invalid ticket envelope')
    encoded, signature=envelope['payload'],envelope['signature']
    require(isinstance(encoded,str) and len(encoded)<=8192 and isinstance(signature,str)
            and re.fullmatch('[a-f0-9]{64}',signature),'Invalid ticket encoding')
    raw=base64.b64decode(encoded,validate=True)
    require(hmac.compare_digest(signature,hmac.new(key,raw,hashlib.sha256).hexdigest()),'Invalid ticket signature')
    ticket=parse(raw)
    require(isinstance(ticket,dict) and set(ticket)==TICKET_FIELDS,'Invalid ticket schema')
    require(type(ticket['v']) is int and ticket['v']==1 and ticket['kind']=='receive','Wrong ticket purpose')
    for field in ('operationId','repositoryId','filesystemUuid','epoch'):
        require(canonical_uuid(ticket[field]),'Invalid resource identity')
    for field in ('projectId','beforeBytes','growthBytes','expiresAt'):
        require(type(ticket[field]) is int,'Invalid integer')
    require(0<ticket['projectId']<2**32 and 0<=ticket['beforeBytes']<=MAX_REPOSITORY
            and 1024<=ticket['growthBytes']<=MAX_REPOSITORY
            and (ticket['beforeBytes']+ticket['growthBytes'])<=MAX_REPOSITORY
            and ticket['beforeBytes']%1024==0 and ticket['growthBytes']%1024==0,'Unbounded allocation')
    require(now<ticket['expiresAt']<=now+120,
            'Admission deadline expired or clock differs (remaining seconds: '+str(ticket['expiresAt']-now)+')')
    require(isinstance(ticket['nonce'],str) and re.fullmatch('[a-f0-9]{64}',ticket['nonce']),'Invalid nonce')
    return ticket,hashlib.sha256(raw).hexdigest()

def receive_ref(body):
    """Bind the sole native command, never interpret or unpack client objects."""
    require(len(body)>=8 and re.fullmatch(b'[a-fA-F0-9]{4}',body[:4]),'Missing native command')
    length=int(body[:4],16)
    require(4<length<=4096 and body[length:length+4]==b'0000','Exactly one bounded ref command is required')
    match=re.fullmatch(rb'([a-f0-9]{40}) ([a-f0-9]{40}) refs/heads/main(?:\x00[\x20-\x7e]*)?\n?',body[4:length])
    require(match is not None and match[2]!=b'0'*40,'Only a non-deleting main update is admitted')
    return (None if match[1]==b'0'*40 else match[1].decode()),match[2].decode()

class Journal:
    """The caller supplies a root-verified directory; no client chooses a path."""
    def __init__(self, path):
        self.path=Path(path)
    @contextlib.contextmanager
    def lock(self, repository):
        with (self.path/(repository+'.lock')).open('a') as lock:
            os.chmod(lock.name,0o600)
            try: fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
            except BlockingIOError as error: raise Denied('Native owner or launch client still holds the fence') from error
            yield lock.fileno()
    def records(self):
        for count,path in enumerate(self.path.glob('*.json'),1):
            require(count<=MAX_JOURNAL_RECORDS,'Journal inventory capacity exceeded')
            yield self.read_record(path)
    def read_record(self,path):
        with path.open('rb') as stream: raw=stream.read(MAX_JOURNAL_RECORD_BYTES+1)
        require(len(raw)<=MAX_JOURNAL_RECORD_BYTES,'Journal record size exceeded')
        return parse(raw)
    def load(self,operation):
        require(canonical_uuid(operation),'Invalid operation')
        path=self.path/(operation+'.json')
        require(path.is_file(),'Unknown operation')
        row=self.read_record(path)
        require(row['operationId']==operation,'Journal identity differs')
        return row
    @contextlib.contextmanager
    def gate_lock(self,operation):
        with (self.path/(operation+'.gate.lock')).open('a') as lock:
            os.chmod(lock.name,0o600)
            fcntl.flock(lock,fcntl.LOCK_EX)
            yield
    def save(self, row):
        with self.gate_lock(row['operationId']): self.save_locked(row)
    def save_locked(self,row):
        raw=json.dumps(row,separators=(',',':')).encode()
        require(len(raw)<=MAX_JOURNAL_RECORD_BYTES,'Journal record size exceeded')
        final=self.path/(row['operationId']+'.json')
        fd, temporary=tempfile.mkstemp(prefix='.intent-',dir=self.path)
        try:
            with os.fdopen(fd,'wb') as output:
                output.write(raw); output.flush(); os.fsync(output.fileno())
            os.replace(temporary,final)
            directory=os.open(self.path,os.O_DIRECTORY)
            try: os.fsync(directory)
            finally: os.close(directory)
        finally:
            if os.path.exists(temporary): os.unlink(temporary)

class Broker:
    def __init__(self, key, journal, backend, clock=time.time):
        self.key,self.journal,self.backend,self.clock=key,journal,backend,clock
    def receive(self, envelope, body):
        require(isinstance(body,bytes) and len(body)<=MAX_BODY,'Native input bound exceeded')
        ticket,digest=verify(envelope,self.key,int(self.clock()))
        before_ref,target=receive_ref(body)
        with self.journal.lock(ticket['repositoryId']) as lockfd:
            # Serialize only inventory admission/intent persistence across repos.
            # Existing receipts and reconciliation remain usable at the limit.
            with self.journal.gate_lock('admission'):
                rows=list(self.journal.records())
                require(not any(row['operationId']==ticket['operationId'] for row in rows),'Operation is consumed; inspect instead of replaying')
                require(len(rows)<MAX_JOURNAL_RECORDS,'Journal admission capacity reached; preserve records and review capacity')
                require(not any(row['repositoryId']==ticket['repositoryId'] and row['phase']!='closed' for row in rows),'Repository has unresolved native ownership')
                self.backend.verify(ticket)
                self.backend.receive_ready(ticket)
                require(self.backend.usage(ticket)==ticket['beforeBytes'],'Allocated baseline drift')
                require(self.backend.main_ref(ticket)==before_ref,'Native ref baseline drift')
                row={**ticket,'ticketDigest':digest,'phase':'intent','bootId':self.backend.boot_id(),
                     'launchFenceVersion':1,'refBefore':before_ref,'refTarget':target}
                self.journal.save(row)  # Durable before quota or native side effects.
            result=None
            try:
                ceiling=ticket['beforeBytes']+ticket['growthBytes']
                self.backend.limit(ticket,ceiling)
                require(self.backend.hard_limit(ticket)==ceiling,'Kernel did not confirm the reservation ceiling')
                require(self.backend.usage(ticket)==ticket['beforeBytes'],'Allocation changed during admission')
                require(int(self.clock())<ticket['expiresAt'],'Admission expired before native start')
                row['phase']='launching'; self.journal.save(row)
                result=self.backend.launch(ticket,body,lockfd)
                require(result['exitCode']==0,'Native outcome requires reconciliation')
                self.backend.durable(ticket)
                after=self.backend.usage(ticket)
                require(0<=after<=ceiling and after%1024==0,'Native allocation exceeded its reservation')
                # Zero means unlimited in XFS. The one-KiB floor is never a new
                # admission: there is no live native unit, and replay stays fenced.
                frozen=max(1024,after)
                self.backend.limit(ticket,frozen)
                require(self.backend.hard_limit(ticket)==frozen,'Post-native fence was not confirmed')
                self.backend.durable(ticket)
                require(self.backend.usage(ticket)==after,'Allocation changed after native exit')
                row.update(phase='closed',afterBytes=after); self.journal.save(row)
            except Exception:
                row['phase']='uncertain'; self.journal.save(row)
            return {'receipt':self.receipt(row),'native':result}
    def receipt(self,row):
        closed=row['phase']=='closed'
        value={'v':1,'kind':'receipt','operationId':row['operationId'],'ticketDigest':row['ticketDigest'],
               'state':'closed' if closed else 'uncertain','fenced':closed}
        if closed: value['afterBytes']=row['afterBytes']
        if 'recoveryOutcome' in row:
            value.update(recoveryOutcome=row['recoveryOutcome'],refBefore=row['refBefore'],refAfter=row['refAfter'])
        return sign(value,self.key)
    def inspect(self, operation):
        require(canonical_uuid(operation),'Invalid operation')
        rows=[row for row in self.journal.records() if row['operationId']==operation]
        require(len(rows)==1,'Unknown operation')
        # Never launches, changes quotas, cleans payloads or frees SQL charges.
        return self.receipt(rows[0])
    def reconcile(self,operation):
        row=self.journal.load(operation)
        require(canonical_uuid(row['repositoryId']),'Invalid journal repository')
        with self.journal.lock(row['repositoryId']):
            row=self.journal.load(operation)
            if row['phase']=='closed': return self.receipt(row)
            require(row.get('launchFenceVersion')==1 and row.get('bootId')==self.backend.boot_id(),
                    'Legacy launch or changed boot requires reviewed recovery')
            require(row['phase'] in ('intent','launching','running','uncertain','reconciling'), 'Unknown native phase')
            require(row.get('refBefore') is None or re.fullmatch('[a-f0-9]{40}',row['refBefore']), 'Missing ref baseline')
            require(re.fullmatch('[a-f0-9]{40}',row.get('refTarget','')), 'Missing target ref')
            # Serialized with the root ExecCondition: no queued or restarted
            # launch can consume a permit after this durable transition.
            row['phase']='reconciling'; self.journal.save(row)
            self.backend.quiesce(row)
            self.backend.verify(row)
            self.backend.durable(row)
            current=self.backend.main_ref(row)
            require(current in (row['refBefore'],row['refTarget']),'Unexpected ref; preserve and investigate')
            after=self.backend.usage(row)
            require(0<=after<=row['beforeBytes']+row['growthBytes'] and after%1024==0,'Unreconciled allocation')
            frozen=max(1024,after)
            self.backend.limit(row,frozen)
            require(self.backend.hard_limit(row)==frozen,'Recovery quota readback differs')
            self.backend.durable(row)
            require(self.backend.usage(row)==after and self.backend.main_ref(row)==current,'Store changed during recovery')
            row.update(phase='closed',afterBytes=after,refAfter=current,
                       recoveryOutcome='unchanged' if current==row['refBefore'] else 'target-ref-observed')
            self.journal.save(row)
            return self.receipt(row)

# Production adapter: all configuration/mappings are root-owned; neither paths,
# commands, units, quota IDs nor secrets are supplied by an HTTP/native caller.
def private_file(path):
    path=Path(path)
    for parent in [path,*path.parents]:
        metadata=parent.lstat()
        require(not stat.S_ISLNK(metadata.st_mode) and metadata.st_uid==0 and not metadata.st_mode&0o022,'Untrusted broker configuration path')
    return path

class XfsBackend:
    def __init__(self, config):
        self.config=config
        self.mount=config['mount']
    def command(self,args):
        return subprocess.check_output(args,timeout=30,text=True,stderr=subprocess.DEVNULL,
            env={'PATH':'/usr/sbin:/usr/bin:/sbin:/bin','LC_ALL':'C'}).strip()
    def store(self,ticket):
        store=self.config['stores'][ticket['repositoryId']]
        require(store['filesystemUuid']==ticket['filesystemUuid'] and store['epoch']==ticket['epoch']
                and store['projectId']==ticket['projectId'],'Store identity/epoch differs')
        path=Path(self.mount)/'repositories'/(ticket['repositoryId']+'.git')
        require(path.is_dir() and not path.is_symlink() and path.resolve()==path,'Untrusted repository root')
        require(path.parent.lstat().st_uid==0 and not path.parent.lstat().st_mode&0o022,'Repository namespace is writable')
        return path
    def verify(self,ticket):
        require(self.config.get('enabled') is True and self.mount == '/srv/projectforge-git','Broker disabled or wrong mount')
        self.command(['/usr/local/libexec/projectforge-verify-storage'])
        fs=parse(self.command(['/usr/bin/findmnt','--json','--mountpoint',self.mount,'--output','UUID,FSTYPE']))['filesystems']
        require(len(fs)==1 and fs[0]['uuid']==ticket['filesystemUuid'] and fs[0]['fstype']=='xfs','Wrong native filesystem')
        path=self.store(ticket)
        require(path.lstat().st_uid==10003,'Wrong native owner')
        self.project_tree(path,ticket['projectId'])
        self.verify_inode_limit(ticket)
        helper=private_file(Path(__file__).with_name('launch_fence.py'))
        require(hashlib.sha256(helper.read_bytes()).hexdigest()==self.config['fenceSha256'],'Launch fence helper differs')
        gate=private_file(Path(__file__).with_name('native_gate.py'))
        require(hashlib.sha256(gate.read_bytes()).hexdigest()==self.config['gateSha256'],'Native start gate differs')
        worker=private_file(Path(__file__).with_name('native_worker.py'))
        require(hashlib.sha256(worker.read_bytes()).hexdigest()==self.config['workerSha256'],'Native wrapper differs')
        hook=private_file(self.config['hooksPath'])
        require(hook.is_dir(),'Image-owned hook directory missing')
        content=private_file(hook/'pre-receive').read_bytes()
        require(hashlib.sha256(content).hexdigest()==self.config['hookSha256'],'Image-owned ref hook differs')
        program=private_file(hook/'pre-receive.py').read_bytes()
        require(hashlib.sha256(program).hexdigest()==self.config['hookProgramSha256'],'Image-owned ref policy differs')
    def project_tree(self,path,project):
        import struct
        expected_device=os.stat(self.mount).st_dev
        count=0
        def observe(fd,is_directory):
            nonlocal count
            count+=1
            require(count<=MAX_REPOSITORY_INODES,'Native metadata scan bound exceeded')
            require(os.fstat(fd).st_dev==expected_device,'Repository crosses a filesystem boundary')
            attributes=bytearray(28)
            fcntl.ioctl(fd,0x801c581f,attributes,True)
            flags,_,_,actual,_,_=struct.unpack('=IIIII8s',attributes)
            require(actual==project and (not is_directory or flags&0x200),'Project inheritance is incomplete')
        for _,directories,files,rootfd in os.fwalk(path,follow_symlinks=False):
            observe(rootfd,True)
            for name in directories+files:
                metadata=os.stat(name,dir_fd=rootfd,follow_symlinks=False)
                require(stat.S_ISREG(metadata.st_mode) or stat.S_ISDIR(metadata.st_mode),'Unexpected repository inode')
            for name in files:
                fd=os.open(name,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK,dir_fd=rootfd)
                try: observe(fd,False)
                finally: os.close(fd)
    def receive_ready(self,ticket):
        path=self.store(ticket)
        # A measured, closed accounting operation is not a repository repair.
        # Keep ambiguous bytes and deny a new writer until reviewed remediation.
        require(not any(path.rglob('*.lock')) and not any((path/'objects').glob('incoming-*')),
                'Retained lock or quarantine requires reviewed repair')
    def quota(self,ticket):
        text=self.command(['/usr/sbin/xfs_quota','-x','-c',f'quota -p -b -v {ticket["projectId"]}',self.mount])
        rows=[line.split() for line in text.splitlines() if line.startswith('/') and line.split()[-1]==self.mount]
        require(len(rows)==1,'Project quota observation failed')
        return rows[0]
    def verify_inode_limit(self,ticket):
        text=self.command(['/usr/sbin/xfs_quota','-x','-c',f'quota -p -i -v {ticket["projectId"]}',self.mount])
        rows=[line.split() for line in text.splitlines() if line.startswith('/') and line.split()[-1]==self.mount]
        require(len(rows)==1,'Project inode observation failed')
        used,hard=int(rows[0][1].rstrip('*')),int(rows[0][3])
        require(0<hard<=MAX_REPOSITORY_INODES and used<=hard,'Required bounded inode quota missing or exceeded')
    def usage(self,ticket): return int(self.quota(ticket)[1].rstrip('*'))*1024
    def hard_limit(self,ticket): return int(self.quota(ticket)[3])*1024
    def limit(self,ticket,amount):
        require(type(amount) is int and 1024<=amount<=MAX_REPOSITORY and amount%1024==0,'Invalid quota fence')
        self.command(['/usr/sbin/xfs_quota','-x','-c',f'limit -p bsoft={amount} bhard={amount} {ticket["projectId"]}',self.mount])
    def durable(self,ticket):
        import ctypes
        fd=os.open(self.store(ticket),os.O_RDONLY|os.O_DIRECTORY)
        try:
            libc=ctypes.CDLL(None,use_errno=True)
            if libc.syncfs(fd)!=0:
                raise OSError(ctypes.get_errno(),'Native filesystem flush failed')
        finally: os.close(fd)
    def boot_id(self): return Path('/proc/sys/kernel/random/boot_id').read_text().strip()
    def main_ref(self,ticket):
        path=self.store(ticket)
        def bounded(file,maximum):
            try: fd=os.open(file,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
            except FileNotFoundError: return None
            try:
                require(stat.S_ISREG(os.fstat(fd).st_mode),'Invalid ref inode')
                with os.fdopen(fd,'rb',closefd=False) as stream: raw=stream.read(maximum+1)
                require(len(raw)<=maximum,'Ref metadata bound exceeded')
                return raw
            finally: os.close(fd)
        # Parent directories were verified by the bounded project walk after
        # native quiescence. Root never executes Git or repository configuration.
        loose=bounded(path/'refs/heads/main',128)
        if loose is not None:
            require(re.fullmatch(b'[a-f0-9]{40}\n?',loose),'Invalid loose main ref')
            return loose.strip().decode()
        packed=bounded(path/'packed-refs',1024*1024)
        result=None
        for line in (packed or b'').splitlines():
            if line.startswith((b'#',b'^')): continue
            match=re.fullmatch(rb'([a-f0-9]{40}) refs/heads/main',line)
            require(match is not None and result is None,'Unexpected packed refs require review')
            result=match[1].decode()
        return result
    def quiesce(self,ticket):
        unit='rf-git-'+ticket['operationId']+'.service'
        stopped=subprocess.run(['/usr/bin/systemctl','stop',unit],timeout=15,check=False,
                               stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        observed=subprocess.run(['/usr/bin/systemctl','show',unit,'--property=LoadState,ActiveState,SubState,MainPID,ControlPID,ControlGroup,Job'],
                                timeout=10,check=False,stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,text=True)
        require(observed.returncode in (0,4),'Native unit observation failed')
        fields=dict(line.split('=',1) for line in observed.stdout.splitlines() if '=' in line)
        require(fields.get('LoadState') in ('loaded','not-found') and fields.get('ActiveState') in ('inactive','failed')
                and fields.get('MainPID')=='0' and fields.get('ControlPID')=='0'
                and fields.get('Job') in ('','0'),'Native worker or job remains')
        require(stopped.returncode==0 or fields.get('LoadState')=='not-found','Native stop was not confirmed')
        group=fields.get('ControlGroup')
        require(group is not None,'Missing cgroup observation')
        if group:
            root=Path('/sys/fs/cgroup'); directory=root/group.lstrip('/')
            require(directory.resolve().is_relative_to(root),'Invalid native cgroup')
            if directory.exists():
                events=dict(line.split() for line in (directory/'cgroup.events').read_text().splitlines())
                require(events.get('populated')=='0','Native descendants remain')
    def launch(self,ticket,body,lockfd):
        path=self.store(ticket)
        # A separate helper holds the inherited open-file-description lock
        # while systemd-run is queued/running, even if this broker is SIGKILLed.
        args=[sys.executable,str(Path(__file__).with_name('launch_fence.py')),str(lockfd),'/usr/bin/systemd-run','--quiet','--wait','--pipe',
              '--unit=rf-git-'+ticket['operationId'],'--service-type=exec','--uid=10003','--gid=10003']
        gate='ExecCondition=+/usr/bin/python3 '+str(Path(__file__).with_name('native_gate.py'))+' '+self.config['journal']+' '+ticket['operationId']
        properties=[gate,'Restart=no','TimeoutStartSec=10','ExitType=cgroup','KillMode=control-group','RuntimeMaxSec=30','TimeoutStopSec=5',
                    'MemoryMax=268435456','TasksMax=32','LimitNOFILE=64','NoNewPrivileges=yes','CapabilityBoundingSet=',
                    'SystemCallFilter=~ioctl','SystemCallErrorNumber=EPERM','ProtectSystem=strict','ProtectHome=yes',
                    'PrivateDevices=yes','RestrictAddressFamilies=AF_UNIX','AppArmorProfile=projectforge-native-peer-isolation',
                    'InaccessiblePaths=/tmp /var/tmp /dev/shm /var/www /var/lib/mysql /etc/ssl/private '+self.config['journal'],
                    'TemporaryFileSystem='+str(path.parent)+':ro','BindPaths='+str(path),
                    'ReadWritePaths='+str(path),'WorkingDirectory='+str(path)]
        for value in properties: args.extend(['-p',value])
        args.extend(['/usr/bin/env','-i','PATH=/usr/bin:/bin','LANG=C','HOME='+str(path),
                     'TMPDIR='+str(path),'GIT_CONFIG_NOSYSTEM=1','GIT_CONFIG_GLOBAL=/dev/null',
                     '/usr/bin/python3','-I','-c','import sys; p=sys.argv.pop(1); exec(compile(open(p,"rb").read(),p,"exec"))',
                     str(Path(__file__).with_name('native_worker.py')),self.config['hooksPath'],str(path)])
        # Native output is streamed with a hard aggregate bound; no root temp
        # file or unbounded communicate() capture can bypass allocation budgets.
        return bounded_native(args,body,lockfd,ticket['operationId'])

def bounded_native(args,body,lockfd,operation,*,output_bytes=262144):
    require(output_bytes in (262144,16777216),'Unknown native output budget')
    import selectors
    process=subprocess.Popen(args,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,
                             pass_fds=(lockfd,),start_new_session=True)
    selector=selectors.DefaultSelector()
    for stream,event in [(process.stdin,selectors.EVENT_WRITE),(process.stdout,selectors.EVENT_READ),(process.stderr,selectors.EVENT_READ)]:
        os.set_blocking(stream.fileno(),False); selector.register(stream,event)
    sent=0; output=bytearray(); diagnostic=0; deadline=time.monotonic()+40
    try:
        while selector.get_map():
            require(time.monotonic()<deadline,'Native deadline exceeded')
            for key,mask in selector.select(0.1):
                stream=key.fileobj
                if stream is process.stdin:
                    try: sent+=os.write(stream.fileno(),body[sent:sent+16384])
                    except BrokenPipeError: sent=len(body)
                    if sent==len(body): selector.unregister(stream); stream.close()
                else:
                    chunk=os.read(stream.fileno(),8192)
                    if not chunk: selector.unregister(stream); stream.close(); continue
                    if stream is process.stdout: output.extend(chunk)
                    else: diagnostic+=len(chunk)
                    require(len(output)+diagnostic<=output_bytes,'Native output bound exceeded')
        code=process.wait(timeout=5)
        return {'exitCode':code,'output':base64.b64encode(output).decode()}
    except Exception:
        # Stop the fixed unit while the launch-client fence is still owned.
        # An unknown stop/transport result retains the journal and SQL charge.
        try:
            subprocess.run(['/usr/bin/systemctl','stop','rf-git-'+operation+'.service'],timeout=10,
                           stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,check=False)
        finally:
            for stream in (process.stdin,process.stdout,process.stderr):
                if not stream.closed: stream.close()
            # Never kill the launch fence to make an uncertain stop look done.
            # The service deadline still bounds native work; SQL stays charged.
            try: process.wait(timeout=5)
            except subprocess.TimeoutExpired: pass
        raise
    finally:
        selector.close()


def main():
    require(os.geteuid()==0,'Only the local privileged adapter may run this command')
    config=parse(private_file('/etc/projectforge/quota-broker.json').read_bytes())
    require(config.get('enabled') is True,'Broker disabled')
    require(config.get('mount') == '/srv/projectforge-git' and config.get('journal') == '/srv/projectforge-git/.broker-journal'
            and config.get('hooksPath') == '/usr/local/libexec/projectforge-quota-hooks'
            and config.get('keyFile') == '/etc/projectforge/quota-broker.key','Unapproved broker paths')
    key=private_file(config['keyFile']).read_bytes().strip()
    require(re.fullmatch(b'[a-f0-9]{64}',key) is not None,'Invalid purpose signing key')
    require(not private_file(config['keyFile']).stat().st_mode&0o077,'Signing key is not private')
    directory=private_file(config['journal'])
    require(directory.is_dir() and not directory.stat().st_mode&0o077,'Native journal is not private')
    broker=Broker(key,Journal(directory),XfsBackend(config))
    if len(sys.argv)==3 and sys.argv[1] in ('inspect','reconcile'):
        result=getattr(broker,sys.argv[1])(sys.argv[2])
    else:
        require(len(sys.argv)==1,'No command/path overrides are accepted')
        envelope=sys.stdin.buffer.readline(8193)
        require(len(envelope)<=8192 and envelope.endswith(b'\n'),'Ticket framing bound exceeded')
        body=sys.stdin.buffer.read(MAX_BODY+1)
        result=broker.receive(parse(envelope),body)
    print(json.dumps(result,separators=(',',':')))

if __name__=='__main__':
    try: main()
    except Exception:
        print('Native quota admission denied; inspect retained SQL/journal state before retry.',file=sys.stderr)
        sys.exit(1)
