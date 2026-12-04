# I40-T02b — withdrawal preserves exact actual history

## Candidate and scope

Branch `feat/40-publication-withdrawal`, based on merged `f99651d36e89e61a045c97c07c21ef8c42f17a07` (PR #115). The PR identifies the exact reviewed/CI candidate. This continues all remaining #40 work in Sprint 06; no carry-forward or whole-package acceptance is asserted.

Explicit owner confirmation withdraws one exact publication. Its immutable snapshot, owner files, protected references and actual submission events remain retained. Every subsequent viewer read/admission checks withdrawal state, including existing viewer sessions. New share creation and new PDF generation/late attachment are denied; already available private PDFs remain downloadable. Current-pointer version increments only when withdrawing that current publication, invalidating stale reviews without changing a newer publication. A receipt binds owner/operation/digest; exact replay does not withdraw or rewind a newer version, and changed reuse conflicts. Sharing again requires a distinct reviewed publication.

## Executed evidence

PR #116 candidate `8af7c745633ade00cdf78361cd341eaaf204f711` passed [hosted combined CI 47417659781](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/47417659781) and was reviewed with no blocking findings in the bounded contribution. It merged as `78343718b758781976ea211cbc897195902e9748`; [post-merge CI 47419385341](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/47419385341) passed for both applications on that exact revision. The whole package remains active for its remaining work.

Local Docker project `rf-local-f8256550`, guarded MySQL 8.4 test database `resumefolio_core_test`, PHP 8.4 / Laravel 13. `PublicationWithdrawalTest` passed **6 tests / 92 assertions** (`.local/i40-withdrawal-focused.log`).

| Requirement | Expected and observed result |
| --- | --- |
| I40-T02 exact actual history across withdrawal | A real generated publication PDF is captured with exact authored cover-letter whitespace under a real opportunity. After withdrawal, original event/material remains equal; both owner publication download and actual-event download return identical PDF bytes. Actual history remains readable after source archive. Application stays preparing/version 2 |
| Viewer denial | A previously admitted viewer is denied subsequent read; a fresh admission receives the existing generic unavailable-link/password error, avoiding existence disclosure. Owner historical access remains |
| Current version and replay | Unconfirmed/stale withdrawal rejected. A pre-withdrawal publication review becomes stale. Explicit fresh publication creates a new ID; matching old withdrawal replay preserves its current pointer/version, while changed input conflicts. Exactly one withdrawal audit |
| Older-version withdrawal | Withdrawing an older publication leaves the newer current pointer/version unchanged. New PDF/share attempts on the withdrawn version fail without new reservations |
| In-flight PDF | Real renderer output is produced while a controlled callback withdraws the publication. Its late finish cannot attach a PDF; generation becomes failed and admitted private bytes stay protected/charged and readable to the owner. No successful publication-artifact association is added |
| Current authority | Other owner and admitted administrator are denied direct withdrawal IDs; a revoked owner session is redirected to login and cannot change state |
| Atomic audit failure | Injected audit failure rolls back withdrawal metadata/receipt and live version. Exact retry succeeds once |

The first test reproduced HTTP 404 before implementation. An initial assertion expected a fresh denied viewer admission to return 403; the existing controller deliberately masks this as its generic 422 unavailable-link/password result. The test was corrected to preserve that security contract; existing admitted-viewer reads return 403.

Final full Core check passed **300 tests / 5,279 assertions**, Pint **240 files**, PHPStan **no errors**, exit 0 (`.local/i40-withdrawal-core.log`). Guarded `Up` rebuilt TypeScript/frontend and applied reviewed development migrations (`.local/i40-withdrawal-up.log`). No production deployment is performed. Formatter/static checks passed; `git diff --check` passed.

Chrome verification used a new uniquely identified synthetic account/opportunity/PDF/actual event in guarded development, since the earlier demo session had expired. Existing users and their material were preserved. The withdrawal checkbox initially disabled the action; explicit selection → withdrawal showed the retained-history success state and removed sharing/withdrawal controls. Direct sharing-page navigation showed the withdrawn state without a create form. Actual event 1 retained its exact letter and PDF manifest after withdrawal (PDF SHA-256 `0799d81e6f550cc1d739ef80f13c9fd0b93a09c20c3b486336dd58be5c9ee400`, 17,210 bytes; letter SHA-256 `5a050c748ce5d897a368cdd723d556da21bdf784dffd3fbd148aa16f039b3497`). Narrow light controls and desktop dark retained history were inspected; at a requested 390px viewport, document content/client width both measured 375px. Viewport and appearance were restored. Mechanical detector returned `[]` for the two changed pages. API tests establish exact download bytes; this bounded browser pass is not complete accessibility or every viewer-browser qualification.

Root review checked actor/resource ownership, optimistic pointer/version guards, receipt replay/mismatch, viewer current-state checks, in-flight generation rejection, artifact conservation, rollback and schema reversibility safeguards. No blocking finding remains in this bounded contribution. Read-only design consultation was unavailable in the parent runtime; this is root-owned review, not an independent review claim. Hosted CI and merged/post-merge evidence must identify the exact candidate before acceptance.

Legacy/changed-worker publication-PDF reconciliation, attributable orphan/expired-ticket cleanup and final #14/#40 criterion/checklist review remain in Sprint 06. No issue, milestone or Sprint is closed by this contribution.
