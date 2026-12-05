# I15-T02a — protected selected files and PDF variants

## Candidate and scope

Branch `feat/15-selected-viewer-delivery`, based on merged Sprint 06 closeout `e3c1972d7e4945dbb31d87cd44142ba0f037c537`. The PR identifies the exact reviewed candidate and hosted CI. Dependencies #12/#13/#14/#40 have their accepted package evidence. #15 remains In Progress in Sprint 07; this contribution does not close the whole package or Sprint.

Existing text-only links keep their original disclosure boundary. New links require explicit owner opt-in before exposing exact selected non-PDF files and enabled publication PDF variants. See [delivery contract](../../../../04-System-Design/03-Low-Level-Design/I15-Selected-Viewer-Delivery.md).

## Executed behavior

Environment: guarded local Core Docker service, synthetic accounts/material, `resumefolio_core_test` for feature tests. Initial acceptance test failed with 422 because explicit file-sharing scope was not supported. The first media fixture also used content detected as HTML and was correctly rejected by the existing plain-text admission rule; the fixture now uses valid plain UTF-8. No production admission safeguard was weakened.

| Criterion contribution | Expected and observed result |
| --- | --- |
| ACC-D02-AC02, ACC-D03-AC02/03; PDF-D04-AC01/02/03, PDF-D05-AC01/02 | Password viewer proof authorizes only the pinned share's selected identities. Owner login alone, no proof, another share, unrelated/unselected or malformed IDs cannot retrieve the file. Text-only links expose no file/download metadata or bytes; changed scope under an existing creation operation conflicts. |
| PDF-D03-AC01/02/03, PDF-D07-AC02 | All four saved publication modes admit only the enabled exact generated/uploaded identities; generic file route refuses PDFs, including a PDF selected as evidence. Missing generated output never falls back to uploaded; wrong language is unavailable. Actual available generated outputs come from real renderer/admission. |
| PDF-D06-AC01/02/03 | Password rotation and disable deny full/HEAD/range/download/conditional requests from prior proof with no ETag or private bytes. Withdrawal, source archive, owner suspension and idle/absolute expiry deny existing proof. Real digest verification followed by link-generation change rejects before stream emission. |
| PDF-D02-AC03, PDF-D07-AC01/03, PDF-D08-AC01/02/03 | Retained selection remains exact after a later draft removes the files. Sharing stays distinct from submitted history/receipt and cannot recall already received copies. Protected actual history remains covered by the Sprint 06 suite. |
| ACC-D03-AC02; private media delivery contribution | Real admitted plain text, normalized PNG, MP3, MP4 and WebM stream byte-identically with correct MIME; full/HEAD/single-range output and lengths pass. Only exact selected identities appear on the viewer page. |
| PDF-D09-AC02/03 | Corrupted physical bytes produce generic conflict with no ETag/path/private body, including a matching If-None-Match request. Wrong variant/language never produces a silent substitute. Private no-store/no-referrer/nosniff headers remain on delivery/denial paths. |

Focused `SharedPublicationFilesTest` passed **11 tests / 431 assertions**. Full Core `app-entrypoint check` passed **333 tests / 6,183 assertions**, Pint **248 files**, PHPStan **no errors**, exit 0. Guarded `Up` passed the additive development migration, TypeScript/frontend build and all **3 existing sharing-fragment tests**. `git diff --check` and local evidence-link resolution passed. Exact hosted CI must also pass before this candidate is ready for review.

Chrome observed the existing synthetic account's owner sharing page with file scope initially unchecked → explicit checked new share → sign out → open fragment link → password admission without account → retained publication page. The previously fenced synthetic publication showed generated PDF unavailable and uploaded PDF disabled truthfully. Desktop dark and narrow light screenshots were inspected; at the requested 390px viewport, measured document/client widths were both 391px. Appearance and viewport were restored. Mechanical detector returned `[]` for both changed pages. Browser PDF/media download/playback is not claimed here; exact successful delivery is demonstrated through the real admitted API fixtures. No unrelated browser tabs or user data were changed.

## Review and disposition

Root review checks explicit non-expansion of existing links, compatible old command fingerprints, exact selection/provenance/language/mode, proof guard on every future request, outside-SQL verification plus final authority check, descriptor closure on rejection, bounded response reuse and generic denial/cache behavior. Parent-runtime advisor routing is unavailable; no independent advisor review is claimed.

Still pending under #15: selected YouTube viewer behavior; the remaining owner-change/fresh-viewer/browser-delivery matrix and criterion-level package review. Keep whole-package checkboxes pending until those requirements are demonstrated. This evidence is a scoped contribution to the listed locators, not blanket acceptance of every linked domain or release-wide client/workload/accessibility gate. No deployment, access statistics or general application workflow is included.
