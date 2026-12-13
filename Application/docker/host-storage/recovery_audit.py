"""Read-only recovery-point diagnostics. No copy, restore, Git, quota or SQL writes.

A match establishes consistency with supplied, externally pinned evidence only.
It never establishes current authority, freshness, quiescence or admission readiness.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import sys
import uuid

MAX_BYTES=512*1024**2
MAX_FILES=100000
MAX_ROWS=1000
MAX_JSON=16*1024**2
JOURNAL_FIELDS={'operationId','repositoryId','filesystemUuid','epoch','projectId','ticketDigest',
                'phase','bootId','launchFenceVersion','beforeBytes','growthBytes','afterBytes',
                'refBefore','refTarget','refAfter','recoveryOutcome'}

class Denied(Exception): pass
def require(value,message):
    if not value: raise Denied(message)
def canonical(value): return json.dumps(value,sort_keys=True,separators=(',',':'),ensure_ascii=True).encode()
def digest(value): return hashlib.sha256(canonical(value)).hexdigest()
def parse(raw):
    require(len(raw)<=MAX_JSON,'JSON budget exceeded')
    def unique(pairs):
        result={}
        for key,value in pairs:
            require(key not in result,'Duplicate JSON field'); result[key]=value
        return result
    return json.loads(raw,object_pairs_hook=unique,parse_constant=lambda _: (_ for _ in ()).throw(Denied('Non-finite JSON')))
def valid_uuid(value):
    try: return isinstance(value,str) and str(uuid.UUID(value))==value
    except ValueError: return False
def bounded_json(path):
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    try:
        metadata=os.fstat(fd)
        require(stat.S_ISREG(metadata.st_mode) and metadata.st_nlink==1 and metadata.st_size<=MAX_JSON,'Invalid JSON file')
        with os.fdopen(fd,'rb',closefd=False) as stream: raw=stream.read(MAX_JSON+1)
        return parse(raw),hashlib.sha256(raw).hexdigest()
    finally: os.close(fd)

def tree(path):
    """Bounded fd-relative reads; no symlinks, hardlinks or special inodes."""
    path=Path(path).absolute()
    require(path.resolve()==path and not path.is_symlink(),'Untrusted source root')
    base=os.open(path,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
    metadata=os.fstat(base)
    def attributes(value,kind):
        return {'kind':kind,'mode':stat.S_IMODE(value.st_mode),'uid':value.st_uid,'gid':value.st_gid}
    device=metadata.st_dev; result={'.':attributes(metadata,'directory')}; total=0; count=1
    try:
        for relative,directories,files,rootfd in os.fwalk('.',dir_fd=base,follow_symlinks=False):
            for name in sorted(directories+files):
                count+=1; require(count<=MAX_FILES,'Inode budget exceeded')
                metadata=os.stat(name,dir_fd=rootfd,follow_symlinks=False)
                require(metadata.st_dev==device and (stat.S_ISDIR(metadata.st_mode) or stat.S_ISREG(metadata.st_mode)), 'Unsafe recovery inode')
                key=str(Path(relative)/name)
                if stat.S_ISDIR(metadata.st_mode):
                    result[key]=attributes(metadata,'directory'); continue
                require(metadata.st_nlink==1 and total+metadata.st_size<=MAX_BYTES,'Link or byte budget exceeded')
                fd=os.open(name,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK,dir_fd=rootfd)
                try:
                    before=os.fstat(fd)
                    require((before.st_dev,before.st_ino)==(metadata.st_dev,metadata.st_ino) and stat.S_ISREG(before.st_mode),'File changed during observation')
                    value=hashlib.sha256(); size=0
                    while True:
                        chunk=os.read(fd,65536)
                        if not chunk: break
                        size+=len(chunk); require(total+size<=MAX_BYTES,'Byte budget exceeded'); value.update(chunk)
                    after=os.fstat(fd)
                    require(size==before.st_size and (before.st_size,before.st_mtime_ns,before.st_ctime_ns,before.st_nlink)==
                            (after.st_size,after.st_mtime_ns,after.st_ctime_ns,after.st_nlink),'File changed during hashing')
                    total+=size
                    result[key]={**attributes(before,'file'),'size':size,'sha256':value.hexdigest()}
                finally: os.close(fd)
        return result
    finally: os.close(base)

def journals(path):
    path=Path(path).absolute()
    require(path.resolve()==path and not path.is_symlink(),'Untrusted journal root')
    rows={}
    for file in sorted(path.glob('*.json')):
        require(len(rows)<MAX_ROWS,'Journal row budget exceeded')
        row,_=bounded_json(file)
        require(isinstance(row,dict) and valid_uuid(row.get('operationId')) and file.stem==row['operationId'],'Invalid journal identity')
        rows[row['operationId']]={key:row[key] for key in JOURNAL_FIELDS if key in row}
    return rows

def relations(inventory,rows,observed):
    require(isinstance(inventory,dict) and inventory.get('v')==1 and inventory.get('kind')=='forge-recovery-inventory'
            and valid_uuid(inventory.get('repositoryId')),'Invalid SQL recovery inventory')
    operations=inventory.get('operations')
    require(isinstance(operations,list) and len(operations)<=MAX_ROWS,'Invalid operation inventory')
    findings=[]; pending=0; reserved=0; ids=set(); store=inventory.get('store')
    if not inventory.get('accountPresent') or inventory.get('measurementKind')!='allocated': findings.append('allocated_account_missing')
    if inventory.get('admissionEnabled') is not False: findings.append('admission_not_paused')
    if not isinstance(store,dict): findings.append('store_binding_missing')
    elif any(store.get(key)!=observed.get(key) for key in ('filesystemUuid','epoch','projectId')): findings.append('observed_store_identity_mismatch')
    for operation in operations:
        require(isinstance(operation,dict) and valid_uuid(operation.get('operationId')) and operation['operationId'] not in ids,'Invalid or duplicate SQL operation')
        key=operation['operationId']; ids.add(key)
        require(operation.get('state') in ('reserved','uncertain','settled') and type(operation.get('reservedBytes')) is int
                and operation['reservedBytes']>=0,'Invalid SQL operation state')
        if operation['state']!='settled': pending+=1; reserved+=operation['reservedBytes']
        row=rows.get(key)
        if row is None: findings.append('missing_operation_journal'); continue
        if row.get('repositoryId')!=inventory['repositoryId']: findings.append('journal_repository_mismatch')
        if not isinstance(operation.get('ticketDigest'),str) or not re.fullmatch('[a-f0-9]{64}',operation['ticketDigest']): findings.append('native_binding_missing')
        elif row.get('ticketDigest')!=operation['ticketDigest']: findings.append('ticket_digest_mismatch')
        if any(row.get(field)!=operation.get(field) for field in ('filesystemUuid','epoch','projectId')): findings.append('journal_store_binding_mismatch')
        if isinstance(store,dict) and any(operation.get(field)!=store.get(field) for field in ('filesystemUuid','epoch','projectId')): findings.append('historical_store_identity_mismatch')
        if row.get('beforeBytes')!=operation.get('beforeBytes') or row.get('growthBytes')!=operation['reservedBytes']: findings.append('journal_reservation_mismatch')
        if row.get('bootId')!=observed.get('bootId'): findings.append('boot_changed')
        if row.get('launchFenceVersion')!=1: findings.append('legacy_launch_fence')
        if row.get('phase') not in ('intent','launching','running','uncertain','reconciling','closed'): findings.append('unknown_journal_phase')
        if operation['state']=='settled' and (row.get('phase')!='closed' or row.get('afterBytes')!=operation.get('afterBytes')): findings.append('settlement_journal_mismatch')
    if set(rows)-ids: findings.append('orphan_operation_journal')
    if type(inventory.get('reservedBytes')) is not int or reserved!=inventory['reservedBytes']: findings.append('reservation_total_mismatch')
    if type(inventory.get('usedBytes')) is not int or not 0<=inventory['usedBytes']<=MAX_BYTES: findings.append('invalid_used_bytes')
    actual=observed.get('allocatedBytes')
    used=inventory.get('usedBytes'); allowance=inventory.get('reservedBytes')
    if type(actual) is not int or actual<0 or actual%1024 or type(used) is not int or type(allowance) is not int or actual>used+allowance:
        findings.append('allocated_bytes_not_covered')
    return sorted(set(findings)),pending

def capture(inventory,store,journal,observed,revision):
    require(re.fullmatch('[a-f0-9]{40}',revision),'Invalid source revision')
    require(isinstance(observed,dict) and all(valid_uuid(observed.get(key)) for key in ('filesystemUuid','epoch'))
            and type(observed.get('projectId')) is int and observed['projectId']>0 and isinstance(observed.get('bootId'),str)
            and observed['bootId'] and type(observed.get('allocatedBytes')) is int and 0<=observed['allocatedBytes']<=MAX_BYTES,'Invalid observed identity')
    rows=journals(journal); findings,pending=relations(inventory,rows,observed)
    result={'v':1,'kind':'forge-store-recovery-point','pointId':str(uuid.uuid4()),'sourceRevision':revision,
            'inventory':inventory,'observed':observed,'files':tree(store),'journals':rows,'captureFindings':findings,
            'pendingOperations':pending,'admissionReady':False}
    require(len(canonical(result))<=MAX_JSON,'Recovery manifest budget exceeded')
    return result

def audit(point,inventory,store,journal,observed):
    require(isinstance(point,dict) and point.get('v')==1 and point.get('kind')=='forge-store-recovery-point'
            and valid_uuid(point.get('pointId')) and point.get('admissionReady') is False,'Invalid recovery point')
    rows=journals(journal); findings,pending=relations(inventory,rows,observed)
    if point.get('captureFindings'): findings.append('capture_not_verified')
    sql_matches=point.get('inventory')==inventory
    identity_matches=point.get('observed')==observed
    content_matches=point.get('files')==tree(store)
    journal_matches=point.get('journals')==rows
    if not sql_matches: findings.append('sql_snapshot_mismatch')
    if not identity_matches: findings.append('observed_identity_changed')
    if not content_matches: findings.append('stored_content_mismatch')
    if not journal_matches: findings.append('journal_snapshot_mismatch')
    findings=sorted(set(findings))
    return {'pointId':point['pointId'],'consistencyMatched':not findings,'storedContentMatched':content_matches,
            'sqlSnapshotMatched':sql_matches,'journalSnapshotMatched':journal_matches,'observedIdentityMatched':identity_matches,
            'findings':findings,'pendingOperations':pending,
            'admissionReady':False,'actionsApplied':False,'requiresIndependentReview':True}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action',choices=['capture','audit'])
    parser.add_argument('--inventory',required=True); parser.add_argument('--store',required=True)
    parser.add_argument('--journal',required=True); parser.add_argument('--observed',required=True)
    parser.add_argument('--revision'); parser.add_argument('--manifest'); parser.add_argument('--expected-sha256')
    args=parser.parse_args()
    inventory,_=bounded_json(args.inventory); observed,_=bounded_json(args.observed)
    if args.action=='capture':
        require(args.revision is not None,'Explicit revision required')
        result=capture(inventory,args.store,args.journal,observed,args.revision)
    else:
        require(args.manifest is not None and args.expected_sha256 is not None,'Externally pinned manifest required')
        point,actual=bounded_json(args.manifest)
        require(re.fullmatch('[a-f0-9]{64}',args.expected_sha256) and actual==args.expected_sha256,'Manifest pin differs')
        result=audit(point,inventory,args.store,args.journal,observed)
    print(canonical(result).decode())
    return 0 if args.action=='capture' or result['consistencyMatched'] else 2

if __name__=='__main__':
    try: sys.exit(main())
    except (OSError,ValueError,TypeError,KeyError,Denied):
        print('Recovery audit denied: inputs, identity or bounded observation did not verify.',file=sys.stderr)
        sys.exit(1)
