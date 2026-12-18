import test from "node:test";
import assert from "node:assert/strict";
import ResumeDomain from "./resume-domain.js";

const { hasConsistentSectionOrder } = ResumeDomain;

function makeDraft(
    entryIds = ["entry-1", "entry-2", "entry-3"],
    presentationIds = entryIds
) {
    return {
        entries: entryIds.map(id => ({ id })),
        presentation: {
            sections: presentationIds.map(
                entryId => ({ entryId })
            )
        }
    };
}

test("accepts synchronized entry and presentation order", () => {
    assert.equal(
        hasConsistentSectionOrder(makeDraft()),
        true
    );
});

test("rejects unequal array lengths", () => {
    assert.equal(
        hasConsistentSectionOrder(
            makeDraft(["a", "b"], ["a"])
        ),
        false
    );
});

test("rejects duplicate entry identifiers", () => {
    assert.equal(
        hasConsistentSectionOrder(
            makeDraft(["a", "a"], ["a", "b"])
        ),
        false
    );
});

test("rejects duplicate presentation identifiers", () => {
    assert.equal(
        hasConsistentSectionOrder(
            makeDraft(["a", "b"], ["a", "a"])
        ),
        false
    );
});

test("rejects presentation identifiers in the wrong order", () => {
    assert.equal(
        hasConsistentSectionOrder(
            makeDraft(["a", "b"], ["b", "a"])
        ),
        false
    );
});

test("rejects missing matching presentation metadata", () => {
    assert.equal(
        hasConsistentSectionOrder(
            makeDraft(["a", "b"], ["a", "c"])
        ),
        false
    );
});

test("rejects invalid identifiers", () => {
    for (const id of ["", " ", null, undefined, 123]) {
        assert.equal(
            hasConsistentSectionOrder(
                makeDraft([id], [id])
            ),
            false
        );
    }
});

test("rejects malformed draft structures", () => {
    for (const draft of [
        null,
        undefined,
        {},
        { entries: [] },
        { entries: {}, presentation: { sections: [] } }
    ]) {
        assert.equal(
            hasConsistentSectionOrder(draft),
            false
        );
    }
});

test("accepts an empty structurally consistent draft", () => {
    assert.equal(
        hasConsistentSectionOrder(makeDraft([], [])),
        true
    );
});

test("does not mutate the supplied draft", () => {
    const draft = makeDraft();
    const before = JSON.stringify(draft);

    hasConsistentSectionOrder(draft);

    assert.equal(JSON.stringify(draft), before);
});

const reorderSections = ResumeDomain.reorderSections;

test("moves a section upward", () => {
    const draft = makeDraft();

    const result = reorderSections(
        draft, "entry-3", -1
    );

    assert.deepEqual(
        result.entries.map(entry => entry.id),
        ["entry-1", "entry-3", "entry-2"]
    );

    assert.equal(
        hasConsistentSectionOrder(result),
        true
    );
});

test("moves a section downward", () => {
    const draft = makeDraft();

    const result = reorderSections(
        draft, "entry-1", 1
    );

    assert.deepEqual(
        result.entries.map(entry => entry.id),
        ["entry-2", "entry-1", "entry-3"]
    );

    assert.equal(
        hasConsistentSectionOrder(result),
        true
    );
});

test("rejects movement outside array boundaries", () => {
    const draft = makeDraft();

    assert.strictEqual(
        reorderSections(draft, "entry-1", -1),
        draft
    );

    assert.strictEqual(
        reorderSections(draft, "entry-3", 1),
        draft
    );
});

test("rejects unknown entry identifiers", () => {
    const draft = makeDraft();

    assert.strictEqual(
        reorderSections(draft, "missing-entry", 1),
        draft
    );
});

test("rejects invalid movement directions", () => {
    const draft = makeDraft();

    for (const direction of [0, 2, -2, "1", null, NaN]) {
        assert.strictEqual(
            reorderSections(
                draft, "entry-2", direction
            ),
            draft
        );
    }
});

test("rejects inconsistent input drafts", () => {
    const draft = makeDraft(
        ["a", "b"], ["b", "a"]
    );

    assert.strictEqual(
        reorderSections(draft, "a", 1),
        draft
    );
});

