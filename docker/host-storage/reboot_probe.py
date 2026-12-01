"""Attributed disposable mount/quota probe. This program never reboots the host."""
import ctypes
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import struct
import subprocess
import sys
import uuid

MOUNT=Path('/srv/projectforge-git')
FILESYSTEM='e80ea97a-36a7-4111-894b-f57e97e2eb63'
PROJECT=900063
LIMIT=1048576
CONTENT=b'ProjectForge disposable reboot persistence probe\n'
SERVICES=['nginx','mysql','php8.3-fpm']

def require(value):
    if not value: raise ValueError('Reboot probe evidence did not verify')
def command(args): return subprocess.check_output(args,text=True,timeout=15,stderr=subprocess.DEVNULL).strip()

class Kernel:
    def guard(self):
        value=json.loads(command(['/usr/local/libexec/projectforge-verify-storage']))
        require(value['uuid']==FILESYSTEM and value['gitEnabled'] is False)
        return value
    def boot(self): return Path('/proc/sys/kernel/random/boot_id').read_text().strip()
    def healthy(self,after=False):
        for service in SERVICES:
            command(['/usr/bin/systemctl','is-active',service]); command(['/usr/bin/systemctl','is-enabled',service])
        command(['/usr/bin/systemctl','is-enabled','projectforge-storage-verify.service'])
        status=command(['/usr/bin/curl','--head','--silent','--show-error','--output','/dev/null','--write-out','%{http_code}','https://resumefolio.de'])
        require(status=='302')
        if after:
            require(command(['/usr/bin/systemctl','show','projectforge-storage-verify.service','--property=Result','--value'])=='success')
            require(int(command(['/usr/bin/systemctl','show','projectforge-storage-verify.service','--property=ExecMainStartTimestampMonotonic','--value']))>0)
        return {'services':SERVICES,'websiteStatus':302}
    def quota(self):
        raw=command(['/usr/sbin/xfs_quota','-x','-c',f'quota -p -b -v {PROJECT}',str(MOUNT)])
        if not raw: return (0,0,0)
        rows=[line.split() for line in raw.splitlines() if line.startswith('/') and line.split()[-1]==str(MOUNT)]
        require(len(rows)==1)
        return tuple(int(value.rstrip('*'))*1024 for value in rows[0][1:4])
    def provision(self,directory):
        command(['/usr/sbin/xfs_quota','-x','-c',f'project -s -p {directory} {PROJECT}',
                 '-c',f'limit -p bsoft={LIMIT} bhard={LIMIT} {PROJECT}',str(MOUNT)])
    def reset(self): command(['/usr/sbin/xfs_quota','-x','-c',f'limit -p bsoft=0 bhard=0 {PROJECT}',str(MOUNT)])
    def attributes(self,path,directory=False):
        fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|(os.O_DIRECTORY if directory else 0))
        try:
            values=bytearray(28); fcntl.ioctl(fd,0x801c581f,values,True)
            flags,_,_,project,_,_=struct.unpack('=IIIII8s',values)
            require(project==PROJECT and (not directory or flags&0x200))
        finally: os.close(fd)
    def sync(self,path):
        fd=os.open(path,os.O_DIRECTORY)
        try: require(ctypes.CDLL(None,use_errno=True).syncfs(fd)==0)
        finally: os.close(fd)

