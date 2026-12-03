# I14-T03a — PDF download-choice evidence

Base: merged main `61c0d6b7b87603cf0c5f1512ae91ddda3ca0c835`. Candidate branch: `feat/14-pdf-download-choices`. Checked 2026-12-03 in the guarded local Docker project. This is owner configuration plus private configuration-preview enforcement; publication-bound/employer access remains pending.

## Automated evidence

The initial acceptance test failed because `pdfDownloads.mode` was absent. The integrated Core suite passed **230 tests / 3,874 assertions**; Pint passed **202 files**. PHPStan then identified one redundant null-safe operator. After simplifying the coalescing expression, the focused **5 tests / 225 assertions**, full Pint and PHPStan all passed (exit 0). The guarded local Up succeeded and Core TypeScript/production build passed. Hosted CI must verify the final exact committed candidate across both applications.

| Criterion contribution | Executed behavior | Result / boundary |
| --- | --- | --- |
| PDF-D03: four choices | Default neither; generated/uploaded/both/neither persist independently of authored content | Pass for owner configuration |
| PDF-D03/D08: enabled × available × authority | Real admitted uploaded PDF plus rendered current-version PDF; both variants across all four modes; allowed full/HEAD/range requests and disabled full/HEAD/range/conditional requests | Pass for private owner preview |
| No fallback / PDF-D01–D03 | Missing upload; missing/processing/failed generation; new source makes old generated output stale; English output cannot satisfy German | Pass |
| Current configuration | Saved neither denies previously permitted IDs/URLs; variant/ID mismatch denied; valid owner library retrieval remains independent | Pass |
| Versions and isolation | Stale settings and stale draft versions conflict; same-choice current request is no-op; invalid/extra input denied; settings create no storage reservation or authored revision | Pass |
| Authorization | Foreign users/admins denied; current-session revocation denies configured preview and later unauthenticated JSON command | Pass |
| Form navigation | Ordinary no-Referer form success and handled conflict return to exact draft, preserving status/errors | Pass |

The revoked-session test first expected a login redirect on both requests. The first GET correctly invalidated the session; the following unauthenticated JSON request correctly returned 401. The test was corrected to this established contract, without changing authentication behavior.

## Browser evidence

Chrome; existing synthetic account and task-owned **Uploaded PDF replacement — QA demo**, resume `01a23c4c-b693-79ef-a152-2885c1854143`. Existing user resumes/files were preserved.

- English initially defaulted to neither. Both enabled only its uploaded link while current generation was missing. Generating saved version 4 added its permitted generated link.
- Permitted generated PDF downloaded. Generated-only and uploaded-only each exposed one matching link; neither disabled both. Opening the previously permitted generated URL in a separate tab returned 404.
- Both was restored and persisted after reload. German independently remained neither despite having a selected uploaded PDF.
- At observed 320 CSS pixels in light mode, labels, choices and action fit without horizontal overflow. Arrow-key radio navigation and the Save button's visible keyboard focus outline were observed. Unsaved German choice was discarded by reload. Dark mode/viewport restored; temporary test and denial tabs closed. The earlier user-facing demo tab was not manipulated.

## Acceptance boundary

This verifies the [private configuration-preview contract](../../../../04-System-Design/03-Low-Level-Design/I14-Pdf-Download-Choices.md). It does not claim publication-bound generation, employer viewer eligibility, recall of downloaded bytes, hard-parent-loss settlement, PDF tagging/accessibility, or full #14/G5 completion. No deployment, public route or permission expansion is introduced.
