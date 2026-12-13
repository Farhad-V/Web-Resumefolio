# I39-T02a — scoped repository list

## Candidate and scope

Branch `feat/i39-scoped-repository-api`, based on reviewed PR #127 merge `19c8006c8648e492e946312578e827f22b2725c9`. The delivery PR records the exact head, CI and review decision. This implements the first versioned read contract for [#39](https://github.com/Farhad-V/Web-Resumefolio/issues/39), following the accepted #10/#38 foundations and the receiving workspace/UI slices. #39 and Sprint 08 remain in progress.

`GET /api/v1/repositories` requires a Core-issued RS256 actor token with exactly `repository:read`, current Core status and an active local actor. It exposes only active repositories with the current actor's explicit reader/writer/owner grant. The Core issuer adds the narrow read scope to its existing OAuth-backed actor-token allowlist; it still derives the subject and session from the authenticated credential. Identity inspection, repository read, status service credentials and native Git credentials retain separate receiving boundaries. No new credential/configuration or migration is introduced.

The [concrete contract](../../../../04-System-Design/03-Low-Level-Design/05-API-Specification.md#repository-list-implementation-contract--i39-t02a) records input/output fields, exact action scope, cursor binding, ordering, size limits and errors. The wireframe-aligned browser overview retains its session/filter/numbered-page interface and shares only the local visibility query. No bearer is exposed to its React props; no visual layout change is made by this slice.

## Contract checks and actual results

| Requirement | Evidence / observed result |
| --- | --- |
| Missing behavior demonstrated | After fixing the test's key-property initialization, six route tests failed at the absent endpoint (404); three budget tests failed at the absent serializer. These are gap evidence, not product passes. |
| Narrow identity / current authority | `RepositoryApiTest` uses real signed JWT parsing, Laravel routing, MySQL actors and grants, with the remote HTTP boundary controlled. Anonymous/status credentials, inspection/mixed scopes, wrong audience and expired tokens deny. A read JWT cannot inspect identity. Current Core denial/outage produces 403/503 without a fake empty success; inactive local actor uses hidden-resource 404. Existing issuer/signature/claim tests remain in the full suite. |
| Permitted page projection | Deliberately non-insertion-order UUID fixtures return ascending public UUID order and only `{id, displayName}`. Missing/invalid grant, archived repository and other-account fixtures are excluded. Grant removal between pages omits the revoked repository. Host storage fields are absent. |
| Input and cursors | Unknown fields, invalid/array limits and GET bodies deny with 422. Empty/array/overlong/tampered cursors deny with `invalid_cursor`. Cursor reuse by another actor, operation or page limit denies. Forge-key encrypted/authenticated context binds actor, issuer fingerprint, immutable subject, operation, ordering and limit. Every new page performs current authority checks; no cursor is an entitlement cache. |
| Complete serialized budget | `ApiJsonPageTest`: exact 8,388,608-byte envelope succeeds; escaped Unicode causes a shorter page with the last emitted cursor, and the next page retains the first omitted item. A single oversized projection returns `422 representation_too_large`. An exhausted page does not reserve an unnecessary cursor and reject an otherwise fitting complete result. Success bytes are constructed only after fitting the full envelope. |
| Safe failures and retry metadata | Database-query failure returns `503 dependency_unavailable` with correlation ID, no data, secret text or host path. An initial run exposed Laravel's additional raw exception report; the versioned API now emits bounded metadata instead, with a regression assertion preventing raw `error` reporting. Input/method status codes and safe `Retry-After` header retention are checked; private exception headers/messages are excluded. |
| Real two-application adapters | `./Application/tools/docker-local.ps1 CheckIdentity -ProjectName rf-local-f8256550`: exit 0. Core's actual OAuth credential mints the read JWT; Forge validates it and calls real Core status before returning its list envelope. The allowed phase passed **154 checks**, readmission **28**, changed-authority denial **3**, Core logout **4**, unavailable authority **3**. All intermediate native-Git compatibility/concurrency phases passed and synthetic servers/data were cleaned up. This is local interoperability evidence; it does not assert a deployment or new host G2 acceptance. |

The route/budget focused run passed **10 tests / 76 assertions** before final error-mapping coverage. Final full ProjectForge verification passed **70 tests / 544 assertions**, Pint **81 files**, PHPStan **no errors**, exit 0. Core's guarded static-only runner passed Pint **258 files** and PHPStan **no errors**; it did not claim a local full Core test run. The PR's hosted CI runs both complete application suites, builds and the real cross-system/isolation journey on the exact candidate.

## Criterion contribution and retained work

| Locator | Scoped contribution / limit |
| --- | --- |
| MVP-AC03 | The new receiving API uses pinned immutable actor identity, explicit entitlement and fresh denial after account/session/grant changes. Existing OAuth/PKCE and native paths are retained by the real journey; this record does not replace their accepted foundation evidence. |
| EIF-D01-AC01/AC02/AC03 | Concrete versioned repository-list contract, receiving owner, allowlisted scope/fields, success/denial/failure examples and compatibility consequences. This is not acceptance of the whole IF inventory. |
| EIF-D03-AC01 | Other-account and ungranted repositories cannot enter this collection projection. Individual file/history/direct-resource routes remain pending. |
| EIF-D03-AC03 | Current grant removal, account/session denial and authority/dependency failure produce safe specified outcomes with no protected response or raw exception disclosure. Other product domains remain with their owning work. |

Root review covers token issuance/receiving scope separation, current status/local grants, cursor integrity, bounded SQL/projection/serialization, error reporting and preservation of the browser/native contracts. Advisor preflight/completion checks returned `parent_runtime_unavailable`; no independent consultation is claimed. No blockers were found within the stated read scope; hosted CI must pass before the candidate is reported ready.

Pending #39 work includes the Core consumer adapter, Files/History read contracts and their resource/revision/path checks, issue APIs/versioning/idempotency and consolidated production/isolation acceptance. I39-T01/T02/T03 and the common completion boxes stay pending until their full requirements are demonstrated. This read-only endpoint does not imply write, native Git, file-preview, issue/board or whole-criterion acceptance.
