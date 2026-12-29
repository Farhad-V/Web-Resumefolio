const test = require("node:test");
const assert = require("node:assert/strict");
const { discoverRepositories, filterRepositoryIssues } = require("./forge.js");

test("issue filters combine within one repository without changing records", () => {
    const issues = [
        {repositoryId:"a",id:1,title:"Review docs",body:"German text",status:"todo",priority:"Normal",assignee:"Alex Morgan"},
        {repositoryId:"a",id:2,title:"Review code",body:"Notes",status:"in_progress",priority:"High",assignee:""},
        {repositoryId:"b",id:2,title:"Review code",body:"Notes",status:"in_progress",priority:"High",assignee:""}
    ];

    const snapshot = JSON.stringify(issues);

    assert.deepEqual(filterRepositoryIssues(issues,"a"),issues.slice(0,2));
    assert.deepEqual(filterRepositoryIssues(issues,"a",{query:"  GERMAN  "}),[issues[0]]);
    assert.deepEqual(filterRepositoryIssues(issues,"a",{query:"#2",status:"in_progress",priority:"High",assignee:"unassigned"}),[issues[1]]);
    assert.deepEqual(filterRepositoryIssues(issues,"a",{query:"review",assignee:"Alex Morgan"}),[issues[0]]);
    assert.deepEqual(filterRepositoryIssues(issues,"a",{query:"code",status:"done"}),[]);
    assert.deepEqual(filterRepositoryIssues(issues,null),[]);
    assert.equal(JSON.stringify(issues),snapshot);
});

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

test("creation keeps a single request through uncertainty, status, and safe retry", () => {
    const { creationStep, previewRepository } = require("./forge.js");
    const start = { type: "start", name: "Design portfolio", outcome: "lost-before" };
    const uncertain = creationStep(null, "allowed", start).request;
    assert.equal(uncertain.state, "unknown");
    assert.equal(previewRepository(uncertain), null);
    assert.equal(creationStep(uncertain, "allowed", { type: "retry" }).error, "invalid-transition");
    assert.equal(creationStep(uncertain, "allowed", start).error, "invalid-transition");
    const retryable = creationStep(uncertain, "allowed", { type: "check" }).request;
    assert.equal(retryable.state, "not-accepted");
    const pending = creationStep(retryable, "allowed", { type: "retry" }).request;
    assert.equal(pending.id, uncertain.id);
    assert.equal(previewRepository(pending).readiness, "pending");
    assert.equal(previewRepository(pending).revisions, undefined);
    const ready = creationStep(pending, "allowed", { type: "check" }).request;
    assert.equal(ready.id, pending.id);
    assert.equal(previewRepository(ready).readiness, "ready");
    assert.equal(previewRepository(ready).revisions.length, 0);
    assert.equal(creationStep(ready, "allowed", { type: "retry" }).error, "invalid-transition");
});

test("lost acceptance reconciles without retry; creation validates and stays scoped", () => {
    const { creationStep, previewRepository } = require("./forge.js");
    const start = { type: "start", name: "  Demo repo  ", outcome: "lost-after" };
    for (const scope of ["no-grants", "denied", "unavailable", null]) {
        assert.equal(creationStep(null, scope, start).error, "denied");
    }
    for (const name of ["   ", "a".repeat(81), "sample NOTES"]) {
        assert.equal(creationStep(null, "allowed", { ...start, name }).error, "validation");
    }
    const uncertain = creationStep(null, "allowed", start).request;
    const pending = creationStep(uncertain, "allowed", { type: "check" }).request;
    assert.equal(previewRepository(pending).name, "Demo repo");
    assert.equal(creationStep(pending, "denied", { type: "check" }).error, "denied");
    assert.equal(creationStep(null, "allowed", { ...start, outcome: "accepted" }).request.state, "pending");
});