test("preserves original data and presentation metadata", () => {
    const draft = makeDraft();

    draft.version = 4;
    draft.presentation.template = "formal";
    draft.entries[1].text = "Synthetic content";
    draft.presentation.sections[1].heading = "Experience";

    const before = JSON.stringify(draft);

    const result = reorderSections(
        draft, "entry-2", -1
    );

    assert.equal(JSON.stringify(draft), before);
    assert.notStrictEqual(result, draft);
    assert.notStrictEqual(result.entries, draft.entries);

    assert.notStrictEqual(
        result.presentation.sections,
        draft.presentation.sections
    );

    assert.equal(result.version, 4);
    assert.equal(result.presentation.template, "formal");
    assert.equal(result.entries[0].text, "Synthetic content");

    assert.equal(
        result.presentation.sections[0].heading,
        "Experience"
    );

    assert.equal(
        hasConsistentSectionOrder(result),
        true
    );
});

test("rejects sparse entry and presentation arrays", () => {
    const draft = {
        entries: new Array(1),
        presentation: {
            sections: new Array(1)
        }
    };

    assert.equal(
        hasConsistentSectionOrder(draft),
        false
    );
});

const { addSection, removeSection } = ResumeDomain;

test("creates an entry and matching presentation metadata", () => {
    const draft = makeDraft();

    const result = addSection(draft, "entry-4", 100);

    assert.equal(result.entries.length, 4);

    assert.deepEqual(result.entries[3], {
        id: "entry-4",
        text: ""
    });

    assert.deepEqual(result.presentation.sections[3], {
        entryId: "entry-4",
        heading: "",
        kind: "custom",
        artifactIds: [],
        youtubeIds: []
    });

    assert.equal(hasConsistentSectionOrder(result), true);
});

test("rejects duplicate section identifiers", () => {
    const draft = makeDraft();

    assert.strictEqual(
        addSection(draft, "entry-1", 100),
        draft
    );
});

test("rejects invalid new section identifiers", () => {
    const draft = makeDraft();

    for (const id of ["", " ", null, undefined, 123]) {
        assert.strictEqual(
            addSection(draft, id, 100),
            draft
        );
    }
});

test("enforces the maximum section count", () => {
    const draft = makeDraft();

    assert.strictEqual(
        addSection(draft, "entry-4", 3),
        draft
    );

    assert.equal(
        addSection(draft, "entry-4", 4).entries.length,
        4
    );
});

test("rejects invalid section limits", () => {
    const draft = makeDraft();

    for (const limit of [0, -1, 3.5, "100", NaN, Infinity]) {
        assert.strictEqual(
            addSection(draft, "entry-4", limit),
            draft
        );
    }
});

test("adds the first section to an empty draft", () => {
    const draft = makeDraft([], []);

    const result = addSection(draft, "first", 100);

    assert.equal(result.entries.length, 1);
    assert.equal(hasConsistentSectionOrder(result), true);
});

test("removes an entry and matching metadata", () => {
    const draft = makeDraft();

    const result = removeSection(draft, "entry-2");

    assert.deepEqual(
        result.entries.map(entry => entry.id),
        ["entry-1", "entry-3"]
    );

    assert.deepEqual(
        result.presentation.sections.map(section => section.entryId),
        ["entry-1", "entry-3"]
    );

    assert.equal(hasConsistentSectionOrder(result), true);
});

test("rejects removal of an unknown section", () => {
    const draft = makeDraft();

    assert.strictEqual(
        removeSection(draft, "missing"),
        draft
    );
});

test("removes the final section consistently", () => {
    const draft = makeDraft(["only"]);

    const result = removeSection(draft, "only");

    assert.deepEqual(result.entries, []);
    assert.deepEqual(result.presentation.sections, []);
    assert.equal(hasConsistentSectionOrder(result), true);
});

test("rejects section management on inconsistent drafts", () => {
    const draft = makeDraft(
        ["a", "b"], ["b", "a"]
    );

    assert.strictEqual(
        addSection(draft, "c", 100),
        draft
    );

    assert.strictEqual(
        removeSection(draft, "a"),
        draft
    );
});

