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

/* Application record management tests */

{
    const test = require("node:test");
    const assert = require("node:assert/strict");

    const {
        applicationRecord,
        queryApplications,
        createApplication
    } = require("./application.js");

    function fixture(count = 1000) {
        return Object.fromEntries(
            Array.from({ length: count }, (_, i) => {
                const n = i + 1;

                return [
                    `record-${n}`,
                    {
                        ...createApplication(
                            `Developer ${n}`,
                            `Fictional Company ${n}`
                        ),
                        location: n % 2 === 0
                            ? "Berlin"
                            : "Munich",
                        status: n % 2 === 0
                            ? "Submitted"
                            : "Interview",
                        captures: [{
                            label: n % 2 === 0
                                ? "German resume.pdf"
                                : "English resume.pdf",
                            context: {
                                submittedOn: n % 2 === 0
                                    ? "2026-12-20"
                                    : "2026-12-19"
                            },
                            coverLetter: {
                                label: "Cover Letter.pdf"
                            },
                            attachments: [{
                                label: "Certificate.pdf"
                            }]
                        }]
                    }
                ];
            })
        );
    }

    test("Records: supports 1000 applications", () => {
        const result = queryApplications(fixture());

        assert.equal(result.total, 1000);
        assert.equal(result.records.length, 25);
        assert.equal(result.totalPages, 40);
    });

    test("Records: supports all page sizes", () => {
        const applications = fixture();

        for (const size of [25, 50, 100]) {
            const result = queryApplications(
                applications,
                { pageSize: size }
            );

            assert.equal(result.records.length, size);
            assert.equal(result.totalPages, 1000 / size);
        }
    });

    test("Records: pagination has no duplicates or missing records", () => {
        const applications = fixture();
        const ids = [];

        for (let page = 1; page <= 40; page++) {
            const result = queryApplications(
                applications,
                { page, pageSize: 25 }
            );

            ids.push(...result.records.map(record => record.id));
        }

        assert.equal(ids.length, 1000);
        assert.equal(new Set(ids).size, 1000);
    });

    test("Records: clamps invalid page numbers", () => {
        const applications = fixture();

        assert.equal(
            queryApplications(applications, { page: -1 }).page,
            1
        );

        assert.equal(
            queryApplications(applications, { page: 999 }).page,
            40
        );
    });

    test("Records: handles a partial last page", () => {
        const result = queryApplications(
            fixture(53),
            { page: 3, pageSize: 25 }
        );

        assert.equal(result.records.length, 3);
        assert.equal(result.from, 51);
        assert.equal(result.to, 53);
    });

    test("Records: searches job titles", () => {
        const result = queryApplications(
            fixture(),
            { search: "Developer 1000" }
        );

        assert.equal(result.total, 1);
        assert.equal(result.records[0].id, "record-1000");
    });

    test("Records: searches employer names", () => {
        const result = queryApplications(
            fixture(),
            { search: "fictional company 1000" }
        );

        assert.equal(result.total, 1);
    });

    test("Records: searches resume revisions", () => {
        const result = queryApplications(
            fixture(),
            { search: "German resume.pdf" }
        );

        assert.equal(result.total, 500);
    });

    test("Records: searches cover letters and attachments", () => {
        const applications = fixture();

        for (const search of [
            "Cover Letter.pdf",
            "Certificate.pdf"
        ]) {
            assert.equal(
                queryApplications(applications, { search }).total,
                1000
            );
        }
    });

    test("Records: searches locations", () => {
        assert.equal(
            queryApplications(fixture(), {
                search: "Berlin"
            }).total,
            500
        );
    });

    test("Records: combines search, status and date filters", () => {
        const result = queryApplications(fixture(), {
            search: "German Berlin",
            status: "Submitted",
            from: "2026-12-20",
            to: "2026-12-20"
        });

        assert.equal(result.total, 500);
    });

    test("Records: filters employers", () => {
        const result = queryApplications(fixture(), {
            employer: "Fictional Company 1000"
        });

        assert.equal(result.total, 1);
    });

    test("Records: sorts in ascending and descending order", () => {
        const applications = fixture();

        const ascending = queryApplications(applications, {
            sortBy: "role",
            direction: "asc"
        });

        const descending = queryApplications(applications, {
            sortBy: "role",
            direction: "desc"
        });

        assert.equal(ascending.records[0].id, "record-1");
        assert.equal(descending.records[0].id, "record-1000");
    });

    test("Records: separates archived and active applications", () => {
        const applications = fixture();

        applications["record-1"].archived = true;

        assert.equal(
            queryApplications(applications).total,
            999
        );

        assert.equal(
            queryApplications(applications, {
                scope: "archive"
            }).total,
            1
        );

        assert.equal(
            queryApplications(applications, {
                scope: "all"
            }).total,
            1000
        );
    });

    test("Records: handles empty search results", () => {
        const result = queryApplications(fixture(), {
            search: "NONEXISTENT_RECORD"
        });

        assert.equal(result.total, 0);
        assert.equal(result.from, 0);
        assert.equal(result.to, 0);
        assert.equal(result.records.length, 0);
    });

    test("Records: does not invent a submission date", () => {
        const application = createApplication(
            "Developer",
            "Fictional Company"
        );

        application.status = "Submitted";

        const record = applicationRecord("sample", application);

        assert.equal(record.submittedOn, "");
    });

    test("Records: preserves source data", () => {
        const applications = fixture();
        const before = JSON.stringify(applications);

        queryApplications(applications, {
            search: "German",
            sortBy: "employer",
            direction: "desc",
            page: 3
        });

        assert.equal(JSON.stringify(applications), before);
    });
}

/* Historical submission search tests */

{
    const test = require("node:test");
    const assert = require("node:assert/strict");

    const {
        applicationRecord,
        queryApplications,
        createApplication
    } = require("./application.js");

    function historicalFixture() {
        const application = createApplication(
            "Software Engineer",
            "Historical Sample Company"
        );

        return {
            historical: {
                ...application,
                status: "Interview",
                location: "Berlin",
                captures: [
                    {
                        label: "Resume_EN_v1.pdf",
                        coverLetter: {
                            label: "Cover_EN_v1.pdf"
                        },
                        attachments: [
                            { label: "Certificate_2025.pdf" }
                        ],
                        context: {
                            submittedOn: "2026-10-12"
                        }
                    },
                    {
                        label: "Resume_DE_v2.pdf",
                        context: {
                            submittedOn: "2026-11-18"
                        }
                    },
                    {
                        label: "Resume_DE_v3.pdf",
                        context: {
                            submittedOn: "2026-12-20"
                        }
                    }
                ]
            }
        };
    }

    test("Historical: indexes every submission date", () => {
        const data = historicalFixture();

        const record = applicationRecord(
            "historical",
            data.historical
        );

        assert.deepEqual(record.submissionDates, [
            "2026-10-12",
            "2026-11-18",
            "2026-12-20"
        ]);

        assert.equal(
            record.submittedOn,
            "2026-12-20"
        );
    });

    test("Historical: searches every submission date", () => {
        const data = historicalFixture();

        for (const search of [
            "2026-10-12",
            "2026-11-18",
            "2026-12-20"
        ]) {
            assert.equal(
                queryApplications(data, { search }).total,
                1
            );
        }
    });

    test("Historical: searches previous resume revisions", () => {
        const data = historicalFixture();

        for (const search of [
            "Resume_EN_v1.pdf",
            "Resume_DE_v2.pdf",
            "Resume_DE_v3.pdf"
        ]) {
            assert.equal(
                queryApplications(data, { search }).total,
                1
            );
        }
    });

    test("Historical: searches previous cover letters and attachments", () => {
        const data = historicalFixture();

        for (const search of [
            "Cover_EN_v1.pdf",
            "Certificate_2025.pdf"
        ]) {
            assert.equal(
                queryApplications(data, { search }).total,
                1
            );
        }
    });

    test("Historical: matches an earlier submission date range", () => {
        const result = queryApplications(
            historicalFixture(),
            {
                from: "2026-10-01",
                to: "2026-10-31"
            }
        );

        assert.equal(result.total, 1);
    });

    test("Historical: includes exact date boundaries", () => {
        const result = queryApplications(
            historicalFixture(),
            {
                from: "2026-11-18",
                to: "2026-11-18"
            }
        );

        assert.equal(result.total, 1);
    });

    test("Historical: rejects ranges without an actual submission", () => {
        const result = queryApplications(
            historicalFixture(),
            {
                from: "2026-11-19",
                to: "2026-12-19"
            }
        );

        assert.equal(result.total, 0);
    });

    test("Historical: combines document, status and date filters", () => {
        const result = queryApplications(
            historicalFixture(),
            {
                search: "Resume_EN_v1.pdf",
                status: "Interview",
                employer: "Historical Sample",
                from: "2026-10-01",
                to: "2026-10-31"
            }
        );

        assert.equal(result.total, 1);
    });

    test("Historical: preserves archive filtering", () => {
        const data = historicalFixture();

        data.historical.archived = true;

        const search = "2026-10-12";

        assert.equal(
            queryApplications(data, {
                search,
                scope: "active"
            }).total,
            0
        );

        assert.equal(
            queryApplications(data, {
                search,
                scope: "archive"
            }).total,
            1
        );

        assert.equal(
            queryApplications(data, {
                search,
                scope: "all"
            }).total,
            1
        );
    });

    test("Historical: search never mutates submission snapshots", () => {
        const data = historicalFixture();
        const original = structuredClone(data);

        queryApplications(data, {
            search: "Resume_EN_v1.pdf",
            from: "2026-10-01",
            to: "2026-12-31"
        });

        assert.deepEqual(data, original);
    });
}

/* Filename metadata tests */

