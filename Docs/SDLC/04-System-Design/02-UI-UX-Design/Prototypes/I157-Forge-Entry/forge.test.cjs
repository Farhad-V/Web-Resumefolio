const test = require("node:test");
const assert = require("node:assert/strict");
const { discoverRepositories } = require("./forge.js");

const repos = [
    { id: "shared", name: "Sample guide", readiness: "ready" },
    { id: "pending", name: "Sample pending", readiness: "pending" },
    { id: "other", name: "Sample restricted", readiness: "ready" }
];
const grants = ["shared", "pending"];

test("denied, unavailable and unknown outcomes never display a repository", () => {
    for (const outcome of ["denied", "unavailable", "unknown"]) {
        assert.deepEqual(discoverRepositories(outcome, repos, grants), []);
    }
});

test("entitlement without grants is distinct from repository discovery", () => {
    assert.deepEqual(discoverRepositories("no-grants", repos, grants), []);
    assert.deepEqual(discoverRepositories("allowed", repos, []), []);
});

test("search filters the granted list and does not expose a status as ready", () => {
    assert.deepEqual(discoverRepositories("allowed", repos, grants), repos.slice(0, 2));
    assert.deepEqual(discoverRepositories("allowed", repos, grants, " Pending "), [repos[1]]);
    assert.deepEqual(discoverRepositories("allowed", repos, grants, "restricted"), []);
});

test("ready revisions are exact; unknown and pending revisions do not expose files", () => {
    const { readRevision } = require("./forge.js");
    const earlier = { id: "r1", files: [{ path: "README.md", text: "Earlier copy" }] };
    const later = { id: "r2", files: [{ path: "README.md", text: "Later copy" }] };
    const repo = { readiness: "ready", revisions: [later, earlier] };
    assert.deepEqual(readRevision(repo, "r1"), earlier);
    assert.deepEqual(readRevision(repo, "r2"), later);
    assert.equal(readRevision(repo, "missing"), null);
    assert.equal(readRevision({ ...repo, readiness: "pending" }, "r2"), null);
});

test("issues are repository-scoped and board moves preserve identity and metadata", () => {
    const { changeIssue } = require("./forge.js");
    const repo = { id: "sample-notes", readiness: "ready" };
    const input = { title: "Refine portfolio introduction", body: "Clarify the first paragraph.", assignee: "Alex Morgan", priority: "High", due: "2027-01-03", zone: "Europe/Berlin" };
    const created = changeIssue([], repo, "allowed", { type: "create", input });
    assert.equal(created.issue.id, 1);
    assert.equal(created.issue.status, "todo");
    const action = { type: "move", id: 1, revision: 1, status: "done" };
    assert.equal(changeIssue(created.issues, { ...repo, id: "sample-empty" }, "allowed", action).error, "missing");
    assert.equal(changeIssue(created.issues, repo, "no-grants", action).error, "denied");
    assert.equal(changeIssue(created.issues, { ...repo, readiness: "pending" }, "allowed", action).error, "denied");
    const moved = changeIssue(created.issues, repo, "allowed", action);
    assert.deepEqual(moved.issue, { ...created.issue, status: "done", revision: 2 });
    assert.equal(created.issue.status, "todo");
    assert.equal(moved.issues.length, 1);
    assert.equal(changeIssue(moved.issues, repo, "allowed", action).error, "stale");
    const edited = changeIssue(moved.issues, repo, "allowed", { type: "edit", id: 1, revision: 2, input: { ...input, title: "  Updated introduction  " } });
    assert.equal(edited.issue.title, "Updated introduction");
    assert.equal(edited.issue.status, "done");
    assert.equal(edited.issue.revision, 3);
    const second = changeIssue(edited.issues, { ...repo, id: "sample-empty" }, "allowed", { type: "create", input });
    assert.equal(second.issue.id, 1);
    assert.equal(second.issues.length, 2);
});

test("incomplete due pairs, invalid dates and unavailable assignees are rejected", () => {
    const { changeIssue } = require("./forge.js");
    const repo = { id: "sample-notes", readiness: "ready" };
    const input = { title: "Check report", body: "", priority: "Normal", assignee: "", due: "", zone: "" };
    for (const patch of [{ title: "  " }, { due: "2027-01-03" }, { zone: "Europe/Berlin" }, { due: "2027-02-29", zone: "Europe/Berlin" }, { assignee: "Not eligible" }, { priority: "Critical" }]) {
        assert.equal(changeIssue([], repo, "allowed", { type: "create", input: { ...input, ...patch } }).error, "validation");
    }
    assert.equal(changeIssue([], repo, "allowed", { type: "create", input: { ...input, due: "2028-02-29", zone: "UTC" } }).issue.due, "2028-02-29");
});
