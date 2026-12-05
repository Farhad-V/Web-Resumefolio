# Sprint 07 — integrated acceptance

## Candidate and decision

Final #16 branch `feat/16-complete-manual-progress` is based on reviewed PR #124 merge **`5e7db745fec1affb478f917239b1d9dd267a43be`**. Its [post-merge CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/47541346481) passed. The final completion PR records its exact head, review/merge decision and exact merged-revision CI. The acceptance below takes effect after those gates pass; #16 stays active until then. No release or deployment is asserted.

Sprint scope is #15 and #16. #15 is already accepted / Done via [its integrated ledger](I15-T03-Integrated-Acceptance.md), merged in PR #122 as `e87409adfddfbcf8ce313a5e23f09896a6102eb7` with [passing merged CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/47520121380). #16's foundations are [current details](I16-T01a-Private-Application-Details.md), reviewed PR #123 / `336d77610c701fb9feb2e9e311d8a93aec6a8dea` / [merged CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/47531029780), and [overview/association](I16-T01b-Application-Overview.md), reviewed PR #124 above. Their earlier pending-scope notes remain historical; this record reconciles the complete package.

## #16 task acceptance

| Task | Demonstrated outcome and evidence |
| --- | --- |
| I16-T01 | Owner-only actual application list, company/opportunity, recorded URL, exact authored letter, action/date/timezone, independent preparation without a resume, explicit owned association and stale/current-session checks. ApplicationDetailsTest, ApplicationOverviewTest and final ApplicationProgressTest; real Chrome creation/edit/readback. |
| I16-T02 | Every one of 49 status pairs, backward/reopen and deliberate same-status; optional reason; explicit confirmation; immutable actor/from/to/effective/recorded snapshots. Current Offer outcome clears on exit while accepted/declined history remains. Operation replay is one event, changed input/stale version conflicts; audit failure rolls back current state and event. ApplicationProgressTest exercises public HTTP commands and the actual database. |
| I16-T03 | Submitted succeeds with explicitly incomplete material, with no send/receipt inference. Actual capture leaves progress alone; later progress/detail/association edits preserve exact event/PDF/letter. Progress during actual verification persists while the stale capture becomes failed, reconciles and retries safely. ApplicationProgressTest plus the existing accepted #40 SubmittedMaterialsTest/DurabilityTest and #16 detail/association integration. |

Seven final focused tests initially failed at absent endpoints and then passed **7 tests / 365 assertions**, exit 0. They exercise 98 explicit commands to prove all 49 from/to pairs, actor attribution, history pagination, accepted and declined outcome exit, offset conversion at a daylight-saving boundary, current authority, unconfirmed/invalid input, no event mutation endpoint, replay/staleness, transactional audit rollback, unlinked preparation and real generated-PDF capture/failure/reconciliation.

Final guarded full Core passed with exit 0: **362 tests / 7,262 assertions**, Pint **258 files**, PHPStan **no errors**. Guarded builds/type/sharing-fragment checks passed. The completion PR records exact hosted CI before merge. Tests run only in `resumefolio_core_test`; local browser data is synthetic in guarded `rf-local-f8256550` development. No real account data or provider operation is involved. The new additive progress migration passed guarded development/test migration; old application/material data is retained.

## Browser observations

Chrome observed Applications → create a new synthetic company/role without a resume → exact multiline letter/action saved → progress page initially Preparing/no history → explicit Submitted with no complete actual set → accepted Offer with supplied effective `2026-03-29T01:30:00+01:00` → backward Preparing → deliberate Preparing-to-Preparing. Four distinct records, accepted outcome snapshots and the incomplete-material notice survived reload. Effective `2026-03-29T00:30:00Z` rendered as **01:30 Europe/Berlin**, separately from December server-recorded time. No ordinary load or unrelated save added history. The first label-based select locator did not resolve; the observed semantic combobox locator succeeded, with no scripted form submission or DOM mutation.

One bounded desktop Light/narrow Dark pass observed the controls/history and readable incomplete-material guidance. Narrow content/client widths were **375px / 375px** at requested 390px. Original Light/default viewport were restored; detector returned `[]`. Transient recording controls settled to the saved four-event history and unchecked confirmation. No unrelated tabs or records were deleted.

## Criterion scope ledger