{
    const test = require("node:test");
    const assert = require("node:assert/strict");

    const {
        createApplication,
        captureMaterial,
        applicationRecord,
        queryApplications
    } = require("./application.js");

    function filenameFixture() {
        const application = createApplication(
            "Software Engineer",
            "Fictional Metadata Company"
        );

        const resume = {
            id: "custom-resume-v1",
            label: "Professional profile",
            filename: "Fictional_CV_DE_2026.pdf",
            content: "Original resume content."
        };

        const attachment = {
            id: "custom-attachment-v1",
            label: "Professional qualification",
            filename: "Fictional_Degree_2026.pdf",
            content: "Original qualification content."
        };

        const action = {
            type: "confirm",
            outcome: "confirmed",
            materialId: resume.id,
            coverId: "cover-de-v1",
            attachmentIds: [attachment.id],
            availableResumes: [resume],
            availableAttachments: [attachment],
            submittedOn: "2026-12-20",
            channel: "email",
            recordedAt: "2026-12-20T10:00:00.000Z"
        };

        const captured = captureMaterial(application, action);

        assert.equal(captured.captures.length, 1);

        return {
            application,
            resume,
            attachment,
            action,
            captured,
            data: { sample: captured }
        };
    }

    test("Filename: preserves actual resume filename", () => {
        const { captured } = filenameFixture();

        assert.equal(
            captured.captures[0].filename,
            "Fictional_CV_DE_2026.pdf"
        );

        assert.equal(
            captured.captures[0].label,
            "Professional profile"
        );
    });

    test("Filename: preserves cover letter filename", () => {
        const { captured } = filenameFixture();

        assert.equal(
            captured.captures[0].coverLetter.filename,
            "Fictional_Cover_DE_v1.pdf"
        );
    });

    test("Filename: preserves attachment filename", () => {
        const { captured } = filenameFixture();

        assert.equal(
            captured.captures[0].attachments[0].filename,
            "Fictional_Degree_2026.pdf"
        );
    });

    test("Filename: indexes filenames separately from labels", () => {
        const { captured } = filenameFixture();

        const record = applicationRecord("sample", captured);

        assert.deepEqual(record.filenames, [
            "Fictional_CV_DE_2026.pdf",
            "Fictional_Cover_DE_v1.pdf",
            "Fictional_Degree_2026.pdf"
        ]);

        assert.ok(
            record.documents.includes("Professional profile")
        );

        assert.ok(
            !record.documents.includes("Fictional_CV_DE_2026.pdf")
        );
    });

    test("Filename: searches actual resume filename", () => {
        const { data } = filenameFixture();

        assert.equal(
            queryApplications(data, {
                search: "Fictional_CV_DE_2026.pdf"
            }).total,
            1
        );
    });

    test("Filename: search is case insensitive", () => {
        const { data } = filenameFixture();

        assert.equal(
            queryApplications(data, {
                search: "fictional_cv_de_2026.PDF"
            }).total,
            1
        );
    });

    test("Filename: searches cover letter and attachment", () => {
        const { data } = filenameFixture();

        for (const search of [
            "Fictional_Cover_DE_v1.pdf",
            "Fictional_Degree_2026.pdf"
        ]) {
            assert.equal(
                queryApplications(data, { search }).total,
                1
            );
        }
    });

    test("Filename: searches material identifiers", () => {
        const { data } = filenameFixture();

        for (const search of [
            "custom-resume-v1",
            "cover-de-v1",
            "custom-attachment-v1"
        ]) {
            assert.equal(
                queryApplications(data, { search }).total,
                1
            );
        }
    });

    test("Filename: combines filename and date filters", () => {
        const { data } = filenameFixture();

        assert.equal(
            queryApplications(data, {
                search: "Fictional_CV_DE_2026.pdf",
                from: "2026-12-20",
                to: "2026-12-20"
            }).total,
            1
        );

        assert.equal(
            queryApplications(data, {
                search: "Fictional_CV_DE_2026.pdf",
                from: "2026-12-21"
            }).total,
            0
        );
    });

    test("Filename: preserves metadata after source changes", () => {
        const {
            resume,
            attachment,
            captured,
            data
        } = filenameFixture();

        const original = structuredClone(captured.captures[0]);

        resume.filename = "Modified_Resume.pdf";
        resume.label = "Modified profile";
        resume.content = "Modified resume content.";

        attachment.filename = "Modified_Attachment.pdf";
        attachment.content = "Modified attachment content.";

        assert.deepEqual(captured.captures[0], original);

        assert.equal(
            queryApplications(data, {
                search: "Fictional_CV_DE_2026.pdf"
            }).total,
            1
        );

        assert.equal(
            queryApplications(data, {
                search: "Modified_Resume.pdf"
            }).total,
            0
        );
    });

    test("Filename: preserves previous filenames after new submission", () => {
        const {
            captured,
            action,
            resume
        } = filenameFixture();

        const nextResume = {
            ...resume,
            id: "custom-resume-v2",
            filename: "Fictional_CV_DE_2027.pdf",
            content: "Updated resume content."
        };

        const updated = captureMaterial(captured, {
            ...action,
            materialId: nextResume.id,
            availableResumes: [nextResume],
            submittedOn: "2027-01-05",
            recordedAt: "2027-01-05T10:00:00.000Z"
        });

        assert.equal(updated.captures.length, 2);

        for (const search of [
            "Fictional_CV_DE_2026.pdf",
            "Fictional_CV_DE_2027.pdf"
        ]) {
            assert.equal(
                queryApplications(
                    { sample: updated },
                    { search }
                ).total,
                1
            );
        }

        assert.equal(
            updated.captures[0].filename,
            "Fictional_CV_DE_2026.pdf"
        );
    });

    test("Filename: does not invent missing metadata", () => {
        const {
            application,
            action,
            resume
        } = filenameFixture();

        const legacyResume = { ...resume };

        delete legacyResume.filename;

        const captured = captureMaterial(application, {
            ...action,
            availableResumes: [legacyResume]
        });

        assert.equal(captured.captures.length, 1);

        assert.equal(
            Object.hasOwn(captured.captures[0], "filename"),
            false
        );

        const record = applicationRecord("sample", captured);

        assert.ok(
            !record.filenames.includes("undefined")
        );

        assert.ok(
            !record.filenames.includes("Fictional_CV_DE_2026.pdf")
        );
    });

    test("Filename: excludes unresolved submission captures", () => {
        const {
            application,
            action
        } = filenameFixture();

        const pending = captureMaterial(application, {
            ...action,
            outcome: "unknown"
        });

        assert.ok(pending.pendingCapture);

        assert.equal(
            queryApplications(
                { sample: pending },
                { search: "Fictional_CV_DE_2026.pdf" }
            ).total,
            0
        );

        const reconciled = captureMaterial(pending, {
            type: "check"
        });

        assert.equal(
            queryApplications(
                { sample: reconciled },
                { search: "Fictional_CV_DE_2026.pdf" }
            ).total,
            1
        );
    });

    test("Filename: search preserves archived record boundaries", () => {
        const { captured } = filenameFixture();

        const data = {
            sample: {
                ...captured,
                archived: true
            }
        };

        assert.equal(
            queryApplications(data, {
                search: "Fictional_CV_DE_2026.pdf",
                scope: "active"
            }).total,
            0
        );

        assert.equal(
            queryApplications(data, {
                search: "Fictional_CV_DE_2026.pdf",
                scope: "archive"
            }).total,
            1
        );
    });
}

/* Structured application details tests */

{
    const structuredTest = require("node:test");
    const structuredAssert = require("node:assert/strict");

    const {
        readApplicationDetails,
        updateApplicationDetails,
        createApplication,
        applicationRecord,
        queryApplications,
        editApplication
    } = require("./application.js");

    function fixture() {
        return createApplication(
            "Software Engineer",
            "Fictional Company"
        );
    }

    structuredTest("Details: initializes structured fields", () => {
        const application = fixture();

        structuredAssert.deepEqual(
            readApplicationDetails(application),
            {
                role: "Software Engineer",
                employer: "Fictional Company",
                location: "",
                notes: ""
            }
        );
    });

    structuredTest("Details: supports legacy records", () => {
        const application = {
            title: "Backend Developer · Example Company"
        };

        structuredAssert.deepEqual(
            readApplicationDetails(application),
            {
                role: "Backend Developer",
                employer: "Example Company",
                location: "",
                notes: ""
            }
        );
    });

    structuredTest("Details: structured fields take precedence", () => {
        const application = {
            title: "Legacy Role · Legacy Company",
            role: "New Role",
            employer: "New Company"
        };

        const details = readApplicationDetails(application);

        structuredAssert.equal(details.role, "New Role");
        structuredAssert.equal(details.employer, "New Company");
    });

    structuredTest("Details: updates all structured fields", () => {
        const application = fixture();

        const updated = updateApplicationDetails(application, {
            role: "Full-Stack Developer",
            employer: "Example Technologies",
            location: "Nuremberg",
            notes: "Prepare for technical interview."
        });

        structuredAssert.equal(
            updated.title,
            "Full-Stack Developer · Example Technologies"
        );

        structuredAssert.equal(updated.location, "Nuremberg");

        structuredAssert.equal(
            updated.notes,
            "Prepare for technical interview."
        );
    });

    structuredTest("Details: supports partial updates", () => {
        const application = fixture();

        const updated = updateApplicationDetails(application, {
            location: "Erlangen"
        });

        structuredAssert.equal(updated.location, "Erlangen");
        structuredAssert.equal(updated.role, application.role);
        structuredAssert.equal(updated.employer, application.employer);
        structuredAssert.equal(updated.title, application.title);
    });

    structuredTest("Details: trims field whitespace", () => {
        const updated = updateApplicationDetails(fixture(), {
            role: "  PHP Developer  ",
            employer: "  Example GmbH  ",
            location: "  Berlin  ",
            notes: "  Follow up next week.  "
        });

        structuredAssert.equal(updated.role, "PHP Developer");
        structuredAssert.equal(updated.employer, "Example GmbH");
        structuredAssert.equal(updated.location, "Berlin");
        structuredAssert.equal(updated.notes, "Follow up next week.");
    });

    structuredTest("Details: rejects empty required fields", () => {
        const application = fixture();

        for (const details of [
            { role: "" },
            { role: "   " },
            { employer: "" },
            { employer: "   " }
        ]) {
            structuredAssert.strictEqual(
                updateApplicationDetails(application, details),
                application
            );
        }
    });

    structuredTest("Details: rejects invalid field types", () => {
        const application = fixture();

        for (const details of [
            null,
            "invalid",
            { role: 123 },
            { employer: null },
            { location: [] },
            { notes: {} }
        ]) {
            structuredAssert.strictEqual(
                updateApplicationDetails(application, details),
                application
            );
        }
    });

    structuredTest("Details: accepts exact field length limits", () => {
        const application = fixture();

        const updated = updateApplicationDetails(application, {
            role: "r".repeat(100),
            employer: "e".repeat(100),
            location: "l".repeat(160),
            notes: "n".repeat(10000)
        });

        structuredAssert.equal(updated.role.length, 100);
        structuredAssert.equal(updated.employer.length, 100);
        structuredAssert.equal(updated.location.length, 160);
        structuredAssert.equal(updated.notes.length, 10000);
    });

    structuredTest("Details: rejects excessive field lengths", () => {
        const application = fixture();

        for (const details of [
            { role: "r".repeat(101) },
            { employer: "e".repeat(101) },
            { location: "l".repeat(161) },
            { notes: "n".repeat(10001) }
        ]) {
            structuredAssert.strictEqual(
                updateApplicationDetails(application, details),
                application
            );
        }
    });

    structuredTest("Details: archived records cannot be edited", () => {
        const application = {
            ...fixture(),
            archived: true
        };

        structuredAssert.strictEqual(
            updateApplicationDetails(application, {
                role: "Changed Role",
                notes: "Changed notes"
            }),
            application
        );
    });

    structuredTest("Details: preserves original application", () => {
        const application = fixture();
        const original = structuredClone(application);

        const updated = updateApplicationDetails(application, {
            role: "Backend Developer",
            notes: "New notes"
        });

        structuredAssert.notStrictEqual(updated, application);
        structuredAssert.deepEqual(application, original);
    });

    structuredTest("Details: preserves recorded history", () => {
        const application = {
            ...fixture(),
            status: "Submitted",
            history: [{
                from: "Preparing",
                to: "Submitted",
                reason: "Original progress"
            }],
            captures: [{
                id: 1,
                label: "Original Resume",
                content: "Original submitted content",
                context: {
                    application: "Original Role · Original Company",
                    submittedOn: "2026-12-20"
                }
            }]
        };

        const original = structuredClone(application);

        const updated = updateApplicationDetails(application, {
            role: "Updated Role",
            employer: "Updated Company",
            notes: "Updated notes"
        });

        structuredAssert.deepEqual(
            updated.history,
            original.history
        );

        structuredAssert.deepEqual(
            updated.captures,
            original.captures
        );

        structuredAssert.equal(
            updated.status,
            original.status
        );

        structuredAssert.deepEqual(application, original);
    });

    structuredTest("Details: preserves follow-up information", () => {
        const application = {
            ...fixture(),
            followUp: {
                action: "Contact recruiter",
                date: "2026-12-28",
                zone: "Europe/Berlin"
            }
        };

        const updated = updateApplicationDetails(application, {
            notes: "Interview preparation"
        });

        structuredAssert.deepEqual(
            updated.followUp,
            application.followUp
        );
    });

    structuredTest("Details: ignores unrelated property updates", () => {
        const application = fixture();

        const updated = updateApplicationDetails(application, {
            notes: "Valid notes",
            status: "Offer",
            archived: true,
            captures: [],
            history: []
        });

        structuredAssert.equal(updated.status, "Preparing");
        structuredAssert.equal(updated.archived, false);

        structuredAssert.strictEqual(
            updated.captures,
            application.captures
        );

        structuredAssert.strictEqual(
            updated.history,
            application.history
        );
    });

    structuredTest("Details: preserves delimiter inside structured role", () => {
        const application = updateApplicationDetails(fixture(), {
            role: "Developer · Platform Engineering",
            employer: "Example Company"
        });

        const record = applicationRecord("example", application);

        structuredAssert.equal(
            record.role,
            "Developer · Platform Engineering"
        );

        structuredAssert.equal(
            record.employer,
            "Example Company"
        );
    });

    structuredTest("Details: updated location is searchable", () => {
        const application = updateApplicationDetails(fixture(), {
            location: "Nuremberg"
        });

        const result = queryApplications(
            { example: application },
            { search: "nuremberg" }
        );

        structuredAssert.equal(result.total, 1);
        structuredAssert.equal(result.records[0].id, "example");
    });

    structuredTest("Details: updated employer is searchable", () => {
        const application = updateApplicationDetails(fixture(), {
            employer: "Updated Technologies"
        });

        const result = queryApplications(
            { example: application },
            { employer: "Updated Technologies" }
        );

        structuredAssert.equal(result.total, 1);
    });

    structuredTest("Details: legacy title editing remains compatible", () => {
        const application = editApplication(
            fixture(),
            "Java Developer · Example Company"
        );

        const details = readApplicationDetails(application);

        structuredAssert.equal(details.role, "Java Developer");
        structuredAssert.equal(details.employer, "Example Company");
    });

    structuredTest("Details: optional fields can be cleared", () => {
        const application = updateApplicationDetails(fixture(), {
            location: "Berlin",
            notes: "Temporary notes"
        });

        const updated = updateApplicationDetails(application, {
            location: "",
            notes: ""
        });

        structuredAssert.equal(updated.location, "");
        structuredAssert.equal(updated.notes, "");
    });
}

/* Lifecycle projection tests */

const lifecycleModel = require("./application.js");

function lifecycleFixture() {
    return lifecycleModel.createApplication(
        "Backend Developer",
        "Fictional Lifecycle Company"
    );
}

function lifecycleStage(projection, name) {
    return projection.stages.find(stage => stage.name === name);
}

test("lifecycle contains seven distinct stages", () => {
    const result = lifecycleModel.projectLifecycle(lifecycleFixture());

    assert.equal(result.stages.length, 7);
    assert.equal(new Set(result.stages.map(s => s.name)).size, 7);
});

