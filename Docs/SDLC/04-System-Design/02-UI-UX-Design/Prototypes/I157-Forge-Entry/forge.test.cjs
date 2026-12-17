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
