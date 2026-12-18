/**
 * Web-Resumefolio
 * TECH-0156 / Issue #156
 *
 * Interactive Resume Builder Prototype
 *
 * No backend calls.
 * No persistent storage.
 * No real publication or PDF generation.
 */

"use strict";


/* =====================================================
   01. Application state
   ===================================================== */

const drafts = ResumeDomain.createDraftWorkspace([
    ResumeFixtures.draft,
    ResumeFixtures.germanDraft
]);

const state = {
    activePanel: "editor-panel",
    theme: "light",
    nextId: 1,
    previewReceipts: new Map(),
    selectedPreview: new Map(),
    sourceVersions: Object.fromEntries(
        Object.entries(ResumeFixtures.profileUpdates).map(([locale, update]) => [
            locale,
            { reviewed: update, latest: update }
        ])
    )
};

const limits = ResumeFixtures.limits;
const workspace = window.frameElement ? window.parent.resumeFolioPreview : null;
function registerSavedResume(draft) {
    if (!workspace) return;
    const language = draft.locale.toUpperCase();
    const id = 'editor-' + draft.locale + '-' + (draft.resumeId.startsWith('custom-') ? draft.resumeId + '-' : '') + draft.version;
    const lines = [draft.title, ...draft.entries.flatMap((entry, index) => [
        '', draft.presentation.sections[index].heading, entry.text
    ])];
    workspace.rememberResume({
        id, language, revision: id, title: draft.title, resumeId: draft.resumeId, version: draft.version,
        label: (draft.resumeId.startsWith('custom-') ? draft.title + ' · ' : '') + (language === 'DE' ? 'German' : 'English') + ' résumé · saved revision ' + draft.version,
        content: lines.join('\n'), filename: id + '.pdf'
    });
}
registerSavedResume(ResumeFixtures.draft);
registerSavedResume(ResumeFixtures.germanDraft);
window.addEventListener('workspace-preview-shown', event => {
    if (event.detail?.locale && drafts.switchTo(event.detail.locale, event.detail.resumeId)) renderAll();
    setTheme(document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light');
    const update = workspace?.source();
    if (!update) return;
    for (const [locale, source] of Object.entries(state.sourceVersions)) {
        const fixture = ResumeFixtures.profileUpdates[locale];
        const revision = update.revision + 100;
        // A shared source is explicitly offered; it never changes either draft on navigation.
        if (source.latest.revision < revision) {
            source.latest = { ...fixture, revision, newText: update.summary,
                priorText: source.reviewed.newText };
        }
    }
    renderSourceReview();
});


/* =====================================================
   02. DOM references
   ===================================================== */

const byId = id => document.getElementById(id);

const ui = {
    title: byId("resume-title"),
    context: byId("resume-context"),

    themeToggle: byId("theme-toggle"),
    saveButton: byId("save-draft"),
    saveStatus: byId("save-status"),

    language: byId("draft-language"),
    template: byId("template-select"),

    sectionList: byId("section-list"),
    sectionCount: byId("section-count"),
    addSection: byId("add-section"),

    editorFields: byId("editor-fields"),
    editorEmpty: byId("editor-empty"),
    editorError: byId("editor-error"),

    kind: byId("section-kind"),
    heading: byId("section-heading"),
    content: byId("section-content"),
    contentCount: byId("content-count"),

    moveUp: byId("move-up"),
    moveDown: byId("move-down"),
    remove: byId("remove-section"),

    preview: byId("resume-preview"),
    previewStatus: byId("preview-status"),

    prepareReceipt: byId("prepare-preview-receipt"),
    receiptStatus: byId("preview-receipt-status"),
    receiptSelect: byId("preview-receipt-select"),
    receiptPreview: byId("saved-revision-preview"),

    sourceCurrent: byId("source-current"),
    sourceProposed: byId("source-proposed"),
    sourceStatus: byId("source-review-status"),
    sourceRevision: byId("source-revision"),
    refreshSource: byId("refresh-source-review"),
    simulateSource: byId("simulate-source-change"),
    applySource: byId("apply-source-update"),

    layout: document.querySelector(".builder-layout"),

    panels: Array.from(
        document.querySelectorAll(".builder-layout > .panel")
    ),

    navigation: Array.from(
        document.querySelectorAll("[data-panel]")
    )
};


/* =====================================================
   03. State queries
   ===================================================== */

function selectedEntry() {
    return drafts.current.draft.entries.find(
        entry => entry.id === drafts.current.selectedId
    );
}

function sectionFor(id) {
    return drafts.current.draft.presentation.sections.find(
        section => section.entryId === id
    );
}

function kindName(kind) {
    return ResumeFixtures.sectionKinds.find(
        item => item.id === kind
    )?.name ?? "Custom section";
}

function sectionLabel(entry) {
    const section = sectionFor(entry.id);

    return section?.heading.trim()
        || kindName(section?.kind ?? "custom");
}

function isDirty() {
    return ResumeDomain.hasUnsavedChanges(
        drafts.current.draft,
        drafts.current.savedDraft
    );
}

function selectedIndex() {
    return drafts.current.draft.entries.findIndex(
        entry => entry.id === drafts.current.selectedId
    );
}


/* =====================================================
   04. Safe DOM utilities
   ===================================================== */

function element(tag, text, className = "") {
    const node = document.createElement(tag);

    if (text !== undefined) {
        node.textContent = text;
    }

    if (className) {
        node.className = className;
    }

    return node;
}

function populateSelect(select, items) {
    select.replaceChildren();

    items.forEach(item => {
        const option = element("option", item.name);

        option.value = item.id;

        select.append(option);
    });
}


/* =====================================================
   05. Status and validation
   ===================================================== */

function setStatus(message, type = "") {
    ui.saveStatus.textContent = message;
    ui.saveStatus.dataset.state = type;
}

function clearError() {
    ui.editorError.hidden = true;
    ui.editorError.textContent = "";

    ui.content.removeAttribute("aria-invalid");
    ui.heading.removeAttribute("aria-invalid");

    ui.content.setAttribute(
        "aria-describedby",
        "content-count"
    );

    ui.heading.removeAttribute("aria-describedby");
}

function showError(message, control = ui.content) {
    clearError();

    // UX-RB-08: Display the error before the invalid control.
    control.before(ui.editorError);

    ui.editorError.hidden = false;
    ui.editorError.textContent = message;

    control.setAttribute("aria-invalid", "true");

    control.setAttribute(
        "aria-describedby",
        control === ui.content
            ? "content-count editor-error"
            : "editor-error"
    );

    setStatus("Demo draft not saved", "error");
}

function renderStatus() {
    const dirty = isDirty();

    ui.context.textContent =
        `${drafts.current.draft.locale === "de" ? "Deutsch" : "English"} · Saved revision ${drafts.current.savedDraft.version}`;

    setStatus(
        dirty
            ? `Unsaved ${drafts.current.draft.locale.toUpperCase()} changes · saved revision ${drafts.current.savedDraft.version}`
            : `Saved revision ${drafts.current.savedDraft.version} · ${drafts.current.draft.locale.toUpperCase()} · memory only`,
        dirty ? "dirty" : "saved"
    );

    ui.previewStatus.textContent = dirty
        ? "Unsaved preview · Simulation"
        : "Demo snapshot preview · Simulation";

    ui.saveButton.disabled = !dirty;
    renderSourceReview();
    renderReceiptPreview();
}


function renderSourceReview() {
    const draft = drafts.current.draft;
    const { reviewed, latest } = state.sourceVersions[draft.locale];
    const review = ResumeDomain.reviewSourceUpdate(draft, reviewed, latest.revision);
    const stale = reviewed.revision !== latest.revision;
    const messages = {
        available: "Ready to apply. Your other draft and sections will not change.",
        applied: "This draft already contains the proposed wording.",
        protected: "Your draft has custom wording. It will not be overwritten.",
        stale: "The profile changed since this comparison. Refresh before applying.",
        omitted: "This section is not in your draft. It will not be added.",
        unavailable: "No proposed profile update for this draft."
    };

    ui.sourceCurrent.lang = review.entry ? draft.locale : "en";
    ui.sourceCurrent.textContent = review.entry?.text || (review.entry ? "—" : "Not in this draft.");
    ui.sourceProposed.lang = draft.locale;
    ui.sourceProposed.textContent = reviewed.newText;
    ui.sourceRevision.textContent = `Profile revision ${reviewed.revision}`;
    if (ui.sourceStatus.textContent !== messages[review.status]) {
        ui.sourceStatus.textContent = messages[review.status];
    }
    ui.applySource.disabled = review.status !== "available";
    ui.refreshSource.disabled = !stale;
    ui.simulateSource.disabled = latest.revision > ResumeFixtures.profileUpdates[draft.locale].revision;
}

function applySourceReview() {
    const current = drafts.current;
    const { reviewed, latest } = state.sourceVersions[current.draft.locale];
    const next = ResumeDomain.applySourceUpdate(current.draft, reviewed, latest.revision);
    if (next === current.draft) {
        return;
    }

    current.draft = next;
    renderAll();
    ui.sourceStatus.focus();
}

/* =====================================================
   06. Render the sections panel
   ===================================================== */

function renderSections() {
    ui.sectionList.replaceChildren();

    const count = drafts.current.draft.entries.length;

    ui.sectionCount.textContent = `${count} sections`;

    ui.addSection.disabled =
        count >= limits.maxEntries;

    if (count === 0) {
        ui.sectionList.append(
            element("li", "No sections yet.")
        );

        return;
    }

    drafts.current.draft.entries.forEach((entry, index) => {
        const item = element("li");

        const button = element(
            "button",
            `${index + 1}. ${sectionLabel(entry)}`
        );

        button.type = "button";
        button.dataset.entryId = entry.id;

        button.setAttribute(
            "aria-pressed",
            String(entry.id === drafts.current.selectedId)
        );

        button.addEventListener("click", () => {
            selectSection(entry.id);

            if (isMobile()) {
                setActivePanel("editor-panel", true);
            } else {
                focusSectionButton(entry.id);
            }
        });

        item.append(button);
        ui.sectionList.append(item);
    });
}

function focusSectionButton(id) {
    const buttons = Array.from(
        ui.sectionList.querySelectorAll("button")
    );

    buttons.find(
        button => button.dataset.entryId === id
    )?.focus();
}


/* =====================================================
   07. Render the editor
   ===================================================== */

function renderEditor() {
    const entry = selectedEntry();

    ui.editorFields.hidden = !entry;
    ui.editorEmpty.hidden = Boolean(entry);

    clearError();

    if (!entry) {
        return;
    }

    const section = sectionFor(entry.id);

    ui.kind.value = section.kind;
    ui.heading.value = section.heading;
    ui.content.value = entry.text;

    updateContentCount();

    const index = selectedIndex();

    ui.moveUp.disabled = index <= 0;

    ui.moveDown.disabled =
        index >= drafts.current.draft.entries.length - 1;
}

function updateContentCount() {
    ui.contentCount.textContent =
        `${ui.content.value.length} / `
        + `${limits.maxContentLength} characters`;
}


/* =====================================================
   08. Render the live resume preview
   ===================================================== */

function renderPreview() {
    renderResumePaper(ui.preview, drafts.current.draft);
}

function renderResumePaper(paper, draft) {
    paper.replaceChildren();
    paper.lang = draft.locale;
    paper.dataset.template = draft.presentation.template;

    const german = draft.locale === "de";

    const header = element("header");

    header.append(
        element("h3", draft.title)
    );

    paper.append(header);

    if (draft.entries.length === 0) {
        paper.append(
            element("p", german ? "Füge einen Abschnitt hinzu." : "Add a section to begin.")
        );

        return;
    }

    draft.entries.forEach((entry, index) => {
        const section = element("section");
        const metadata = draft.presentation.sections[index];

        section.append(
            element("h3", metadata?.heading.trim() || kindName(metadata?.kind ?? "custom"))
        );

        section.append(
            element(
                "p",
                entry.text || (german ? "Kein Inhalt eingegeben." : "Section content not entered.")
            )
        );

        paper.append(section);
    });
}

function renderReceiptPreview() {
    const { savedDraft } = drafts.current;
    const receipts = Array.from(state.previewReceipts.values()).filter(receipt =>
        receipt.resumeId === savedDraft.resumeId && receipt.locale === savedDraft.locale
    );
    const options = [{ id: "", name: "Select a prepared revision" }, ...receipts.map(receipt => ({
        id: receipt.id,
        name: `Revision ${receipt.version} · Simulated`
    }))];
    const signature = JSON.stringify(options);
    if (ui.receiptSelect.dataset.options !== signature) {
        populateSelect(ui.receiptSelect, options);
        ui.receiptSelect.dataset.options = signature;
    }

    const selected = receipts.find(receipt =>
        receipt.id === state.selectedPreview.get(savedDraft.locale)
    );
    ui.receiptSelect.value = selected?.id ?? "";
    ui.receiptSelect.disabled = receipts.length === 0;
    ui.receiptPreview.hidden = !selected;
    const previewId = selected?.id ?? "";
    if (ui.receiptPreview.dataset.receiptId !== previewId) {
        ui.receiptPreview.dataset.receiptId = previewId;
        if (selected) {
            renderResumePaper(ui.receiptPreview, selected.snapshot);
        } else {
            ui.receiptPreview.replaceChildren();
        }
    }

    const status = `Last saved revision: ${savedDraft.version}.`
        + (isDirty() ? " Current edits are not included." : "")
        + (receipts.length ? ` Prepared revisions: ${receipts.length}.` : " No previews prepared.");
    if (ui.receiptStatus.textContent !== status) {
        ui.receiptStatus.textContent = status;
    }
}

function prepareReceipt() {
    const receipt = ResumeDomain.createPreviewReceipt(drafts.current.savedDraft);
    if (!state.previewReceipts.has(receipt.id)) {
        state.previewReceipts.set(receipt.id, receipt);
    }

    renderReceiptPreview();
    ui.receiptStatus.focus();
}


/* =====================================================
   09. Render the complete workspace
   ===================================================== */

function renderAll() {
    const choice = document.getElementById("resume-choice");
    choice.replaceChildren(...drafts.list().map(draft => new Option(draft.title + " · " + draft.locale.toUpperCase(), draft.resumeId + ":" + draft.locale)));
    choice.value = drafts.current.draft.resumeId + ":" + drafts.current.draft.locale;
    const locale = drafts.current.draft.locale;
    ui.language.value = locale;
    for (const element of [ui.title, ui.heading, ui.content, ui.preview]) {
        element.lang = locale;
    }

    ui.title.textContent = drafts.current.draft.title;

    ui.template.value =
        drafts.current.draft.presentation.template;

    renderSections();
    renderEditor();
    renderPreview();
    renderStatus();
}


/* =====================================================
   10. Section selection and editing
   ===================================================== */

function selectSection(id) {
    if (!drafts.current.draft.entries.some(
        entry => entry.id === id
    )) {
        return;
    }

    drafts.current.selectedId = id;

    renderSections();
    renderEditor();
}

function updateSelectedSection(patch) {
    const entry = selectedEntry();

    if (!entry) {
        return;
    }

    const section = sectionFor(entry.id);

    Object.assign(section, patch);

    clearError();

    renderSections();
    renderPreview();
    renderStatus();
}

function updateContent(text) {
    const entry = selectedEntry();

    if (!entry) {
        return;
    }

    entry.text = text.slice(
        0,
        limits.maxContentLength
    );

    clearError();

    updateContentCount();
    renderPreview();
    renderStatus();
}


/* =====================================================
   11. Add a new section
   ===================================================== */

function addSection() {
    const id = `prototype-entry-${state.nextId}`;

    const nextDraft = ResumeDomain.addSection(
        drafts.current.draft,
        id,
        limits.maxEntries
    );

    if (nextDraft === drafts.current.draft) {
        return;
    }

    state.nextId += 1;
    drafts.current.draft = nextDraft;
    drafts.current.selectedId = id;

    renderAll();
    setActivePanel("editor-panel");

    ui.heading.focus();
}


/* =====================================================
   12. Reorder sections
   ===================================================== */

function moveSection(direction) {
    const nextDraft = ResumeDomain.reorderSections(
        drafts.current.draft,
        drafts.current.selectedId,
        direction
    );

    if (nextDraft === drafts.current.draft) {
        return;
    }

    drafts.current.draft = nextDraft;

    renderAll();

    if (direction === -1) {
        (ui.moveUp.disabled
            ? ui.moveDown
            : ui.moveUp).focus();
    } else {
        (ui.moveDown.disabled
            ? ui.moveUp
            : ui.moveDown).focus();
    }
}


/* =====================================================
   13. Remove a section
   ===================================================== */

function removeSection() {
    const entry = selectedEntry();

    if (!entry) {
        return;
    }

    const confirmed = window.confirm(
        `Remove "${sectionLabel(entry)}" `
        + "from this demo draft?"
    );

    if (!confirmed) {
        return;
    }

    const previousIndex = selectedIndex();

    const nextDraft = ResumeDomain.removeSection(
        drafts.current.draft,
        entry.id
    );

    if (nextDraft === drafts.current.draft) {
        return;
    }

    drafts.current.draft = nextDraft;

    const nextIndex = Math.min(
        previousIndex,
        drafts.current.draft.entries.length - 1
    );

    drafts.current.selectedId =
        drafts.current.draft.entries[nextIndex]?.id ?? null;

    renderAll();

    if (drafts.current.selectedId) {
        ui.heading.focus();
    } else {
        setActivePanel("sections-panel");
        ui.addSection.focus();
    }
}


/* =====================================================
   14. Simulated save
   ===================================================== */

function saveDraft() {
    if (!isDirty()) {
        return;
    }

    const result = ResumeDomain.saveDraft(
        drafts.current.draft,
        drafts.current.savedDraft,
        limits
    );

    if (result.status === "invalid") {
        const { code, entryId } = result.validation;

        if (
            code === "invalid-content" ||
            code === "content-too-long"
        ) {
            selectSection(entryId);
            setActivePanel("editor-panel");

            showError(
                "Enter valid content before saving "
                + "this demo draft."
            );

            ui.content.focus();
            return;
        }

        if (
            code === "invalid-heading" ||
            code === "heading-too-long"
        ) {
            selectSection(entryId);
            setActivePanel("editor-panel");

            showError(
                code === "heading-too-long"
                    ? "The section heading is too long."
                    : "Enter a valid section heading.",
                ui.heading
            );

            ui.heading.focus();
            return;
        }

        clearError();

        setStatus(
            "Demo draft not saved: invalid draft state.",
            "error"
        );

        return;
    }

    if (result.status !== "saved") {
        return;
    }

    drafts.current.draft = result.draft;
    drafts.current.savedDraft = result.savedDraft;
    registerSavedResume(result.savedDraft);
    refreshPdfVariants();

    clearError();
    renderStatus();

    setStatus(
        `Saved revision ${drafts.current.savedDraft.version} · ${drafts.current.draft.locale.toUpperCase()} · memory only`,
        "saved"
    );
}


/* =====================================================
   15. Responsive panel navigation
   ===================================================== */

function isMobile() {
    return window.matchMedia(
        "(max-width: 760px)"
    ).matches;
}

function setActivePanel(id, focus = false) {
    if (!ui.panels.some(panel => panel.id === id)) {
        return;
    }

    state.activePanel = id;
    ui.layout.dataset.activePanel = id;

    ui.panels.forEach(panel => {
        panel.classList.toggle(
            "is-mobile-active",
            panel.id === id
        );
    });

    ui.navigation.forEach(button => {
        button.setAttribute(
            "aria-pressed",
            String(button.dataset.panel === id)
        );
    });

    if (focus && isMobile()) {
        const heading = byId(id).querySelector("h2");

        heading.tabIndex = -1;
        heading.focus();
    }
}


/* =====================================================
   16. Theme management
   ===================================================== */

function setTheme(theme) {
    state.theme = theme;

    document.documentElement.dataset.theme = theme;

    ui.themeToggle.textContent =
        theme === "dark"
            ? "Light mode"
            : "Dark mode";

    ui.themeToggle.setAttribute(
        "aria-pressed",
        String(theme === "dark")
    );
}


/* =====================================================
   17. Event registration
   ===================================================== */

ui.heading.addEventListener("input", event => {
    updateSelectedSection({
        heading: event.target.value.slice(
            0,
            limits.maxHeadingLength
        )
    });
});

ui.kind.addEventListener("change", event => {
    updateSelectedSection({
        kind: event.target.value
    });
});

ui.content.addEventListener("input", event => {
    updateContent(event.target.value);
});

ui.prepareReceipt.addEventListener("click", prepareReceipt);
ui.receiptSelect.addEventListener("change", event => {
    state.selectedPreview.set(drafts.current.draft.locale, event.target.value);
    renderReceiptPreview();
});

ui.applySource.addEventListener("click", applySourceReview);

ui.simulateSource.addEventListener("click", () => {
    const source = state.sourceVersions[drafts.current.draft.locale];
    const initial = ResumeFixtures.profileUpdates[drafts.current.draft.locale];

    if (source.latest.revision !== initial.revision) {
        return;
    }

    source.latest = {
        ...initial,
        revision: initial.revision + 1,
        priorText: initial.newText,
        newText: initial.newerText
    };
    renderSourceReview();
    ui.refreshSource.focus();
});

ui.refreshSource.addEventListener("click", () => {
    const source = state.sourceVersions[drafts.current.draft.locale];
    source.reviewed = source.latest;
    renderSourceReview();
    ui.sourceStatus.focus();
});

ui.language.addEventListener("change", event => {
    drafts.switchTo(event.target.value);
    renderAll();
});

ui.template.addEventListener("change", event => {
    drafts.current.draft.presentation.template =
        event.target.value;

    renderPreview();
    renderStatus();
});

ui.addSection.addEventListener(
    "click",
    addSection
);

ui.moveUp.addEventListener(
    "click",
    () => moveSection(-1)
);

ui.moveDown.addEventListener(
    "click",
    () => moveSection(1)
);

ui.remove.addEventListener(
    "click",
    removeSection
);

ui.saveButton.addEventListener(
    "click",
    saveDraft
);

ui.themeToggle.addEventListener("click", () => {
    setTheme(
        state.theme === "light"
            ? "dark"
            : "light"
    );
    workspace?.themeChanged?.(state.theme);
});
window.addEventListener('workspace-preview-theme', event => setTheme(event.detail));

ui.navigation.forEach(button => {
    button.addEventListener("click", () => {
        setActivePanel(button.dataset.panel, true);
    });
});


/* =====================================================
   18. Application initialization
   ===================================================== */

populateSelect(
    ui.template,
    ResumeFixtures.templates
);

populateSelect(
    ui.kind,
    ResumeFixtures.sectionKinds
);

// Preview visits start in light mode; dark is an explicit choice.
setTheme("light");

setActivePanel("sections-panel");

renderAll();

// Independent named draft creation uses saved content only, never unsaved edits.
let customResumeId = 0;
byId('create-resume').addEventListener('submit', event => {
    event.preventDefault();
    const title = byId('new-resume-title').value.trim();
    const titleControl = byId('new-resume-title');
    if (!title) {
        titleControl.setAttribute('aria-invalid', 'true');
        byId('create-resume-status').textContent = 'Enter a resume title before creating an independent draft.';
        titleControl.focus();
        return;
    }
    titleControl.removeAttribute('aria-invalid');
    const fixture = structuredClone(drafts.current.savedDraft);
    fixture.resumeId = 'custom-' + (++customResumeId);
    fixture.title = title;
    fixture.version = 1;
    if (byId('new-resume-source').value === 'empty') {
        fixture.entries = [];
        fixture.presentation.sections = [];
    }
    drafts.add(fixture);
    refreshPdfVariants();
    registerSavedResume(fixture);
    renderAll();
    byId('create-resume-status').textContent = 'Independent ' + fixture.locale.toUpperCase() + ' sample draft created in memory. The original is unchanged.';
    byId('resume-choice').focus();
});
byId('resume-choice').addEventListener('change', event => {
    const [resumeId, locale] = event.target.value.split(':');
    drafts.switchTo(locale, resumeId);
    renderAll();
});
function refreshSupportingMedia() {
    const select = byId('supporting-media');
    const selected = select.value;
    select.replaceChildren(new Option('Choose ready sample material', ''), ...(workspace?.media?.() ?? []).map(item => new Option(item.label, item.id)));
    if (Array.from(select.options).some(option => option.value === selected)) select.value = selected;
}
window.addEventListener('workspace-preview-shown', refreshSupportingMedia);
byId('attach-media').onclick = () => {
    const entry = selectedEntry();
    const item = (workspace?.media?.() ?? []).find(item => item.id === byId('supporting-media').value);
    if (!entry || !item) {
        byId('media-status').textContent = 'Select a section and ready sample material first. Open My Files to add a sample.';
        byId('supporting-media').setAttribute('aria-invalid', 'true');
        byId('supporting-media').focus();
        return;
    }
    byId('supporting-media').removeAttribute('aria-invalid');
    entry.sampleMedia = structuredClone(item);
    byId('media-status').textContent = item.label + ' associated with this section in the unsaved draft.';
    renderStatus();
};
byId('remove-media').onclick = () => {
    const entry = selectedEntry();
    if (entry) delete entry.sampleMedia;
    byId('media-status').textContent = 'Section association removed from unsaved edits.';
    renderStatus();
};
refreshSupportingMedia();
const pdfArtifacts = new Map();
let selectedPdf = null;

function refreshPdfVariants() {
    const saved = drafts.current.savedDraft;
    const matching = Array.from(pdfArtifacts.values()).filter(item =>
        item.resumeId === saved.resumeId && item.locale === saved.locale
    );
    const options = matching.map(item => new Option(
        item.kind + ' / revision ' + item.version + ' / ' + item.status,
        item.artifactId
    ));
    byId('pdf-language').value = saved.locale;
    byId('pdf-artifact').removeAttribute('aria-invalid');
    byId('pdf-status').dataset.state = 'idle';
    byId('pdf-status').textContent = 'No PDF selected for this saved revision. Review a ready variant explicitly.';
    byId('pdf-artifact').replaceChildren(new Option('Select a variant', ''), ...options);
    selectedPdf = null;
    byId('download-pdf').disabled = true;
}

byId('associate-pdf').onclick = () => {
    const item = ResumeDomain.associatePdf(
        drafts.current.savedDraft,
        byId('pdf-kind').value,
        byId('pdf-language').value,
        byId('pdf-outcome').value
    );
    if (!item) {
        byId('pdf-status').textContent = 'Choose ' + drafts.current.savedDraft.locale.toUpperCase() + ' to match this saved draft. Nothing was associated.';
        byId('pdf-language').setAttribute('aria-invalid', 'true');
        byId('pdf-language').focus();
        return;
    }
    byId('pdf-language').removeAttribute('aria-invalid');
    pdfArtifacts.set(item.artifactId, item);
    refreshPdfVariants();
    byId('pdf-status').textContent = item.kind + ' sample: ' + item.status
        + '. Select a ready variant explicitly. Re-associate after checking a pending or failed sample.';
};

byId('select-pdf').onclick = () => {
    selectedPdf = ResumeDomain.selectPdf(
        Array.from(pdfArtifacts.values()),
        byId('pdf-artifact').value,
        drafts.current.savedDraft
    );
    byId('download-pdf').disabled = !selectedPdf;
    byId('pdf-status').dataset.state = selectedPdf ? 'selected' : 'error';
    byId('pdf-status').textContent = selectedPdf
        ? 'Selected ' + selectedPdf.locale.toUpperCase() + ' ' + selectedPdf.kind + ' PDF · saved revision ' + selectedPdf.version
            + '. Unsaved changes excluded. Publication requires separate review.'
        : 'Select a ready variant matching the current saved language and revision. '
            + 'Stale, processing, invalid and unavailable samples cannot be selected.';
    if (!selectedPdf) {
        byId('pdf-artifact').setAttribute('aria-invalid', 'true');
        byId('pdf-artifact').focus();
        return;
    }
    byId('pdf-artifact').removeAttribute('aria-invalid');
    workspace?.rememberPdfArtifact?.(structuredClone(selectedPdf));
};

byId('download-pdf').onclick = () => {
    const item = selectedPdf && ResumeDomain.selectPdf(
        Array.from(pdfArtifacts.values()), selectedPdf.artifactId, drafts.current.savedDraft
    );
    if (!item) {
        byId('pdf-status').textContent = 'Saved revision changed. Select a current ready variant.';
        byId('download-pdf').disabled = true;
        return;
    }
    const draft = item.snapshot;
    const content = [draft.title, ...draft.entries.flatMap((entry, index) => [
        draft.presentation.sections[index].heading, entry.text
    ])].join('\n');
    let pdf;
    try {
        pdf = ResumeDomain.samplePdf({
            language: draft.locale.toUpperCase(), revision: String(draft.version), content
        });
    } catch (error) {
        byId('pdf-status').textContent = error.message;
        return;
    }
    const url = URL.createObjectURL(new Blob([pdf], { type: 'application/pdf' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'fictional-' + draft.locale + '-' + item.kind + '-v' + draft.version + '.pdf';
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
};

window.addEventListener('workspace-preview-shown', refreshPdfVariants);
byId('resume-choice').addEventListener('change', refreshPdfVariants);
byId('draft-language').addEventListener('change', refreshPdfVariants);

// Correcting a field clears its invalid marker without discarding entered values.
for (const id of ['new-resume-title', 'pdf-language', 'pdf-artifact', 'supporting-media']) {
    byId(id).addEventListener('input', () => byId(id).removeAttribute('aria-invalid'));
}
