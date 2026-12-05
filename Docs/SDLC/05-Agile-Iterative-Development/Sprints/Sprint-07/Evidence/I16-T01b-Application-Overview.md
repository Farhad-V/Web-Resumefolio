# I16-T01b — application overview and current resume association

## Candidate

Branch `feat/16-application-overview`, based on reviewed PR #123 merge `336d77610c701fb9feb2e9e311d8a93aec6a8dea` ([passing post-merge CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/47531029780)). The new PR identifies exact final head and hosted CI. #16 remains Open / In Progress, Sprint 07 / M-06. See [contract](../../../../04-System-Design/03-Low-Level-Design/I16-Application-Overview-And-Association.md).

## Executed behavior checks

Guarded local Core Docker uses PHP 8.4 / MySQL 8.4, isolated `resumefolio_core_test` and synthetic owners. `ApplicationOverviewTest` uses real HTTP creation/publication/generation/capture/reconciliation. Only the byte-verifier boundary is decorated to attempt an actual competing association command; it then runs the real verifier.

| Criterion contribution / case | Expected and observed result |
| --- | --- |
| APP-D01-AC01/03; scoped BRL-D01 read/list authority | Pass: actual owned applications across resumes; 21 rows paginate 20+1; another user's ownerId query cannot select those records. Overview omits private letter/material payload. Foreign stable entry/association mutation unavailable. |
| APP-D02-AC01/02 | Pass: explicit active owned target only; invalid UUID identity, foreign and archived targets reject, as do unknown status keys. Revoked current session cannot move the application. |
| APP-D02-AC03; APP-D06 contribution | Pass: stable application ID resolves after reassociation; old scoped URL unavailable; original eligible create replay does not duplicate or rewind; stale command conflicts and same-target command leaves version unchanged. |
| BRL-D06 / actual capture boundary | Pass: changing association during real `processing` verification conflicts before updating source; the original capture completes safely. No incomplete consumer/reference is stranded. |
| APP-D03-AC03 / APP-D06 contribution | Pass: completed actual event and exact real generated PDF remain unchanged after reassociation; pending completed reference projection reconciles through current workspace. A former-resume generated PDF cannot be reviewed as the new resume's generated output. |
| APP-D05 contribution; saved preparation | Pass: prior prepared text is retained while old reviewed capture is denied under the new resume context. Progress stays `preparing`; no actual event is invented. |
| Browser save contract | Pass: direct final details redirect retains success confirmation; this is also asserted by the normal browser-form HTTP response. |

Initial five checks failed on absent endpoints/placeholder behavior. After implementation and additional preparation/foreign-target cases, focused final checks passed **6 tests / 130 assertions**, exit 0. Existing WorkspaceTest's placeholder expectation now applies only to ProjectForge; real Applications behavior is covered by the new tests.

The first full run passed **355 tests / 6,894 assertions** but correctly failed formatting on fully qualified route-controller imports. Local copied route ownership prevented non-root Pint from writing; formatting was applied explicitly inside the local container and imports copied back. No permission/security policy was relaxed. Subsequent Pint passed **256 files**. PHPStan found an overly broad `object` return type at the generic lock callback; specifying the actual query-builder `stdClass` type resolved it without suppressions, and PHPStan passed. Final combined `app-entrypoint check` then passed with exit 0: **355 tests / 6,897 assertions**, Pint **256 files**, PHPStan **no errors**. Guarded `Up` passed TypeScript, sharing-fragment tests and both frontend builds. Exact final-head hosted CI remains required before review/merge.

## Browser and UI

Chrome observed the existing synthetic account's real Applications list, recorded action/follow-up, active-resume entry choices, stable application entry, explicit target radio selection, save and updated list title. Existing multiline letter, next action and date/timezone remained unchanged. A new named synthetic target was created through guarded domain services; no real user data was used.

One bounded desktop Light/narrow Dark inspection covered both list and selector. Both narrow pages measured **375px client and scroll width** at requested 390px, without horizontal overflow. Existing workspace tokens and native controls were retained; detector returned `[]`. Original Light/default viewport were restored. Browser inspection found confirmation lost through a double redirect; direct saved-details redirect was implemented and one confirmation pass visibly showed **Associated resume saved. Previous material records are unchanged.** The synthetic application ends associated with its original resume; no record/file was deleted and unrelated tabs were untouched.

## Review and disposition

Root review covers bounded owner-only queries/DTOs, scoped current target, shared version and capture-processing fence, local audit atomicity, stable identity, old URL denial, exact event/byte preservation and final reconciliation. Advisor preflight was unavailable (persisted parent runtime unavailable); no independent advisor consultation is claimed.

This is the I16-T01b contribution, not acceptance of the full linked APP/BRL domains or #16. Manual progress/history and final actual-material integration remain. No deployment, external send or provider receipt is asserted. Exact final-head CI and PR review remain the exit gate.