test("Git authority must independently pass admission, repository, credential and host checks", () => {
    const { reviewGitAccess } = require("./forge.js");
    const repo = { readiness: "ready", gitRole: "write" };
    assert.equal(reviewGitAccess(repo, false, "clone", "read", "accepted"), "denied");
    assert.equal(reviewGitAccess({ ...repo, readiness: "pending" }, true, "clone", "read", "accepted"), "pending");
    assert.equal(reviewGitAccess({ ...repo, gitRole: "read" }, true, "push", "write", "accepted"), "repository-read-only");
    assert.equal(reviewGitAccess(repo, true, "push", "read", "accepted"), "credential-read-only");
    assert.equal(reviewGitAccess(repo, true, "clone", "other", "accepted"), "wrong-repository");
    assert.equal(reviewGitAccess(repo, true, "clone", "revoked", "accepted"), "revoked");
    assert.equal(reviewGitAccess(repo, true, "clone", "read", "unavailable"), "unavailable");
    assert.equal(reviewGitAccess(repo, true, "clone", "read", "accepted"), "allowed");
    assert.equal(reviewGitAccess(repo, true, "push", "write", "accepted"), "allowed");
    assert.equal(reviewGitAccess(repo, true, "push", "toString", "accepted"), "invalid");
});


test("unsaved issue detection distinguishes pristine new forms, edits and restored fields", () => {
    const { issueHasUnsavedChanges } = require("./forge.js");
    const empty = {title:"",body:"",assignee:"",priority:"Normal",due:"",zone:""};
    assert.equal(issueHasUnsavedChanges(empty,null),false);
    assert.equal(issueHasUnsavedChanges({...empty,title:"Unsaved"},null),true);
    const saved = {...empty,title:"Existing",priority:"High"};
    assert.equal(issueHasUnsavedChanges({...saved},saved),false);
    for (const key of Object.keys(empty)) assert.equal(issueHasUnsavedChanges({...saved,[key]:saved[key]+"changed"},saved),true);
});

test("history exposes exact ready revision context without mutable file content", () => {
    const { revisionHistory } = require("./forge.js");
    const repo={readiness:"ready",revisions:[{id:"r2",note:"Latest",files:[{path:"private.txt"}]},{id:"r1",note:"Earlier",files:[]}]};
    const history=revisionHistory(repo);
    assert.deepEqual(history,[{id:"r2",note:"Latest"},{id:"r1",note:"Earlier"}]);
    history[0].note="Changed";
    assert.equal(repo.revisions[0].note,"Latest");
    assert.deepEqual(revisionHistory({...repo,readiness:"pending"}),[]);
    assert.deepEqual(revisionHistory(null),[]);
});


test("inline issue validation links missing title and incomplete due context to their fields", () => {
    const { issueFieldErrors } = require("./forge.js");
    const valid={title:"Review",body:"",due:"",zone:""};
    assert.deepEqual(issueFieldErrors(valid),{});
    assert.ok(issueFieldErrors({...valid,title:"  "}).title);
    assert.ok(issueFieldErrors({...valid,body:"x".repeat(2001)}).body);
    assert.ok(issueFieldErrors({...valid,due:"2026-02-30",zone:"UTC"}).due);
    assert.ok(issueFieldErrors({...valid,due:"2026-12-18"}).zone);
    assert.deepEqual(issueFieldErrors({...valid,due:"2026-12-18",zone:"Europe/Berlin"}),{});
});


test("file search is case-insensitive, revision-scoped and does not change content", () => {
    const {filterRevisionFiles} = require("./forge.js");
    const revision = {files:[{path:"README.md",text:"A"},{path:"docs/review.md",text:"B"}]};
    const snapshot = JSON.stringify(revision);
    assert.deepEqual(filterRevisionFiles(revision," DOCS/ "),[revision.files[1]]);
    assert.deepEqual(filterRevisionFiles(revision,"missing"),[]);
    assert.deepEqual(filterRevisionFiles(null,""),[]);
    assert.equal(JSON.stringify(revision),snapshot);
});

test("document rendering recognizes headings without interpreting HTML", () => {
    const {documentBlocks} = require("./forge.js");
    assert.deepEqual(documentBlocks("# Title\r\n\r\n<script>alert(1)</script>"),[
        {tag:"h2",text:"Title"},{tag:"p",text:"<script>alert(1)</script>"}
    ]);
    assert.deepEqual(documentBlocks("###### Deep"),[{tag:"h6",text:"Deep"}]);
});
