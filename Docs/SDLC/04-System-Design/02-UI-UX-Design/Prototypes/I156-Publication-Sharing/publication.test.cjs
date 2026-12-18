const test = require("node:test");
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
    assert.match(pdf, /DE revision de-2.*Fictional German copy/);
    assert.doesNotMatch(pdf, /en-4/);
});