test("new application starts at Preparing", () => {
    const result = lifecycleModel.projectLifecycle(lifecycleFixture());

    assert.equal(result.currentStatus, "Preparing");
    assert.equal(lifecycleStage(result, "Preparing").state, "current");
    assert.equal(result.eventCount, 0);
});

test("future main stages are possible rather than recorded", () => {
    const result = lifecycleModel.projectLifecycle(lifecycleFixture());

    for (const name of ["Ready", "Submitted", "Interview", "Offer"]) {
        assert.equal(lifecycleStage(result, name).state, "possible");
    }
});

test("rejection and withdrawal are alternative outcomes", () => {
    const result = lifecycleModel.projectLifecycle(lifecycleFixture());

    for (const name of ["Rejected", "Withdrawn"]) {
        const stage = lifecycleStage(result, name);

        assert.equal(stage.state, "alternative");
        assert.equal(stage.alternative, true);
    }
});

test("direct transition does not invent intermediate stages", () => {
    const application = lifecycleModel.recordProgress(
        lifecycleFixture(),
        "Interview",
        "",
        "2026-12-20T10:00:00.000Z"
    );

    const result = lifecycleModel.projectLifecycle(application);

    assert.equal(lifecycleStage(result, "Preparing").state, "recorded");
    assert.equal(lifecycleStage(result, "Ready").state, "unrecorded");
    assert.equal(lifecycleStage(result, "Submitted").state, "unrecorded");
    assert.equal(lifecycleStage(result, "Interview").state, "current");
});

test("recorded transitions expose exact timestamps", () => {
    const timestamp = "2026-12-20T10:00:00.000Z";

    const application = lifecycleModel.recordProgress(
        lifecycleFixture(),
        "Ready",
        "",
        timestamp
    );

    const result = lifecycleModel.projectLifecycle(application);
    const stage = lifecycleStage(result, "Ready");

    assert.equal(stage.recorded, true);
    assert.equal(stage.eventCount, 1);
    assert.equal(stage.lastRecordedAt, timestamp);
});

test("backward transition preserves previously recorded stages", () => {
    const first = lifecycleModel.recordProgress(
        lifecycleFixture(),
        "Interview",
        "",
        "2026-12-19T10:00:00.000Z"
    );

    const second = lifecycleModel.recordProgress(
        first,
        "Ready",
        "Correction",
        "2026-12-20T10:00:00.000Z"
    );

    const result = lifecycleModel.projectLifecycle(second);

    assert.equal(lifecycleStage(result, "Ready").state, "current");
    assert.equal(lifecycleStage(result, "Interview").state, "recorded");
    assert.equal(result.eventCount, 2);
});

test("repeated status events retain their count and latest timestamp", () => {
    const first = lifecycleModel.recordProgress(
        lifecycleFixture(),
        "Submitted",
        "",
        "2026-12-19T10:00:00.000Z"
    );

    const second = lifecycleModel.recordProgress(
        first,
        "Submitted",
        "Additional information",
        "2026-12-20T10:00:00.000Z"
    );

    const result = lifecycleModel.projectLifecycle(second);
    const stage = lifecycleStage(result, "Submitted");

    assert.equal(stage.eventCount, 2);
    assert.equal(stage.lastRecordedAt, "2026-12-20T10:00:00.000Z");
});

test("rejected application has no projected future main stages", () => {
    const application = lifecycleModel.recordProgress(
        lifecycleFixture(),
        "Rejected",
        "",
        "2026-12-20T10:00:00.000Z"
    );

    const result = lifecycleModel.projectLifecycle(application);

    assert.equal(result.closed, true);
    assert.equal(lifecycleStage(result, "Rejected").state, "current");
    assert.equal(result.stages.some(s => s.state === "possible"), false);
});

test("withdrawn application is represented as an alternative outcome", () => {
    const application = lifecycleModel.recordProgress(
        lifecycleFixture(),
        "Withdrawn",
        "",
        "2026-12-20T10:00:00.000Z"
    );

    const result = lifecycleModel.projectLifecycle(application);

    assert.equal(result.closed, true);
    assert.equal(lifecycleStage(result, "Withdrawn").state, "current");
});

test("archive state remains independent of lifecycle status", () => {
    const application = {
        ...lifecycleFixture(),
        archived: true
    };

    const result = lifecycleModel.projectLifecycle(application);

    assert.equal(result.archived, true);
    assert.equal(result.currentStatus, "Preparing");
    assert.equal(result.closed, false);
});

test("lifecycle projection does not modify the application record", () => {
    const application = lifecycleModel.recordProgress(
        lifecycleFixture(),
        "Submitted",
        "Sample submission",
        "2026-12-20T10:00:00.000Z"
    );

    const original = structuredClone(application);

    lifecycleModel.projectLifecycle(application);

    assert.deepEqual(application, original);
});

test("legacy status without history does not invent progress events", () => {
    const application = {
        ...lifecycleFixture(),
        status: "Submitted",
        history: []
    };

    const result = lifecycleModel.projectLifecycle(application);

    assert.equal(lifecycleStage(result, "Submitted").state, "current");
    assert.equal(lifecycleStage(result, "Submitted").recorded, false);
    assert.equal(lifecycleStage(result, "Ready").state, "unrecorded");
    assert.equal(result.eventCount, 0);
});

test("only one stage represents the current status", () => {
    for (const status of [
        "Preparing", "Ready", "Submitted",
        "Interview", "Offer", "Rejected", "Withdrawn"
    ]) {
        const application = {
            ...lifecycleFixture(),
            status
        };

        const result = lifecycleModel.projectLifecycle(application);

        assert.equal(
            result.stages.filter(s => s.state === "current").length,
            1
        );
    }
});

/* Historical document projection tests */

{
    const test = require("node:test");
    const assert = require("node:assert/strict");

    const {
        createApplication,
        captureMaterial,
        updateApplicationDetails,
        setArchived,
        projectApplicationDocuments,
        projectDocumentInventory
    } = require("./application.js");

    function fixture() {
        const original = createApplication(
            "Backend Developer",
            "Fictional Company"
        );

        const first = captureMaterial(original, {
            type: "confirm",
            outcome: "confirmed",
            materialId: "resume-en-v1",
            coverId: "cover-en-v1",
            attachmentIds: ["certificate-v1"],
            submittedOn: "2026-11-18",
            channel: "email",
            recordedAt: "2026-11-18T10:00:00Z"
        });

        const second = captureMaterial(first, {
            type: "confirm",
            outcome: "confirmed",
            materialId: "resume-de-v1",
            coverId: "cover-de-v1",
            attachmentIds: ["certificate-v1"],
            submittedOn: "2026-12-20",
            channel: "portal",
            recordedAt: "2026-12-20T10:00:00Z"
        });

        return { original, first, second };
    }

    test("Documents: empty application has no documents", () => {
        const { original } = fixture();

        assert.deepEqual(
            projectApplicationDocuments("a", original),
            []
        );
    });

    test("Documents: projects all confirmed materials", () => {
        const { first } = fixture();

        const rows = projectApplicationDocuments("a", first);

        assert.equal(rows.length, 3);

        assert.deepEqual(
            rows.map(row => row.type),
            ["resume", "cover-letter", "attachment"]
        );
    });

    test("Documents: retains every historical submission", () => {
        const { second } = fixture();

        const rows = projectApplicationDocuments("a", second);

        assert.equal(rows.length, 6);

        assert.deepEqual(
            rows.map(row => row.submissionId),
            [1, 1, 1, 2, 2, 2]
        );
    });

    test("Documents: preserves original filenames", () => {
        const { first } = fixture();

        const rows = projectApplicationDocuments("a", first);

        assert.deepEqual(
            rows.map(row => row.filename),
            [
                "Fictional_Resume_EN_v1.pdf",
                "Fictional_Cover_EN_v1.pdf",
                "Training record.pdf"
            ]
        );
    });

    test("Documents: preserves exact recorded content", () => {
        const { first } = fixture();

        const rows = projectApplicationDocuments("a", first);
        const capture = first.captures[0];

        assert.equal(rows[0].content, capture.content);
        assert.equal(rows[1].content, capture.coverLetter.content);
        assert.equal(rows[2].content, capture.attachments[0].content);
    });

    test("Documents: preserves submission context", () => {
        const { first } = fixture();

        const rows = projectApplicationDocuments("a", first);

        for (const row of rows) {
            assert.equal(row.applicationId, "a");
            assert.equal(row.submittedOn, "2026-11-18");
            assert.equal(row.channel, "Email");
            assert.equal(
                row.recordedAt,
                "2026-11-18T10:00:00Z"
            );
        }
    });

    test("Documents: retains correction relationships", () => {
        const { second } = fixture();

        const rows = projectApplicationDocuments("a", second);

        assert.equal(rows[0].corrects, null);
        assert.equal(rows[3].corrects, 1);
    });

    test("Documents: repeated materials have distinct identities", () => {
        const { second } = fixture();

        const rows = projectApplicationDocuments("a", second);

        assert.equal(
            new Set(rows.map(row => row.id)).size,
            rows.length
        );

        const attachments = rows.filter(
            row => row.type === "attachment"
        );

        assert.equal(
            attachments[0].materialId,
            attachments[1].materialId
        );

        assert.notEqual(
            attachments[0].id,
            attachments[1].id
        );
    });

    test("Documents: identities remain stable across projections", () => {
        const { second } = fixture();

        assert.deepEqual(
            projectApplicationDocuments("a", second),
            projectApplicationDocuments("a", second)
        );
    });

    test("Documents: application identities remain isolated", () => {
        const { first } = fixture();

        const rows = projectDocumentInventory({
            a: first,
            b: first
        });

        assert.equal(rows.length, 6);

        assert.equal(
            new Set(rows.map(row => row.id)).size,
            6
        );
    });

    test("Documents: excludes unresolved captures", () => {
        const { first } = fixture();

        const pending = captureMaterial(first, {
            type: "confirm",
            outcome: "unknown",
            materialId: "resume-de-v1",
            coverId: "cover-de-v1",
            attachmentIds: [],
            submittedOn: "2026-12-20",
            channel: "portal",
            recordedAt: "2026-12-20T10:00:00Z"
        });

        assert.ok(pending.pendingCapture);

        assert.equal(
            projectApplicationDocuments("a", pending).length,
            3
        );

        const reconciled = captureMaterial(pending, {
            type: "check"
        });

        assert.equal(
            projectApplicationDocuments("a", reconciled).length,
            5
        );
    });

    test("Documents: archive retains historical documents", () => {
        const { second } = fixture();

        const archived = setArchived(second, true);

        const rows = projectApplicationDocuments("a", archived);

        assert.equal(rows.length, 6);
        assert.ok(rows.every(row => row.archived));

        assert.deepEqual(
            rows.map(row => row.content),
            projectApplicationDocuments("a", second)
                .map(row => row.content)
        );
    });

    test("Documents: current detail edits preserve historical context", () => {
        const { first } = fixture();

        const edited = updateApplicationDetails(first, {
            role: "Senior Backend Developer",
            employer: "Renamed Fictional Company"
        });

        assert.notEqual(edited.title, first.title);

        assert.deepEqual(
            projectApplicationDocuments("a", edited),
            projectApplicationDocuments("a", first)
        );
    });

    test("Documents: does not invent missing metadata", () => {
        const application = {
            captures: [{
                id: 1,
                materialId: "legacy-resume",
                label: "Legacy resume",
                attachments: [],
                context: {}
            }]
        };

        const [row] = projectApplicationDocuments(
            "legacy",
            application
        );

        assert.equal(row.filename, null);
        assert.equal(row.content, null);
        assert.equal(row.submittedOn, "");
        assert.equal(row.recordedAt, null);
    });

    test("Documents: does not claim unavailable PDF binaries", () => {
        const { second } = fixture();

        const rows = projectApplicationDocuments("a", second);

        assert.ok(
            rows.every(row => row.binaryAvailable === false)
        );
    });

    test("Documents: projection cannot mutate source snapshots", () => {
        const { second } = fixture();

        const before = structuredClone(second);

        const rows = projectApplicationDocuments("a", second);

        rows[0].content = "Modified projection";
        rows[0].filename = "modified.pdf";
        rows[0].applicationTitle = "Modified title";

        assert.deepEqual(second, before);
    });
}

/* Document query engine tests */

