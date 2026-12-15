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

function clone(value) {
    return JSON.parse(JSON.stringify(value));
}

const state = {
    draft: clone(ResumeFixtures.draft),
    savedDraft: clone(ResumeFixtures.draft),
    selectedId: ResumeFixtures.draft.entries[0]?.id ?? null,
    activePanel: "editor-panel",
    theme: "light",
    nextId: 1
};

const limits = ResumeFixtures.limits;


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
    return state.draft.entries.find(
        entry => entry.id === state.selectedId
    );
}

function sectionFor(id) {
    return state.draft.presentation.sections.find(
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
    return JSON.stringify(state.draft)
        !== JSON.stringify(state.savedDraft);
}

function selectedIndex() {
    return state.draft.entries.findIndex(
        entry => entry.id === state.selectedId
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
        `English · Revision ${state.draft.version}`;

    setStatus(
        dirty
            ? "Unsaved demo changes"
            : "Demo snapshot — memory only",
        dirty ? "dirty" : "saved"
    );

    ui.previewStatus.textContent = dirty
        ? "Unsaved preview · Simulation"
        : "Demo snapshot preview · Simulation";

    ui.saveButton.disabled = !dirty;
}


/* =====================================================
   06. Render the sections panel
   ===================================================== */

function renderSections() {
    ui.sectionList.replaceChildren();

    const count = state.draft.entries.length;

    ui.sectionCount.textContent = `${count} sections`;

    ui.addSection.disabled =
        count >= limits.maxEntries;

    if (count === 0) {
        ui.sectionList.append(
            element("li", "No sections yet.")
        );

        return;
    }

    state.draft.entries.forEach((entry, index) => {
        const item = element("li");

        const button = element(
            "button",
            `${index + 1}. ${sectionLabel(entry)}`
        );

        button.type = "button";
        button.dataset.entryId = entry.id;

        button.setAttribute(
            "aria-pressed",
            String(entry.id === state.selectedId)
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
        index >= state.draft.entries.length - 1;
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
    ui.preview.replaceChildren();

    ui.preview.dataset.template =
        state.draft.presentation.template;

    const header = element("header");

    header.append(
        element("h3", state.draft.title)
    );

    ui.preview.append(header);

    if (state.draft.entries.length === 0) {
        ui.preview.append(
            element("p", "Add a section to begin.")
        );

        return;
    }

    state.draft.entries.forEach(entry => {
        const section = element("section");

        section.append(
            element("h3", sectionLabel(entry))
        );

        section.append(
            element(
                "p",
                entry.text || "Section content not entered."
            )
        );

        ui.preview.append(section);
    });
}


/* =====================================================
   09. Render the complete workspace
   ===================================================== */

function renderAll() {
    ui.title.textContent = state.draft.title;

    ui.template.value =
        state.draft.presentation.template;

    renderSections();
    renderEditor();
    renderPreview();
    renderStatus();
}


/* =====================================================
   10. Section selection and editing
   ===================================================== */

function selectSection(id) {
    if (!state.draft.entries.some(
        entry => entry.id === id
    )) {
        return;
    }

    state.selectedId = id;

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
    if (
        state.draft.entries.length
        >= limits.maxEntries
    ) {
        return;
    }

    const id = `prototype-entry-${state.nextId++}`;

    state.draft.entries.push({
        id,
        text: ""
    });

    state.draft.presentation.sections.push({
        entryId: id,
        heading: "",
        kind: "custom",
        artifactIds: [],
        youtubeIds: []
    });

    state.selectedId = id;

    renderAll();
    setActivePanel("editor-panel");

    ui.heading.focus();
}


/* =====================================================
   12. Reorder sections
   ===================================================== */

function moveSection(direction) {
    const index = selectedIndex();
    const destination = index + direction;

    const entries = state.draft.entries;

    if (
        index < 0 ||
        destination < 0 ||
        destination >= entries.length
    ) {
        return;
    }

    [
        entries[index],
        entries[destination]
    ] = [
        entries[destination],
        entries[index]
    ];

    // Synchronize presentation order with draft entry order.
    const sectionsByEntryId = new Map(
        state.draft.presentation.sections.map(
            section => [section.entryId, section]
        )
    );

    state.draft.presentation.sections = entries.map(
        entry => sectionsByEntryId.get(entry.id)
    );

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

    state.draft.entries =
        state.draft.entries.filter(
            item => item.id !== entry.id
        );

    state.draft.presentation.sections =
        state.draft.presentation.sections.filter(
            section => section.entryId !== entry.id
        );

    const nextIndex = Math.min(
        previousIndex,
        state.draft.entries.length - 1
    );

    state.selectedId =
        state.draft.entries[nextIndex]?.id ?? null;

    renderAll();

    if (state.selectedId) {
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

    const invalidEntry = state.draft.entries.find(
        entry =>
            !entry.text.trim()
            || entry.text.length >
                limits.maxContentLength
    );

    if (invalidEntry) {
        selectSection(invalidEntry.id);
        setActivePanel("editor-panel");

        showError(
            "Enter valid content before saving "
            + "this demo draft."
        );

        ui.content.focus();

        return;
    }

    const invalidHeading =
        state.draft.presentation.sections.find(
            section =>
                section.heading.length >
                limits.maxHeadingLength
        );

    if (invalidHeading) {
        selectSection(invalidHeading.entryId);
        setActivePanel("editor-panel");

        showError(
            "The section heading is too long.",
            ui.heading
        );

        ui.heading.focus();

        return;
    }

    state.draft.version += 1;

    state.savedDraft = clone(state.draft);

    clearError();
    renderStatus();

    setStatus(
        "Demo saved in memory only",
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

ui.template.addEventListener("change", event => {
    state.draft.presentation.template =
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
});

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

setTheme(
    window.matchMedia(
        "(prefers-color-scheme: dark)"
    ).matches
        ? "dark"
        : "light"
);

setActivePanel("sections-panel");

renderAll();
