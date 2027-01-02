const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { randomUUID, createHash } = require('node:crypto');
const { execFile } = require('node:child_process');
const { promisify } = require('node:util');
const { qualityState, Client, pageProps } = require('./quality-http.cjs');
let stage = 'initialize';
(async () => {
    const { state, root, fixture } = qualityState(process.argv[2]); assert.equal(fixture.purpose, 'live-core-journey'); assert.ok(JSON.parse(fs.readFileSync(path.join(root, 'live-journey-result.json'))).passed);
    const [user, otherUser] = fixture.users, owner = new Client(state.urls.core), other = new Client(state.urls.core); await owner.login(user); await other.login(otherUser);
    const resumes = pageProps((await owner.request('/workspace/resumes')).text).resumes; assert.equal(resumes.length, 1);
    const id = resumes[0].id, draftPath = `/resumes/${id}/drafts/en`, props = pageProps((await owner.request(draftPath)).text); assert.equal(props.draft.version, 4);
    const run = promisify(execFile), container = `${state.project}-core-1`;
    async function bytes(client, url) {
        const response = await fetch(state.urls.core + url, { redirect: 'manual', headers: { Cookie: [...client.cookies].map(([key, value]) => `${key}=${value}`).join('; ') }, signal: AbortSignal.timeout(30000) });
        assert.equal(response.status, 200); assert.ok(response.headers.get('content-type').includes('application/pdf')); const body = Buffer.from(await response.arrayBuffer()); assert.equal(body.subarray(0, 5).toString(), '%PDF-'); return body;
    }
    async function inspect(body, label) {
        const file = path.join(root, `journey-${label}.pdf`); fs.writeFileSync(file, body);
        await run('docker', ['cp', file, `${container}:/tmp/journey-${label}.pdf`]);
        await run('docker', ['exec', container, 'qpdf', '--check', `/tmp/journey-${label}.pdf`]);
        const { stdout } = await run('docker', ['exec', container, 'pdftotext', `/tmp/journey-${label}.pdf`, '-']);
        for (const text of ['Independently tailored source A.', 'Updated source B.', 'New source C.']) assert.ok(stdout.includes(text));
        assert.ok(!stdout.includes('Independent German wording stays unchanged.'));
        return { bytes: body.length, sha256: createHash('sha256').update(body).digest('hex') };
    }
    stage = 'actual draft renderer'; const operationId = randomUUID();
    let generated = await owner.request(draftPath + '/pdfs', 'POST', { expectedVersion: 4, operationId });
    if (generated.status === 429) {
        const seconds = Number(generated.retryAfter); assert.ok(Number.isFinite(seconds) && seconds >= 1 && seconds <= 60, 'A bounded Retry-After is required');
        console.log(`PDF request throttled; honoring Retry-After ${seconds}s with the same operation identity.`);
        await new Promise(resolve => setTimeout(resolve, seconds * 1000));
        generated = await owner.request(draftPath + '/pdfs', 'POST', { expectedVersion: 4, operationId });
    }
    assert.equal(generated.status, 201); const rendition = generated.json().rendition; assert.equal(rendition.state, 'available'); assert.equal(rendition.sourceVersion, 4); assert.equal(rendition.locale, 'en');
    const replay = await owner.request(draftPath + '/pdfs', 'POST', { expectedVersion: 4, operationId }); assert.equal(replay.status, 200); assert.equal(replay.json().rendition.artifactId, rendition.artifactId);
    stage = 'exact draft eligibility'; assert.equal((await owner.request(draftPath + '/pdf-downloads', 'PUT', { expectedVersion: props.pdfDownloads.version, expectedDraftVersion: 4, mode: 'generated' })).status, 200);
    const privateUrl = draftPath + '/pdf-downloads/generated/' + rendition.artifactId; const draftEvidence = await inspect(await bytes(owner, privateUrl), 'private');
    assert.equal((await other.request(privateUrl)).status, 404); assert.equal((await owner.request(`/resumes/${id}/drafts/de/pdf-downloads/generated/${rendition.artifactId}`)).status, 404);
    stage = 'publication renderer'; const candidate = (await owner.request(draftPath + '/publication')).json().candidate; assert.equal(candidate.snapshot.downloadMode, 'generated');
    const publication = (await owner.request(draftPath + '/publications', 'POST', { operationId: randomUUID(), reviewToken: candidate.reviewToken, confirmed: true, displayName: 'Synthetic PDF Owner', contactMethod: 'pdf@example.test' })).json().publication;
    const publicationPath = `/resumes/${id}/publications/${publication.id}`;
    const publicationPdf = await owner.request(publicationPath + '/pdfs', 'POST', { operationId: randomUUID() }); assert.equal(publicationPdf.status, 201); const ready = publicationPdf.json().rendition; assert.equal(ready.state, 'available');
    stage = 'viewer PDF and revocation';
    const shareInput = { operationId: randomUUID(), password: user.password, password_confirmation: user.password, includeFiles: true, includeYoutube: false };
    let shared = await owner.request(publicationPath + '/shares', 'POST', shareInput);
    if (shared.status === 429) {
        const seconds = Number(shared.retryAfter); assert.ok(Number.isInteger(seconds) && seconds >= 1 && seconds <= 60, 'A bounded share Retry-After is required');
        console.log(`Share request refused with 429; honoring Retry-After ${seconds}s with the same operation identity.`);
        await new Promise(resolve => setTimeout(resolve, (seconds + 1) * 1000));
        shared = await owner.request(publicationPath + '/shares', 'POST', shareInput);
    }
    assert.equal(shared.status, 201); const share = shared.json().share;
    const viewer = new Client(state.urls.core); await viewer.viewer(user, new URL(share.url, state.urls.core).hash.slice(1));
    const publicUrl = '/shared/pdfs/generated/' + ready.artifactId, publicEvidence = await inspect(await bytes(viewer, publicUrl), 'publication');
    assert.notEqual((await new Client(state.urls.core).request(publicUrl)).status, 200);
    assert.equal((await owner.request(publicationPath + '/shares/' + share.id, 'PATCH', { action: 'disable', expectedGeneration: share.generation })).status, 200); assert.notEqual((await viewer.request(publicUrl)).status, 200);
    const result = { run: state.run, revision: state.activeRevision, images: state.images, mockedRequests: false, draftVersion: 4, locale: 'en', privatePdf: draftEvidence, publicationPdf: publicEvidence, qpdfAndExtractedTextVerified: true, exactLanguageAndOwnerDenials: true, idempotentReplay: true, viewerRevocationDenied: true, passed: true };
    fs.writeFileSync(path.join(root, 'live-pdf-result.json'), JSON.stringify(result, null, 2)); console.log(JSON.stringify(result, null, 2));
})().catch(error => { console.error(`Live PDF failed at ${stage}: ${error.name}: ${String(error.message).slice(0, 250)}`); process.exitCode = 1; });
