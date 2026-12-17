"use strict";

const fixtures = [
    {
        id: "sample-notes", name: "Sample notes", readiness: "ready",
        revisions: [
            {
                id: "demo-r2", note: "Add synthetic project notes",
                files: [
                    { path: "README.md", text: "# Sample notes\nTwo files in this fictional revision." },
                    { path: "docs/review.md", text: "# Review\nSynthetic acceptance notes only." }
                ]
            },
            {
                id: "demo-r1", note: "Add initial fictional README",
                files: [{ path: "README.md", text: "# Sample notes\nFictional read-only content." }]
            }
        ]
    },
    {
        id: "sample-empty", name: "Sample empty repository", readiness: "ready",
        revisions: [{ id: "demo-empty", note: "Empty synthetic revision", files: [] }]
    },
    { id: "sample-pending", name: "Sample pending repository", readiness: "pending" },
    { id: "not-granted", name: "Excluded fictional fixture", readiness: "ready" }
];
const grants = ["sample-notes", "sample-empty", "sample-pending"];

function discoverRepositories(scenario, repositoryList, grantIds, query = "") {
    if (scenario !== "allowed" && scenario !== "no-grants") return [];
    const granted = new Set(scenario === "no-grants" ? [] : grantIds);
    const search = query.trim().toLowerCase();
    return repositoryList.filter(repository =>
        granted.has(repository.id) && repository.name.toLowerCase().includes(search)
    );
}

function readRevision(repository, revisionId) {
    if (repository?.readiness !== "ready") return null;
    return repository.revisions?.find(revision => revision.id === revisionId) ?? null;
}

if (typeof module !== "undefined" && module.exports) {
    module.exports = { discoverRepositories, readRevision };
}

if (typeof document !== "undefined") {
    const byId = id => document.getElementById(id);
    const outcome = byId("scenario");
    const filter = byId("filter");
    const listing = byId("repositories");
    let activeScenario = null;
    let activeRepository = null;
    const revisionSelect = byId("repository-revision");
    const fileSelect = byId("repository-file");

    function show(screen) {
        document.querySelectorAll("[data-screen]").forEach(panel => {
            panel.hidden = panel.id !== screen;
        });
        byId(screen).querySelector("h1").focus();
    }

    function returnToCore() {
        activeScenario = null;
        activeRepository = null;
        revisionSelect.replaceChildren();
        fileSelect.replaceChildren();
        filter.value = "";
        listing.replaceChildren();
        for (const id of ["breadcrumb", "repo-title", "repo-context", "revision-note", "repo-files", "preview"]) {
            byId(id).textContent = "";
        }
        show("core");
    }

    function showRepository(id) {
        const repository = discoverRepositories(activeScenario, fixtures, grants)
            .find(item => item.id === id);
        if (!repository) return;

        activeRepository = repository;
        byId("breadcrumb").textContent = repository.name;
        byId("repo-title").textContent = repository.name;
        const revisions = repository.readiness === "ready" ? repository.revisions ?? [] : [];
        revisionSelect.replaceChildren(...revisions.map(revision => new Option(revision.id, revision.id)));
        byId("revision-controls").hidden = revisions.length === 0;
        showRevision();
        show("repository");
    }

    function showRevision() {
        const revision = readRevision(activeRepository, revisionSelect.value);
        byId("repo-context").textContent = revision
            ? `Read-only demo · Revision ${revision.id}`
            : activeRepository?.readiness === "pending"
                ? "Creation is pending. Repository content is not available yet."
                : "No revision to display.";
        byId("revision-note").textContent = revision?.note ?? "";
        fileSelect.replaceChildren(
            ...(revision?.files ?? []).map(file => new Option(file.path, file.path))
        );
        byId("file-controls").hidden = !revision?.files.length;
        showFile();
    }

    function showFile() {
        const revision = readRevision(activeRepository, revisionSelect.value);
        const file = revision?.files.find(item => item.path === fileSelect.value);
        byId("repo-files").textContent = file
            ? `Path: / ${file.path}`
            : revision ? "This revision contains no files." : "No files or revision to display.";
        const preview = byId("preview");
        preview.textContent = file?.text ?? "";
        preview.hidden = !file;
    }

    function renderRepositories() {
        const visible = discoverRepositories(activeScenario, fixtures, grants, filter.value);
        const summary = activeScenario === "no-grants"
            ? "Forge access is allowed, but this fictional account has no repository grants."
            : visible.length === 0 ? "No granted repositories match this search."
            : `${visible.length} granted repositories.`;
        byId("results").textContent = summary;
        listing.replaceChildren(...visible.map(repository => {
            const row = document.createElement("li");
            const button = document.createElement("button");
            button.type = "button";
            button.textContent = repository.name;
            button.addEventListener("click", () => showRepository(repository.id));
            row.append(button, document.createTextNode(` · ${repository.readiness}`));
            return row;
        }));
    }

    byId("open-forge").addEventListener("click", () => {
        activeScenario = outcome.value;
        if (activeScenario === "allowed" || activeScenario === "no-grants") {
            renderRepositories();
            show("workspace");
        } else {
            const unavailable = activeScenario === "unavailable";
            byId("gate-message").textContent = unavailable
                ? "The access check is unavailable. Access was not granted; return to Core and try again."
                : "This fictional account is not entitled to use ProjectForge. No repository information was shown.";
            byId("return-gate").textContent = unavailable ? "Return to Core to try again" : "Return to Core";
            show("gate");
        }
    });
    byId("back-repos").addEventListener("click", () => show("workspace"));
    document.querySelectorAll("[data-core]").forEach(button => button.addEventListener("click", returnToCore));
    filter.addEventListener("input", renderRepositories);
    revisionSelect.addEventListener("change", showRevision);
    fileSelect.addEventListener("change", showFile);

    byId("theme").addEventListener("click", event => {
        const dark = document.documentElement.dataset.theme !== "dark";
        document.documentElement.dataset.theme = dark ? "dark" : "light";
        event.currentTarget.textContent = dark ? "Light mode" : "Dark mode";
        event.currentTarget.setAttribute("aria-pressed", String(dark));
    });
}
