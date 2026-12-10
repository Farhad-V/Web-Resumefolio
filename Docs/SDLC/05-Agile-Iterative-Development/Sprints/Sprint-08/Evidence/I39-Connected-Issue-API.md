# I39 — Connected issue API verification

Baseline: 8591970c27706e22afc9f6b373ba0dae0015d5e8.
Candidate: the test commit containing this evidence.

## Executed results

- issue_verify: 198 checks passed.
- issue_denied: 21 checks passed.
- issue_unavailable: 21 checks passed.
- Existing Files/History: 63 checks passed.
- Existing Core consumer: 23 checks passed.
- Full connected identity/Git journey and cleanup passed.
- Changed PHP fixture formatting and git diff --check passed.

The main issue phase uses real browser/OAuth admission, actual Core-issued
issue:read and issue:write JWTs, and real Forge HTTP endpoints. It verifies
scope separation, issue projection, numbering, pagination, creation, updates,
exact retry replay, stale versions, conflicting payloads, explicit clearing,
cross-user/repository denial and local grant revocation.

Entitlement removal and Core unavailability independently deny reads and
recorded create/update replay. Own-store persistence assertions verify that
denied/replayed requests create no additional issues or events. These assertions
do not replace the real HTTP authorization path.

## Environment and cleanup

Isolated local Docker applications and synthetic records were used. Internal
issue HTTP calls do not establish production TLS/ingress acceptance.
No production application code changes in this slice.

Cleanup removes only the fixture actors' completed outcomes and their
repositories' issue events/issues before repository cleanup. Pending or
uncertain outcomes cause cleanup to stop rather than discard their protection.
Core entitlement and server availability are restored in finally blocks.

Local evidence: .local/i39-connected-issues.log (untracked).
Hosted candidate CI remains pending.

## Remaining scope

Core issue consumer/browser integration and consolidated criterion-level
deployment/isolation acceptance remain pending. Keep #39 open/In Progress.