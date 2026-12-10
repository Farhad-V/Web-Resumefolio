# I39 — Idempotent issue creation

## Delivered slice

POST /api/v1/repositories/{repository}/issues requires issue:write,
fresh Core authority and a current local writer/owner grant.

Strict JSON validation rejects duplicate members, unknown fields, wrong types,
invalid dates/timezones and ineligible assignees. Creation allocates a repository-
local number and commits the issue, created event and idempotency outcome together.

Keys bind actor, canonical operation and case-sensitive key hash. Payload hashes
include normalized values and explicit field presence, independent of JSON member
order. Matching retained retries return the stored status/body without another
issue, number increment or event. Conflicting reuse returns idempotency_conflict.
Pending/uncertain records remain protected and return operation_pending.

Completed outcomes expire seven days after completion. A completed record may be
purged when its key is next used after expiry; deduplication is then no longer
guaranteed. This introduces no automatic client retry.

Baseline: cccc770228b49e9598c1558432374aa7fab3e734.
Candidate: the implementation commit containing this evidence.

## Executed results

- Core: 370 tests / 7,301 assertions passed.
- Forge: 89 tests / 710 assertions passed.
- Formatting and PHPStan passed.
- Existing Files/History connected checks: 63 passed.
- Existing Core consumer connected checks: 23 passed.
- Full local Check helper passed.

New checks cover exact retry replay, conflicting payloads, scope/role/revocation
denial, validation, duplicate JSON members, uncertain-outcome retention and
transaction rollback on event failure.

A real two-process SQL test held the repository lock until both workers were
ready. After release, both returned the same outcome, with one issue, one event,
one outcome record and one number allocation. This verifies the persistence
service's overlapping execution; it is not concurrent HTTP acceptance evidence.

The existing Git expiry-during-Core-check test initially failed because its
one-second credential could expire before the mocked call. Freezing its clock
makes the intended expiry transition deterministic; the rerun passed.

Local log: .local/i39-create-check.log (untracked).
Hosted candidate CI remains pending.

## Remaining scope

Issue update/version conflicts, board moves, connected issue HTTP/token
verification, consumer/browser integration and consolidated acceptance remain
pending. Keep #39 open/In Progress.