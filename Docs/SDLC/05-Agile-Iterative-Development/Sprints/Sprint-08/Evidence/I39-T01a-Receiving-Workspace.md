# I39-T01a — receiving ProjectForge workspace

## Candidate and scope

Branch `feat/i39-receiving-workspace`, based on `08da39e83a5c94eb5e4783078fc8cb064610a333`. The PR identifies the exact reviewed head and hosted CI. This is the first receiving-entry slice of [#39](https://github.com/Farhad-V/Web-Resumefolio/issues/39), following the accepted #10/#38 dependencies. #39 and Sprint 08 remain in progress.

With identity explicitly configured, the public ProjectForge entry offers **Continue with Core**. Successful authorization-code/S256-PKCE exchange enters `/workspace`. Each workspace request uses the existing receiving session binding, active local actor, pinned issuer and fresh Core user-info check. Failure invalidates the receiving session and returns the established sanitized identity error. Successful workspace responses carry `no-store` and `no-referrer`; their props contain application name and the pinned Core URL, without subject or access token. Signing out uses the existing CSRF-protected Forge-only logout. Configuration remains opt-in; disabled installations expose neither the workspace nor the sign-in action.

No migrations, shared database reads, new token scope, credential exposure or entitlement cache are introduced. Existing identity diagnostics remain compatible. This slice does not accept all of I39-T01: production configuration/entry integration and consolidated adapter acceptance remain for the issue. I39-T02 repository/file/history/issue contracts, local grants, bounded responses and I39-T03 final cross-system acceptance remain outstanding.

## Executed evidence

| Check | Expected and observed result |
| --- | --- |
| Gap demonstration | Five new `WorkspaceIdentityTest` tests failed before implementation: absent home prop and 404 for the missing protected entry. |
| Focused receiving integration | Pass, 5 tests / 39 assertions. Actual Laravel routes, encrypted receiving token/session and MySQL actor/session records; only the remote HTTP boundary is controlled. Current Core status admits; a subsequent entitlement denial removes the session. Inactive actor, expired binding, changed issuer and absent receiving session deny; unavailable Core returns 503 and invalidates the session. No subject/access token appears in workspace HTML. |
| Full ProjectForge verification | `docker exec rf-local-f8256550-forge-1 app-entrypoint check`: exit 0, 55 tests / 349 assertions; Pint 73 files; PHPStan no errors. An initial static-analysis failure on Symfony response headers was corrected before this successful run. |
| Real two-application integration | `./Application/tools/docker-local.ps1 CheckIdentity -ProjectName rf-local-f8256550`: exit 0. Allowed phase 130 checks; all subsequent identity, native-Git compatibility/concurrency and deny/restore phases passed. Synthetic fixture records and servers cleaned up by the guarded helper. This is local interoperability evidence, not production deployment or a new host G2 acceptance. |
| Frontend | Guarded Docker build runs TypeScript checking and Vite compilation. Mechanical UI detector returned no findings. Existing public entry rendered in Chrome in light and dark modes; original appearance restored. |

The real two-application OAuth/native-Git fixture is also extended: it requires the callback to target the product workspace, requests that workspace through real Core authority, checks bearer absence and rejects replay of a logged-out cookie at the workspace. The exact hosted candidate and its CI result are recorded in the PR. HTTP/Inertia rendering is exercised; interactive browser sign-out and protected-workspace visual checks are not claimed by the public-entry appearance check.

## Criterion contribution and review limits

This contributes to **MVP-AC03** and the receiving identity portions of #39's selected **ACC/EIF** criteria: independent immutable identity, no browser service-wide bearer, fresh fail-closed admission, and invalidated-session denial. It is not blanket acceptance of those domains or repository content authorization. See the [API contract](../../../../04-System-Design/03-Low-Level-Design/05-API-Specification.md) and [Sprint 04 handoff](../../Sprint-04/Evidence/S04-Final-Acceptance.md). Admission-time revocation remains the selected policy; already-admitted mutation recall is not asserted.

Root review checks the final diff, configuration gate, callback target, session invalidation, sensitive response fields and dependency failures. Advisor preflight returned `parent_runtime_unavailable`; no independent consultation is claimed. Keep all #39 completion checkboxes pending until the remaining implementation and criterion evidence are demonstrated.
