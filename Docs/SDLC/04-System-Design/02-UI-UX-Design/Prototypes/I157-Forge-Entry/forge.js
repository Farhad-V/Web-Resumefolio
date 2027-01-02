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

function revisionHistoryPage(repository, page = 1) {
    const history = repository?.readiness === "ready" ? repository.revisions ?? [] : [];
    const pageSize = 25;
    const pages = Math.max(1, Math.ceil(history.length / pageSize));
    const current = Math.min(pages, Math.max(1, Number.isInteger(page) ? page : 1));
    const start = (current - 1) * pageSize;
    return { items: history.slice(start, start + pageSize).map(({id, note}) => ({id, note})), total: history.length, pages, page: current, start };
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

if (typeof module !== "undefined" && module.exports) {
    module.exports = { issueFieldErrors, issueHasUnsavedChanges, revisionHistory, revisionHistoryPage, discoverRepositories, readRevision, changeIssue, creationStep, previewRepository, reviewGitAccess };
}

if (typeof document !== "undefined") {
    const byId = id => document.getElementById(id);
    const outcome = byId("scenario");
    const filter = byId("filter");
    const listing = byId("repositories");
    let activeScenario = null;
    let activeRepository = null;
    let selectedRevision = "";
    let historyPage = 1;
    const fileSelect = byId("repository-file");
    const historyList = byId("revision-history");
    let requestedPath = "";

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
        byId("workspace-new").hidden = activeScenario !== "allowed" || Boolean(creation);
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

    byId("workspace-new").addEventListener("click", () => { byId("repository-creation").scrollIntoView({ block: "nearest" }); byId("creation-name").focus(); });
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

    let draggedIssue = null;
    function clearBoardDrag() {
        draggedIssue = null;
        document.querySelectorAll(".board [data-drop-target], .board [data-dragging]").forEach(node => {
            delete node.dataset.dropTarget;
            delete node.dataset.dragging;
        });
    }

    for (const status of Object.keys(columns)) {
        const lane = byId("board-" + status).parentElement;
        lane.addEventListener("dragover", event => {
            if (!draggedIssue || issueDirty() || draggedIssue.repositoryId !== activeRepository?.id || draggedIssue.status === status) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = "move";
            lane.dataset.dropTarget = "true";
        });
        lane.addEventListener("dragleave", event => {
            if (!(event.relatedTarget instanceof Node) || !lane.contains(event.relatedTarget)) delete lane.dataset.dropTarget;
        });
        lane.addEventListener("drop", event => {
            if (!draggedIssue) return;
            event.preventDefault();
            const issue = draggedIssue;
            clearBoardDrag();
            if (issueDirty() || issue.repositoryId !== activeRepository?.id || issue.status === status) return;
            applyIssueAction({ type: "move", id: issue.id, revision: issue.revision, status });
        });
    }

    function renderBoard() {
        clearBoardDrag();
        const repositoryIssues = issues.filter(issue => issue.repositoryId === activeRepository?.id);
        const issueRows = repositoryIssues.map(issue => {
            const row = document.createElement("li"), button = document.createElement("button"), meta = document.createElement("span");
            button.type = "button"; button.textContent = "#" + issue.id + " " + issue.title;
            button.onclick = () => guardIssueNavigation(() => openIssueDetail(issue));
            meta.className = "muted"; meta.textContent = columns[issue.status] + " · " + issue.priority + " · " + (issue.assignee || "Unassigned");
            row.append(button, meta); return row;
        });
        if (!issueRows.length) { const empty = document.createElement("li"); empty.className = "empty-content"; empty.textContent = "No issues yet."; issueRows.push(empty); }
        byId("issue-list").replaceChildren(...issueRows);
        for (const [status, column] of Object.entries(columns)) {
            const list = byId("board-" + status);
            const items = issues.filter(issue => issue.repositoryId === activeRepository?.id && issue.status === status);
            const rows = items.map(issue => {
                const row = document.createElement("li");
                const button = document.createElement("button");
                button.type = "button";
                button.textContent = `#${issue.id} ${issue.title}`;
                button.addEventListener("click", () => guardIssueNavigation(() => openIssueDetail(issue)));
                const handle = document.createElement("span");
                handle.className = "board-drag-handle";
                handle.textContent = "⠿";
                handle.title = "Drag to change status";
                handle.setAttribute("aria-hidden", "true");
                handle.draggable = true;
                handle.addEventListener("dragstart", event => {
                    if (issueDirty()) {
                        event.preventDefault();
                        byId("issue-message").textContent = "Save your edits before moving an issue.";
                        return;
                    }
                    draggedIssue = issue;
                    row.dataset.dragging = "true";
                    event.dataTransfer.effectAllowed = "move";
                    event.dataTransfer.setData("text/plain", String(issue.id));
                });
                handle.addEventListener("dragend", clearBoardDrag);
                row.append(handle, button, document.createTextNode(` · ${issue.priority} · ${issue.assignee || "Unassigned"}${issue.due ? " · " + issue.due + " (" + issue.zone + ")" : ""}`));
                return row;
            });
            if (!rows.length) {
                const empty = document.createElement("li");
                empty.textContent = "No issues";
                rows.push(empty);
            }
            list.replaceChildren(...rows);
            list.setAttribute("aria-label", column + " issues");
        }
    }

    let pendingIssueNavigation = null;
    let issueScreen = "list";
    let issueOrigin = "issues";

    function setIssueScreen(screen) {
        issueScreen = screen;

        byId("issue-list-toolbar").hidden = screen !== "list";
        byId("issue-list-view").hidden =
            screen !== "list" || issueOrigin !== "issues";
        byId("board-view").hidden =
            screen !== "list" || issueOrigin !== "projects";

        byId("issue-detail-page").hidden = screen !== "detail";
        byId("issue-compose-page").hidden = screen !== "compose";

        const backLabel = issueOrigin === "projects"
            ? "Back to project board"
            : "Back to issues";

        byId("issue-detail-back").textContent = backLabel;
        byId("issue-compose-back").textContent = backLabel;
    }

    function returnToIssueList() {
        loadIssue(null);
        setIssueScreen("list");
        byId("new-issue").focus();
    }

    function openIssueDetail(issue) {
        if (!issue || issue.repositoryId !== activeRepository?.id) return;

        loadIssue(issue);

        byId("issue-detail-title").textContent =
            issue.title + " #" + issue.id;

        byId("issue-detail-status").textContent =
            columns[issue.status];

        byId("issue-detail-body").textContent =
            issue.body || "No description provided.";

        byId("issue-detail-priority").textContent =
            issue.priority;

        byId("issue-detail-assignee").textContent =
            issue.assignee || "Unassigned";

        byId("issue-detail-due").textContent =
            issue.due ? issue.due + " (" + issue.zone + ")" : "Not scheduled";

        byId("issue-detail-revision").textContent =
            String(issue.revision);

        byId("issue-detail-edit").hidden =
            activeScenario !== "allowed" ||
            !grants.includes(activeRepository.id);

        setIssueScreen("detail");
        byId("issue-detail-title").focus();
    }

    byId("issue-detail-back").addEventListener(
        "click", returnToIssueList
    );

    byId("issue-compose-back").addEventListener(
        "click", () => guardIssueNavigation(returnToIssueList)
    );

    byId("issue-detail-edit").addEventListener("click", () => {
        if (selectedIssue) loadIssue(selectedIssue, true);
    });
    function issueDirty() {
        if (issueScreen !== "compose") return false;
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
            setIssueScreen("compose");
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
        if (issueScreen === "list") {
            loadIssue(result.issue);
        } else {
            openIssueDetail(result.issue);
        }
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
        byId("global-repos").hidden = !["workspace", "repository"].includes(screen);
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
        collaboration = null;
        for (const id of ["branches-list", "pull-list", "release-list"]) byId(id).replaceChildren();
        for (const id of ["branch-form", "commit-form", "pull-form", "release-form"]) byId(id).reset();
        byId("collaboration-status").textContent = "";
        for (const id of ["branch-base", "commit-branch", "pull-source", "pull-target", "release-branch"]) byId(id).replaceChildren();
        resetGitReview();
        selectedRevision = "";
        historyPage = 1;
        byId("repository-revision").textContent = "";
        byId("history-link").textContent = "Commits";
        byId("commit-range").textContent = "";
        byId("commit-page").textContent = "";
        fileSelect.replaceChildren();
        historyList.replaceChildren();
        byId("file-list").replaceChildren();
        byId("issue-list").replaceChildren();
        for (const id of ["repo-role", "repo-description", "about-role", "about-branches", "about-revisions", "about-releases", "latest-release"]) byId(id).textContent = "";
        requestedPath = "";
        filter.value = "";
        listing.replaceChildren();
        for (const id of ["breadcrumb", "repo-title", "repo-context", "revision-note", "repo-files", "preview"]) {
            byId(id).textContent = "";
        }
        loadIssue(null);
        for (const status of Object.keys(columns)) byId("board-" + status).replaceChildren();
        show("core");
    }

    const collaborationByRepository = new Map();
    let collaboration = null;

    function showPanel(panel) {
        if (panel === "issues" || panel === "projects") {
            issueOrigin = panel;
            loadIssue(null);
            setIssueScreen("list");
        }
        const mapped = panel === "projects" ? "issues" : panel;
        for (const [name, id] of Object.entries({ code: "code-panel", commits: "commits-panel", collaboration: "collaboration-panel", pulls: "pull-panel", releases: "release-panel", issues: "issue-section", access: "access-panel" })) {
            byId(id).hidden = name !== mapped;
        }
        if (panel === "commits") {
            renderHistory();
            byId("breadcrumb").textContent = activeRepository.name + " / Commits";
        } else if (panel === "code") showFile();
        byId("issue-list-view").hidden = panel !== "issues";
        byId("board-view").hidden = panel !== "projects";
        byId("issue-page-heading").textContent = panel === "projects" ? "Project board" : "Issues";
        byId("collaboration-status").hidden = !["collaboration", "pulls", "releases"].includes(panel);
        for (const button of byId("repo-tabs").querySelectorAll("button")) button.setAttribute("aria-pressed", String(button.dataset.panel === panel));
    }
    function navigatePanel(panel) {
        if (activeRepository?.readiness !== "ready" && panel !== "access") return;
        guardIssueNavigation(() => {
            showPanel(panel);
            if (panel === "commits") byId("commits-heading").focus();
        });
    }
    byId("repo-tabs").addEventListener("click", event => {
        const panel = event.target.closest("button")?.dataset.panel;
        if (panel) navigatePanel(panel);
    });
    document.querySelectorAll("[data-go]").forEach(button => button.addEventListener("click", () => navigatePanel(button.dataset.go)));
    byId("global-repos").addEventListener("click", () => guardIssueNavigation(() => show("workspace")));

    function updateSelect(id, items) {
        const select = byId(id), previous = select.value;
        select.replaceChildren(...items.map(item => new Option(item, item)));
        if (items.includes(previous)) select.value = previous;
    }
    function renderCollaboration() {
        const writable = activeRepository.gitRole === "write" && activeRepository.readiness === "ready";
        document.querySelectorAll("[data-write]").forEach(panel => panel.hidden = !writable);
        const role = activeRepository.gitRole === "write" ? "Read and write" : activeRepository.gitRole === "read" ? "Read only" : "Not assigned";
        byId("repo-role").textContent = role;
        byId("about-role").textContent = role;
        byId("repo-description").textContent = activeRepository.name + " · " + (activeRepository.readiness === "ready" ? "Ready repository" : "Setup pending");
        byId("about-branches").textContent = activeRepository.readiness === "ready" ? collaboration.branches.length : "—";
        byId("about-revisions").textContent = activeRepository.readiness === "ready" ? collaboration.revisions.length : "—";
        byId("about-releases").textContent = collaboration.releases.length;
        byId("latest-release").textContent = collaboration.releases.at(-1)?.title ?? "No releases published.";
        const names = collaboration.branches.map(branch => branch.name);
        for (const id of ["branch-base", "pull-target", "release-branch"]) updateSelect(id, names);
        for (const id of ["commit-branch", "pull-source"]) updateSelect(id, names.filter(name => name !== "main"));
        byId("branches-list").replaceChildren(...collaboration.branches.map(branch => {
            const row = document.createElement("li");
            if (branch.head) {
                const button = document.createElement("button"); button.type = "button"; button.textContent = branch.name;
                button.onclick = () => { selectedRevision = branch.head; requestedPath = ""; showRevision(); showPanel("code"); };
                row.append(button, document.createTextNode(" · " + branch.head));
            } else row.textContent = branch.name + " · No commits";
            return row;
        }));
        const requests = collaboration.requests.map(pr => {
            const card = document.createElement("article"); card.className = "pull-card";
            const heading = document.createElement("h3"); heading.textContent = "#" + pr.id + " " + pr.title;
            const status = document.createElement("p"); status.textContent = pr.source + " → " + pr.target + " · " + pr.state + " · Review: " + pr.review;
            card.append(heading, status);
            if (pr.state === "open") {
                const changes = document.createElement("details"); const summary = document.createElement("summary"); summary.textContent = "Compare files"; changes.append(summary);
                for (const entry of ForgeCollaboration.compare(collaboration, pr.source, pr.target)) {
                    const path = document.createElement("h4"); path.textContent = entry.path;
                    const diff = document.createElement("pre"); diff.textContent = "Before:\n" + (entry.before ?? "(new file)") + "\n\nAfter:\n" + (entry.after ?? "(deleted file)");
                    changes.append(path, diff);
                }
                card.append(changes);
                if (writable) {
                    const actions = document.createElement("div"); actions.className = "actions";
                    for (const [label, action] of [["Simulate approval", { type: "review", review: "approved" }], ["Request changes", { type: "review", review: "changes requested" }], ["Merge", { type: "merge" }], ["Close", { type: "close" }]]) {
                        const button = document.createElement("button"); button.textContent = label; button.type = "button"; button.onclick = () => applyCollaboration({ ...action, id: pr.id }); actions.append(button);
                    }
                    card.append(actions);
                }
            }
            return card;
        });
        if (!requests.length) { const empty = document.createElement("p"); empty.textContent = "No pull requests."; requests.push(empty); }
        byId("pull-list").replaceChildren(...requests);
        const releaseRows = collaboration.releases.map(release => {
            const row = document.createElement("li"); row.textContent = release.tag + " · " + release.title + " · " + release.revision; return row;
        });
        if (!releaseRows.length) { const empty = document.createElement("li"); empty.className = "empty-content"; empty.textContent = "No releases published."; releaseRows.push(empty); }
        byId("release-list").replaceChildren(...releaseRows);
    }
    function applyCollaboration(action) {
        const admitted = visibleRepositories().some(repository => repository.id === activeRepository?.id);
        const result = ForgeCollaboration.change(collaboration, activeRepository, admitted, action);
        byId("collaboration-status").textContent = result.error ?? "Demo change saved.";
        if (result.error) return;
        collaboration = result.state;
        collaborationByRepository.set(activeRepository.id, collaboration);
        activeRepository = { ...activeRepository, revisions: collaboration.revisions };
        refreshRevisions();
        renderCollaboration();
    }
    for (const [id, action] of Object.entries({
        "branch-form": () => ({ type: "branch", name: byId("branch-name").value, from: byId("branch-base").value }),
        "commit-form": () => ({ type: "commit", branch: byId("commit-branch").value, path: byId("commit-path").value, text: byId("commit-text").value, message: byId("commit-message").value }),
        "pull-form": () => ({ type: "request", source: byId("pull-source").value, target: byId("pull-target").value, title: byId("pull-title").value }),
        "release-form": () => ({ type: "release", branch: byId("release-branch").value, tag: byId("release-tag").value, title: byId("release-title").value })
    })) byId(id).addEventListener("submit", event => { event.preventDefault(); applyCollaboration(action()); });

    function showRepository(id) {
        const repository = visibleRepositories()
            .find(item => item.id === id);
        if (!repository) return;

        collaboration = collaborationByRepository.get(id) ?? ForgeCollaboration.initialize(repository);
        activeRepository = { ...repository, revisions: collaboration.revisions };
        byId("collaboration-status").textContent = "";
        for (const id of ["branch-form", "commit-form", "pull-form", "release-form"]) byId(id).reset();
        renderCollaboration();
        renderGitAccess();
        byId("breadcrumb").textContent = repository.name;
        byId("repo-title").textContent = repository.name;
        historyPage = 1;
        refreshRevisions();
        const ready = repository.readiness === "ready";
        byId("repo-tabs").hidden = !ready;
        for (const tab of ["issues","projects"]) byId("repo-tabs").querySelector('[data-panel="' + tab + '"]').hidden = !grants.includes(repository.id);
        document.querySelectorAll(".code-toolbar [data-go], .repo-sidebar [data-go]").forEach(button => button.hidden = !ready && button.dataset.go !== "access");
        loadIssue(null);
        renderBoard();
        showPanel("code");
        if (!ready) byId("access-panel").hidden = false;
        show("repository");
    }

    function refreshRevisions() {
        const repository = activeRepository;
        const revisions = repository.readiness === "ready" ? repository.revisions ?? [] : [];
        const mainHead = collaboration?.branches.find(branch => branch.name === "main")?.head;
        selectedRevision = mainHead ?? revisions[0]?.id ?? "";
        byId("revision-controls").hidden = revisions.length === 0;
        byId("history-link").hidden = repository.readiness !== "ready";
        byId("history-link").textContent = revisions.length + (revisions.length === 1 ? " commit" : " commits");
        renderHistory();
        requestedPath = "";
        showRevision();
    }

    function renderHistory() {
        const result = revisionHistoryPage(activeRepository, historyPage);
        historyPage = result.page;
        byId("commit-range").textContent = result.total
            ? `Showing ${result.start + 1}–${result.start + result.items.length} of ${result.total} commits`
            : "No commits yet.";
        historyList.replaceChildren(...result.items.map(revision => {
            const row = document.createElement("li");
            const detail = document.createElement("div");
            const message = document.createElement("strong");
            message.textContent = revision.note;
            const hash = document.createElement("code");
            hash.textContent = revision.id;
            detail.append(message, hash);
            const button = document.createElement("button");
            button.type = "button";
            button.dataset.revision = revision.id;
            button.textContent = "Browse files";
            button.setAttribute("aria-label", `Browse files at ${revision.id}: ${revision.note}`);
            button.setAttribute("aria-current", revision.id === selectedRevision ? "true" : "false");
            button.addEventListener("click", () => {
                selectedRevision = revision.id;
                showRevision();
                showPanel("code");
                byId("history-link").focus();
            });
            row.append(detail, button);
            return row;
        }));
        historyList.hidden = !result.total;
        byId("commit-pagination").hidden = result.pages <= 1;
        byId("commit-page").textContent = `Page ${result.page} of ${result.pages}`;
        byId("commits-newer").disabled = result.page <= 1;
        byId("commits-older").disabled = result.page >= result.pages;
    }
    byId("commits-newer").onclick = () => { historyPage--; renderHistory(); if (byId("commits-newer").disabled) byId("commits-older").focus(); };
    byId("commits-older").onclick = () => { historyPage++; renderHistory(); if (byId("commits-older").disabled) byId("commits-newer").focus(); };

    function showRevision() {
        const revision = readRevision(activeRepository, selectedRevision);
        byId("repo-context").textContent = revision
            ? `Read-only file browser · Revision ${revision.id}`
            : activeRepository?.readiness === "pending"
                ? "Creation is pending. Repository content is not available yet."
                : creation && activeRepository?.id === creation.id
                    ? "Ready. No initial revision or files have been added to this fictional repository."
                    : "No revision to display.";
        byId("revision-note").textContent = revision?.note ?? "Repository content";
        byId("repository-revision").textContent = revision?.id ?? "";
        const files = revision?.files ?? [];
        fileSelect.replaceChildren(new Option("Choose a file", ""), ...files.map(file => new Option(file.path, file.path)));
        if (!requestedPath && files.length) requestedPath = files[0].path;
        fileSelect.value = files.some(file => file.path === requestedPath) ? requestedPath : "";
        byId("file-controls").hidden = !files.length;
        const rows = files.map(file => {
            const row = document.createElement("li"); const button = document.createElement("button");
            const icon = document.createElement("span"); icon.className = "nav-icon file-icon"; icon.setAttribute("aria-hidden", "true");
            const name = document.createElement("span"); name.textContent = file.path;
            const size = document.createElement("span"); size.className = "muted"; size.textContent = new TextEncoder().encode(file.text).length + " B";
            button.type = "button"; button.dataset.file = file.path; button.append(icon, name);
            button.onclick = () => { requestedPath = file.path; fileSelect.value = file.path; showFile(); };
            row.append(button, size); return row;
        });
        if (!rows.length) { const empty = document.createElement("li"); empty.className = "empty-content"; empty.textContent = "No files in this revision."; rows.push(empty); }
        byId("file-list").replaceChildren(...rows);
        showFile();
    }

    function showFile() {
        const revision = readRevision(activeRepository, selectedRevision);
        const file = revision?.files.find(item => item.path === fileSelect.value);
        byId("repo-files").textContent = file
            ? `Path: / ${file.path}`
            : !revision ? "No files or revision to display."
                : !revision.files.length ? "This revision contains no files."
                    : requestedPath ? `Path ${requestedPath} is not present in revision ${revision.id}. Choose an available file.`
                        : "Choose a file to preview.";
        byId("breadcrumb").textContent = [activeRepository?.name, revision?.id, file?.path].filter(Boolean).join(" / ");
        byId("file-empty").hidden = Boolean(file);
        byId("file-list").querySelectorAll("button").forEach(button => button.setAttribute("aria-pressed", String(button.dataset.file === file?.path)));
        const preview = byId("preview");
        preview.textContent = file?.text ?? "";
        preview.hidden = !file;
    }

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
            const icon = document.createElement("span"); icon.className = "repo-symbol"; icon.setAttribute("aria-hidden", "true");
            const meta = document.createElement("div"); meta.className = "repository-meta";
            const role = document.createElement("span"); role.className = "role-label"; role.textContent = repository.gitRole === "write" ? "Read and write" : repository.gitRole === "read" ? "Read only" : "Private";
            const state = document.createElement("span"); state.className = "repo-state " + repository.readiness; state.textContent = repository.readiness === "ready" ? "Ready" : "Pending";
            meta.append(role, state); row.append(icon, button, meta);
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

    // Public demonstrations open directly into a fictional repository.
    // The explicit admission review is a separate, connected fictional path.
    const accessTest = window.location.hash === "#access-test";
    if (accessTest) {
        window.addEventListener("workspace-preview-shown", () => {
            // Return to the receiving entry on each new review, not a stale
            // previous admission. The separate direct-demo frame is untouched.
            pendingIssueNavigation = null;
            byId("leave-review").hidden = true;
            clearToCore();
            outcome.value = "allowed";
        });
    }

    document.documentElement.dataset.entryMode =
        accessTest ? "access-test" : "demo";

    document.documentElement.dataset.theme = "light";
    byId("theme").textContent = "Dark mode";
    byId("theme").setAttribute("aria-pressed", "false");

    if (!accessTest) {
        outcome.value = "allowed";
        byId("open-forge").click();
        showRepository("sample-notes");
    }
}