test("preserves the original draft during creation and removal", () => {
    const draft = makeDraft();

    draft.version = 3;
    draft.presentation.template = "portfolio";

    const before = JSON.stringify(draft);

    const added = addSection(draft, "entry-4", 100);
    const removed = removeSection(draft, "entry-2");

    assert.equal(JSON.stringify(draft), before);

    for (const result of [added, removed]) {
        assert.notStrictEqual(result, draft);
        assert.notStrictEqual(result.entries, draft.entries);
        assert.equal(result.version, 3);
        assert.equal(result.presentation.template, "portfolio");
        assert.equal(hasConsistentSectionOrder(result), true);
    }
});

test("preserves integrity across consecutive section operations", () => {
    let draft = makeDraft();

    draft = addSection(draft, "entry-4", 100);
    draft = reorderSections(draft, "entry-4", -1);
    draft = removeSection(draft, "entry-2");

    assert.deepEqual(
        draft.entries.map(entry => entry.id),
        ["entry-1", "entry-4", "entry-3"]
    );

    assert.equal(hasConsistentSectionOrder(draft), true);
});

const {
    validateDraft,
    hasUnsavedChanges,
    saveDraft
} = ResumeDomain;

const testLimits = Object.freeze({
    maxEntries: 100,
    maxContentLength: 2000,
    maxHeadingLength: 120
});

function makeValidDraft() {
    const draft = makeDraft();

    draft.version = 1;

    for (const entry of draft.entries) {
        entry.text = "Synthetic content";
    }

    for (const section of draft.presentation.sections) {
        section.heading = "Synthetic heading";
    }

    return draft;
}

test("accepts a valid draft", () => {
    assert.deepEqual(
        validateDraft(makeValidDraft(), testLimits),
        { valid: true }
    );
});

test("rejects inconsistent draft relationships", () => {
    const draft = makeValidDraft();
    draft.presentation.sections.reverse();

    assert.equal(
        validateDraft(draft, testLimits).code,
        "inconsistent-draft"
    );
});

test("rejects missing and invalid limits", () => {
    for (const limits of [
        null,
        {},
        { ...testLimits, maxEntries: 0 },
        { ...testLimits, maxContentLength: -1 }
    ]) {
        assert.equal(
            validateDraft(makeValidDraft(), limits).code,
            "invalid-limits"
        );
    }
});

test("rejects excessive section counts", () => {
    assert.equal(
        validateDraft(makeValidDraft(), {
            ...testLimits,
            maxEntries: 2
        }).code,
        "too-many-sections"
    );
});

test("rejects empty and whitespace-only content", () => {
    for (const text of ["", " ", "\n", null, 123]) {
        const draft = makeValidDraft();
        draft.entries[1].text = text;

        assert.deepEqual(
            validateDraft(draft, testLimits),
            {
                valid: false,
                code: "invalid-content",
                entryId: "entry-2"
            }
        );
    }
});

test("enforces the content length boundary", () => {
    const draft = makeValidDraft();

    draft.entries[0].text = "a".repeat(2000);

    assert.equal(
        validateDraft(draft, testLimits).valid,
        true
    );

    draft.entries[0].text = "a".repeat(2001);

    assert.equal(
        validateDraft(draft, testLimits).code,
        "content-too-long"
    );
});

test("enforces the heading length boundary", () => {
    const draft = makeValidDraft();

    draft.presentation.sections[0].heading =
        "a".repeat(120);

    assert.equal(
        validateDraft(draft, testLimits).valid,
        true
    );

    draft.presentation.sections[0].heading =
        "a".repeat(121);

    assert.equal(
        validateDraft(draft, testLimits).code,
        "heading-too-long"
    );
});

test("rejects invalid heading types", () => {
    const draft = makeValidDraft();

    draft.presentation.sections[0].heading = null;

    assert.equal(
        validateDraft(draft, testLimits).code,
        "invalid-heading"
    );
});

test("accepts an empty optional heading", () => {
    const draft = makeValidDraft();

    draft.presentation.sections[0].heading = "";

    assert.equal(
        validateDraft(draft, testLimits).valid,
        true
    );
});

