# I39 — Scoped issue-list API

## Delivered slice

- Selected issues table, repository-local numbering constraints, optional assignee,
  paired date/timezone, state/priority bounds and safe version range.
- GET /api/v1/repositories/{repository}/issues.
- Dedicated issue:read token scope, checked independently of repository:read.
- Current Core authority and explicit local repository grants.
- State filtering, ascending issue-number ordering and opaque cursors bound to
  actor, issuer, subject, repository, filter, limit and operation.
- Exact selected Issue projection and complete 8 MiB JSON response budget.

Baseline: dca686b366b3c943afe18ea31f315258ead2c080.
Candidate: the implementation commit containing this evidence.

## Executed results

- Core: 370 tests / 7,301 assertions passed.
- Forge: 82 tests / 657 assertions passed.
- Pint: Core 264 files; Forge 90 files passed.
- PHPStan: both applications passed.
- Existing connected Files/History checks: 63 passed.
- Existing connected Core consumer checks: 23 passed.
- Full local Check helper and git diff --check passed.

Five new issue API tests cover filtering/projection, scope and visibility,
invalid queries, cursor context and grant revocation, response-budget pagination
without skipped rows, and unavailable Core authority.

The issue API tests use real test-database persistence and a mocked Core status
transport. Existing connected journeys are regression evidence; they do not
establish a real connected issue-token issuance/listing pass.

Local log: .local/i39-issue-list-check.log (untracked).
Hosted candidate CI remains pending.

## Remaining scope

Issue create/update, expected-version conflicts, idempotency, events, connected
issue API verification and consumer/browser integration remain pending.
No issue-write or Git-write authority is introduced.
Keep #39 open/In Progress.