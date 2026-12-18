const test = require("node:test");
const assert = require("node:assert/strict");
const { saveFollowUp, recordProgress } = require("./application.js");

const initial = () => ({ status: "Submitted", history: [], archived: false, followUp: null });
const now = "2026-12-17T22:00:00.000Z";

test("saving follow-up leaves progress and existing history unchanged", () => {
    const original = recordProgress(initial(), "Interview", "", now);
    const changed = saveFollowUp(original, { action: " Check portal ", date: "2026-12-18", zone: "Europe/Berlin" });
    assert.equal(changed.status, "Interview");
    assert.deepEqual(changed.history, original.history);
    assert.deepEqual(changed.followUp, { action: "Check portal", date: "2026-12-18", zone: "Europe/Berlin" });
    assert.equal(original.followUp, null);
});

test("supports a backward status change and another event with the same status", () => {
    const original = initial();
    const corrected = recordProgress(original, "Preparing", " correction ", now);
    const repeated = recordProgress(corrected, "Preparing", "", now);
    assert.equal(repeated.status, "Preparing");
    assert.deepEqual(repeated.history.map(e => [e.from, e.to, e.reason]), [
        ["Submitted", "Preparing", "correction"], ["Preparing", "Preparing", ""]
    ]);
    assert.equal(repeated.history[0].actor, "Demo owner");
    assert.equal(repeated.history[0].effectiveAt, now);
    assert.equal(repeated.history[0].recordedAt, now);
    assert.equal(original.history.length, 0);
});

test("rejects archived updates and unknown status or time zone", () => {
    const original = initial();
    const archived = { ...original, archived: true };
    const followUp = { action: "Check portal", date: "", zone: "UTC" };
    assert.strictEqual(recordProgress(archived, "Interview", "", now), archived);
    assert.strictEqual(saveFollowUp(archived, followUp), archived);
    assert.strictEqual(recordProgress(original, "Automatic", "", now), original);
    assert.strictEqual(saveFollowUp(original, { ...followUp, zone: "Unknown" }), original);
});

test("creating a sample application validates both fields and starts a fresh record", () => {
    const { createApplication } = require("./application.js");
    assert.equal(createApplication("   ", "Example"), null);
    assert.equal(createApplication("Role", "x".repeat(101)), null);
    const first = createApplication(" Developer ", " Sample ");
    assert.equal(first.title, "Developer · Sample");
    assert.equal(first.status, "Preparing");
    assert.deepEqual(first.captures, []);
    assert.notEqual(first.history, createApplication("Developer", "Sample").history);
});

test("capture checks reconcile once and corrections keep the old exact copy", () => {
    const { createApplication, captureMaterial } = require("./application.js");
    const app = createApplication("Developer", "Sample");
    const select = { type: "confirm", materialId: "resume-en-v1", outcome: "unknown", recordedAt: "2026-12-18T10:00:00Z" };
    assert.equal(captureMaterial(app, { ...select, materialId: "not-valid" }), app);
    const pending = captureMaterial(app, select);
    assert.deepEqual(pending.captures, []);
    assert.equal(captureMaterial(pending, select), pending);
    const confirmed = captureMaterial(pending, { type: "check" });
    assert.equal(confirmed.captures[0].content, "Built reporting tools for operational teams.");
    assert.equal(captureMaterial(confirmed, { type: "check" }), confirmed);
    assert.equal(captureMaterial(confirmed, select), confirmed);
    const corrected = captureMaterial(confirmed, { ...select, materialId: "resume-de-v1", outcome: "confirmed" });
    assert.equal(corrected.captures.length, 2);
    assert.equal(corrected.captures[1].corrects, 1);
    assert.equal(corrected.captures[0].materialId, "resume-en-v1");
    assert.equal(confirmed.captures.length, 1);
    const archived = { ...app, archived: true };
    assert.equal(captureMaterial(archived, select), archived);
});