{
    const test = require("node:test");
    const assert = require("node:assert/strict");

    const {
        createApplication,
        captureMaterial,
        setArchived,
        queryDocuments
    } = require("./application.js");

    function buildInventory(count) {
        const applications = {};

        for (let i = 1; i <= count; i++) {
            const id = "document-test-" + i;
            const german = i % 2 === 0;
            const day = String((i % 28) + 1).padStart(2, "0");
            const date = "2026-12-" + day;

            let application = createApplication(
                "Backend Developer",
                "Fictional Company " + i
            );

            application = captureMaterial(application, {
                type: "confirm",
                outcome: "confirmed",
                materialId: german
                    ? "resume-de-v1"
                    : "resume-en-v1",
                coverId: german
                    ? "cover-de-v1"
                    : "cover-en-v1",
                attachmentIds: ["certificate-v1"],
                submittedOn: date,
                channel: german ? "portal" : "email",
                recordedAt: date + "T10:00:00Z"
            });

            if (i % 10 === 0) {
                application = setArchived(application, true);
            }

            applications[id] = application;
        }

        return applications;
    }

    const applications = buildInventory(1000);

    test("Document query: supports 3000 historical documents", () => {
        const result = queryDocuments(applications);

        assert.equal(result.total, 3000);
        assert.equal(result.inventoryTotal, 3000);
        assert.equal(result.items.length, 25);
        assert.equal(result.totalPages, 120);
    });

    test("Document query: supports all page sizes", () => {
        for (const size of [25, 50, 100]) {
            const result = queryDocuments(applications, {
                pageSize: size
            });

            assert.equal(result.items.length, size);
            assert.equal(result.totalPages, 3000 / size);
        }
    });

    test("Document query: pagination has no missing or duplicate records", () => {
        const ids = new Set();

        for (let page = 1; page <= 30; page++) {
            const result = queryDocuments(applications, {
                page,
                pageSize: 100
            });

            for (const row of result.items) {
                assert.equal(ids.has(row.id), false);
                ids.add(row.id);
            }
        }

        assert.equal(ids.size, 3000);
    });

    test("Document query: clamps invalid page numbers", () => {
        for (const page of [-10, 0, NaN, Infinity]) {
            assert.equal(
                queryDocuments(applications, { page }).page,
                1
            );
        }

        assert.equal(
            queryDocuments(applications, {
                page: 9999
            }).page,
            120
        );
    });

    test("Document query: rejects unsupported page sizes", () => {
        assert.equal(
            queryDocuments(applications, {
                pageSize: 5000
            }).pageSize,
            25
        );
    });

    test("Document query: handles partial final page", () => {
        const result = queryDocuments(buildInventory(9), {
            page: 2,
            pageSize: 25
        });

        assert.equal(result.total, 27);
        assert.equal(result.items.length, 2);
        assert.equal(result.hasPrevious, true);
        assert.equal(result.hasNext, false);
    });

    test("Document query: filters each document type", () => {
        for (const type of [
            "resume",
            "cover-letter",
            "attachment"
        ]) {
            const result = queryDocuments(applications, { type });

            assert.equal(result.total, 1000);
            assert.ok(result.items.every(row => row.type === type));
        }
    });

    test("Document query: searches filenames case insensitively", () => {
        assert.equal(
            queryDocuments(applications, {
                search: "FICTIONAL_RESUME_DE_V1.PDF"
            }).total,
            500
        );
    });

    test("Document query: searches material identifiers", () => {
        assert.equal(
            queryDocuments(applications, {
                search: "certificate-v1"
            }).total,
            1000
        );
    });

    test("Document query: combines independent search terms", () => {
        const result = queryDocuments(applications, {
            search: "backend fictional resume-de-v1"
        });

        assert.equal(result.total, 500);
    });

    test("Document query: isolates a specific application", () => {
        const result = queryDocuments(applications, {
            applicationId: "document-test-42"
        });

        assert.equal(result.total, 3);

        assert.ok(result.items.every(
            row => row.applicationId === "document-test-42"
        ));
    });

    test("Document query: separates active and archived documents", () => {
        assert.equal(
            queryDocuments(applications, {
                scope: "active"
            }).total,
            2700
        );

        assert.equal(
            queryDocuments(applications, {
                scope: "archive"
            }).total,
            300
        );
    });

    test("Document query: filters submission channels", () => {
        assert.equal(
            queryDocuments(applications, {
                channel: "Email"
            }).total,
            1500
        );
    });

    test("Document query: includes exact date boundaries", () => {
        const result = queryDocuments(applications, {
            dateFrom: "2026-12-10",
            dateTo: "2026-12-10",
            pageSize: 100
        });

        assert.ok(result.total > 0);

        assert.ok(result.items.every(
            row => row.submittedOn === "2026-12-10"
        ));
    });

    test("Document query: combines type, archive and filename filters", () => {
        const result = queryDocuments(applications, {
            scope: "archive",
            type: "resume",
            search: "resume-de-v1"
        });

        assert.equal(result.total, 100);
    });

    test("Document query: sorts submission dates in both directions", () => {
        for (const direction of ["asc", "desc"]) {
            const result = queryDocuments(applications, {
                sortBy: "submittedOn",
                direction,
                pageSize: 100
            });

            const dates = result.items.map(row => row.submittedOn);
            const expected = [...dates].sort();

            if (direction === "desc") expected.reverse();

            assert.deepEqual(dates, expected);
        }
    });

    test("Document query: keeps missing filenames last", () => {
        const sample = buildInventory(1);

        sample.legacy = {
            captures: [{
                id: 1,
                materialId: "legacy",
                label: "Legacy document",
                context: {}
            }]
        };

        for (const direction of ["asc", "desc"]) {
            const result = queryDocuments(sample, {
                sortBy: "filename",
                direction
            });

            assert.equal(result.items.at(-1).filename, null);
        }
    });

    test("Document query: handles empty results", () => {
        const result = queryDocuments(applications, {
            search: "nonexistent-document-xyz"
        });

        assert.deepEqual(result.items, []);
        assert.equal(result.total, 0);
        assert.equal(result.inventoryTotal, 3000);
        assert.equal(result.page, 1);
        assert.equal(result.totalPages, 1);
        assert.equal(result.hasPrevious, false);
        assert.equal(result.hasNext, false);
    });

    test("Document query: preserves source records", () => {
        const before = structuredClone(applications);

        queryDocuments(applications, {
            sortBy: "filename",
            direction: "asc",
            scope: "archive"
        });

        assert.deepEqual(applications, before);
    });

    test("Document query: measures large inventory performance", () => {
        const durations = [];

        for (let i = 0; i < 20; i++) {
            const start = performance.now();

            queryDocuments(applications, {
                search: "fictional",
                sortBy: "filename",
                pageSize: 100
            });

            durations.push(performance.now() - start);
        }

        durations.sort((a, b) => a - b);

        console.log("DOCUMENT QUERY BENCHMARK:", JSON.stringify({
            applications: 1000,
            documents: 3000,
            iterations: 20,
            medianMs: Number(
                ((durations[9] + durations[10]) / 2).toFixed(2)
            ),
            maxMs: Number(durations.at(-1).toFixed(2))
        }));
    });
}

/* Historical document access tests */

