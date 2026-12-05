# I15-T03 — integrated protected-sharing verification

## Candidate and disposition

Product revision: **`fe44ef6ecfd78a78dac97cf263cb4b22a3cb4fa1`**, merged PR #121. This candidate adds tests and evidence only, on branch `test/15-integrated-sharing-acceptance`; its PR identifies the exact test/document head and hosted CI. Verification date: 2026-12-05. #15 remains Open / In Progress pending acceptance review and merge. The browser-download limitation was resolved by the supplemental check below. No Sprint 07 or M-05 completion is asserted.

The accepted dependencies are #12/#13 ([Sprint 05](../../Sprint-05/Evidence/Sprint-05-Closeout.md)) and #14/#40 ([Sprint 06](../../Sprint-06/Evidence/Sprint-06-Closeout.md)). Earlier #15 contributions remain identifiable: [text](I15-T01a-Protected-Publication-Text.md), [files/PDF](I15-T02a-Selected-Viewer-Delivery.md), [YouTube](I15-T02b-Consented-YouTube-Viewer.md). Exact merged product CI [47507080895](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/47507080895) passed before this additional integration suite.

## Automated integration results

`Application/Core/tests/Feature/ProtectedSharingAcceptanceTest.php` adds three actual HTTP/domain integration journeys. Guarded Docker Core uses PHP 8.4 / MySQL 8.4, isolated `resumefolio_core_test`, synthetic accounts, real admitted PDFs/text and real trusted PDF rendering. Transactions contain test data; the existing renderer failure is deliberately injected at its producer boundary. Throttling is disabled only in these integration tests; the existing password-limit test remains enabled in its own suite.

| Journey / expected result | Observed result |
| --- | --- |
| Fresh EN viewer, exact generated/uploaded PDF and selected text/YouTube; no account or private-workspace authority | Pass: exact response bytes, guest context, private routes denied; DE artifact substitution denied. |
| Owner changes password through HTTP; fresh previous password fails, fresh new password works, old proof fails | Pass: 422 / successful eligible admission / 403 respectively. New context changes the video consent key. |
| Disable EN link; page, PDF, text, player and watch reject old proof including HEAD/range/conditional requests | Pass: JSON 403, no Location/ETag; normal HTML page redirects to admission. Fresh current-password admission fails. Independent DE link still delivers its exact PDF. |
| EN both versus DE uploaded-only | Pass: independent exact EN/DE bytes; disabled generated DE has no fallback to EN; wrong-language and wrong-producer IDs deny. |
| Profile edit, draft deselection, replacement PDF and new publication with neither mode | Pass: old publication retains reviewed identity/text/selection/policy; new link reflects only the new explicit publication and denies both PDF IDs; DE unchanged. |
| Actual material capture followed by changes and withdrawal | Pass: exact historical event and PDF stay unchanged; referenced artifact retirement conflicts; withdrawn old publication rejects fresh share admission while the newer link works. |
| DE generated variant missing → processing → failed → deliberate retry | Pass: each unavailable state has null URL, never substitutes EN or hides the still-valid DE upload; real retry delivers exact new generated DE bytes. |

Focused runner passed **3 tests / 235 assertions**. Full `docker exec rf-local-f8256550-core-1 app-entrypoint check` passed **345 tests / 6,689 assertions**, Pint **252 files**, PHPStan **no errors**. No production source, schema, permission, CI policy or assertions were weakened. Initial fixture failures were corrected: text admission requires `.txt`, and normal HTML revoked-page behavior is a redirect rather than the JSON denial response. Those were test expectations, not product defects.

The full suite also executes `ProtectedPublicationShareTest` (9 tests), `SharedPublicationFilesTest` (11 tests) and `SharedPublicationYoutubeTest` (9 tests): wrong/no proof, foreign owner commands, all four modes, unselected IDs, corrupt bytes, current lifecycle/expiry, a real byte-verification revocation race, full/HEAD/range/conditional denial, legacy default-false scope and canonical/escaped consented provider delivery.

## Fresh Chrome observations

Only local `rf-local-f8256550` development data was used. A uniquely named synthetic EN/DE publication was created through guarded domain services. The owner UI created EN files+YouTube and DE files-only links, then signed out. Both new synthetic links were subsequently disabled through the guarded domain service (2 confirmed); no fixture or downloaded file was deleted. No real account data or credentials were changed. Initial Light appearance remained unchanged, and unrelated tabs were untouched.

