"use strict";

// Fictional in-memory collaboration. This module never communicates with Git.
const ForgeCollaboration = (() => {
    function initialize(repository) {
        const revisions = (repository.revisions ?? []).map((item, index, list) => ({ ...item, parent: item.parent ?? list[index + 1]?.id ?? null, files: item.files.map(file => ({ ...file })) }));
        return { revisions, branches: [{ name: "main", head: revisions[0]?.id ?? null }], requests: [], releases: [], sequence: 0 };
    }

    function compare(state, source, target) {
        const files = name => state.revisions.find(revision => revision.id === state.branches.find(branch => branch.name === name)?.head)?.files ?? [];
        const before = new Map(files(target).map(file => [file.path, file.text]));
        const after = new Map(files(source).map(file => [file.path, file.text]));
        return [...new Set([...before.keys(), ...after.keys()])].sort().filter(path => before.get(path) !== after.get(path))
            .map(path => ({ path, before: before.get(path) ?? null, after: after.get(path) ?? null }));
    }

    function change(state, repository, admitted, action) {
        if (!admitted || repository?.readiness !== "ready" || repository.gitRole !== "write") return { error: "Write access is required." };
        const next = structuredClone(state);
        const branch = name => next.branches.find(item => item.name === name);
        const validName = name => typeof name === "string" && /^[A-Za-z0-9][A-Za-z0-9._/-]{0,79}$/.test(name) && !name.includes("..") && !name.endsWith("/") && !name.includes("//");
        if (action.type === "branch") {
            if (!validName(action.name) || branch(action.name) || !branch(action.from)) return { error: "Enter a unique valid branch name and base." };
            next.branches.push({ name: action.name, head: branch(action.from).head });
        } else if (action.type === "commit") {
            const target = branch(action.branch);
            if (!target || target.name === "main" || typeof action.path !== "string" || !action.path || action.path.length > 200 || action.path.split("/").some(part => !part || part === "." || part === "..") || /[\\\x00-\x1f]/.test(action.path) ||
                typeof action.text !== "string" || action.text.length > 20000 || typeof action.message !== "string" || !action.message.trim() || action.message.length > 120) return { error: "Use a feature branch, valid file path and commit message." };
            const old = next.revisions.find(revision => revision.id === target.head);
            const files = old?.files ?? [];
            if (files.some(file => file.path.startsWith(action.path + "/") || action.path.startsWith(file.path + "/"))) return { error: "The path conflicts with an existing file or directory." };
            if (files.some(file => file.path === action.path && file.text === action.text)) return { error: "The file has no changes." };
            const id = "demo-commit-" + ++next.sequence;
            next.revisions.unshift({ id, note: action.message.trim(), parent: target.head, files: [...files.filter(file => file.path !== action.path), { path: action.path, text: action.text }].sort((a,b) => a.path.localeCompare(b.path)) });
            target.head = id;
        } else if (action.type === "request") {
            const source = branch(action.source), target = branch(action.target);
            if (!source || !target || source === target || !compare(next, source.name, target.name).length || typeof action.title !== "string" || !action.title.trim() || action.title.length > 120 ||
                next.requests.some(item => item.state === "open" && item.source === source.name && item.target === target.name)) return { error: "Select distinct branches with changes and enter a unique open request." };
            next.requests.push({ id: next.requests.length + 1, title: action.title.trim(), source: source.name, target: target.name, sourceHead: source.head, targetHead: target.head, state: "open", review: "pending" });
        } else if (["review", "merge", "close"].includes(action.type)) {
            const pr = next.requests.find(item => item.id === action.id);
            if (!pr || pr.state !== "open") return { error: "The request is not open." };
            if (action.type === "close") pr.state = "closed";
            else {
                if (branch(pr.source)?.head !== pr.sourceHead || branch(pr.target)?.head !== pr.targetHead) return { error: "Branches changed. Close this request and create a fresh comparison." };
                if (action.type === "review") {
                    if (!["approved", "changes requested"].includes(action.review)) return { error: "Invalid review." };
                    pr.review = action.review;
                } else {
                    let ancestor = pr.sourceHead;
                    while (ancestor && ancestor !== pr.targetHead) ancestor = next.revisions.find(revision => revision.id === ancestor)?.parent ?? null;
                    if (ancestor !== pr.targetHead) return { error: "Branches diverged. This prototype does not resolve merge conflicts." };
                    if (pr.review !== "approved") return { error: "An approved review is required." };
                    // Fast-forward only: never replace divergent target history.
                    branch(pr.target).head = pr.sourceHead;
                    pr.state = "merged";
                }
            }
        } else if (action.type === "release") {
            if (!validName(action.tag) || next.releases.some(item => item.tag === action.tag) || !branch(action.branch)?.head || typeof action.title !== "string" || !action.title.trim() || action.title.length > 120) return { error: "Enter a unique tag and release title for a branch with a commit." };
            next.releases.push({ tag: action.tag, title: action.title.trim(), revision: branch(action.branch).head });
        } else return { error: "Unknown action." };
        return { state: next };
    }
    return { initialize, compare, change };
})();
if (typeof module !== "undefined" && module.exports) module.exports = ForgeCollaboration;