test("rejects invalid revision values", () => {
    for (const version of [
        0, -1, 1.5, "1", NaN,
        Number.MAX_SAFE_INTEGER
    ]) {
        const draft = makeValidDraft();
        draft.version = version;

        assert.equal(
            validateDraft(draft, testLimits).code,
            "invalid-version"
        );
    }
});

test("detects unsaved changes", () => {
    const draft = makeValidDraft();
    const snapshot = structuredClone(draft);

    assert.equal(
        hasUnsavedChanges(draft, snapshot),
        false
    );

    draft.entries[0].text = "Updated content";

    assert.equal(
        hasUnsavedChanges(draft, snapshot),
        true
    );
});

test("does not increment revision for unchanged drafts", () => {
    const draft = makeValidDraft();
    const snapshot = structuredClone(draft);

    const result = saveDraft(
        draft, snapshot, testLimits
    );

    assert.equal(result.status, "unchanged");
    assert.equal(result.draft.version, 1);
    assert.strictEqual(result.draft, draft);
});

test("rejects invalid saves without changing state", () => {
    const draft = makeValidDraft();
    const snapshot = structuredClone(draft);

    draft.entries[0].text = "";

    const result = saveDraft(
        draft, snapshot, testLimits
    );

    assert.equal(result.status, "invalid");
    assert.strictEqual(result.draft, draft);
    assert.strictEqual(result.savedDraft, snapshot);
    assert.equal(result.draft.version, 1);
});

test("increments revision after a valid changed save", () => {
    const draft = makeValidDraft();
    const snapshot = structuredClone(draft);

    draft.entries[0].text = "Updated content";

    const result = saveDraft(
        draft, snapshot, testLimits
    );

    assert.equal(result.status, "saved");
    assert.equal(result.draft.version, 2);
    assert.equal(result.savedDraft.version, 2);

    assert.equal(
        hasUnsavedChanges(result.draft, result.savedDraft),
        false
    );

    assert.equal(draft.version, 1);
    assert.equal(snapshot.version, 1);
});

test("creates an independent saved snapshot", () => {
    const draft = makeValidDraft();
    const snapshot = structuredClone(draft);

    draft.entries[0].text = "First revision";

    const result = saveDraft(
        draft, snapshot, testLimits
    );

    result.draft.entries[0].text = "Later edit";

    assert.equal(
        result.savedDraft.entries[0].text,
        "First revision"
    );

    assert.equal(
        hasUnsavedChanges(result.draft, result.savedDraft),
        true
    );
});

test("preserves existing empty draft save behavior", () => {
    const snapshot = makeValidDraft();

    let draft = structuredClone(snapshot);

    for (const entry of snapshot.entries) {
        draft = removeSection(draft, entry.id);
    }

    const result = saveDraft(
        draft, snapshot, testLimits
    );

    assert.equal(result.status, "saved");
    assert.equal(result.draft.version, 2);
    assert.deepEqual(result.savedDraft.entries, []);
    assert.deepEqual(
        result.savedDraft.presentation.sections,
        []
    );
});

test("switching locales preserves unsaved text, template and section selection independently", () => {
    const english = { ...makeValidDraft(), locale: "en" };
    const german = { ...makeValidDraft(), locale: "de" };
    german.entries[0].text = "Deutscher Ausgangstext";
    const workspace = ResumeDomain.createDraftWorkspace([english, german]);

    assert.equal(workspace.current.draft.locale, "en");
    workspace.current.draft.entries[0].text = "Unsaved English edit";
    workspace.current.draft.presentation.template = "portfolio";
    workspace.current.selectedId = english.entries.at(-1).id;

    assert.equal(workspace.switchTo("de"), true);
    assert.deepEqual(workspace.current.draft, german);
    assert.equal(workspace.current.selectedId, german.entries[0].id);
    assert.equal(hasUnsavedChanges(workspace.current.draft, workspace.current.savedDraft), false);

    assert.equal(workspace.switchTo("en"), true);
    assert.equal(workspace.current.draft.entries[0].text, "Unsaved English edit");
    assert.equal(workspace.current.draft.presentation.template, "portfolio");
    assert.equal(workspace.current.selectedId, english.entries.at(-1).id);
    assert.equal(hasUnsavedChanges(workspace.current.draft, workspace.current.savedDraft), true);
    assert.notEqual(english.entries[0].text, "Unsaved English edit");
});