1. Link/password admission opened EN selected text, exact-language PDF choices, selected text/image/audio/video files and the separately consented YouTube control without account login.
2. The generated EN PDF actually downloaded: **16,652 bytes**, SHA-256 **`f71e5bbdc346488721c37506dacbed8cc681569af2a2919c34c036e2176de11c`**. Local downloaded bytes match the admitted generated artifact's fixture digest.
3. Selected normalized PNG loaded at **16px** natural width. Native UI play controls completed MP3 (**0.300s**), H.264 MP4 (**0.300s**) and WebM (**0.308s**) with `ended=true`, `readyState=4`, no media error. Read-only DOM observations followed actual UI clicks; no scripted playback or synthetic provider response was used.
4. Fresh DE admission displayed German text, only **Download uploaded PDF · German**, and **Generated PDF: not enabled by the owner**. EN links, selected EN media and YouTube controls were absent.
5. **Partial browser-download result:** the uploaded EN PDF's download helper timed out; direct activation visibly returned Chrome **ERR_BLOCKED_BY_CLIENT**. A later text download helper also timed out. No browser protection was bypassed, and these are not recorded as successful downloads. The cause was not established by that run; this observation alone did not establish a product defect. Exact uploaded EN/DE/text response bodies and denial paths pass the HTTP integration suite. The subsequent actual-download check below resolves this follow-up without changing product code or browser security.

The prior file slice records a successful 17,456-byte generated browser download and post-disable denial; the YouTube slice records actual provider playback, explicit unload, narrow/dark layout and owner-disable denial. Those historical observations supplement this run; they are not relabelled as fresh reruns. New password rotation and all delivery revocation checks above are automated HTTP evidence, not claimed browser password-change actions.

## Supplemental browser-download check — resolved

On the same merged product revision, two new temporary links were created through guarded domain services for the same synthetic EN/DE publications. Fresh guest admission succeeded. Using the normal visible PDF link click with the documented browser download event (instead of the media-download helper) downloaded both uploaded PDFs. Selected text opened as exact inline content; the existing `?download=1` endpoint then downloaded that same file. Navigation reported an aborted document load because it became a download; the completed download event and actual local file independently establish success. No browser settings, security controls or product code changed. The prior helper timeout/client-block observation remains historical and its precise cause is not asserted.

| Actual downloaded file | Bytes | SHA-256 matched admitted fixture |
| --- | --- | --- |
| Uploaded English PDF | 611 | `1b106640c50f32186eedd5088475cfd15f76b9de4cf98c2513c9806a32598e7a` |
| Uploaded German PDF | 612 | `0679776e525dd57f62cfe7e5b9d9fb8b1619a9daf1f3a8133f784b220ad93dce` |
| Selected text | 36 | `8d7ed7e22004695e0d5bbf63bf8bbac7b18b7b2867b6fab69f23552ad3221e72` |

Both temporary links were disabled through the guarded domain service afterward (2 confirmed). Downloaded files remain untouched. This resolves the earlier Partial browser result; it is bounded Chrome evidence, not a claim about every client or release-wide qualification.

## Criterion scope ledger

This accounts for all **62 ACC/PDF locators** linked by #15, plus MVP-AC02. Slash suffixes enumerate exact AC numbers. A scoped pass covers only the named sharing contribution. Retained domain references are not blanket acceptance of board, administration, verification-mail or release features. The original descriptions remain in the [criterion register](../../../../02-Requirements-Engineering/03-Requirements-Traceability-Matrix/02-Criterion-Coverage.md).

