const test = require("node:test");
const assert = require("node:assert/strict");
const { saveFollowUp, recordProgress } = require("./application.js");

const initial = () => ({ status: "Submitted", history: [], archived: false, followUp: null });
const now = "2026-12-17T22:00:00.000Z";

test('detail edits preserve earlier submission context and refuse archived or invalid input', () => {
    const { editApplication } = require('./application.js');
    const original = { ...initial(), title:'Earlier role', captures:[{context:{application:'Earlier role'}}] };
    const edited = editApplication(original,' New role · Fictional studio ');
    assert.equal(edited.title,'New role · Fictional studio');
    assert.equal(edited.captures[0].context.application,'Earlier role');
    assert.equal(editApplication(original,''),original);
    const archived = {...original, archived:true};
    assert.equal(editApplication(archived,'Other role'),archived);
});

test('archive and restore preserve exact history and reject unresolved capture', () => {
    const { setArchived } = require('./application.js');
    const original = { ...initial(), captures:[{ content:'Exact earlier copy' }] };
    const archived = setArchived(original, true);
    assert.equal(archived.archived, true);
    assert.deepEqual(archived.captures, original.captures);
    assert.equal(setArchived(archived, false).archived, false);
    assert.equal(original.archived, false);
    const pending = { ...original, pendingCapture:{ id:1 } };
    assert.equal(setArchived(pending, true), pending);
    assert.equal(setArchived(original, 'true'), original);
});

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
    const select = { type: "confirm", materialId: "resume-en-v1", outcome: "unknown", channel: "portal", submittedOn: "2026-12-17", recordedAt: "2026-12-18T10:00:00Z" };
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

test("J12 records all exact materials and context, with metadata-only corrections", () => {
    const { createApplication, captureMaterial } = require("./application.js");
    const app = createApplication("Product Designer", "Studio North");
    const action = { type: "confirm", materialId: "resume-de-v1", coverId: "cover-de-v1",
        attachmentIds: ["certificate-v1", "work-v1"], channel: "portal", submittedOn: "2026-12-17",
        outcome: "unknown", recordedAt: now };
    const pending = captureMaterial(app, action);
    action.attachmentIds.length = 0;
    const recorded = captureMaterial(pending, { type: "check" });
    assert.equal(recorded.captures[0].coverLetter.content.startsWith("Ich möchte"), true);
    assert.deepEqual(recorded.captures[0].attachments.map(file => file.id), ["work-v1", "certificate-v1"]);
    assert.deepEqual(recorded.captures[0].context, {
        application: "Product Designer · Studio North", channel: "Employer portal", submittedOn: "2026-12-17"
    });
    action.attachmentIds.push("work-v1", "certificate-v1");
    assert.equal(captureMaterial(recorded, action), recorded, "attachment selection order is not a new bundle");
    const corrected = captureMaterial(recorded, { ...action, channel: "email", outcome: "confirmed" });
    assert.equal(corrected.captures[1].corrects, 1);
    assert.equal(corrected.captures[1].context.channel, "Email");
    assert.equal(corrected.captures[0].context.channel, "Employer portal");
    assert.equal(corrected.captures[0].content, "Berichtswerkzeuge für Fachabteilungen entwickelt.");
});

test("rejects malformed or unavailable submission context and materials", () => {
    const { createApplication, captureMaterial } = require("./application.js");
    const app = createApplication("Designer", "Example");
    const action = { type: "confirm", materialId: "resume-en-v1", channel: "email",
        submittedOn: "2026-12-17", outcome: "confirmed", recordedAt: now };
    for (const invalid of [{ submittedOn: "2026-02-30" }, { channel: "toString" },
        { attachmentIds: ["work-v1", "work-v1"] }, { attachmentIds: ["missing"] }, { coverId: "missing" }]) {
        assert.equal(captureMaterial(app, { ...action, ...invalid }), app);
    }
    const withoutOptional = captureMaterial(app, action);
    assert.deepEqual(withoutOptional.captures[0].attachments, []);
    assert.equal(withoutOptional.captures[0].coverLetter, null);
});