test("saving the German draft changes only its own revision and snapshot", () => {
    const english = { ...makeValidDraft(), locale: "en" };
    const german = { ...makeValidDraft(), locale: "de" };
    const workspace = ResumeDomain.createDraftWorkspace([english, german]);
    workspace.current.draft.entries[0].text = "Pending English edit";

    assert.equal(workspace.switchTo("de"), true);
    workspace.current.draft.entries[0].text = "Aktualisierter deutscher Text";
    const result = saveDraft(workspace.current.draft, workspace.current.savedDraft, testLimits);
    assert.equal(result.status, "saved");
    workspace.current.draft = result.draft;
    workspace.current.savedDraft = result.savedDraft;

    assert.equal(workspace.switchTo("en"), true);
    assert.equal(workspace.current.draft.version, 1);
    assert.equal(workspace.current.savedDraft.version, 1);
    assert.equal(workspace.current.draft.entries[0].text, "Pending English edit");
    assert.equal(hasUnsavedChanges(workspace.current.draft, workspace.current.savedDraft), true);

    assert.equal(workspace.switchTo("de"), true);
    assert.equal(workspace.current.draft.version, 2);
    assert.equal(workspace.current.savedDraft.entries[0].text, "Aktualisierter deutscher Text");
    assert.equal(hasUnsavedChanges(workspace.current.draft, workspace.current.savedDraft), false);
    assert.equal(workspace.switchTo("fr"), false);
    assert.equal(workspace.current.draft.locale, "de");
});

test("applying a source update affects only the matching locale and entry before save", () => {
    const draft = { ...makeValidDraft(), locale: "en" };
    const original = structuredClone(draft);
    const update = {
        entryId: draft.entries[0].id,
        locale: "en",
        originalText: draft.entries[0].text,
        revision: 2,
        newText: "New source summary"
    };
    assert.equal(ResumeDomain.reviewSourceUpdate(draft, update, 2).status, "available");

    const next = ResumeDomain.applySourceUpdate(draft, update, 2);
    assert.deepEqual(draft, original);
    assert.equal(next.entries[0].text, update.newText);
    assert.deepEqual(next.entries.slice(1), original.entries.slice(1));
    assert.deepEqual(next.presentation, original.presentation);
    assert.equal(next.version, original.version);
    assert.equal(ResumeDomain.reviewSourceUpdate(next, update, 2).status, "applied");
    assert.equal(ResumeDomain.applySourceUpdate(next, update, 2), next);
});

test("source review protects custom wording and omitted sections", () => {
    const draft = { ...makeValidDraft(), locale: "en" };
    const update = {
        entryId: draft.entries[0].id,
        locale: "en",
        originalText: draft.entries[0].text,
        revision: 2,
        newText: "New source summary"
    };
    const customized = structuredClone(draft);
    customized.entries[0].text = "Tailored wording";
    const omitted = removeSection(draft, update.entryId);

    for (const [candidate, expected] of [
        [customized, "protected"],
        [omitted, "omitted"],
        [{ ...draft, locale: "de" }, "unavailable"]
    ]) {
        assert.equal(ResumeDomain.reviewSourceUpdate(candidate, update, 2).status, expected);
        assert.equal(ResumeDomain.applySourceUpdate(candidate, update, 2), candidate);
    }
});

test("a stale source comparison cannot be applied until the newer revision is reviewed", () => {
    const draft = { ...makeValidDraft(), locale: "en" };
    const displayed = {
        locale: "en",
        entryId: draft.entries[0].id,
        revision: 2,
        originalText: draft.entries[0].text,
        newText: "Second revision"
    };
    const latest = {
        ...displayed,
        revision: 3,
        priorText: displayed.newText,
        newText: "Third revision"
    };

    assert.equal(ResumeDomain.reviewSourceUpdate(draft, displayed, 3).status, "stale");
    assert.equal(ResumeDomain.applySourceUpdate(draft, displayed, 3), draft);
    assert.equal(ResumeDomain.applySourceUpdate(draft, latest, 3).entries[0].text, latest.newText);
    const previouslyUpdated = ResumeDomain.applySourceUpdate(draft, displayed, 2);
    assert.equal(ResumeDomain.applySourceUpdate(previouslyUpdated, latest, 3).entries[0].text, latest.newText);
});

