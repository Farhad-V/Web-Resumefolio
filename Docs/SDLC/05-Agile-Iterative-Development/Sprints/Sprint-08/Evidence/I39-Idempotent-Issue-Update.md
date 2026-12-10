# I39 — Versioned idempotent issue updates

## Delivered slice

PATCH /api/v1/repositories/{repository}/issues/{issue} requires issue:write,
fresh Core authority and a current writer/owner grant.

Updates retain issue identity and repository-local number. expectedVersion
prevents stale writes. Each successful update, including a valid no-op,
increments version once and records one attributable event. State changes use
moved; other updates use updated.

Matching retained retries replay the original status/body, even after later
edits, without another event or version increment. Conflicting keys and stale
versions return distinct idempotency_conflict and version_conflict errors.

Validation preserves omitted fields, supports explicit clearing, enforces
date/timezone pairing and current assignee eligibility, and rejects duplicate
JSON members and caller-supplied immutable fields.

Baseline: 96058618124f340b002367400be286e64d10e5c8.
Candidate: the implementation commit containing this evidence.

## Executed results

- Core regression suite: 370 tests / 7,301 assertions passed.
- Forge: 97 tests / 786 assertions passed.
- Forge Pint: 102 files passed.
- PHPStan and git diff --check passed.
- Existing connected Files/History checks: 63 passed.
- Existing connected Core consumer checks: 23 passed.
- Full connected identity/Git journey and cleanup passed.

Two real-process SQL tests verify overlapping updates: matching keys return one
saved result; different keys with the same expected version produce one success
and one version conflict. Both cases produce one new version/event/outcome.
These are persistence-service tests, not concurrent HTTP acceptance evidence.

The test helper was renamed to avoid Laravel's seed method. The issue existence
guard was made explicitly boolean for static analysis.

A connected rerun initially encountered retained settled Git fixtures.
Ownership, accounting and idle-worker state were verified before removing only
the two attributed repositories and their synthetic runtime. The clean rerun
passed. Owner accounts were preserved.

Local logs: .local/i39-update-check.log and
.local/i39-update-connected.log (untracked).
Hosted candidate CI remains pending.

## Remaining scope

Real connected issue token/list/create/update verification, issue consumer/browser
integration and consolidated deployment/isolation acceptance remain pending.
Keep #39 open/In Progress.