Every linked #16 locator is accounted for below: **47 BRL/APP locators**, plus MVP-AC01/06. Slash suffixes enumerate exact AC numbers. Scoped passes do not accept unrelated board/admin/provider/release clauses. Read original descriptions in the [criterion register](../../../../02-Requirements-Engineering/03-Requirements-Traceability-Matrix/02-Criterion-Coverage.md).

| Exact linked locators | Accepted contribution / retained owner |
| --- | --- |
| BRL-D01-AC01/02/03 | Pass for own application/detail/progress/material read/write, foreign/admin-no-ownership and revoked-session denial. Board grants and generic lifecycle administration retain #19/#24. |
| BRL-D02-AC01/02/03 | Profile/resume independence accepted #12; current application association and exact actual material remain separate after source edits/archive under #40/#16 integration. Generic resource lifecycle retains #24. |
| BRL-D03-AC01/02/03; BRL-D04-AC01/02/03 | Sharing/published selection/direct authorization and retained-copy warning accepted #15. Application progress/details do not publish or alter those grants; current versus actual material remains distinct. |
| BRL-D05-AC01/02/03 | Pass: exact immutable actual bytes/text/digest and separately recorded event; incomplete/failed capture stays truthful. #40 supplies accepted producer/capture durability. |
| BRL-D06-AC01/02/03 | Pass: version/operation conflicts, replay, actual audit rollback and capture/progress boundary; no hidden status inference. Unrelated board mutations retain #19. |
| BRL-D08-AC01/02/03 | Pass for retained actual association/reference protection after resume/source/file changes and cleanup attempts in #40/#16 suites. Generic permanent erasure/restore remains #24. |
| BRL-D10-AC01/02/03 | Pass for independent authored EN/DE material, date-only follow-up/zone, UTC effective versus recorded time, local rendering and recorded-version history ordering. No automatic translation/provider calendar. |
| APP-D01-AC01/02/03 | Pass: usable company/role, invalid input rejection, independent applications, optional current resume and prepared letter. |
| APP-D02-AC01/02/03 | Pass: explicit active owned current association, foreign/invalid denial, stable application identity and unchanged actual historical set after association change. |
| APP-D03-AC01/02/03 | Pass: exact current authored letter, no false save, separately attested historical letter unchanged after later edits. |
| APP-D04-AC01/02/03 | Pass: all 49 pairs, backward/reopen/same-status, optional reason, explicit confirmation, stale conflict and immutable attributed Offer outcome history. |
| APP-D05-AC01/02/03 | Pass: manual progress independent of incomplete/failed capture, no send/delivery inference, explicit exact-material confirmation and retry after version change. |
| APP-D06-AC01/02/03 | Pass: user-identified actual set, immutable context/PDF/letter, private exact retrieval and preserved provenance after subsequent edits. |
| APP-D07-AC01/02/03 | Pass: appended actual corrections/resubmission under #40 and immutable progress correction/reopening; failed/replayed intent cannot fabricate another completed event. |
| APP-D09-AC01/02 | Pass for foreign/revoked-session denial, archived current-write denial and protected actual references under unlink/association/source changes. Generic lifecycle UI and deliberate erasure remain #24. |
| MVP-AC01 | Pass for selected private profile/resume/media/publication/sharing/application demonstration across accepted #15 foundations and final #16 journeys; future workflow/provider features remain excluded. |
| MVP-AC06 | Pass for local atomic/replay/audit rollback and actual process-kill/reference/capture evidence inherited from #40, plus new real progress/capture failure boundary. Machine/power-failure and full deployment qualification remain #26/#28. |

## Review and disposition

Root review found no blocking issue in migration compatibility, owner/session authority, operation fingerprints, version ordering, timestamp bounds, default/effective time, Offer snapshot constraints, explicit confirmation, nullable preparation and captured-history separation. Advisor preflight was unavailable (persisted parent runtime unavailable); no independent advisor review is claimed.

After final candidate CI, review/merge and merged-revision CI pass, accept #16's common completion and I16-T01/T02/T03 checklists and move it to Done. Together with accepted #15, this completes Sprint 07's selected outcome. M-06 is eligible for separate outcome reconciliation if its actual issue set has no other remaining obligation. Do not start Sprint 08 or assert release-wide qualification through this closeout.