class Probe:
    def __init__(self,mount,state_root,kernel,root_uid=0,native_uid=10003,native_gid=10003):
        self.mount=Path(mount); self.state_root=Path(state_root); self.kernel=kernel
        self.root_uid,self.native_uid,self.native_gid=root_uid,native_uid,native_gid
    def paths(self,run):
        require(str(uuid.UUID(run))==run)
        require(self.mount.resolve()==self.mount and self.state_root.resolve()==self.state_root)
        require(self.state_root.stat().st_uid==self.root_uid and not self.state_root.stat().st_mode&0o022)
        return self.mount/('.verification-reboot-'+run),self.state_root/('.rf-git-reboot-'+run+'.json'),self.state_root/'.rf-git-reboot.lease'
    def write(self,path,value,exclusive=False):
        flags=os.O_WRONLY|os.O_CREAT|os.O_NOFOLLOW|(os.O_EXCL if exclusive else os.O_TRUNC)
        fd=os.open(path,flags,0o600)
        with os.fdopen(fd,'wb') as output:
            output.write(json.dumps(value,separators=(',',':')).encode()); output.flush(); os.fsync(output.fileno())
        parent=os.open(path.parent,os.O_DIRECTORY)
        try: os.fsync(parent)
        finally: os.close(parent)
    def state(self,run,source_sha):
        directory,path,lease=self.paths(run)
        metadata=path.lstat()
        require(stat.S_ISREG(metadata.st_mode) and metadata.st_uid==self.root_uid and not metadata.st_mode&0o077)
        require(lease.is_file() and not lease.is_symlink() and lease.read_text()==run)
        value=json.loads(path.read_bytes())
        require(value['run']==run and value['kind']=='forge-reboot-probe' and value['sourceSha256']==source_sha)
        return directory,path,lease,value
    def prepare(self,run,revision,source_sha):
        require(re.fullmatch('[a-f0-9]{40}',revision) and re.fullmatch('[a-f0-9]{64}',source_sha))
        directory,path,lease=self.paths(run)
        require(not directory.exists() and not path.exists() and self.kernel.quota()==(0,0,0))
        self.kernel.guard(); health=self.kernel.healthy()
        fd=os.open(lease,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
        with os.fdopen(fd,'w') as stream: stream.write(run); stream.flush(); os.fsync(stream.fileno())
        value={'kind':'forge-reboot-probe','run':run,'phase':'preparing','revision':revision,'sourceSha256':source_sha,
               'beforeBootId':self.kernel.boot(),'filesystemUuid':FILESYSTEM,'projectId':PROJECT,'gitEnabled':False}
        self.write(path,value,exclusive=True)
        directory.mkdir(mode=0o700); self.kernel.provision(directory)
        fd=os.open(directory/'probe',os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
        with os.fdopen(fd,'wb') as output:
            output.write(CONTENT); os.fchown(output.fileno(),self.native_uid,self.native_gid); output.flush(); os.fsync(output.fileno())
        parent=os.open(directory,os.O_DIRECTORY)
        try: os.fsync(parent)
        finally: os.close(parent)
        self.kernel.sync(directory)
        self.kernel.attributes(directory,True); self.kernel.attributes(directory/'probe')
        used,soft,hard=self.kernel.quota(); require(soft==LIMIT and hard==LIMIT and 0<used<=LIMIT)
        value.update(phase='prepared',allocatedBytes=used,softLimitBytes=soft,hardLimitBytes=hard,
                     contentSha256=hashlib.sha256(CONTENT).hexdigest(),health=health)
        self.write(path,value)
        return value
    def verify(self,run,source_sha):
        directory,_,_,value=self.state(run,source_sha)
        require(value['phase']=='prepared' and directory.is_dir() and not directory.is_symlink())
        self.kernel.guard(); self.kernel.attributes(directory,True); self.kernel.attributes(directory/'probe')
        fd=os.open(directory/'probe',os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
        try:
            metadata=os.fstat(fd)
            require(stat.S_ISREG(metadata.st_mode) and metadata.st_nlink==1 and metadata.st_uid==self.native_uid and metadata.st_gid==self.native_gid)
            require(os.read(fd,len(CONTENT)+1)==CONTENT)
        finally: os.close(fd)
        require(self.kernel.quota()==(value['allocatedBytes'],LIMIT,LIMIT))
        after=self.kernel.boot(); changed=after!=value['beforeBootId']
        health=self.kernel.healthy(after=changed)
        return {'run':run,'rebootObserved':changed,'beforeBootId':value['beforeBootId'],'afterBootId':after,
                'filesystemUuid':FILESYSTEM,'projectId':PROJECT,'allocatedBytes':value['allocatedBytes'],
                'softLimitBytes':LIMIT,'hardLimitBytes':LIMIT,
                'contentPreserved':True,'quotaPreserved':True,'health':health,'gitEnabled':False}
    def cleanup(self,run,source_sha):
        directory,path,lease,value=self.state(run,source_sha)
        self.kernel.guard()
        if directory.exists():
            require(not directory.is_symlink() and directory.stat().st_uid==self.root_uid)
            require({item.name for item in directory.iterdir()}<={'probe'})
            file=directory/'probe'
            if file.exists():
                require(file.is_file() and not file.is_symlink() and file.read_bytes()==CONTENT)
                self.kernel.attributes(file); file.unlink()
            directory.rmdir()
        self.kernel.reset(); require(self.kernel.quota()==(0,0,0))
        path.unlink(); lease.unlink()
        return {'run':run,'cleaned':True,'gitEnabled':False}

if __name__=='__main__':
    try:
        require(os.geteuid()==0)
        action=INPUT['action']; run=INPUT['run']; source_sha=INPUT['sourceSha256']
        require(action in ('prepare','verify','cleanup'))
        probe=Probe(MOUNT,Path('/root'),Kernel())
        result=probe.prepare(run,INPUT['revision'],source_sha) if action=='prepare' else getattr(probe,action)(run,source_sha)
        print(json.dumps(result,separators=(',',':')))
        sys.exit(2 if action=='verify' and not result['rebootObserved'] else 0)
    except Exception:
        print('Reboot probe denied; retain attributed state for inspection. No reboot was executed.',file=sys.stderr)
        sys.exit(1)
