const test = require("node:test");
test('uncertain publication reconciles the original exact snapshot and unavailable retry keeps access off', () => {
    const assert = require('node:assert/strict');
    const { publicationStep, fixtures } = require('./publication.js');
    const pending = publicationStep(null,'unknown',fixtures[0]);
    assert.equal(pending.state,'unknown');
    assert.equal(publicationStep(pending,'retry'),pending);
    const settled = publicationStep(pending,'check');
    assert.equal(settled.state,'confirmed');
    assert.equal(settled.snapshot.revision,fixtures[0].revision);
    assert.equal(settled.snapshot.enabled,false);
    assert.equal(publicationStep(settled,'check'),settled);
    const unavailable = publicationStep(null,'unavailable',fixtures[1]);
    assert.equal(publicationStep(unavailable,'retry').snapshot.revision,fixtures[1].revision);
    assert.equal(publicationStep(null,'unknown',{language:'XX',revision:'missing'}),null);
});
const assert = require("node:assert/strict");
const { reviewRevision, publish, share, recipient, fixtures } = require("./publication.js");

test("review selects an exact saved language and rejects an unavailable revision", () => {
    assert.equal(reviewRevision("EN", "de-2"), null);
    assert.equal(reviewRevision("EN", "draft-5"), null);
    const reviewed = reviewRevision("EN", "en-4");
    const published = publish(reviewed);
    assert.equal(published.revision, "en-4");
    assert.equal(published.content, fixtures[0].content);
    assert.equal(recipient(published, "ok"), null);
});

test("sharing confirms only the exact allowed copy and revocation immediately denies access", () => {
    const published = publish(reviewRevision("DE", "de-2"));
    const shared = share(published, { enabled: true, protected: true, download: true });
    assert.equal(recipient(shared, "wrong"), null);
    assert.deepEqual(recipient(shared, "ok"), { language: "DE", revision: "de-2", content: published.content, download: "sample-de-2.pdf" });
    assert.equal(recipient(share(shared, { enabled: false }), "ok"), null);
    assert.equal(recipient(share(shared, { enabled: true, download: false }), "ok").download, null);
    assert.equal(share({ ...shared, withdrawn: true }, { enabled: true }), null);
    assert.equal(recipient({ ...shared, withdrawn: true }, "ok"), null);
});

test("sample PDF writes the approved language and revision only", () => {
    const { samplePdf } = require("./publication.js");
    const pdf = samplePdf({ language: "DE", revision: "de-2", content: "Fictional German copy." });
    assert.match(pdf, /^%PDF-1\.4/);
    assert.match(pdf, /DE revision de-2.*Fictional German copy/s);
    assert.doesNotMatch(pdf, /en-4/);
});

test("dynamic revisions use the reviewed catalog and retain German marks and page breaks", () => {
    const { samplePdf } = require("./publication.js");
    const content = [...Array(54).fill("München"), "Schluss (älter)"].join("\n");
    const item = { language: "DE", revision: "editor-de-8", content, filename: "editor-de-8.pdf" };
    const catalog = [item];
    assert.equal(publish(item), null);
    const shared = share(publish(reviewRevision("DE", item.revision, catalog), catalog), { enabled: true, download: true });
    catalog.push({ ...item, revision: "editor-de-9", content: "Later revision" });
    const view = recipient(shared, "ok");
    assert.equal(view.content, content);
    const pdf = samplePdf(view);
    assert.match(pdf, /\/Count 2/);
    assert.ok(pdf.includes("M\\374nchen"));
    assert.ok(pdf.includes("Schluss \\050\\344lter\\051"));
    assert.doesNotMatch(pdf, /Later revision/);
    assert.throws(() => samplePdf({ ...view, content: "Unsupported 🌍" }), RangeError);
});
