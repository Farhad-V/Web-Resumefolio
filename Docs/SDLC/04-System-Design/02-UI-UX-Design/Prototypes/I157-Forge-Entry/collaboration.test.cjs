const test = require("node:test");
const assert = require("node:assert/strict");
const { initialize, change, compare } = require("./collaboration.js");
const repo = { readiness: "ready", gitRole: "write", revisions: [{ id: "initial", note: "init", files: [{ path: "README.md", text: "original" }] }] };
const apply = (state, action) => { const result = change(state, repo, true, action); assert.equal(result.error, undefined); return result.state; };
const feature = () => apply(initialize(repo), { type: "branch", name: "feature", from: "main" });
const commit = (state, text = "updated") => apply(state, { type: "commit", branch: "feature", path: "README.md", text, message: "Update" });
const request = state => apply(state, { type: "request", source: "feature", target: "main", title: "Update README" });
test("read-only, pending and revoked repositories cannot mutate", () => {
    for (const [repository, admitted] of [[{ ...repo, gitRole: "read" }, true], [{ ...repo, readiness: "pending" }, true], [repo, false]]) {
        assert.ok(change(initialize(repo), repository, admitted, { type: "branch", name: "feature", from: "main" }).error);
    }
});
test("immutable branch commits, comparison, review and merge", () => {
    const initial = feature(), edited = commit(initial);
    assert.deepEqual(initial.branches.map(b => b.head), ["initial", "initial"]);
    assert.deepEqual(compare(edited, "feature", "main"), [{ path: "README.md", before: "original", after: "updated" }]);
    const opened = request(edited);
    assert.ok(change(opened, repo, true, { type: "merge", id: 1 }).error);
    const approved = apply(opened, { type: "review", id: 1, review: "approved" });
    const merged = apply(approved, { type: "merge", id: 1 });
    assert.equal(merged.requests[0].state, "merged");
    assert.deepEqual(compare(merged, "feature", "main"), []);
    assert.equal(opened.requests[0].state, "open");
    assert.equal(repo.revisions[0].files[0].text, "original");
});
test("stale approvals cannot merge after new commits; close works", () => {
    const approved = apply(request(commit(feature())), { type: "review", id: 1, review: "approved" });
    const stale = commit(approved, "newer");
    assert.ok(change(stale, repo, true, { type: "merge", id: 1 }).error);
    assert.equal(apply(stale, { type: "close", id: 1 }).requests[0].state, "closed");
});
test("protected main, duplicate names, invalid paths and tags are rejected", () => {
    const state = feature();
    for (const action of [{ type: "branch", name: "feature", from: "main" }, { type: "commit", branch: "main", path: "README.md", text: "x", message: "x" }, { type: "commit", branch: "feature", path: "../secret", text: "x", message: "x" }]) assert.ok(change(state, repo, true, action).error);
    const released = apply(state, { type: "release", tag: "v1.0", title: "First release", branch: "main" });
    assert.equal(released.releases[0].revision, "initial");
    assert.ok(change(released, repo, true, { type: "release", tag: "v1.0", title: "Duplicate", branch: "main" }).error);
});
test("divergent target history is never overwritten", () => {
    let state = feature();
    state = apply(state, { type: "branch", name: "independent", from: "main" });
    state = commit(state);
    state = apply(state, { type: "commit", branch: "independent", path: "other.md", text: "keep me", message: "Other work" });
    state = apply(state, { type: "request", source: "feature", target: "independent", title: "Diverged" });
    state = apply(state, { type: "review", id: 1, review: "approved" });
    assert.match(change(state, repo, true, { type: "merge", id: 1 }).error, /diverged/);
    assert.ok(state.revisions.find(revision => revision.id === state.branches.find(b => b.name === "independent").head).files.some(file => file.path === "other.md"));
});
test("file paths cannot overwrite directory paths", () => {
    const state = feature();
    assert.match(change(state, repo, true, { type: "commit", branch: "feature", path: "README.md/child", text: "x", message: "x" }).error, /conflicts/);
});
