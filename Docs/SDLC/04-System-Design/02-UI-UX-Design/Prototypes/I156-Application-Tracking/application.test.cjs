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
