const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { execFile } = require('node:child_process');
const { promisify } = require('node:util');
const { qualityState, Client, pageProps } = require('./quality-http.cjs');
const arg = name => process.argv[process.argv.indexOf(name) + 1];
const percentile = (values, p) => values.length ? [...values].sort((a,b)=>a-b)[Math.ceil(values.length*p)-1] : null;

(async () => {
    const { state, root, fixture } = qualityState(arg('--state'));
    const warmup = Number(arg('--warmup')), duration = Number(arg('--duration'));
    assert.ok(warmup >= 1 && warmup <= 120 && duration >= 1 && duration <= 900);
    assert.equal(fixture.users.length,10); assert.equal(fixture.resumes,200); assert.equal(fixture.publishedLanguageViews,400);
    const clients=[], viewers=[], expected=new Map(); let denialChecks=0, fatal=false;
    for (const user of fixture.users) {
        const client=new Client(state.urls.core); await client.login(user); clients.push(client);
        const pair={};
        for (const locale of ['en','de']) {
            pair[locale]=new Client(state.urls.core); await pair[locale].viewer(user,user.resumes[0].views[locale].shareToken);
        }
        viewers.push(pair);
        for (const resume of user.resumes) for (const locale of ['en','de']) {
            const response=await client.request(`/resumes/${resume.id}/drafts/${locale}`); assert.equal(response.status,200);
            const draft=pageProps(response.text).draft;
            expected.set(`${resume.id}/${locale}`,{user:user.id,resume:resume.id,locale,version:draft.version,entries:draft.entries});
        }
    }
    for(let i=0;i<10;i++) {
        const other=fixture.users[(i+1)%10];
        assert.equal((await clients[i].request(`/resumes/${other.resumes[0].id}/drafts/en`)).status,404);
        assert.equal((await clients[i].request(`/media/${other.media[0]}/content`)).status,404); denialChecks+=2;
    }
    async function phase(seconds, measured) {
        const samples=[], errors=[], counts={published:0,private:0,save:0}; const start=performance.now(), until=start+seconds*1000;
        const progress=setInterval(()=>console.log(`${measured?'Measurement':'Warmup'}: ${Math.floor((performance.now()-start)/1000)}s; ${samples.length} requests; ${errors.length} errors`),30000);
        try {
            await Promise.all(Array.from({length:5},async (_,worker)=>{
                let iteration=0;
                while(performance.now()<until && !fatal) {
                    const index=worker+(iteration%2)*5, user=fixture.users[index], resume=user.resumes[Math.floor(iteration/2)%20];
                    const locale=Math.floor(iteration/2)%2?'de':'en', slot=iteration%10, kind=slot<5?'published':slot<8?'private':'save';
                    const key=`${resume.id}/${locale}`, current=expected.get(key), began=performance.now(); counts[kind]++;
                    try {
                        if(kind==='published') {
                            const response=await viewers[index][locale].request('/shared/view'); assert.equal(response.status,200);
                            assert.equal(response.json().content.displayName,`Quality Person ${index}`);
                        } else if(kind==='private') {
                            const response=await clients[index].request(`/resumes/${resume.id}/drafts/${locale}`); assert.equal(response.status,200);
                            const draft=pageProps(response.text).draft; assert.equal(draft.resumeId,resume.id);
                            assert.ok(draft.entries[0].text.startsWith(`Quality person ${index}:`));
                        } else {
                            const entries=[{...current.entries[0],text:`Quality person ${index}: committed ${state.run} ${worker}-${iteration}. Köln und München.`}];
                            const response=await clients[index].request(`/resumes/${resume.id}/drafts/${locale}`,'PATCH',{expectedVersion:current.version,entries});
                            assert.ok([302,303].includes(response.status),`save status ${response.status}`);
                            current.version++; current.entries=entries;
                        }
                    } catch(error) {
                        errors.push({kind,type:error.name,message:String(error.message).slice(0,180)});
                        // An unconfirmed write is never silently replayed with a new command.
                        if(kind==='save') fatal=true;
                    }
                    samples.push({kind,ms:performance.now()-began}); iteration++;
                }
            }));
        } finally {clearInterval(progress);}
        return {samples,errors,counts,elapsedSeconds:(performance.now()-start)/1000};
    }
    await phase(warmup,false);
    const resourceSamples=[];
    const sampleResources=async()=>{
        try {
            const names=['core','forge','core-db','forge-db'].map(name=>`${state.project}-${name}-1`);
            const {stdout}=await promisify(execFile)('docker',['stats','--no-stream','--format','{{json .}}',...names]);
            resourceSamples.push({at:new Date().toISOString(),containers:stdout.trim().split('\n').map(line=>JSON.parse(line))});
        } catch {resourceSamples.push({at:new Date().toISOString(),unavailable:true});}
    };
    await sampleResources();
    const resourceTimer=setInterval(()=>void sampleResources(),30000);
    const measurement=await phase(duration,true);
    clearInterval(resourceTimer); await sampleResources();
    let committedChecks=0;
    for(const user of fixture.users) for(const resume of user.resumes) for(const locale of ['en','de']) {
        const current=expected.get(`${resume.id}/${locale}`);
        const response=await clients[fixture.users.indexOf(user)].request(`/resumes/${resume.id}/drafts/${locale}`);
        assert.equal(response.status,200); const draft=pageProps(response.text).draft;
        assert.equal(draft.version,current.version); assert.deepEqual(draft.entries,current.entries); committedChecks++;
    }
    const p95=percentile(measurement.samples.map(x=>x.ms),.95), errorRate=measurement.errors.length/measurement.samples.length;
    const result={run:state.run,revision:state.activeRevision||state.candidateRevision||state.revision,images:state.images,environment:'isolated local Docker; PHP CLI server, five workers; not production-host capacity',model:{registered:10,concurrent:5,resumes:200,publishedLanguageViews:400,mediaPerResume:10,warmupSeconds:warmup,measurementSeconds:duration,publishedSelection:'first resume per actor, both languages; private/saves cycle through twenty resumes'},elapsedSeconds:measurement.elapsedSeconds,requests:measurement.samples.length,counts:measurement.counts,p95Milliseconds:p95,errorRate,denialChecks,committedChecks,errors:measurement.errors,completed:!fatal&&measurement.elapsedSeconds>=duration,selectedDuration:warmup===120&&duration===900,thresholds:{p95Milliseconds:2000,errorRate:.01},thresholdsMet:!fatal&&p95<=2000&&errorRate<=.01,resourceSamples};
    result.t09LocalPass=result.thresholdsMet&&result.completed&&result.selectedDuration;
    fs.writeFileSync(path.join(root,'load-result.json'),JSON.stringify(result,null,2));
    fs.writeFileSync(path.join(root,'expected-commits.json'),JSON.stringify([...expected.values()]));
    console.log(JSON.stringify({...result,errors:result.errors.length,resourceSamples:resourceSamples.length},null,2));
    if(!result.thresholdsMet)process.exitCode=1;
})().catch(error=>{console.error(`Quality load failed: ${error.name}: ${error.message}`);process.exitCode=1;});
