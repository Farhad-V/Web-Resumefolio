"use strict";

const fixtures = [
    {
        id: "sample-notes", name: "Sample notes", readiness: "ready", gitRole: "read",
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
        id: "sample-empty", name: "Sample empty repository", readiness: "ready", gitRole: "write",
        revisions: [{ id: "demo-empty", note: "Empty synthetic revision", files: [] }]
    },
    { id: "sample-pending", name: "Sample pending repository", readiness: "pending" },
    { id: "not-granted", name: "Excluded fictional fixture", readiness: "ready" }
];
const grants = ["sample-notes", "sample-empty", "sample-pending"];

const sampleCredentials = {
    read: { label: "Read-only sample", scope: "Selected repository · read" },
    write: { label: "Read/write sample", scope: "Selected repository · read and write" },
    other: { label: "Sample for another repository", scope: "Different repository" },
    revoked: { label: "Revoked sample", scope: "Revoked · no usable access" }
};

function reviewGitAccess(repository, admitted, operation, credential, hostOutcome) {
    if (!admitted || !repository) return "denied";
    if (repository.readiness !== "ready") return "pending";
    if (!["clone", "push"].includes(operation) || !Object.hasOwn(sampleCredentials, credential)
        || !["accepted", "unavailable"].includes(hostOutcome)) return "invalid";
    if (credential === "revoked") return "revoked";
    if (credential === "other") return "wrong-repository";
    if (operation === "push" && repository.gitRole !== "write") return "repository-read-only";
    if (operation === "push" && credential !== "write") return "credential-read-only";
    return hostOutcome === "accepted" ? "allowed" : "unavailable";
}

function discoverRepositories(scenario, repositoryList, grantIds, query = "") {
    if (scenario !== "allowed" && scenario !== "no-grants") return [];
    const granted = new Set(scenario === "no-grants" ? [] : grantIds);
    const search = query.trim().toLowerCase();
    return repositoryList.filter(repository =>
        granted.has(repository.id) && repository.name.toLowerCase().includes(search)
    );
}

function issueFieldErrors(input) {
    const errors = {};
    if (!input.title.trim()) errors.title = "Enter an issue title.";
    else if (input.title.trim().length > 120) errors.title = "Use 120 characters or fewer.";
    if (input.body.length > 2000) errors.body = "Use 2,000 characters or fewer.";
    if (input.due || input.zone) {
        const day = /^\d{4}-\d{2}-\d{2}$/.test(input.due) ? new Date(input.due + "T00:00:00Z") : null;
        if (!day || !Number.isFinite(day.valueOf()) || day.toISOString().slice(0,10) !== input.due) errors.due = "Enter a valid due date, or clear both date and timezone.";
        if (!["Europe/Berlin","UTC"].includes(input.zone)) errors.zone = "Select a timezone for this due date.";
    }
    return errors;
}

function issueHasUnsavedChanges(input, saved) {
    return ["title", "body", "assignee", "priority", "due", "zone"].some(key =>
        input[key] !== (saved?.[key] ?? (key === "priority" ? "Normal" : "")));
}

function revisionHistory(repository) {
    return repository?.readiness === "ready" ? (repository.revisions ?? []).map(({id, note}) => ({id, note})) : [];
}

function readRevision(repository, revisionId) {
    if (repository?.readiness !== "ready") return null;
    return repository.revisions?.find(revision => revision.id === revisionId) ?? null;
}

function creationStep(request, scenario, action) {
    if (scenario !== "allowed") return { error: "denied" };
    if (!request && action.type === "start") {
        const name = action.name.trim();
        if (!name || name.length > 80 || fixtures.some(repo =>
            grants.includes(repo.id) && repo.name.toLowerCase() === name.toLowerCase())) {
            return { error: "validation" };
        }
        if (!["accepted", "lost-after", "lost-before"].includes(action.outcome)) return { error: "validation" };
        return { request: {
            id: "demo-request-1", name, outcome: action.outcome,
            state: action.outcome === "accepted" ? "pending" : "unknown"
        } };
    }
    if (action.type === "check" && request?.state === "unknown") {
        return { request: { ...request, state: request.outcome === "lost-after" ? "pending" : "not-accepted" } };
    }
    if (action.type === "retry" && request?.state === "not-accepted") {
        return { request: { ...request, state: "pending" } };
    }
    if (action.type === "check" && request?.state === "pending") {
        return { request: { ...request, state: "ready" } };
    }
    return { error: "invalid-transition" };
}