| Exact linked locators | Result, evidence and retained owner |
| --- | --- |
| ACC-D01-AC01/02/03 | Account foundation accepted under #10; current fresh viewer remains guest and cannot acquire a private account context. No new identity system acceptance. |
| ACC-D02-AC01/02 | Existing account navigation remains #10; sharing direct requests never imply workspace authority. ProtectedPublicationShareTest and new integration private-route denials pass. |
| ACC-D03-AC01/02/03 | Pass for owner-only share management and selected representation read/ID authorization across the three sharing suites. Broader role/resource matrix remains #19/#24. |
| ACC-D04-AC01/02/03 | Pass for selected-share scope, unrelated publication/files and private workspace boundaries. General mail/board/repository isolation retains its own package owners. |
| ACC-D05-AC01/02/03 | Board-specific grants are #19, not implemented or accepted by an employer password link. No board acceptance claimed. |
| ACC-D06-AC01/02/03 | Pass: eligible link/password admits guest, missing/wrong proof denies, no private workspace upgrade. Fresh Chrome EN/DE and HTTP suites. |
| ACC-D07-AC01/02/03 | Pass for backend exact file/PDF identity, variant/language/mode and changed-ID denial; browser uploaded/text downloads also pass the supplemental check. |
| ACC-D08-AC01/02/03 | Pass: foreign commands deny; fresh disabled-link/current-password and old-password/new-password HTTP matrix is explicit. |
| ACC-D09-AC01/02/03 | Administrative grants retain #10/#24 evidence and remaining resource-matrix owners. Sharing supplies no administrator bypass; no new administrative acceptance. |
| ACC-D10-AC01/02 | Role/membership management remains #19/#24; viewer proof adds no role or management grant. |
| ACC-D11-AC01/02 | Verification-mail/factor failure remains #5/#10; share errors/limits expose no password/token in feedback in existing sharing tests. No mail-provider test claimed. |
| ACC-D12-AC01/02/03 | Pass for viewer leave/expiry, account suspension, share revocation and independent eligible links in sharing suites/new integration. Membership scope retains #19; account semantics retain #10. |
| PDF-D01-AC01/02/03 | Producer/layout accepted #14. Current viewer exact generated bytes and missing/processing/failed/retried availability pass. Full release client/workload qualification remains #26. |
| PDF-D02-AC01/02/03 | Producer input validation accepted #14. Current EN/DE exact association, replacement independence and historical-copy preservation pass integration; browser uploaded downloads also pass the supplemental check. |
| PDF-D03-AC01/02/03 | Pass for backend four modes, independent resume/language settings and exact variant delivery in SharedPublicationFilesTest plus new integration. Chrome EN both/DE uploaded-only options observed; both uploaded downloads are verified in the supplemental check. |
| PDF-D04-AC01/02/03 | Pass: fresh correct-password guest access, wrong/missing proof denial and no unrelated/private-resource authority. |
| PDF-D05-AC01/02/03 | Pass for backend direct URL, disabled mode, substituted IDs and exact streamed bytes; generated browser bytes match. Uploaded/text browser downloads pass the supplemental check. |
| PDF-D06-AC01/02/03 | Pass: owner-only commands, fresh disabled-link denial and fresh old/new password eligibility in actual HTTP requests. |
| PDF-D07-AC01/02/03 | Pass: retained publication does not silently follow draft/profile edits; exact generated language/state, deliberate retry and immutable actual captured set verified. |
| PDF-D08-AC01/02/03 | Pass: owner/viewer copy warning and no receipt claim observed; exact captured PDF survives later replacement and withdrawal in integration. |
| PDF-D09-AC01/02/03 | Producer invalid/size/replacement cases remain accepted #14; viewer failed/processing states and corrupt-byte/conditional/generic-denial cases pass current suites. The earlier browser client block is retained historically and the supplemental downloads pass. |
| PDF-D10-AC01/02 | Pass for link withdrawal/revocation versus separately retained actual material/reference-safe retirement. AC03 is withdrawn from scope and is not included in the linked 62. |
| MVP-AC02 | Pass for exact selected backend image/audio/video/text/PDF and range/other-share denial, using real admissions. Current PNG/native playback and generated download supplement earlier publication and consent evidence; uploaded/text browser downloads also pass the supplemental check. |

## Review and next gate

Root review found no blocking defect in the added tests: assertions cross HTTP authorization and actual byte boundaries, distinguish fresh admission from old proof, and avoid using owner login as sharing authority. Completion advisor preflight was unavailable (persisted parent runtime unavailable); no independent advisor review is claimed.

Engineering checks pass locally and the initial test/evidence head `6c749cb1a83abd21be548f26b5c6353b3440b33c` passed hosted CI 47513769681 (Core 345 / 6,689; Forge 50 / 310; formatting, static analysis, both builds and isolation). The supplemental browser result resolves the remaining runtime gap. Root acceptance review finds no blocking issue: I15-T01/T02/T03 demonstrate the selected package outcome. Acceptance takes effect after this final evidence revision passes CI and PR #122 is merged; the PR/issue records those exact revisions and observed results. Then reconcile #15 and assess M-05 against its integrated outcome. #16's general manual-progress workflow and whole Sprint 07 remain separate.