test("a prepared preview captures exact saved content, language and revision", () => {
    const saved = { ...makeValidDraft(), resumeId: "demo", locale: "en", version: 2 };
    const original = structuredClone(saved);
    const receipt = ResumeDomain.createPreviewReceipt(saved);

    saved.entries[0].text = "Later text";
    saved.presentation.sections[0].heading = "Later heading";
    saved.version = 3;

    assert.equal(receipt.id, "demo:en:2");
    assert.deepEqual(receipt.snapshot, original);
    assert.notEqual(ResumeDomain.createPreviewReceipt(saved).id, receipt.id);
    assert.notEqual(ResumeDomain.createPreviewReceipt({ ...original, locale: "de" }).id, receipt.id);
    assert.notEqual(ResumeDomain.createPreviewReceipt({ ...original, resumeId: "other" }).id, receipt.id);
});


test("named drafts in the same language retain independent unsaved content", () => {
    const fixture = { ...makeDraft(), resumeId: "first", locale: "en" };
    const workspace = ResumeDomain.createDraftWorkspace([fixture]);
    workspace.current.draft.entries[0].text = "Unsaved first wording";
    assert.equal(workspace.add({ ...fixture, resumeId: "second" }), true);
    workspace.current.draft.entries[0].text = "Second wording";
    assert.equal(workspace.switchTo("en", "first"), true);
    assert.equal(workspace.current.draft.entries[0].text, "Unsaved first wording");
    assert.equal(workspace.current.savedDraft.entries[0].text, undefined);
    assert.equal(workspace.switchTo("en", "missing"), false);
    assert.equal(workspace.list().length, 2);
});

test("new empty independent drafts do not inherit selected sections", () => {
    const workspace = ResumeDomain.createDraftWorkspace([{ ...makeDraft(), resumeId: "first", locale: "de" }]);
    assert.equal(workspace.add({ ...makeDraft([], []), resumeId: "empty", locale: "de" }), true);
    assert.equal(workspace.current.selectedId, null);
    assert.equal(ResumeDomain.hasConsistentSectionOrder(workspace.current.draft), true);
    assert.equal(workspace.add({ ...makeDraft(), resumeId: "empty", locale: "de" }), false);
});

test("PDF association captures saved bytes and denies wrong languages and stale variants",()=>{
 const saved={...makeDraft(),resumeId:'a',locale:'de',version:2};saved.entries[0].text='Gespeicherte Fassung';
 const ready=ResumeDomain.associatePdf(saved,'uploaded','de','ready');
 saved.entries[0].text='Later edit';
 assert.equal(ready.snapshot.entries[0].text,'Gespeicherte Fassung');
 assert.equal(ResumeDomain.associatePdf(saved,'generated','en','ready'),null);
 assert.equal(ResumeDomain.selectPdf([ready],ready.artifactId,saved).kind,'uploaded');
 assert.equal(ResumeDomain.selectPdf([ready],ready.artifactId,{...saved,version:3}),null);
 assert.equal(ResumeDomain.selectPdf([ready],ready.artifactId,{...saved,resumeId:'other'}),null);
});
test("only ready PDF variants can be selected and German sample bytes remain representable",()=>{
 const saved={...makeDraft(),resumeId:'a',locale:'de',version:1};
 for(const status of ['processing','invalid','unavailable']){const item=ResumeDomain.associatePdf(saved,'generated','de',status);assert.equal(ResumeDomain.selectPdf([item],item.artifactId,saved),null);}
 const pdf=ResumeDomain.samplePdf({language:'DE',revision:'1',content:'Köln und München'});
 assert.ok(pdf.startsWith('%PDF-1.4'));assert.ok(pdf.includes('WinAnsiEncoding'));assert.ok(pdf.includes('xref'));
});