// QA-03: Follow-up domain regression
{
    const test = require("node:test");
    const assert = require("node:assert/strict");

    const {
        followUpFieldErrors,
        saveFollowUp
    } = require("./application.js");

    const valid = {
        action: "Review application",
        date: "2026-12-22",
        zone: "Europe/Berlin"
    };

    function fixture() {
        return {
            archived: false,
            followUp: {
                action: "",
                date: "",
                zone: "Europe/Berlin"
            }
        };
    }

    test("QA-03: accepts valid follow-up", () => {
        assert.deepEqual(followUpFieldErrors(valid), {});
    });

    test("QA-03: permits an empty date", () => {
        assert.deepEqual(
            followUpFieldErrors({...valid, date: ""}),
            {}
        );
    });

    test("QA-03: rejects impossible calendar dates", () => {
        assert.ok(
            followUpFieldErrors({
                ...valid, date: "2026-02-30"
            }).date
        );
    });

    test("QA-03: rejects invalid leap-year dates", () => {
        assert.ok(
            followUpFieldErrors({
                ...valid, date: "2027-02-29"
            }).date
        );
    });

    test("QA-03: accepts valid leap-year dates", () => {
        assert.deepEqual(
            followUpFieldErrors({
                ...valid, date: "2028-02-29"
            }),
            {}
        );
    });

    test("QA-03: rejects malformed dates", () => {
        assert.ok(
            followUpFieldErrors({
                ...valid, date: "22/12/2026"
            }).date
        );
    });

    test("QA-03: rejects unsupported timezones", () => {
        assert.ok(
            followUpFieldErrors({
                ...valid, zone: "Invalid/Zone"
            }).zone
        );
    });

    test("QA-03: accepts supported timezones", () => {
        for (const zone of [
            "Europe/Berlin",
            "Europe/London",
            "UTC"
        ]) {
            assert.deepEqual(
                followUpFieldErrors({...valid, zone}),
                {}
            );
        }
    });

    test("QA-03: reports independent field errors", () => {
        const errors = followUpFieldErrors({
            ...valid,
            date: "2026-02-30",
            zone: "Invalid/Zone"
        });

        assert.ok(errors.date);
        assert.ok(errors.zone);
    });

    test("QA-03: enforces action length boundary", () => {
        assert.deepEqual(
            followUpFieldErrors({
                ...valid, action: "a".repeat(160)
            }),
            {}
        );

        assert.ok(
            followUpFieldErrors({
                ...valid, action: "a".repeat(161)
            }).action
        );
    });

    test("QA-03: rejects missing follow-up", () => {
        const errors = followUpFieldErrors(undefined);

        assert.ok(errors.date);
        assert.ok(errors.zone);
        assert.ok(errors.action);
    });

    test("QA-03: invalid update preserves original state", () => {
        const application = fixture();

        const next = saveFollowUp(application, {
            ...valid,
            date: "2026-02-30"
        });

        assert.strictEqual(next, application);
    });

    test("QA-03: archived application cannot be updated", () => {
        const archived = {
            ...fixture(),
            archived: true
        };

        assert.strictEqual(
            saveFollowUp(archived, valid),
            archived
        );
    });

    test("QA-03: valid updates remain immutable", () => {
        const application = fixture();

        const before = JSON.stringify(application);

        const next = saveFollowUp(application, valid);

        assert.notStrictEqual(next, application);
        assert.deepEqual(next.followUp, valid);
        assert.equal(JSON.stringify(application), before);
    });

    test("QA-03: trims action whitespace", () => {
        const next = saveFollowUp(fixture(), {
            ...valid,
            action: "  Review application  "
        });

        assert.equal(
            next.followUp.action,
            "Review application"
        );
    });
}