function previewRepository(request) {
    if (!["pending", "ready"].includes(request?.state)) return null;
    const repository = { id: request.id, name: request.name, readiness: request.state };
    return request.state === "ready" ? { ...repository, revisions: [] } : repository;
}

const columns = { todo: "To do", in_progress: "In progress", done: "Done" };
const assignees = ["Alex Morgan", "Sam Lee"];
const timezones = ["Europe/Berlin", "UTC"];

function changeIssue(issues, repository, scenario, action) {
    if (scenario !== "allowed" || repository?.readiness !== "ready" || !grants.includes(repository.id)) {
        return { error: "denied" };
    }
    const scoped = issues.filter(issue => issue.repositoryId === repository.id);
    const previous = action.type === "create" ? null : scoped.find(issue => issue.id === action.id);
    let issue;
    if (action.type === "create" || action.type === "edit") {
        if (action.type === "edit" && !previous) return { error: "missing" };
        if (previous && previous.revision !== action.revision) return { error: "stale" };
        const { title, body, priority, assignee, due, zone } = action.input;
        const day = /^\d{4}-\d{2}-\d{2}$/.test(due) ? new Date(due + "T00:00:00Z") : null;
        if (!title.trim() || title.trim().length > 120 || body.length > 2000 ||
            !["Low", "Normal", "High"].includes(priority) ||
            (assignee && !assignees.includes(assignee)) ||
            ((due || zone) && (!day || !Number.isFinite(day.valueOf()) ||
              day.toISOString().slice(0, 10) !== due || !timezones.includes(zone)))) {
            return { error: "validation" };
        }
        issue = {
            repositoryId: repository.id,
            id: previous?.id ?? Math.max(0, ...scoped.map(item => item.id)) + 1,
            revision: (previous?.revision ?? 0) + 1,
            status: previous?.status ?? "todo",
            title: title.trim(), body: body.trim(), priority, assignee, due, zone
        };
    } else if (action.type === "move") {
        if (!previous) return { error: "missing" };
        if (previous.revision !== action.revision) return { error: "stale" };
        if (!Object.hasOwn(columns, action.status) || action.status === previous.status) return { error: "validation" };
        issue = { ...previous, status: action.status, revision: previous.revision + 1 };
    } else {
        return { error: "validation" };
    }
    return { issue, issues: previous ? issues.map(item => item === previous ? issue : item) : [...issues, issue] };
}

function filterRepositoryIssues(issues, repositoryId, filters = {}) {
    if (!repositoryId) return [];
    const query = (filters.query || "").trim().toLowerCase();

    return issues.filter(issue =>
        issue.repositoryId === repositoryId &&
        (!query || [issue.title, issue.body, "#" + issue.id].some(value =>
            String(value || "").toLowerCase().includes(query))) &&
        (!filters.status || issue.status === filters.status) &&
        (!filters.priority || issue.priority === filters.priority) &&
        (!filters.assignee || (filters.assignee === "unassigned" ? !issue.assignee : issue.assignee === filters.assignee))
    );
}

function filterRevisionFiles(revision, query = "") {
    const term = String(query).trim().toLowerCase();
    return (revision?.files ?? []).filter(file => file.path.toLowerCase().includes(term));
}

