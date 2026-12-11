# I20-T01 — Receiving-session repository creation entry

Base revision: 2d2c5e0ee679ed0fa303630a45d1b15102f8a59a (merged PR #141).
Its exact post-merge CI passed run 48863205195. This PR adds the browser entry;
it does not complete the entire I20-T01 package or deploy native Git.

## Browser endpoint contract

Both endpoints require identity.enabled and repository_provisioning.enabled.
They use the independent receiving browser session and current Core authority;
an actor/issue bearer token alone cannot create a receiving session.

| Endpoint | Contract |
| --- | --- |
| POST /workspace/repositories | Real web CSRF and browser session; application/json body with only string displayName; no query parameters; Idempotency-Key required (16-128 ASCII letters/digits/dot/underscore/hyphen). Raw body <=4 KiB; duplicate keys, including escaped duplicates, rejected. Name is trimmed and limited by RepositoryProvisioning to 1-120 UTF-8 characters without control characters. Owner/storage identity/state cannot be supplied by callers. |
| Accepted creation/replay | 202 with data.id and data.state. New requests are provisioning, not active native Git. Same actor/key/normalized name returns the same ID; a changed name conflicts with 409. This is a durable request, not an automatically completed native operation. |
| GET /workspace/repositories/{repository}/provisioning | Current receiving session and Core authority; canonical UUID; no query or body. Only current owner with owner grant sees data.id/displayName/state. Cross-user, removed owner grant and unavailable repository return 404. |

Both responses are no-store/no-referrer. Failures use the safe ApiProblem envelope
without SQL queries, storage locators, credentials or signed native tickets. These
are browser workflow routes, not an expansion of actor-token API scopes.
The immutable native assignment/execution/receipt adapter remains internal.

## Executed evidence — 2026-12-11

- Forge: 123 tests / 916 assertions; Pint 117 files; PHPStan no errors.
- Six entry tests cover default gating, bearer/session separation, stable creation
  replay and conflicts, current owner status, cross-user access, removed owner
  grant, forbidden identity/native fields, duplicate JSON members, invalid types,
  payload/key/query/content-type limits, expired session and denied/unavailable Core.
- Real isolated HTTP journey passed; repository_create phase 39 checks includes
  actual CSRF rejection, admitted browser creation/replay, changed-payload conflict,
  forged owner rejection, pending status, immutable Core owner, no native store,
  logout denial and SSO readmission. Remaining identity/issue/content/native
  compatibility journeys completed. SQL fixture cleanup passed two checks; canary
  containers/volume and temporary identity servers were removed.
- Local log: .local/i20-entry-connected.log. Hosted candidate/post-merge evidence
  remains pending at document preparation.

## Failures and corrections

Initial tests had three failures: Laravel getJson sent a JSON body on a GET that
forbids bodies, and a raw duplicate-key POST omitted the receiving session cookie.
Tests now send body-free GETs with Accept JSON and include the normal prepared
cookies for the raw POST. Endpoint authority/strict validation was not relaxed.
A repeat fix invocation refused because both corrections were already present;
the helper was made resumable and final checks passed.

The first wider journey passed repository_create but failed when isolation-seed
exited before Git started. Its diagnostic output was not preserved, so no exact
root cause is asserted. Cleanup removed the canary volume and attributed records.
Failure-only seed log capture was added before teardown; the subsequent complete
journey passed. This is not claimed as a demonstrated seed-code defect/fix.

## Review and remaining work

Root review checked session-derived owner identity, fresh authority on replay,
strict payload/header contracts, owner-only status, safe errors and scoped fixture
cleanup. No independent review or target host acceptance is claimed. Native
execution scheduling/assignment, create/status UI, real target quota/isolation
acceptance, native transfers and file/history UI remain within #20 or their
explicitly owning scope. #20 remains In Progress.