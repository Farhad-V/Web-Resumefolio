"use strict";

const fixtures = [
    { id: "sample-notes", name: "Sample notes", revision: "demo-r1", readiness: "ready", file: "README.md", text: "# Sample notes\nFictional read-only content." },
    { id: "sample-empty", name: "Sample empty repository", revision: "demo-r2", readiness: "ready" },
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

if (typeof module !== "undefined" && module.exports) {
    module.exports = { discoverRepositories };
}

if (typeof document !== "undefined") {
    const byId = id => document.getElementById(id);
    const outcome = byId("scenario");
    const filter = byId("filter");
    const listing = byId("repositories");
    let activeScenario = null;

    function show(screen) {
        document.querySelectorAll("[data-screen]").forEach(panel => {
            panel.hidden = panel.id !== screen;
        });
        byId(screen).querySelector("h1").focus();
    }

    function returnToCore() {
        activeScenario = null;
        filter.value = "";
        listing.replaceChildren();
        for (const id of ["breadcrumb", "repo-title", "repo-context", "repo-files", "preview"]) {
            byId(id).textContent = "";
        }
        show("core");
    }

    function showRepository(id) {
        const repository = discoverRepositories(activeScenario, fixtures, grants)
            .find(item => item.id === id);
        if (!repository) return;

        byId("breadcrumb").textContent = repository.name;
        byId("repo-title").textContent = repository.name;
        byId("repo-context").textContent = repository.readiness === "ready"
            ? `Read-only demo · Revision ${repository.revision}`
            : "Creation is pending. Repository content is not available yet.";
        byId("repo-files").textContent = repository.file
            ? `Path: / ${repository.file}`
            : repository.readiness === "ready" ? "This revision contains no files." : "No files or revision to display.";
        const preview = byId("preview");
        preview.textContent = repository.text ?? "";
        preview.hidden = !repository.text;
        show("repository");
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

    byId("theme").addEventListener("click", event => {
        const dark = document.documentElement.dataset.theme !== "dark";
        document.documentElement.dataset.theme = dark ? "dark" : "light";
        event.currentTarget.textContent = dark ? "Light mode" : "Dark mode";
        event.currentTarget.setAttribute("aria-pressed", String(dark));
    });
}
