const fs=require('node:fs');
const path=require('node:path');
const assert=require('node:assert/strict');
const {createHash}=require('node:crypto');
const {qualityState,Client,pageProps}=require('./quality-http.cjs');

(async()=>{
    const {state,root,fixture}=qualityState(process.argv[2]);
    const label=process.argv[3];assert.match(label,/^[a-z][a-z0-9-]{0,40}$/);
    const expected=JSON.parse(fs.readFileSync(path.join(root,'expected-commits.json'),'utf8'));
    const beforeCore=JSON.parse(fs.readFileSync(path.join(root,'integrity-before-core.json'),'utf8').replace(/^\uFEFF/,''));
    const beforeForge=JSON.parse(fs.readFileSync(path.join(root,'integrity-before-forge.json'),'utf8').replace(/^\uFEFF/,''));
    const currentCore=JSON.parse(fs.readFileSync(path.join(root,`integrity-${label}-core.json`),'utf8').replace(/^\uFEFF/,''));
    const currentForge=JSON.parse(fs.readFileSync(path.join(root,`integrity-${label}-forge.json`),'utf8').replace(/^\uFEFF/,''));
    const verifiedCopies=process.argv[4]==='--verified-copies';
    if(verifiedCopies){
        const receipts=JSON.parse(fs.readFileSync(path.join(root,'restored-copy-receipts.json'),'utf8').replace(/^\uFEFF/,''));
        assert.equal(receipts.run,state.run);
        assert.deepEqual(currentCore.recoveryMode,{enabled:false,maintenance:false},'Recovery mode and maintenance must be off after successful validation');
        const recovered=new Map(receipts.receipts.map(row=>[row.artifactId,row]));
        assert.equal(recovered.size,receipts.receipts.length);
        assert.deepEqual(currentCore.recovery.stable,beforeCore.recovery.stable,'Only identity, versions and update timestamps may change');
        const withoutLedger=domain=>Object.fromEntries(Object.entries(domain).filter(([key])=>key!=='storage_reservations'));
        assert.deepEqual(withoutLedger(currentCore.domain),withoutLedger(beforeCore.domain));
        for(const table of ['artifacts','reservations']){
            const previous=new Map(beforeCore.recovery[table].map(row=>[row.id,row]));
            assert.equal(currentCore.recovery[table].length,previous.size);
            for(const row of currentCore.recovery[table]){
                const old=previous.get(row.id);assert.ok(old);
                const changed=table==='artifacts'?recovered.has(row.id):row.artifacts.some(id=>recovered.has(id));
                assert.equal(row.version,old.version+(changed?1:0));
                if(table==='reservations'){
                    assert.deepEqual(row.artifacts,old.artifacts);
                    if(changed)assert.notEqual(row.identity,old.identity);else assert.equal(row.identity,old.identity);
                }else if(changed)assert.equal(recovered.get(row.id).version,row.version);
            }
        }
        assert.equal(currentCore.recovery.auditCount,beforeCore.recovery.auditCount+recovered.size);
        for(const receipt of recovered.values()){
            assert.equal(receipt.outcome,'recovered');assert.equal(receipt.snapshotId,receipts.snapshot);
            assert.equal(receipt.copies,currentCore.recovery.reservations.filter(row=>row.artifacts.includes(receipt.artifactId)).length);
        }
        assert.equal(recovered.size,100);assert.equal(currentCore.available,100);
    }else assert.deepEqual(currentCore.domain,beforeCore.domain,'Core committed domain records must be unchanged');
    assert.deepEqual(currentForge.domain,beforeForge.domain,'Forge committed domain records must be unchanged');
    assert.equal(currentCore.bytesValid,100);assert.equal(currentCore.fileCount,100);
    const hashes=new Map(beforeCore.files.map(file=>[file.id,file.sha256]));
    for(const file of currentCore.files)assert.equal(file.sha256,hashes.get(file.id));
    let drafts=0,publications=0,files=0,blockedFiles=0,denials=0,fileDenials=0;
    for(let i=0;i<fixture.users.length;i++){
        const user=fixture.users[i],client=new Client(state.urls.core);await client.login(user);
        for(const record of expected.filter(record=>record.user===user.id)){
            const response=await client.request(`/resumes/${record.resume}/drafts/${record.locale}`);assert.equal(response.status,200);
            const draft=pageProps(response.text).draft;assert.equal(draft.version,record.version);assert.deepEqual(draft.entries,record.entries);drafts++;
        }
        for(const locale of ['en','de']){
            const viewer=new Client(state.urls.core);await viewer.viewer(user,user.resumes[0].views[locale].shareToken);
            const response=await viewer.request('/shared/view');assert.equal(response.status,200);
            assert.equal(response.json().content.displayName,`Quality Person ${i}`);
            assert.ok(!JSON.stringify(response.json().content).includes(`committed ${state.run}`),'publication must not silently use newer private wording');publications++;
        }
        for(const id of user.media){
            const response=await client.request(`/media/${id}/content`);
            if(response.status===409){blockedFiles++;continue;}
            assert.equal(response.status,200);assert.equal(createHash('sha256').update(response.text).digest('hex'),hashes.get(id));files++;
        }
        const other=fixture.users[(i+1)%10];
        assert.equal((await client.request(`/resumes/${other.resumes[0].id}/drafts/en`)).status,404);denials++;
        if(verifiedCopies){assert.equal((await client.request(`/media/${other.media[0]}/content`)).status,404);fileDenials++;}
    }
    const result={run:state.run,label,revision:state.activeRevision||(label==='rollback'?state.revision:state.candidateRevision||state.revision),images:state.images,domainDigestsUnchanged:!verifiedCopies,verifiedCopyMetadataOnly:verifiedCopies,exactFiles:100,drafts,publications,servableFiles:files,blockedFiles,denials,fileDenials,passed:blockedFiles===0};
    fs.writeFileSync(path.join(root,`recovery-${label}-result.json`),JSON.stringify(result,null,2));
    console.log(JSON.stringify(result,null,2));
    if(!result.passed)process.exitCode=1;
})().catch(error=>{console.error(`Recovery verification failed: ${error.name}: ${error.message}`);process.exitCode=1;});