// This deliberately supports a small, plain-text Markdown subset. Raw HTML,
// links and embedded media are never interpreted.
function documentBlocks(text) {
    return String(text).split(/\r?\n/).flatMap(line => {
        if (!line.trim()) return [];
        const heading = /^(#{1,6})\s+(.+)$/.exec(line);
        return heading ? [{tag: "h" + Math.min(6, heading[1].length + 1), text: heading[2]}]
            : [{tag: "p", text: line}];
    });
}

if (typeof module !== "undefined" && module.exports) {
    module.exports = { filterRevisionFiles, documentBlocks, filterRepositoryIssues, issueFieldErrors, issueHasUnsavedChanges, revisionHistory, discoverRepositories, readRevision, changeIssue, creationStep, previewRepository, reviewGitAccess };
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
    const historyList = byId("revision-history");
    let requestedPath = "";
    let readerMode = "rendered";

    let creation = null;
    const creationForm = byId("creation-form");
    const creationStatus = byId("creation-status");

    function visibleRepositories(query = "") {
        const repository = previewRepository(creation);
        return discoverRepositories(activeScenario, repository ? [...fixtures, repository] : fixtures,
            repository ? [...grants, repository.id] : grants, query);
    }

    function renderCreation() {
        byId("repository-creation").hidden = activeScenario !== "allowed";
        creationForm.hidden = Boolean(creation);
        byId("creation-check").hidden = !["unknown", "pending"].includes(creation?.state);
        byId("creation-retry").hidden = creation?.state !== "not-accepted";
        const messages = {
            unknown: "No response received. Check the original request before retrying.",
            "not-accepted": "The original request was not accepted. You can now retry it.",
            pending: "Request accepted. Repository creation is pending; files are not available.",
            ready: "The fictional repository is ready and contains no files."
        };
        creationStatus.textContent = creation ? `${creation.id} · ${creation.name}: ${messages[creation.state]}` : "";
    }

    function applyCreation(action) {
        const result = creationStep(creation, activeScenario, action);
        if (result.error) {
            if (result.error === "validation") {
                const field = byId("creation-name"); field.setAttribute("aria-invalid","true");
                const error = byId("creation-name-error"); error.textContent = "Enter a unique repository name, from 1 to 80 characters."; error.hidden = false;
                field.focus();
            }
            creationStatus.textContent = result.error === "validation"
                ? "Enter a unique demo name, up to 80 characters."
                : "This action is not available in the current request state.";
            return;
        }
        creation = result.request;
        renderCreation();
        renderRepositories();
        if (!byId("creation-check").hidden) byId("creation-check").focus();
        else if (!byId("creation-retry").hidden) byId("creation-retry").focus();
        else creationStatus.focus();
    }

    byId("creation-name").addEventListener("input", () => { byId("creation-name").removeAttribute("aria-invalid"); byId("creation-name-error").hidden = true; });
    creationForm.addEventListener("submit", event => {
        event.preventDefault();
        applyCreation({ type: "start", name: byId("creation-name").value, outcome: byId("creation-outcome").value });
    });
    byId("creation-check").addEventListener("click", () => applyCreation({ type: "check" }));
    byId("creation-retry").addEventListener("click", () => applyCreation({ type: "retry" }));

    const issueForm = byId("issue-form");
    issueForm.noValidate = true;
    const fields = ["title", "body", "assignee", "priority", "due", "zone"];
    let issues = [{
        repositoryId: "sample-notes", id: 1, revision: 1, status: "todo",
        title: "Refine portfolio introduction", body: "Clarify the first paragraph.",
        assignee: "Alex Morgan", priority: "Normal", due: "", zone: ""
    }];
    let selectedIssue = null;
    const editState = document.createElement("p"); editState.id = "issue-edit-state"; editState.setAttribute("role","status");
    issueForm.before(editState);
    for (const key of fields) {
        const input = issueForm.elements.namedItem(key);
        const error = document.createElement("p"); error.id = "issue-error-" + key; error.className = "field-error"; error.hidden = true;
        input.setAttribute("aria-describedby",error.id); input.after(error);
    }
    function clearIssueErrors() {
        for (const key of fields) { issueForm.elements.namedItem(key).removeAttribute("aria-invalid"); byId("issue-error-"+key).hidden = true; }
    }
    function showIssueErrors() {
        const input = Object.fromEntries(fields.map(key => [key,issueForm.elements.namedItem(key).value]));
        const errors = issueFieldErrors(input);
        for (const [key,message] of Object.entries(errors)) { const field=issueForm.elements.namedItem(key); field.setAttribute("aria-invalid","true"); const error=byId("issue-error-"+key); error.textContent=message; error.hidden=false; }
        const first=Object.keys(errors)[0]; if(first) issueForm.elements.namedItem(first).focus();
        return Object.keys(errors).length > 0;
    }
    function refreshIssueFieldErrors(changedKey) {
        if (!fields.includes(changedKey)) return;

        const affected = ["due", "zone"].includes(changedKey)
            ? ["due", "zone"]
            : [changedKey];

        const input = Object.fromEntries(fields.map(key =>
            [key, issueForm.elements.namedItem(key).value]));

        const errors = issueFieldErrors(input);

        const hasVisibleError = affected.some(key =>
            !byId("issue-error-" + key).hidden);

        if (!hasVisibleError) return;

        for (const key of affected) {
            const field = issueForm.elements.namedItem(key);
            const error = byId("issue-error-" + key);
            const message = errors[key];

            if (message) {
                field.setAttribute("aria-invalid", "true");
                error.textContent = message;
                error.hidden = false;
            } else {
                field.removeAttribute("aria-invalid");
                error.textContent = "";
                error.hidden = true;
            }
        }
    }

    issueForm.addEventListener("input", event => {
        refreshIssueFieldErrors(event.target.name);

        editState.textContent = issueDirty()
            ? "Unsaved issue changes. Save before moving or leaving."
            : selectedIssue
                ? "Saved issue · Revision " + selectedIssue.revision
                : "New issue · Not saved yet.";
    });

    function boardIssue() {
        return issues.find(item => item.repositoryId === activeRepository?.id && item.id === selectedIssue?.id);
    }

    function selectIssueView(view) {
        const board = view === "board";
        byId("issues-list-view").setAttribute("aria-pressed", String(!board));
        byId("issues-board-view").setAttribute("aria-pressed", String(board));
        byId("issue-list-panel").hidden = board;
        byId("issue-board-panel").hidden = !board;
    }

    byId("issues-list-view").addEventListener("click", () => selectIssueView("list"));
    byId("issues-board-view").addEventListener("click", () => selectIssueView("board"));

    function issueRow(issue, includeStatus) {
        const row = document.createElement("li");
        row.dataset.issueId = String(issue.id);
        row.dataset.status = issue.status;

        const button = document.createElement("button");
        button.type = "button";
        button.textContent = `#${issue.id} ${issue.title}`;
        button.addEventListener("click", () => guardIssueNavigation(() => loadIssue(issue, true)));

        const metadata = document.createElement("span");
        metadata.className = "issue-metadata";
        const parts = [
            ...(includeStatus ? [[columns[issue.status], "status-chip"]] : []),
            [issue.priority + " priority", "priority-chip"],
            [issue.assignee || "Unassigned", "assignee-chip"],
            ...(issue.due ? [[issue.due + " (" + issue.zone + ")", "due-chip"]] : [])
        ];
        for (const [label, className] of parts) {
            const chip = document.createElement("span");
            chip.className = className;
            chip.textContent = label;
            metadata.append(chip);
        }

        row.append(button, metadata);
        return row;
    }

    function fillIssueList(list, items, includeStatus) {
        const rows = items.map(issue => issueRow(issue, includeStatus));

        if (!rows.length) {
            const empty = document.createElement("li");
            empty.textContent = "No issues";
            rows.push(empty);
        }

        list.replaceChildren(...rows);
    }

    const issueFilterFields = [
        "issue-search",
        "issue-filter-status",
        "issue-filter-priority",
        "issue-filter-assignee"
    ];

    function resetIssueFilters() {
        issueFilterFields.forEach(id => {
            byId(id).value = "";
        });
    }

    issueFilterFields.forEach(id => {
        byId(id).addEventListener(
            id === "issue-search" ? "input" : "change",
            renderBoard
        );
    });

    byId("issue-filter-reset").addEventListener("click", () => {
        resetIssueFilters();
        renderBoard();
    });

    document.querySelectorAll("[data-issue-status]").forEach(button => {
        button.addEventListener("click", () => {
            byId("issue-filter-status").value = button.dataset.issueStatus;
            renderBoard();
        });
    });

    function renderBoard() {
        const scoped = filterRepositoryIssues(issues, activeRepository?.id);

        byId("repo-issue-count").textContent = String(scoped.length);
        byId("repo-open-issues").textContent = String(scoped.filter(issue => issue.status !== "done").length) + " not done";
        byId("status-all").textContent = String(scoped.length);
        for (const status of Object.keys(columns)) byId("status-" + status).textContent = String(scoped.filter(issue => issue.status === status).length);
        document.querySelectorAll("[data-issue-status]").forEach(button => {
            button.setAttribute("aria-pressed", String(button.dataset.issueStatus === byId("issue-filter-status").value));
        });
        const matching = filterRepositoryIssues(scoped, activeRepository?.id, {
            query: byId("issue-search").value,
            status: byId("issue-filter-status").value,
            priority: byId("issue-filter-priority").value,
            assignee: byId("issue-filter-assignee").value
        });

        byId("issue-filter-count").textContent = `Showing ${matching.length} of ${scoped.length} issues`;

        fillIssueList(byId("issue-list"), matching, true);

        for (const [status, column] of Object.entries(columns)) {
            const list = byId("board-" + status);

            const items = matching.filter(issue => issue.status === status);
            fillIssueList(list, items, false);
            byId("count-" + status).textContent = String(items.length);

            list.setAttribute("aria-label", column + " issues");
        }
    }

    let pendingIssueNavigation = null;
    function issueDirty() {
        return issueHasUnsavedChanges(Object.fromEntries(fields.map(key => [key, issueForm.elements.namedItem(key).value])), selectedIssue);
    }
    function guardIssueNavigation(action) {
        if (!byId("issue-section").hidden && issueDirty()) {
            pendingIssueNavigation = action;
            byId("leave-review").hidden = false;
            byId("leave-title").focus();
            return;
        }
        action();
    }
    window.forgePreviewNavigate = action => guardIssueNavigation(action);
    byId("stay-issue").onclick = () => { pendingIssueNavigation = null; byId("leave-review").hidden = true; issueForm.elements.namedItem("title").focus(); };
    byId("discard-issue").onclick = () => { const action = pendingIssueNavigation; pendingIssueNavigation = null; byId("leave-review").hidden = true; loadIssue(selectedIssue); if (action) action(); };

    function loadIssue(issue, focus = false) {
        selectedIssue = issue ?? null;
        issueForm.reset();
        clearIssueErrors();
        editState.textContent = issue ? "Saved issue · Revision " + issue.revision : "New issue · Not saved yet.";
        if (issue) for (const key of fields) issueForm.elements.namedItem(key).value = issue[key];
        byId("issue-editor-title").textContent = issue ? `Edit issue #${issue.id}` : "Create issue";
        byId("issue-context").textContent = issue ? `${columns[issue.status]} · Revision ${issue.revision}` : "New issues start in To do.";
        byId("issue-save").textContent = issue ? "Save issue" : "Create issue";
        byId("issue-movement").hidden = !issue;
        byId("issue-reload").hidden = true;
        byId("issue-message").textContent = "";
        byId("issue-target").replaceChildren(...Object.entries(columns)
            .filter(([status]) => status !== issue?.status)
            .map(([status, name]) => new Option(name, status)));
        if (focus) {
            byId("issue-editor").hidden = false;
            issueForm.elements.namedItem("title").focus();
        }
    }

    function applyIssueAction(action) {
        const result = changeIssue(issues, activeRepository, activeScenario, action);
        if (result.error) {
            byId("issue-message").textContent = result.error === "stale"
                ? "This issue changed elsewhere. Review your input, then load the current version before trying again."
                : result.error === "validation"
                    ? "Check the issue fields. If you enter a due date, select a timezone too."
                    : "No change saved. This issue is not available in the active repository.";
            byId("issue-reload").hidden = result.error !== "stale";
            if (result.error === "stale") byId("issue-reload").focus();
            else if (result.error === "validation") showIssueErrors();
            return;
        }
        issues = result.issues;
        renderBoard();
        loadIssue(result.issue);
        byId("issue-message").textContent = action.type === "move"
            ? `Issue #${result.issue.id} moved to ${columns[result.issue.status]}.`
            : `Issue #${result.issue.id} ${action.type === "create" ? "created" : "saved"}.`;
    }

    issueForm.addEventListener("submit", event => {
        event.preventDefault();
        clearIssueErrors();
        if (showIssueErrors()) return;
        const input = Object.fromEntries(fields.map(key => [key, issueForm.elements.namedItem(key).value]));
        applyIssueAction({ type: selectedIssue ? "edit" : "create", id: selectedIssue?.id, revision: selectedIssue?.revision, input });
    });
    byId("new-issue").addEventListener("click", () => guardIssueNavigation(() => loadIssue(null, true)));
    byId("issue-editor-close").addEventListener("click", () => guardIssueNavigation(() => {
        loadIssue(null);
        byId("issue-editor").hidden = true;
        byId("new-issue").focus();
    }));
    byId("issue-move").addEventListener("click", () => {
        if (selectedIssue && fields.some(key => issueForm.elements.namedItem(key).value !== selectedIssue[key])) {
            byId("issue-message").textContent = "Save your edits or reselect the issue before moving it.";
            return;
        }
        applyIssueAction({
            type: "move", id: selectedIssue?.id, revision: selectedIssue?.revision, status: byId("issue-target").value
        });
    });
    byId("issue-concurrent").addEventListener("click", () => {
        const issue = boardIssue();
        if (!issue) return;
        const result = changeIssue(issues, activeRepository, activeScenario, {
            type: "edit", id: issue.id, revision: issue.revision,
            input: { ...issue, priority: issue.priority === "High" ? "Normal" : "High" }
        });
        if (result.error) return;
        issues = result.issues;
        renderBoard();
        byId("issue-message").textContent = "Simulated another editor saving a newer revision.";
        byId("issue-reload").hidden = false;
    });
    byId("issue-reload").addEventListener("click", () => loadIssue(boardIssue(), true));

    function show(screen) {
        document.querySelectorAll("[data-screen]").forEach(panel => {
            panel.hidden = panel.id !== screen;
        });
        byId(screen).querySelector("h1").focus();
    }

    const gitForm = byId("git-review-form");
    for (const [key, credential] of Object.entries(sampleCredentials)) {
        byId("git-credential").add(new Option(credential.label, key));
    }

    function resetGitReview() {
        byId("git-review-result").textContent = "";
        byId("git-next-step").hidden = true;
        byId("git-transfer").hidden = true;
    }

    function renderGitAccess() {
        gitForm.reset();
        resetGitReview();
        const pending = activeRepository?.readiness !== "ready";
        byId("git-fields").disabled = pending;
        byId("git-authority").textContent = pending
            ? "Setup is not ready. Return to the repository list to check status before choosing a sample credential."
            : activeRepository.gitRole === "write"
                ? "Repository grant: read and write. A matching credential and host acceptance are still required."
                : "Repository grant: read only. Viewing files does not authorize a push.";
    }

    gitForm.addEventListener("input", resetGitReview);
    gitForm.addEventListener("submit", event => {
        event.preventDefault();
        resetGitReview();
        const operation = byId("git-operation").value;
        const credential = byId("git-credential").value;
        const admitted = visibleRepositories().some(repository => repository.id === activeRepository?.id);
        const decision = reviewGitAccess(activeRepository, admitted, operation, credential, byId("git-host").value);
        const messages = {
            denied: "Git access is not available for this account.",
            pending: "Git access is unavailable until setup is ready.",
            invalid: "Choose an operation, a sample credential and a host outcome.",
            revoked: "The selected sample credential is revoked. Do not retry with it.",
            "wrong-repository": "This sample credential is scoped to a different repository. Select a credential for this repository.",
            "repository-read-only": "The repository grant is read-only. A read/write credential cannot widen that grant.",
            "credential-read-only": "The selected credential permits reads only. The repository grant does not widen credential scope.",
            unavailable: "The host result is unknown. Do not assume a transfer succeeded; check host status first.",
            allowed: "The simulated host accepted this credential for the chosen operation."
        };
        const status = byId("git-review-result");
        status.textContent = messages[decision] + (decision !== "denied" && Object.hasOwn(sampleCredentials, credential)
            ? " Scope: " + sampleCredentials[credential].scope + "." : "");
        byId("git-next-step").hidden = decision !== "allowed";
        if (decision === "allowed") {
            byId("git-guidance").textContent = operation === "clone"
                ? "A real Git client would use the authorized repository address and a credential scoped to that repository. This preview supplies neither."
                : "Before a real push, verify the destination repository and branch and use your organization's approved credential flow. This preview supplies no connection details.";
        }
        status.focus();
    });
    byId("git-transfer-demo").addEventListener("click", () => {
        if (byId("git-next-step").hidden) return;
        byId("git-transfer").hidden = false;
        byId("git-transfer").focus();
    });

    function returnToCore() {
        guardIssueNavigation(() => {
            const workspace = window.frameElement ? window.parent.resumeFolioPreview : null;
            if (workspace?.returnToCore) { clearToCore(); workspace.returnToCore(); }
            else clearToCore();
        });
    }
    function clearToCore() {
        activeScenario = null;
        renderCreation();
        creationStatus.textContent = "";
        activeRepository = null;
        resetGitReview();
        revisionSelect.replaceChildren();
        fileSelect.replaceChildren();
        byId("repository-file-list").replaceChildren();
        byId("file-count").textContent = "";
        byId("file-search").value = "";
        byId("rendered-file").replaceChildren();
        byId("rendered-file").hidden = true;
        byId("reader-modes").hidden = true;
        byId("preview").hidden = true;
        for (const id of ["revision-current", "history-count", "repo-kind", "repo-access", "repo-revision-count", "repo-open-issues", "repo-issue-count", "status-all", "status-todo", "status-in_progress", "status-done"]) byId(id).textContent = "";
        historyList.replaceChildren();
        requestedPath = "";
        filter.value = "";
        listing.replaceChildren();
        for (const id of ["breadcrumb", "repo-title", "repo-context", "revision-note", "repo-files", "preview"]) {
            byId(id).textContent = "";
        }
        loadIssue(null);
        byId("issue-editor").hidden = true;
        resetIssueFilters();
        byId("issue-filter-count").textContent = "";
        byId("issue-list").replaceChildren();
        for (const status of Object.keys(columns)) byId("board-" + status).replaceChildren();
        selectIssueView("list");
        show("core");
    }

    const repositoryViewButtons = [...document.querySelectorAll("[data-repository-view]")];
    const repositoryViewPanels = [...document.querySelectorAll("[data-repository-panel]")];

    function selectRepositoryView(view, focus = false) {
        const selected = repositoryViewButtons.find(button => button.dataset.repositoryView === view);
        if (!selected || selected.disabled) return;
        repositoryViewButtons.forEach(button => button.setAttribute("aria-pressed", String(button === selected)));
        repositoryViewPanels.forEach(panel => { panel.hidden = panel.dataset.repositoryPanel !== view; });
        if (focus) selected.focus();
    }

    repositoryViewButtons.forEach(button => {
        button.addEventListener("click", () => {
            if (button.getAttribute("aria-pressed") === "true") return;
            guardIssueNavigation(() => {
                if (button.dataset.repositoryView !== "issues") {
                    loadIssue(null);
                    byId("issue-editor").hidden = true;
                }
                selectRepositoryView(button.dataset.repositoryView, true);
            });
        });
    });

    function showRepository(id) {
        const repository = visibleRepositories()
            .find(item => item.id === id);
        if (!repository) return;

        activeRepository = repository;
        renderGitAccess();
        byId("breadcrumb").textContent = repository.name;
        byId("repo-title").textContent = repository.name;
        byId("repo-kind").textContent = repository.readiness === "ready" ? "Granted repository" : "Setup pending";
        byId("repo-access").textContent = repository.readiness !== "ready" ? "Pending" : repository.gitRole === "write" ? "Read and write" : repository.gitRole === "read" ? "Read only" : "No Git grant";
        const revisions = repository.readiness === "ready" ? repository.revisions ?? [] : [];
        revisionSelect.replaceChildren(...revisions.map(revision => new Option(revision.id, revision.id)));
        byId("history-count").textContent = String(revisions.length);
        byId("repo-revision-count").textContent = String(revisions.length);
        byId("revision-controls").hidden = revisions.length === 0;
        byId("history-panel").open = false;
        historyList.replaceChildren(...revisionHistory(repository).map(revision => {
            const row = document.createElement("li");
            const button = document.createElement("button");
            button.type = "button";
            button.dataset.revision = revision.id;
            button.textContent = `${revision.id} · ${revision.note}`;
            button.addEventListener("click", () => {
                revisionSelect.value = revision.id;
                showRevision();
            });
            row.append(button);
            return row;
        }));
        requestedPath = "";
        readerMode = "rendered";
        showRevision();
        repositoryViewButtons.find(button => button.dataset.repositoryView === "issues").disabled =
            repository.readiness !== "ready" || !grants.includes(repository.id);
        selectRepositoryView("files");
        resetIssueFilters();
        selectIssueView("list");
        loadIssue(null);
        byId("issue-editor").hidden = true;
        renderBoard();
        show("repository");
    }

    function showRevision() {
        const revision = readRevision(activeRepository, revisionSelect.value);
        byId("repo-context").textContent = revision
            ? `Read-only file browser · Revision ${revision.id}`
            : activeRepository?.readiness === "pending"
                ? "Creation is pending. Repository content is not available yet."
                : creation && activeRepository?.id === creation.id
                    ? "Ready. No initial revision or files have been added to this fictional repository."
                    : "No revision to display.";
        byId("revision-note").textContent = revision?.note ?? "";
        byId("revision-current").textContent = revision?.note ?? "";
        for (const button of historyList.querySelectorAll("button")) {
            button.setAttribute("aria-pressed", String(button.dataset.revision === revision?.id));
        }
        const files = revision?.files ?? [];
        fileSelect.replaceChildren(new Option("Choose a file", ""), ...files.map(file => new Option(file.path, file.path)));
        if (!requestedPath && files.length) requestedPath = files[0].path;
        fileSelect.value = files.some(file => file.path === requestedPath) ? requestedPath : "";
        byId("file-controls").hidden = !files.length;
        byId("file-search").value = "";
        renderFileRows();
        showFile();
    }

    function renderFileRows() {
        const revision = readRevision(activeRepository, revisionSelect.value);
        const files = filterRevisionFiles(revision, byId("file-search").value);
        const total = revision?.files.length ?? 0;
        byId("file-count").textContent = files.length + " of " + total + " files";
        byId("file-empty").hidden = files.length !== 0 || total === 0;
        byId("repository-file-list").replaceChildren(...files.map(file => {
            const row = document.createElement("li");
            const button = document.createElement("button");
            button.type = "button";
            button.dataset.path = file.path;
            button.textContent = file.path;
            button.setAttribute("aria-pressed", String(file.path === fileSelect.value));
            button.addEventListener("click", () => {
                requestedPath = file.path;
                fileSelect.value = file.path;
                showFile();
            });
            row.append(button);
            return row;
        }));
    }

    byId("file-search").addEventListener("input", renderFileRows);

    function showFile() {
        const revision = readRevision(activeRepository, revisionSelect.value);
        const file = revision?.files.find(item => item.path === fileSelect.value);
        for (const button of byId("repository-file-list").querySelectorAll("button")) {
            button.setAttribute("aria-pressed", String(button.dataset.path === file?.path));
        }
        byId("repo-files").textContent = file
            ? `Path: / ${file.path}`
            : !revision ? "No files or revision to display."
                : !revision.files.length ? "This revision contains no files."
                    : requestedPath ? `Path / ${requestedPath} is not present in revision ${revision.id}. Choose an available file.`
                        : "Choose a file to preview.";
        byId("breadcrumb").textContent = [activeRepository?.name, revision?.id, file?.path].filter(Boolean).join(" / ");
        const preview = byId("preview");
        preview.textContent = file?.text ?? "";
        const markdown = Boolean(file && /\.md$/i.test(file.path));
        const rendered = byId("rendered-file");
        rendered.replaceChildren(...(markdown ? documentBlocks(file.text).map(block => {
            const element = document.createElement(block.tag);
            element.textContent = block.text;
            return element;
        }) : []));
        byId("reader-modes").hidden = !markdown;
        byId("reader-rendered").setAttribute("aria-pressed", String(readerMode === "rendered"));
        byId("reader-source").setAttribute("aria-pressed", String(readerMode === "source"));
        rendered.hidden = !markdown || readerMode !== "rendered";
        preview.hidden = !file || (markdown && readerMode === "rendered");
    }

    byId("reader-rendered").addEventListener("click", () => { readerMode = "rendered"; showFile(); });
    byId("reader-source").addEventListener("click", () => { readerMode = "source"; showFile(); });

    function renderRepositories() {
        const visible = visibleRepositories(filter.value);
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
            button.dataset.repository = repository.id;
            button.addEventListener("click", () => showRepository(repository.id));
            const state = document.createElement("span");
            state.className = "repo-state";
            state.textContent = repository.readiness === "ready" ? "Ready" : "Pending setup";
            row.append(button, state);
            return row;
        }));
    }

    byId("open-forge").addEventListener("click", () => {
        activeScenario = outcome.value;
        if (activeScenario === "allowed" || activeScenario === "no-grants") {
            renderCreation();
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
    byId("withdraw-access").onclick = () => {
        pendingIssueNavigation = null; byId("leave-review").hidden = true;
        clearToCore(); activeScenario = "denied";
        byId("gate-message").textContent = "Sample repository access was withdrawn. Unsaved editor input and displayed file content were cleared. Return to Core to review current access.";
        show("gate");
    };
    byId("back-repos").addEventListener("click", () => guardIssueNavigation(() => { show("workspace"); const opener = Array.from(listing.querySelectorAll("button")).find(button => button.dataset.repository === activeRepository?.id); opener?.focus(); }));
    document.querySelectorAll("[data-core]").forEach(button => button.addEventListener("click", returnToCore));
    filter.addEventListener("input", renderRepositories);
    revisionSelect.addEventListener("change", showRevision);
    fileSelect.addEventListener("change", () => {
        requestedPath = fileSelect.value;
        showFile();
    });

    byId("theme").addEventListener("click", event => {
        const dark = document.documentElement.dataset.theme !== "dark";
        document.documentElement.dataset.theme = dark ? "dark" : "light";
        event.currentTarget.textContent = dark ? "Light mode" : "Dark mode";
        event.currentTarget.setAttribute("aria-pressed", String(dark));
        (window.frameElement ? window.parent.resumeFolioPreview : null)?.themeChanged?.(dark ? 'dark' : 'light');
    });
}