{
    const test = require("node:test");
    const assert = require("node:assert/strict");

    const {
        createApplication,
        captureMaterial,
        projectApplicationDocuments,
        findHistoricalDocument,
        createHistoricalTextExport
    } = require("./application.js");

    function fixture() {
        const application = createApplication(
            "Backend Developer",
            "Fictional Company"
        );

        const first = captureMaterial(application, {
            type: "confirm",
            outcome: "confirmed",
            materialId: "resume-en-v1",
            coverId: "cover-en-v1",
            attachmentIds: ["certificate-v1"],
            submittedOn: "2026-11-18",
            channel: "email",
            recordedAt: "2026-11-18T10:00:00Z"
        });

        const second = captureMaterial(first, {
            type: "confirm",
            outcome: "confirmed",
            materialId: "resume-de-v1",
            coverId: "cover-de-v1",
            attachmentIds: ["certificate-v1"],
            submittedOn: "2026-12-20",
            channel: "portal",
            recordedAt: "2026-12-20T10:00:00Z"
        });

        assert.equal(second.captures.length, 2);

        return {
            applications: { sample: second },
            documents: projectApplicationDocuments(
                "sample", second
            )
        };
    }

    test("Document access: retrieves exact historical resume", () => {
        const { applications, documents } = fixture();
        const expected = documents.find(
            item => item.type === "resume" &&
                item.submissionId === 1
        );

        assert.deepEqual(
            findHistoricalDocument(applications, expected.id),
            expected
        );
    });

    test("Document access: retrieves every material independently", () => {
        const { applications, documents } = fixture();

        assert.equal(documents.length, 6);

        for (const document of documents) {
            assert.deepEqual(
                findHistoricalDocument(applications, document.id),
                document
            );
        }
    });

    test("Document access: distinguishes repeated attachments", () => {
        const { applications, documents } = fixture();
        const attachments = documents.filter(
            item => item.type === "attachment"
        );

        assert.equal(attachments.length, 2);
        assert.notEqual(attachments[0].id, attachments[1].id);

        for (const document of attachments) {
            assert.deepEqual(
                findHistoricalDocument(applications, document.id),
                document
            );
        }
    });

    test("Document access: rejects malformed identities", () => {
        const { applications } = fixture();

        for (const id of [
            null, undefined, 42, "", "{", "null",
            "{}", "[]", '["sample"]',
            '[123,1,"resume",0]'
        ]) {
            assert.equal(
                findHistoricalDocument(applications, id),
                null
            );
        }
    });

    test("Document access: rejects unknown application", () => {
        const { applications } = fixture();

        assert.equal(
            findHistoricalDocument(
                applications,
                JSON.stringify(["missing", 1, "resume", 0])
            ),
            null
        );
    });

    test("Document access: rejects unknown submission", () => {
        const { applications } = fixture();

        assert.equal(
            findHistoricalDocument(
                applications,
                JSON.stringify(["sample", 999, "resume", 0])
            ),
            null
        );
    });

    test("Document access: rejects unknown material position", () => {
        const { applications } = fixture();

        assert.equal(
            findHistoricalDocument(
                applications,
                JSON.stringify(["sample", 1, "attachment", 99])
            ),
            null
        );
    });

    test("Document access: excludes pending submissions", () => {
        const { applications } = fixture();

        applications.sample = captureMaterial(
            applications.sample,
            {
                type: "confirm",
                outcome: "unknown",
                materialId: "resume-en-v1",
                coverId: "",
                attachmentIds: [],
                submittedOn: "2026-12-21",
                channel: "email",
                recordedAt: "2026-12-21T10:00:00Z"
            }
        );

        assert.ok(applications.sample.pendingCapture);

        assert.equal(
            findHistoricalDocument(
                applications,
                JSON.stringify(["sample", 3, "resume", 0])
            ),
            null
        );
    });

    test("Document access: preserves archived document access", () => {
        const { applications, documents } = fixture();

        applications.sample.archived = true;

        const result = findHistoricalDocument(
            applications, documents[0].id
        );

        assert.equal(result.archived, true);
        assert.equal(result.content, documents[0].content);
    });

    test("Document access: preserves historical context after edits", () => {
        const { applications, documents } = fixture();

        applications.sample.title = "Changed role and employer";
        applications.sample.employer = "Changed employer";

        assert.deepEqual(
            findHistoricalDocument(applications, documents[0].id),
            documents[0]
        );
    });

    test("Document access: returned record cannot mutate history", () => {
        const { applications, documents } = fixture();
        const before = structuredClone(applications);

        const result = findHistoricalDocument(
            applications, documents[0].id
        );

        result.content = "Modified content";
        result.filename = "modified.pdf";

        assert.deepEqual(applications, before);
    });

    test("Document access: rejects inherited application properties", () => {
        const applications = Object.create({
            sample: fixture().applications.sample
        });

        assert.equal(
            findHistoricalDocument(
                applications,
                JSON.stringify(["sample", 1, "resume", 0])
            ),
            null
        );
    });

    test("Text export: preserves exact recorded content", () => {
        const { documents } = fixture();

        for (const document of documents) {
            const result = createHistoricalTextExport(document);

            assert.equal(result.content, document.content);
            assert.equal(result.originalBinary, false);
            assert.equal(result.mimeType, "text/plain;charset=utf-8");
        }
    });

    test("Text export: preserves Unicode and line endings", () => {
        const content =
            "Lebenslauf\r\n" +
            "\u00c4\u00d6\u00dc \u00e4\u00f6\u00fc \u00df\n" +
            "\u0641\u0627\u0631\u0633\u06cc";

        const result = createHistoricalTextExport({
            filename: "Resume.pdf",
            content
        });

        assert.equal(result.content, content);

        assert.equal(
            Buffer.from(result.content, "utf8").toString("utf8"),
            content
        );
    });

    test("Text export: never presents text as an original PDF", () => {
        const result = createHistoricalTextExport({
            filename: "Resume.pdf",
            content: "Recorded content"
        });

        assert.equal(
            result.filename,
            "Resume.recorded-content.txt"
        );

        assert.equal(result.originalBinary, false);
    });

    test("Text export: removes directory components", () => {
        const result = createHistoricalTextExport({
            filename: "../../private/Resume.pdf",
            content: "Sample"
        });

        assert.equal(
            result.filename,
            "Resume.recorded-content.txt"
        );
    });

    test("Text export: sanitises unsafe filename characters", () => {
        const result = createHistoricalTextExport({
            filename: 'Resume<>:"|?*.pdf',
            content: "Sample"
        });

        assert.doesNotMatch(
            result.filename,
            /[<>:"/\\|?*\x00-\x1f\x7f]/
        );
    });

    test("Text export: handles Windows reserved filenames", () => {
        for (const name of ["CON", "PRN", "AUX", "NUL", "COM1", "LPT9"]) {
            const result = createHistoricalTextExport({
                filename: name + ".pdf",
                content: "Sample"
            });

            assert.equal(
                result.filename,
                "_" + name + ".recorded-content.txt"
            );
        }
    });

    test("Text export: handles missing and excessive filenames", () => {
        const missing = createHistoricalTextExport({
            content: "Sample"
        });

        assert.equal(
            missing.filename,
            "historical-document.recorded-content.txt"
        );

        const excessive = createHistoricalTextExport({
            filename: "a".repeat(500) + ".pdf",
            content: "Sample"
        });

        assert.equal(
            excessive.filename,
            "a".repeat(100) + ".recorded-content.txt"
        );
    });

    test("Text export: rejects missing content but preserves empty text", () => {
        for (const document of [
            null, undefined, {}, { content: null },
            { content: 42 }
        ]) {
            assert.equal(
                createHistoricalTextExport(document),
                null
            );
        }

        assert.equal(
            createHistoricalTextExport({ content: "" }).content,
            ""
        );
    });
}

/* Submission folder model tests */

{
    const test = require("node:test");
    const assert = require("node:assert/strict");

    const {
        createApplication,
        captureMaterial,
        updateApplicationDetails,
        readHistoricalSubmissionIdentity,
        projectSubmissionFolders,
        findHistoricalDocument,
        setArchived
    } = require("./application.js");

    function capture(application, overrides = {}) {
        return captureMaterial(application, {
            type: "confirm",
            outcome: "confirmed",
            materialId: "resume-de-v1",
            coverId: "cover-de-v1",
            attachmentIds: ["certificate-v1"],
            channel: "email",
            submittedOn: "2026-12-20",
            recordedAt: "2026-12-20T10:00:00Z",
            ...overrides
        });
    }

    function fixture() {
        return capture(createApplication(
            "Backend Developer",
            "Fictional Company"
        ));
    }

    test("Folders: empty inventory produces no folders", () => {
        assert.deepEqual(projectSubmissionFolders({}), []);
    });

    test("Folders: applications without submissions are excluded", () => {
        const application = createApplication("Developer", "Company");

        assert.deepEqual(
            projectSubmissionFolders({ a: application }),
            []
        );
    });

    test("Folders: captures structured historical identity", () => {
        const application = fixture();

        assert.deepEqual(
            application.captures[0].historicalIdentity,
            {
                role: "Backend Developer",
                employer: "Fictional Company"
            }
        );
    });

    test("Folders: generates exact chronological path", () => {
        const [folder] = projectSubmissionFolders({
            a: fixture()
        });

        assert.deepEqual(folder.path, [
            "2026", "12", "20",
            "Fictional Company",
            "Backend Developer"
        ]);

        assert.equal(
            folder.folderId,
            JSON.stringify(folder.path)
        );
    });

    test("Folders: preserves historical employer after editing", () => {
        const application = fixture();

        const edited = updateApplicationDetails(application, {
            employer: "New Company"
        });

        assert.deepEqual(
            projectSubmissionFolders({ a: edited }),
            projectSubmissionFolders({ a: application })
        );
    });

    test("Folders: preserves historical role after editing", () => {
        const application = fixture();

        const edited = updateApplicationDetails(application, {
            role: "Senior Developer"
        });

        assert.deepEqual(
            projectSubmissionFolders({ a: edited }),
            projectSubmissionFolders({ a: application })
        );
    });

    test("Folders: preserves delimiters in structured identities", () => {
        const application = capture(createApplication(
            "Developer · Backend",
            "Company · Division"
        ));

        const [folder] = projectSubmissionFolders({
            a: application
        });

        assert.equal(folder.role, "Developer · Backend");
        assert.equal(folder.employer, "Company · Division");
        assert.equal(folder.identitySource, "structured");
    });

    test("Folders: resolves unambiguous legacy titles", () => {
        assert.deepEqual(
            readHistoricalSubmissionIdentity({
                context: {
                    application: "Developer · Legacy Company"
                }
            }),
            {
                role: "Developer",
                employer: "Legacy Company",
                source: "legacy-title"
            }
        );
    });

    test("Folders: does not guess ambiguous legacy identities", () => {
        assert.deepEqual(
            readHistoricalSubmissionIdentity({
                context: {
                    application: "Developer · Team · Company"
                }
            }),
            {
                role: null,
                employer: null,
                source: "unresolved-legacy"
            }
        );
    });

    test("Folders: handles unavailable historical identity", () => {
        assert.deepEqual(
            readHistoricalSubmissionIdentity({}),
            {
                role: null,
                employer: null,
                source: "unavailable"
            }
        );
    });

    test("Folders: preserves missing submission dates", () => {
        const application = fixture();

        delete application.captures[0].context.submittedOn;

        const [folder] = projectSubmissionFolders({
            a: application
        });

        assert.equal(folder.submittedOn, null);

        assert.deepEqual(
            folder.path.slice(0, 3),
            [null, null, null]
        );
    });

    test("Folders: rejects impossible historical dates", () => {
        const application = fixture();

        application.captures[0].context.submittedOn =
            "2026-02-30";

        const [folder] = projectSubmissionFolders({
            a: application
        });

        assert.equal(folder.submittedOn, null);
    });

    test("Folders: retains distinct same-day submissions", () => {
        const application = capture(fixture(), {
            materialId: "resume-en-v2"
        });

        const folders = projectSubmissionFolders({
            a: application
        });

        assert.equal(folders.length, 2);

        assert.equal(
            folders[0].folderId,
            folders[1].folderId
        );

        assert.notEqual(folders[0].id, folders[1].id);
    });

    test("Folders: retains correction relationships", () => {
        const application = capture(fixture(), {
            channel: "portal"
        });

        const folders = projectSubmissionFolders({
            a: application
        });

        assert.equal(
            folders.find(item => item.submissionId === 2).corrects,
            1
        );
    });

    test("Folders: sorts newest submission dates first", () => {
        const application = capture(fixture(), {
            submittedOn: "2026-11-15"
        });

        const folders = projectSubmissionFolders({
            a: application
        });

        assert.deepEqual(
            folders.map(item => item.submittedOn),
            ["2026-12-20", "2026-11-15"]
        );
    });

    test("Folders: excludes pending submissions until reconciliation", () => {
        const pending = capture(
            createApplication("Developer", "Company"),
            { outcome: "unknown" }
        );

        assert.deepEqual(
            projectSubmissionFolders({ a: pending }),
            []
        );

        const confirmed = captureMaterial(pending, {
            type: "check"
        });

        assert.equal(
            projectSubmissionFolders({ a: confirmed }).length,
            1
        );
    });

    test("Folders: retains archived submission records", () => {
        const application = {
            ...fixture(),
            archived: true
        };

        const [folder] = projectSubmissionFolders({
            a: application
        });

        assert.equal(folder.archived, true);
        assert.equal(folder.documents.length, 3);
    });

    test("Folders: references exact documents without duplicating content", () => {
        const applications = { a: fixture() };

        const [folder] = projectSubmissionFolders(applications);

        assert.equal(folder.documents.length, 3);

        for (const reference of folder.documents) {
            assert.equal(
                Object.hasOwn(reference, "content"),
                false
            );

            const document = findHistoricalDocument(
                applications,
                reference.id
            );

            assert.ok(document);
            assert.equal(document.filename, reference.filename);
            assert.equal(document.type, reference.type);
            assert.equal(reference.binaryAvailable, false);
        }
    });

    test("Folders: projection cannot mutate source history", () => {
        const applications = { a: fixture() };
        const before = structuredClone(applications);

        const [folder] = projectSubmissionFolders(applications);

        folder.path[0] = "Changed";
        folder.employer = "Changed";
        folder.documents[0].filename = "Changed.pdf";

        assert.deepEqual(applications, before);
    });

    test("Folders: supports 1000 applications and 3000 documents", () => {
        const applications = {};

        for (let i = 0; i < 1000; i++) {
            applications[`application-${i}`] = capture(
                createApplication(
                    "Backend Developer",
                    `Fictional Company ${i}`
                )
            );
        }

        const started = performance.now();

        const folders = projectSubmissionFolders(applications);

        const elapsed = performance.now() - started;

        assert.equal(folders.length, 1000);

        assert.equal(
            new Set(folders.map(item => item.id)).size,
            1000
        );

        const references = folders.flatMap(
            item => item.documents
        );

        assert.equal(references.length, 3000);

        assert.equal(
            new Set(references.map(item => item.id)).size,
            3000
        );

        console.log(
            "FOLDER PROJECTION BENCHMARK: " +
            JSON.stringify({
                applications: 1000,
                submissions: folders.length,
                documents: references.length,
                durationMs: Number(elapsed.toFixed(2))
            })
        );
    });
}

/* Submission folder query tests */

{
    const test = require("node:test");
    const assert = require("node:assert/strict");

    const {
        createApplication,
        captureMaterial,
        updateApplicationDetails,
        querySubmissionFolders
    } = require("./application.js");

    function capture(application, overrides = {}) {
        return captureMaterial(application, {
            type: "confirm",
            outcome: "confirmed",
            materialId: "resume-de-v1",
            coverId: "cover-de-v1",
            attachmentIds: ["certificate-v1"],
            channel: "email",
            submittedOn: "2026-12-20",
            recordedAt: "2026-12-20T10:00:00Z",
            ...overrides
        });
    }

    function fixture() {
        return {
            a: capture(createApplication(
                "Backend Developer",
                "Alpha Company"
            )),
            b: {
                ...capture(createApplication(
                    "Frontend Developer",
                    "Beta Company"
                ), {
                    materialId: "resume-en-v2",
                    channel: "portal",
                    submittedOn: "2026-11-15",
                    coverId: null,
                    attachmentIds: []
                }),
                archived: true
            },
            c: capture(createApplication(
                "Software Engineer",
                "Gamma Company"
            ), {
                submittedOn: "2025-12-10"
            })
        };
    }

    const large = {};

    for (let i = 0; i < 1000; i++) {
        large[`application-${i}`] = capture(
            createApplication(
                "Backend Developer",
                `Fictional Company ${i}`
            )
        );
    }

    test("Folder query: returns complete inventory metrics", () => {
        const result = querySubmissionFolders(large);

        assert.equal(result.total, 1000);
        assert.equal(result.inventoryTotal, 1000);
        assert.equal(result.folderTotal, 1000);
        assert.equal(result.documentTotal, 3000);
    });

    test("Folder query: supports every permitted page size", () => {
        for (const pageSize of [25, 50, 100]) {
            const result = querySubmissionFolders(
                large, { pageSize }
            );

            assert.equal(result.items.length, pageSize);
            assert.equal(result.totalPages, 1000 / pageSize);
        }
    });

    test("Folder query: pagination preserves unique identities", () => {
        const ids = [];

        for (let page = 1; page <= 10; page++) {
            const result = querySubmissionFolders(
                large, { page, pageSize: 100 }
            );

            ids.push(...result.items.map(item => item.id));
        }

        assert.equal(ids.length, 1000);
        assert.equal(new Set(ids).size, 1000);
    });

    test("Folder query: clamps invalid page numbers", () => {
        assert.equal(
            querySubmissionFolders(large, { page: -1 }).page,
            1
        );

        assert.equal(
            querySubmissionFolders(large, { page: 999 }).page,
            40
        );

        assert.equal(
            querySubmissionFolders(large, { page: NaN }).page,
            1
        );
    });

    test("Folder query: rejects unsupported page sizes", () => {
        for (const pageSize of [0, -1, 10, 500, NaN]) {
            assert.equal(
                querySubmissionFolders(
                    large, { pageSize }
                ).pageSize,
                25
            );
        }
    });

    test("Folder query: searches historical employers", () => {
        const result = querySubmissionFolders(fixture(), {
            search: "ALPHA COMPANY"
        });

        assert.equal(result.total, 1);
        assert.equal(result.items[0].applicationId, "a");
    });

    test("Folder query: searches historical job titles", () => {
        const result = querySubmissionFolders(fixture(), {
            search: "frontend developer"
        });

        assert.equal(result.total, 1);
        assert.equal(result.items[0].applicationId, "b");
    });

    test("Folder query: searches filenames case insensitively", () => {
        const result = querySubmissionFolders(fixture(), {
            search: "FICTIONAL_RESUME_DE"
        });

        assert.equal(result.total, 2);
    });

    test("Folder query: searches material identifiers", () => {
        const result = querySubmissionFolders(fixture(), {
            search: "resume-en-v2"
        });

        assert.equal(result.total, 1);
        assert.equal(result.items[0].applicationId, "b");
    });

    test("Folder query: combines independent search terms", () => {
        const result = querySubmissionFolders(fixture(), {
            search: "alpha backend resume-de-v1"
        });

        assert.equal(result.total, 1);
        assert.equal(result.items[0].applicationId, "a");
    });

    test("Folder query: filters chronological hierarchy", () => {
        const applications = fixture();

        assert.equal(
            querySubmissionFolders(applications, {
                year: "2026"
            }).total,
            2
        );

        assert.equal(
            querySubmissionFolders(applications, {
                year: "2026",
                month: "12"
            }).total,
            1
        );

        assert.equal(
            querySubmissionFolders(applications, {
                year: "2026",
                month: "12",
                day: "20"
            }).items[0].applicationId,
            "a"
        );
    });

    test("Folder query: filters exact employer and role", () => {
        const result = querySubmissionFolders(fixture(), {
            employer: "Gamma Company",
            role: "Software Engineer"
        });

        assert.equal(result.total, 1);
        assert.equal(result.items[0].applicationId, "c");
    });

    test("Folder query: separates active and archived records", () => {
        assert.equal(
            querySubmissionFolders(fixture(), {
                scope: "active"
            }).total,
            2
        );

        assert.equal(
            querySubmissionFolders(fixture(), {
                scope: "archive"
            }).total,
            1
        );
    });

    test("Folder query: filters submission channels", () => {
        const result = querySubmissionFolders(fixture(), {
            channel: "Email"
        });

        assert.equal(result.total, 2);
    });

    test("Folder query: filters document type without splitting bundles", () => {
        const result = querySubmissionFolders(fixture(), {
            documentType: "attachment"
        });

        assert.equal(result.total, 2);
        assert.equal(result.documentTotal, 6);

        for (const item of result.items) {
            assert.equal(item.documents.length, 3);
        }
    });

    test("Folder query: includes exact date boundaries", () => {
        const result = querySubmissionFolders(fixture(), {
            dateFrom: "2026-11-15",
            dateTo: "2026-12-20"
        });

        assert.equal(result.total, 2);
    });

    test("Folder query: sorts dates in both directions", () => {
        const applications = fixture();

        const ascending = querySubmissionFolders(
            applications, {
                sort: "submittedOn",
                direction: "asc"
            }
        );

        const descending = querySubmissionFolders(
            applications, {
                sort: "submittedOn",
                direction: "desc"
            }
        );

        assert.deepEqual(
            ascending.items.map(item => item.applicationId),
            ["c", "b", "a"]
        );

        assert.deepEqual(
            descending.items.map(item => item.applicationId),
            ["a", "b", "c"]
        );
    });

    test("Folder query: keeps missing dates last", () => {
        const applications = fixture();

        delete applications.a.captures[0].context.submittedOn;

        for (const direction of ["asc", "desc"]) {
            const result = querySubmissionFolders(
                applications, {
                    sort: "submittedOn",
                    direction
                }
            );

            assert.equal(
                result.items.at(-1).applicationId,
                "a"
            );
        }
    });

    test("Folder query: handles empty combined results", () => {
        const result = querySubmissionFolders(fixture(), {
            scope: "archive",
            year: "2025",
            search: "alpha"
        });

        assert.equal(result.total, 0);
        assert.equal(result.documentTotal, 0);
        assert.equal(result.folderTotal, 0);
        assert.equal(result.page, 1);
        assert.equal(result.hasPrevious, false);
        assert.equal(result.hasNext, false);
        assert.deepEqual(result.items, []);
    });

    test("Folder query: preserves historical identity and source records", () => {
        const applications = fixture();

        applications.a = updateApplicationDetails(
            applications.a, {
                employer: "Renamed Company",
                role: "Senior Engineer"
            }
        );

        const before = structuredClone(applications);

        const result = querySubmissionFolders(applications, {
            search: "alpha backend",
            scope: "active"
        });

        assert.equal(result.total, 1);
        assert.equal(result.items[0].employer, "Alpha Company");
        assert.equal(result.items[0].role, "Backend Developer");

        result.items[0].path[0] = "Changed";
        result.items[0].documents[0].filename = "Changed.pdf";

        assert.deepEqual(applications, before);
    });
}

/* Folder hierarchy tests */
{
    const assert = require("node:assert/strict");
    const { test } = require("node:test");
    const { buildFolderEntries } = require("./application.js");

    function submission(id, path, documentCount = 3) {
        return {
            id,
            applicationId: id,
            submissionId: 1,
            path,
            documents: Array.from(
                { length: documentCount },
                (_, index) => ({ id: `${id}-${index}` })
            )
        };
    }

    const base = [
        "2026", "12", "20",
        "Fictional Company",
        "Backend Developer"
    ];

    function fixture() {
        return [
            submission("a", [...base]),
            submission("b", [...base], 2),
            submission("c", [
                "2026", "11", "15",
                "Another Company", "Developer"
            ]),
            submission("d", [
                "2025", "10", "01",
                "Example Company", "Engineer"
            ]),
            submission("e", [
                null, null, null, null, null
            ])
        ];
    }

    test("Hierarchy: groups years", () => {
        const entries = buildFolderEntries(fixture());

        assert.deepEqual(
            entries.map(item => item.segment),
            ["2026", "2025", null]
        );
    });

    test("Hierarchy: aggregates submission counts", () => {
        const entries = buildFolderEntries(fixture());

        assert.equal(entries[0].submissionCount, 3);
    });

    test("Hierarchy: aggregates document counts", () => {
        const entries = buildFolderEntries(fixture());

        assert.equal(entries[0].documentCount, 8);
    });

    test("Hierarchy: groups months newest first", () => {
        const entries = buildFolderEntries(
            fixture(), ["2026"]
        );

        assert.deepEqual(
            entries.map(item => item.segment),
            ["12", "11"]
        );
    });

    test("Hierarchy: isolates days", () => {
        const entries = buildFolderEntries(
            fixture(), ["2026", "12"]
        );

        assert.equal(entries.length, 1);
        assert.equal(entries[0].segment, "20");
    });

    test("Hierarchy: isolates historical employers", () => {
        const entries = buildFolderEntries(
            fixture(), base.slice(0, 3)
        );

        assert.equal(entries.length, 1);
        assert.equal(entries[0].segment, base[3]);
    });

    test("Hierarchy: isolates historical positions", () => {
        const entries = buildFolderEntries(
            fixture(), base.slice(0, 4)
        );

        assert.equal(entries.length, 1);
        assert.equal(entries[0].segment, base[4]);
    });

    test("Hierarchy: preserves separate submissions", () => {
        const entries = buildFolderEntries(
            fixture(), base
        );

        assert.equal(entries.length, 2);

        assert.deepEqual(
            entries.map(item => item.id),
            ["a", "b"]
        );

        assert.ok(entries.every(
            item => item.kind === "submission"
        ));
    });

    test("Hierarchy: preserves unknown dates", () => {
        const entries = buildFolderEntries(
            fixture(), [null]
        );

        assert.equal(entries.length, 1);
        assert.equal(entries[0].segment, null);
    });

    test("Hierarchy: handles nonexistent folders", () => {
        assert.deepEqual(
            buildFolderEntries(fixture(), ["1900"]),
            []
        );
    });

    test("Hierarchy: handles empty inventory", () => {
        assert.deepEqual(buildFolderEntries([]), []);
    });

    test("Hierarchy: preserves source records", () => {
        const records = fixture();
        const original = structuredClone(records);

        buildFolderEntries(records);
        buildFolderEntries(records, base);

        assert.deepEqual(records, original);
    });

    test("Hierarchy: groups all 1000 submissions", () => {
        const records = Array.from(
            { length: 1000 },
            (_, index) => submission(
                String(index), [...base]
            )
        );

        const root = buildFolderEntries(records);

        assert.equal(root.length, 1);
        assert.equal(root[0].submissionCount, 1000);
        assert.equal(root[0].documentCount, 3000);

        const leaves = buildFolderEntries(records, base);

        assert.equal(leaves.length, 1000);

        assert.equal(
            new Set(leaves.map(item => item.id)).size,
            1000
        );
    });
}

/* Folder entry pagination tests */
{
    const assert = require("node:assert/strict");
    const { test } = require("node:test");

    const {
        paginateFolderEntries,
        querySubmissionFolders
    } = require("./application.js");

    const entries = Array.from(
        { length: 1000 },
        (_, index) => ({ id: String(index) })
    );

    test("Folder pagination: supports 25 entries", () => {
        const result = paginateFolderEntries(entries);

        assert.equal(result.items.length, 25);
        assert.equal(result.totalPages, 40);
    });

    test("Folder pagination: supports 50 entries", () => {
        const result = paginateFolderEntries(
            entries, { pageSize: 50 }
        );

        assert.equal(result.items.length, 50);
        assert.equal(result.totalPages, 20);
    });

    test("Folder pagination: supports 100 entries", () => {
        const result = paginateFolderEntries(
            entries, { pageSize: 100 }
        );

        assert.equal(result.items.length, 100);
        assert.equal(result.totalPages, 10);
    });

    test("Folder pagination: preserves every entry", () => {
        const collected = [];

        for (let page = 1; page <= 40; page++) {
            collected.push(
                ...paginateFolderEntries(
                    entries, { page }
                ).items
            );
        }

        assert.deepEqual(collected, entries);

        assert.equal(
            new Set(collected.map(item => item.id)).size,
            1000
        );
    });

    test("Folder pagination: clamps excessive pages", () => {
        const result = paginateFolderEntries(
            entries, { page: 999 }
        );

        assert.equal(result.page, 40);
        assert.equal(result.hasNext, false);
        assert.equal(result.hasPrevious, true);
    });

    test("Folder pagination: clamps negative pages", () => {
        const result = paginateFolderEntries(
            entries, { page: -10 }
        );

        assert.equal(result.page, 1);
        assert.equal(result.hasPrevious, false);
    });

    test("Folder pagination: handles empty folders", () => {
        const result = paginateFolderEntries([]);

        assert.equal(result.total, 0);
        assert.equal(result.totalPages, 1);
        assert.equal(result.hasNext, false);
        assert.equal(result.hasPrevious, false);
    });

    test("Folder pagination: rejects invalid page size", () => {
        const result = paginateFolderEntries(
            entries, { pageSize: 5000 }
        );

        assert.equal(result.pageSize, 25);
    });

    test("Folder pagination: handles partial final page", () => {
        const result = paginateFolderEntries(
            entries.slice(0, 27),
            { page: 2 }
        );

        assert.equal(result.items.length, 2);
        assert.equal(result.hasNext, false);
    });

    test("Folder pagination: preserves source inventory", () => {
        const original = structuredClone(entries);

        paginateFolderEntries(entries, { page: 3 });

        assert.deepEqual(entries, original);
    });

    test("Folder query: supports empty unpaginated inventory", () => {
        const result = querySubmissionFolders(
            {}, { unpaginated: true }
        );

        assert.deepEqual(result.items, []);
        assert.equal(result.total, 0);
    });
}

/* Complete folder pipeline integration tests */
{
    const assert = require("node:assert/strict");
    const { test } = require("node:test");

    const {
        querySubmissionFolders,
        buildFolderEntries,
        paginateFolderEntries
    } = require("./application.js");

    function fixture() {
        return Object.fromEntries(
            Array.from({ length: 1000 }, (_, index) => {
                const id = `pipeline-${index}`;

                return [id, {
                    title: "Developer · Fictional Company",
                    status: "Submitted",
                    archived: index % 10 === 0,
                    captures: [{
                        id: 1,
                        materialId: "resume-v1",
                        label: "Recorded resume",
                        filename: "Resume.pdf",
                        content: `Exact content ${index}`,
                        recordedAt: "2026-12-20T10:00:00Z",
                        context: {
                            application:
                                "Developer · Fictional Company",
                            submittedOn: "2026-12-20",
                            channel: "Email"
                        }
                    }]
                }];
            })
        );
    }

    test("Folder pipeline: retrieves complete inventory", () => {
        const applications = fixture();

        const result = querySubmissionFolders(
            applications,
            { unpaginated: true }
        );

        assert.equal(result.total, 1000);
        assert.equal(result.items.length, 1000);

        assert.equal(
            new Set(result.items.map(item => item.id)).size,
            1000
        );
    });

    test("Folder pipeline: preserves default pagination", () => {
        const result = querySubmissionFolders(fixture());

        assert.equal(result.total, 1000);
        assert.equal(result.items.length, 25);
    });

    test("Folder pipeline: aggregates complete hierarchy", () => {
        const result = querySubmissionFolders(
            fixture(),
            { unpaginated: true }
        );

        const root = buildFolderEntries(result.items);

        assert.equal(root.length, 1);
        assert.equal(root[0].submissionCount, 1000);
        assert.equal(root[0].documentCount, 1000);
    });

    test("Folder pipeline: paginates all submission leaves", () => {
        const result = querySubmissionFolders(
            fixture(),
            { unpaginated: true }
        );

        const path = result.items[0].path;

        const leaves = buildFolderEntries(
            result.items,
            path
        );

        assert.equal(leaves.length, 1000);

        const collected = [];

        for (let page = 1; page <= 40; page++) {
            collected.push(
                ...paginateFolderEntries(
                    leaves,
                    { page, pageSize: 25 }
                ).items
            );
        }

        assert.equal(collected.length, 1000);

        assert.equal(
            new Set(collected.map(item => item.id)).size,
            1000
        );

        assert.deepEqual(collected, leaves);
    });

    test("Folder pipeline: filters before grouping", () => {
        const result = querySubmissionFolders(
            fixture(),
            {
                unpaginated: true,
                scope: "active",
                search: "Resume.pdf"
            }
        );

        assert.equal(result.items.length, 900);

        const root = buildFolderEntries(result.items);

        assert.equal(root[0].submissionCount, 900);
        assert.equal(root[0].documentCount, 900);
    });

    test("Folder pipeline: retains archived submissions", () => {
        const result = querySubmissionFolders(
            fixture(),
            {
                unpaginated: true,
                scope: "archive"
            }
        );

        assert.equal(result.items.length, 100);

        const root = buildFolderEntries(result.items);

        assert.equal(root[0].submissionCount, 100);
    });

    test("Folder pipeline: preserves empty search results", () => {
        const result = querySubmissionFolders(
            fixture(),
            {
                unpaginated: true,
                search: "nonexistent-document"
            }
        );

        const entries = buildFolderEntries(result.items);
        const page = paginateFolderEntries(entries);

        assert.equal(page.total, 0);
        assert.equal(page.hasNext, false);
        assert.equal(page.hasPrevious, false);
    });

    test("Folder pipeline: preserves original history", () => {
        const applications = fixture();
        const original = structuredClone(applications);

        const result = querySubmissionFolders(
            applications,
            { unpaginated: true }
        );

        const entries = buildFolderEntries(
            result.items,
            result.items[0].path
        );

        paginateFolderEntries(entries, { page: 10 });

        assert.deepEqual(applications, original);
    });
}

/* Centralized follow-up projection tests */

{
    const followTest = require("node:test");
    const followAssert = require("node:assert/strict");
    const {
        projectFollowUps,
        createApplication,
        saveFollowUp
    } = require("./application.js");

    function fixture(action = "", date = "", archived = false) {
        const application = createApplication(
            "Backend Developer",
            "Fictional Company"
        );

        application.followUp = {
            action,
            date,
            zone: "Europe/Berlin"
        };

        application.archived = archived;

        return application;
    }

    followTest("Central follow-up projection: empty inventory", () => {
        followAssert.deepEqual(projectFollowUps({}), []);
    });

    followTest("Central follow-up projection: excludes unplanned applications", () => {
        followAssert.deepEqual(
            projectFollowUps({ a: fixture() }),
            []
        );
    });

    followTest("Central follow-up projection: includes action-only records", () => {
        const rows = projectFollowUps({
            a: fixture("Contact employer")
        });

        followAssert.equal(rows.length, 1);
        followAssert.equal(rows[0].action, "Contact employer");
        followAssert.equal(rows[0].date, "");
    });

    followTest("Central follow-up projection: includes date-only records", () => {
        const rows = projectFollowUps({
            a: fixture("", "2026-12-24")
        });

        followAssert.equal(rows.length, 1);
        followAssert.equal(rows[0].action, "");
        followAssert.equal(rows[0].date, "2026-12-24");
    });

    followTest("Central follow-up projection: includes complete follow-ups", () => {
        const rows = projectFollowUps({
            a: fixture("Check portal", "2026-12-24")
        });

        followAssert.equal(rows.length, 1);
        followAssert.equal(rows[0].action, "Check portal");
        followAssert.equal(rows[0].date, "2026-12-24");
    });

    followTest("Central follow-up projection: excludes archived by default", () => {
        const rows = projectFollowUps({
            a: fixture("Check portal", "2026-12-24", true)
        });

        followAssert.deepEqual(rows, []);
    });

    followTest("Central follow-up projection: optionally includes archived", () => {
        const rows = projectFollowUps({
            a: fixture("Check portal", "2026-12-24", true)
        }, {
            includeArchived: true
        });

        followAssert.equal(rows.length, 1);
        followAssert.equal(rows[0].archived, true);
    });

    followTest("Central follow-up projection: ignores whitespace-only actions", () => {
        followAssert.deepEqual(
            projectFollowUps({ a: fixture("   ") }),
            []
        );
    });

    followTest("Central follow-up projection: preserves application identity", () => {
        const application = fixture("Contact employer");

        application.location = "Erlangen";
        application.status = "Interview";

        const [row] = projectFollowUps({
            "fictional-0042": application
        });

        followAssert.equal(row.id, "fictional-0042");
        followAssert.equal(row.applicationId, "fictional-0042");
        followAssert.equal(row.role, "Backend Developer");
        followAssert.equal(row.employer, "Fictional Company");
        followAssert.equal(row.location, "Erlangen");
        followAssert.equal(row.status, "Interview");
        followAssert.equal(row.title, application.title);
    });

    followTest("Central follow-up projection: preserves date and time zone", () => {
        const application = fixture("Check portal", "2026-12-24");

        application.followUp.zone = "Europe/London";

        const [row] = projectFollowUps({ a: application });

        followAssert.equal(row.date, "2026-12-24");
        followAssert.equal(row.zone, "Europe/London");
    });

    followTest("Central follow-up projection: excludes invalid dates", () => {
        followAssert.deepEqual(
            projectFollowUps({
                a: fixture("Check portal", "2026-02-30")
            }),
            []
        );
    });

    followTest("Central follow-up projection: excludes invalid time zones", () => {
        const application = fixture("Check portal");

        application.followUp.zone = "Invalid/Zone";

        followAssert.deepEqual(
            projectFollowUps({ a: application }),
            []
        );
    });

    followTest("Central follow-up projection: handles missing follow-up", () => {
        const application = fixture();

        delete application.followUp;

        followAssert.deepEqual(
            projectFollowUps({ a: application }),
            []
        );
    });

    followTest("Central follow-up projection: excludes oversized actions", () => {
        followAssert.deepEqual(
            projectFollowUps({
                a: fixture("x".repeat(161))
            }),
            []
        );
    });

    followTest("Central follow-up projection: preserves source records", () => {
        const applications = {
            a: fixture("  Check portal  ", "2026-12-24")
        };

        const before = structuredClone(applications);

        Object.freeze(applications.a.followUp);
        Object.freeze(applications.a);
        Object.freeze(applications);

        const rows = projectFollowUps(applications);

        followAssert.equal(rows[0].action, "Check portal");

        rows[0].action = "Changed projection";

        followAssert.deepEqual(applications, before);
    });

    followTest("Central follow-up projection: reflects saved updates", () => {
        const application = fixture("Original action");

        const updated = saveFollowUp(application, {
            action: "Updated action",
            date: "2026-12-25",
            zone: "UTC"
        });

        const [row] = projectFollowUps({ a: updated });

        followAssert.equal(row.action, "Updated action");
        followAssert.equal(row.date, "2026-12-25");
        followAssert.equal(row.zone, "UTC");

        followAssert.equal(
            application.followUp.action,
            "Original action"
        );
    });

    followTest("Central follow-up projection: clearing removes planned record", () => {
        const updated = saveFollowUp(
            fixture("Original action", "2026-12-24"),
            {
                action: "",
                date: "",
                zone: "Europe/Berlin"
            }
        );

        followAssert.deepEqual(
            projectFollowUps({ a: updated }),
            []
        );
    });

    followTest("Central follow-up projection: scales to 1000 applications", () => {
        const applications = {};

        for (let n = 0; n < 1000; n++) {
            applications[`fictional-${n}`] = fixture(
                `Follow-up ${n}`,
                "2026-12-24",
                n % 10 === 0
            );
        }

        const active = projectFollowUps(applications);

        const all = projectFollowUps(applications, {
            includeArchived: true
        });

        followAssert.equal(active.length, 900);
        followAssert.equal(all.length, 1000);

        followAssert.equal(
            new Set(active.map(row => row.id)).size,
            900
        );

        followAssert.equal(
            new Set(all.map(row => row.id)).size,
            1000
        );
    });
}

/* Follow-up classification tests */

{
    const classificationTest = require("node:test");
    const classificationAssert = require("node:assert/strict");

    const {
        classifyFollowUp,
        classifyFollowUps,
        projectFollowUps,
        createApplication
    } = require("./application.js");

    const reference = "2026-12-21T12:00:00Z";

    function record(
        date,
        zone = "Europe/Berlin",
        archived = false
    ) {
        return {
            id: "fictional-0001",
            action: "Contact employer",
            date,
            zone,
            archived
        };
    }

    const cases = [
        ["overdue yesterday", "2026-12-20", "overdue", 1, -1],
        ["overdue earlier", "2026-12-01", "overdue", 1, -20],
        ["due today", "2026-12-21", "today", 2, 0],
        ["due tomorrow", "2026-12-22", "upcoming", 3, 1],
        ["seven-day boundary", "2026-12-28", "upcoming", 3, 7],
        ["eight-day boundary", "2026-12-29", "later", 4, 8],
        ["next calendar year", "2027-01-01", "later", 4, 11],
        ["unscheduled", "", "unscheduled", 5, null]
    ];

    for (const [name, date, category, priority, days] of cases) {
        classificationTest(
            "Follow-up classification: " + name,
            () => {
                classificationAssert.deepEqual(
                    classifyFollowUp(record(date), reference),
                    {
                        category,
                        priority,
                        daysUntilDue: days
                    }
                );
            }
        );
    }

    classificationTest(
        "Follow-up classification: archived is independent of due date",
        () => {
            classificationAssert.deepEqual(
                classifyFollowUp(
                    record("2026-12-01", "Europe/Berlin", true),
                    reference
                ),
                {
                    category: "archived",
                    priority: 6,
                    daysUntilDue: null
                }
            );
        }
    );

    classificationTest(
        "Follow-up classification: Berlin local midnight",
        () => {
            const result = classifyFollowUp(
                record("2026-12-21"),
                "2026-12-21T23:30:00Z"
            );

            classificationAssert.equal(result.category, "overdue");
            classificationAssert.equal(result.daysUntilDue, -1);
        }
    );

    classificationTest(
        "Follow-up classification: London local midnight",
        () => {
            const result = classifyFollowUp(
                record("2026-12-21", "Europe/London"),
                "2026-12-21T23:30:00Z"
            );

            classificationAssert.equal(result.category, "today");
            classificationAssert.equal(result.daysUntilDue, 0);
        }
    );

    classificationTest(
        "Follow-up classification: UTC date boundary",
        () => {
            const result = classifyFollowUp(
                record("2026-12-22", "UTC"),
                "2026-12-21T23:59:59Z"
            );

            classificationAssert.equal(result.category, "upcoming");
            classificationAssert.equal(result.daysUntilDue, 1);
        }
    );

    classificationTest(
        "Follow-up classification: spring daylight-saving transition",
        () => {
            const result = classifyFollowUp(
                record("2026-03-30"),
                "2026-03-28T12:00:00Z"
            );

            classificationAssert.equal(result.daysUntilDue, 2);
        }
    );

    classificationTest(
        "Follow-up classification: autumn daylight-saving transition",
        () => {
            const result = classifyFollowUp(
                record("2026-10-26"),
                "2026-10-24T12:00:00Z"
            );

            classificationAssert.equal(result.daysUntilDue, 2);
        }
    );

    classificationTest(
        "Follow-up classification: leap-year boundary",
        () => {
            const result = classifyFollowUp(
                record("2028-03-01"),
                "2028-02-28T12:00:00Z"
            );

            classificationAssert.equal(result.daysUntilDue, 2);
        }
    );

    classificationTest(
        "Follow-up classification: invalid reference time",
        () => {
            classificationAssert.throws(
                () => classifyFollowUp(
                    record("2026-12-21"),
                    "invalid"
                ),
                RangeError
            );
        }
    );

    classificationTest(
        "Follow-up classification: null reference time",
        () => {
            classificationAssert.throws(
                () => classifyFollowUp(
                    record("2026-12-21"),
                    null
                ),
                RangeError
            );
        }
    );

    classificationTest(
        "Follow-up classification: invalid due date",
        () => {
            classificationAssert.equal(
                classifyFollowUp(
                    record("2026-02-30"),
                    reference
                ),
                null
            );
        }
    );

    classificationTest(
        "Follow-up classification: invalid time zone",
        () => {
            classificationAssert.equal(
                classifyFollowUp(
                    record("2026-12-21", "Invalid/Zone"),
                    reference
                ),
                null
            );
        }
    );

    classificationTest(
        "Follow-up classification: missing record",
        () => {
            classificationAssert.equal(
                classifyFollowUp(null, reference),
                null
            );
        }
    );

    classificationTest(
        "Follow-up classification: date-only record",
        () => {
            const item = record("2026-12-21");
            item.action = "";

            classificationAssert.equal(
                classifyFollowUp(item, reference).category,
                "today"
            );
        }
    );

    classificationTest(
        "Follow-up classification: preserves source record",
        () => {
            const item = Object.freeze(record("2026-12-21"));
            const before = structuredClone(item);

            classifyFollowUp(item, reference);

            classificationAssert.deepEqual(item, before);
        }
    );

    classificationTest(
        "Follow-up classification: classifies an empty inventory",
        () => {
            classificationAssert.deepEqual(
                classifyFollowUps([], reference),
                []
            );
        }
    );

    classificationTest(
        "Follow-up classification: preserves inventory identities",
        () => {
            const items = [
                { ...record("2026-12-20"), id: "a" },
                { ...record("2026-12-21"), id: "b" },
                { ...record(""), id: "c" }
            ];

            const before = structuredClone(items);

            const result = classifyFollowUps(items, reference);

            classificationAssert.deepEqual(
                result.map(item => item.id),
                ["a", "b", "c"]
            );

            classificationAssert.deepEqual(
                result.map(item => item.category),
                ["overdue", "today", "unscheduled"]
            );

            classificationAssert.deepEqual(items, before);
        }
    );

    classificationTest(
        "Follow-up classification: integrated 1000-record pipeline",
        () => {
            const applications = {};

            const dates = [
                "2026-12-20",
                "2026-12-21",
                "2026-12-24",
                "2027-01-01",
                ""
            ];

            for (let n = 0; n < 1000; n++) {
                const application = createApplication(
                    "Developer",
                    `Fictional Company ${n}`
                );

                application.followUp = {
                    action: "Contact employer",
                    date: dates[n % dates.length],
                    zone: "Europe/Berlin"
                };

                applications[`fictional-${n}`] = application;
            }

            const before = structuredClone(applications);

            const projected = projectFollowUps(applications);

            const classified = classifyFollowUps(
                projected,
                reference
            );

            classificationAssert.equal(classified.length, 1000);

            for (const category of [
                "overdue",
                "today",
                "upcoming",
                "later",
                "unscheduled"
            ]) {
                classificationAssert.equal(
                    classified.filter(
                        item => item.category === category
                    ).length,
                    200
                );
            }

            classificationAssert.equal(
                new Set(classified.map(item => item.id)).size,
                1000
            );

            classificationAssert.deepEqual(applications, before);
        }
    );
}

/* Centralized follow-up query tests */

{
    const test = require("node:test");
    const assert = require("node:assert/strict");

    const {
        queryFollowUps,
        createApplication
    } = require("./application.js");

    const referenceTime = "2026-12-21T12:00:00Z";

    function fixture(
        employer,
        date,
        action = "Contact employer",
        archived = false
    ) {
        const application = createApplication(
            "Backend Developer",
            employer
        );

        application.followUp = {
            action,
            date,
            zone: "Europe/Berlin"
        };

        application.archived = archived;

        return application;
    }

    function query(applications, options = {}) {
        return queryFollowUps(applications, {
            referenceTime,
            ...options
        });
    }

    const applications = {
        a: fixture("Company 1", "2026-12-20"),
        b: fixture("Company 2", "2026-12-21"),
        c: fixture("Company 3", "2026-12-24"),
        d: fixture("Company 4", "2027-01-01"),
        e: fixture("Company 5", ""),
        f: fixture("Company 6", "2026-12-01", "Review", true),
        g: fixture("Company 7", "2026-12-10")
    };

    test("Follow-up query: default active scope", () => {
        const result = query(applications);

        assert.equal(result.total, 6);
        assert.equal(result.inventoryTotal, 7);
        assert.ok(result.items.every(item => !item.archived));
    });

    test("Follow-up query: archive scope", () => {
        const result = query(applications, {
            scope: "archived"
        });

        assert.deepEqual(
            result.items.map(item => item.id),
            ["f"]
        );
    });

    test("Follow-up query: complete inventory", () => {
        assert.equal(query(applications, {
            scope: "all"
        }).total, 7);
    });

    test("Follow-up query: complete metrics", () => {
        assert.deepEqual(
            query(applications).metrics,
            {
                active: 6,
                overdue: 2,
                today: 1,
                upcoming: 1,
                later: 1,
                unscheduled: 1,
                archived: 1
            }
        );
    });

    test("Follow-up query: default priority ordering", () => {
        assert.deepEqual(
            query(applications).items.map(item => item.id),
            ["g", "a", "b", "c", "d", "e"]
        );
    });

    test("Follow-up query: category filter", () => {
        assert.deepEqual(
            query(applications, {
                category: "overdue"
            }).items.map(item => item.id),
            ["g", "a"]
        );
    });

    test("Follow-up query: case-insensitive search", () => {
        assert.equal(query(applications, {
            search: "COMPANY 3"
        }).items[0].id, "c");
    });

    test("Follow-up query: combined search terms", () => {
        const records = structuredClone(applications);

        records.d.followUp.action = "Arrange technical interview";

        assert.deepEqual(
            query(records, {
                search: "backend company technical arrange"
            }).items.map(item => item.id),
            ["d"]
        );
    });

    test("Follow-up query: numeric terms match across fields", () => {
        assert.deepEqual(
            query(applications, {
                search: "backend company 4 contact"
            }).items.map(item => item.id),
            ["c", "d"]
        );
    });

    test("Follow-up query: application identity search", () => {
        const records = {
            "fictional-0042": applications.a
        };

        assert.equal(query(records, {
            search: "fictional-0042"
        }).total, 1);
    });

    test("Follow-up query: status filter", () => {
        const records = structuredClone(applications);
        records.b.status = "Interview";

        assert.deepEqual(
            query(records, {
                status: "Interview"
            }).items.map(item => item.id),
            ["b"]
        );
    });

    test("Follow-up query: time zone filter", () => {
        const records = structuredClone(applications);
        records.b.followUp.zone = "UTC";

        assert.deepEqual(
            query(records, {
                zone: "UTC"
            }).items.map(item => item.id),
            ["b"]
        );
    });

    test("Follow-up query: inclusive date range", () => {
        assert.deepEqual(
            query(applications, {
                dateFrom: "2026-12-21",
                dateTo: "2026-12-24"
            }).items.map(item => item.id),
            ["b", "c"]
        );
    });

    test("Follow-up query: date range excludes unscheduled", () => {
        assert.equal(query(applications, {
            dateTo: "2027-12-31"
        }).total, 5);
    });

    test("Follow-up query: combined filters", () => {
        assert.deepEqual(
            query(applications, {
                search: "company 3",
                category: "upcoming",
                zone: "Europe/Berlin",
                dateFrom: "2026-12-21"
            }).items.map(item => item.id),
            ["c"]
        );
    });

    test("Follow-up query: metrics remain independent of filters", () => {
        const result = query(applications, {
            category: "today"
        });

        assert.equal(result.total, 1);
        assert.equal(result.metrics.active, 6);
        assert.equal(result.metrics.overdue, 2);
    });

    test("Follow-up query: descending dates keep missing dates last", () => {
        assert.deepEqual(
            query(applications, {
                sort: "date",
                direction: "desc"
            }).items.map(item => item.id),
            ["d", "c", "b", "a", "g", "e"]
        );
    });

    test("Follow-up query: ascending dates keep missing dates last", () => {
        assert.deepEqual(
            query(applications, {
                sort: "date"
            }).items.map(item => item.id),
            ["g", "a", "b", "c", "d", "e"]
        );
    });

    test("Follow-up query: employer sorting", () => {
        assert.deepEqual(
            query(applications, {
                sort: "employer"
            }).items.map(item => item.id),
            ["a", "b", "c", "d", "e", "g"]
        );
    });

    test("Follow-up query: empty results", () => {
        const result = query(applications, {
            search: "nonexistent employer"
        });

        assert.equal(result.total, 0);
        assert.equal(result.page, 1);
        assert.equal(result.totalPages, 1);
        assert.equal(result.hasPrevious, false);
        assert.equal(result.hasNext, false);
        assert.deepEqual(result.items, []);
    });

    test("Follow-up query: preserves source records", () => {
        const before = structuredClone(applications);

        query(applications, {
            scope: "all",
            sort: "date"
        });

        assert.deepEqual(applications, before);
    });

    const large = {};

    for (let n = 0; n < 1000; n++) {
        large[`fictional-${n}`] = fixture(
            `Fictional Company ${n}`,
            "2026-12-24"
        );
    }

    for (const size of [25, 50, 100]) {
        test("Follow-up query: page size " + size, () => {
            const result = query(large, {
                pageSize: size
            });

            assert.equal(result.items.length, size);
            assert.equal(result.total, 1000);
            assert.equal(result.totalPages, 1000 / size);
            assert.equal(result.hasNext, true);
        });
    }

    test("Follow-up query: all pages preserve unique identities", () => {
        const identities = [];

        for (let page = 1; page <= 10; page++) {
            const result = query(large, {
                page,
                pageSize: 100
            });

            identities.push(
                ...result.items.map(item => item.id)
            );
        }

        assert.equal(identities.length, 1000);
        assert.equal(new Set(identities).size, 1000);
    });

    test("Follow-up query: clamps excessive page", () => {
        const result = query(large, {
            page: 999,
            pageSize: 100
        });

        assert.equal(result.page, 10);
        assert.equal(result.hasNext, false);
        assert.equal(result.hasPrevious, true);
    });

    test("Follow-up query: clamps negative page", () => {
        assert.equal(query(large, {
            page: -10
        }).page, 1);
    });

    test("Follow-up query: rejects unsupported page size", () => {
        assert.equal(query(large, {
            pageSize: 500
        }).pageSize, 25);
    });

    test("Follow-up query: handles partial final page", () => {
        const records = Object.fromEntries(
            Object.entries(large).slice(0, 27)
        );

        const result = query(records, {
            page: 2,
            pageSize: 25
        });

        assert.equal(result.items.length, 2);
        assert.equal(result.totalPages, 2);
        assert.equal(result.hasNext, false);
    });

    test("Follow-up query: deterministic equal-value ordering", () => {
        const records = {
            "A": fixture("Same employer", "2026-12-24"),
            "a": fixture("Same employer", "2026-12-24")
        };

        const reversed = Object.fromEntries(
            Object.entries(records).reverse()
        );

        assert.deepEqual(
            query(records).items.map(item => item.id),
            query(reversed).items.map(item => item.id)
        );
    });

    test("Follow-up query: measures large inventory performance", () => {
        const durations = [];

        for (let n = 0; n < 10; n++) {
            const started = performance.now();

            const result = query(large, {
                page: 3,
                pageSize: 100
            });

            durations.push(performance.now() - started);

            assert.equal(result.total, 1000);
        }

        durations.sort((a, b) => a - b);

        console.log(
            "FOLLOW-UP QUERY BENCHMARK:",
            JSON.stringify({
                applications: 1000,
                iterations: durations.length,
                medianMs: Number(
                    ((durations[4] + durations[5]) / 2).toFixed(2)
                ),
                maxMs: Number(
                    durations[durations.length - 1].toFixed(2)
                )
            })
        );
    });
}

/* Follow-up classification optimization tests */

{
    const test = require("node:test");
    const assert = require("node:assert/strict");

    const {
        classifyFollowUp,
        classifyFollowUps
    } = require("./application.js");

    function fixture(zone) {
        return {
            action: "Contact employer",
            date: "2026-12-21",
            zone,
            archived: false
        };
    }

    test("Follow-up optimization: isolates time zones", () => {
        const records = [
            fixture("Europe/Berlin"),
            fixture("Europe/London"),
            fixture("UTC"),
            fixture("Europe/Berlin")
        ];

        const result = classifyFollowUps(
            records,
            "2026-12-21T23:30:00Z"
        );

        assert.deepEqual(
            result.map(item => item.category),
            ["overdue", "today", "today", "overdue"]
        );
    });

    test("Follow-up optimization: no stale dates across batches", () => {
        const records = [
            fixture("Europe/Berlin")
        ];

        const before = classifyFollowUps(
            records,
            "2026-12-21T22:59:59Z"
        );

        const after = classifyFollowUps(
            records,
            "2026-12-21T23:00:00Z"
        );

        assert.equal(before[0].category, "today");
        assert.equal(after[0].category, "overdue");
    });

    test("Follow-up optimization: batch and individual results agree", () => {
        const records = Array.from(
            { length: 1000 },
            (_, index) => ({
                ...fixture([
                    "Europe/Berlin",
                    "Europe/London",
                    "UTC"
                ][index % 3]),
                id: `fictional-${index}`
            })
        );

        const reference = "2026-12-21T23:30:00Z";

        const expected = records.map(record => ({
            ...record,
            ...classifyFollowUp(record, reference)
        }));

        assert.deepEqual(
            classifyFollowUps(records, reference),
            expected
        );
    });
}
