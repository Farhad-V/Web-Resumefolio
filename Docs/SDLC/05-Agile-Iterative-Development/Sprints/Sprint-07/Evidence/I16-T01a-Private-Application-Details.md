# I16-T01a — current private application details

## Candidate and scope

Branch `feat/16-private-application-details`, based on merged #15 acceptance revision `e87409adfddfbcf8ce313a5e23f09896a6102eb7`. The PR records exact final head and hosted CI. #16 is Open / In Progress in Sprint 07, milestone M-06. No whole I16-T01/T02/T03, Sprint or milestone completion is asserted.

The slice extends the existing real #40 application with editable company/role/URL, current authored letter, next action and date/timezone pair. See [contract](../../../../04-System-Design/03-Low-Level-Design/I16-Private-Application-Details.md). No schema migration, automatic status/capture, provider operation or second application model is introduced.

## Executed HTTP checks

`ApplicationDetailsTest` runs on guarded Docker Core / PHP 8.4 / MySQL 8.4 and isolated `resumefolio_core_test`. Synthetic owners and real HTTP admission/render/capture collaborators are used. The existing actual-material suites remain part of the full checks.

| Criterion contribution / expected result | Observed result |
| --- | --- |
| APP-D01-AC01/02/03: correct opportunity and independent context | Pass: valid edit/readback, unrelated application unchanged, original creation replay keeps same ID/current edited values. Invalid input does not increment version. |
| APP-D03-AC01/02: exact current authored letter; no false save | Pass: whitespace/newlines preserved; null clears. Wrong date, invalid zone/URL, oversized text/action and unknown status/owner/resume/outcome keys reject; stale JSON write conflicts. Browser-form conflict has reload feedback. |
| BRL-D01 scoped owner authority; APP-D02-AC02 contribution | Pass: foreign read/write unavailable, archived write conflicts, revoked current session redirects to login without changing details. No broader board/admin permission acceptance. |
| BRL-D10-AC03 date-only contribution | Pass: `2027-03-28` and `Europe/Berlin` survive unchanged; impossible date and missing half of date/zone pair reject. History-time rendering and complete release timezone qualification remain separate. |
| APP-D02-AC03 / APP-D03-AC03 / APP-D06 contribution | Pass: edit invalidates an older actual-material review; fresh review captures real generated PDF; later detail/letter edit leaves exact captured event and PDF unchanged. Current progress remains `preparing`; no new submission event is fabricated by detail save. |

The initial four tests failed because the new route was absent (404). After implementation, focused checks pass **4 tests / 89 assertions**, exit 0. Two initial expectations were corrected to the established contracts: creation receipt replay currently returns 201, and revoked-session middleware redirects to login even for a JSON request. Those existing contracts were preserved. The temporary focused runner's trailing CRLF initially returned a shell error after green PHPUnit output; line endings were corrected and the runner rerun with exit 0.

## Browser observations

Only `rf-local-f8256550` development data was used: a new uniquely named application under the existing synthetic `@fixture.invalid` account and resume. Chrome observed sign-in → new details form → invalid timezone feedback retaining authored text → successful valid save and visible confirmation → reload with exact multiline authored letter, URL, action and date/zone → actual-material page with its new edit-details link and progress still `preparing`, with no complete actual record.

The native date control did not retain the generic locator-fill input. The documented native set-value API with ISO `2027-03-28` succeeded; no DOM mutation or hidden form submission was used. This is recorded as an automation-control limitation, not a product date-validation defect. Server tests independently exercise valid/invalid dates.

Desktop Light and narrow Dark were visually inspected in one bounded pass. At requested 390px width, actual client/scroll widths were both **375px**, with no horizontal overflow. Existing workspace typography, controls, theme tokens, focus styles and native date input were retained. Original Light and default viewport were restored. Mechanical UI detector returned `[]`; no unrelated browser tabs or real account data were changed.

## Review and remaining gate

Root review covers exact owner/current-session authority, version sharing with preparation/capture, whitelist/mass-assignment denial, plain-text rendering, recorded-only HTTP(S) URL, date-only pair validation, creation-replay compatibility, historical-copy preservation and browser save/conflict feedback. Advisor preflight was unavailable (persisted parent runtime unavailable); no independent advisor consultation is claimed.

Full Core `app-entrypoint check` passed with exit 0: **349 tests / 6,778 assertions**, Pint **253 files**, PHPStan **no errors**. Guarded local `Up` built both applications successfully. Exact final-head hosted CI remains required before review/merge. Next #16 work remains the cross-resume application overview/current-association flow and explicit manual progress/history, followed by final actual-material integration acceptance. The broad linked APP/BRL domains are not blanket passes from this slice.
