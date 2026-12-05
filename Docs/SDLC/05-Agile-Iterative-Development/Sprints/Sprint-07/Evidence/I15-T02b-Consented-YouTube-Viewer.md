# I15-T02b — separately consented selected YouTube delivery

## Candidate and environment

Branch `feat/15-consented-youtube-viewer`, based on merged PR #120 at `623c21e211d9d88725199a4d4eb81a9605e59478`. The PR records the exact final head and hosted CI. #15 stays Open / In Progress in Sprint 07. See [viewer contract](../../../../04-System-Design/03-Low-Level-Design/I15-Consented-YouTube-Viewer.md).

Environment: existing guarded local Core Docker service; feature tests use synthetic accounts and `resumefolio_core_test`. Browser setup uses a uniquely named new source/publication in the existing synthetic `@fixture.invalid` account, through domain services under the development target guard. No real account's credentials or data were changed. No provider account login is used.

## Executed evidence

Initial public-seam test failed with 422 because `includeYoutube` was unsupported. The additive migration defaults every existing text/file link to no video scope; no old link is implicitly expanded.

| Criterion contribution / case | Expected and observed result |
| --- | --- |
| ACC-D02-AC02, ACC-D03-AC01/02/03; exact selected employer context | Only explicitly opted-in, publication-selected names/local player/watch routes appear. Owner login alone, no proof, another share and unselected/malformed IDs cannot load or redirect. No private library enumeration or provider URL appears in the initial selected-list DTO. |
| Legacy scope, replay and consent | Text-only and file-enabled creation receipts replay with the prior command shape and keep video metadata absent. Changed scope conflicts; file-only/video-only inputs cannot collide. Password/disable update input cannot upgrade scope. Opted-in replay has one effect and its existing share-creation audit records consent flags. |
| ACC-D06-AC01/02/03 shared-context contribution | Password admission permits the selected video without workspace login; no proof, wrong scope and revoked/expired proof deny future Core requests. Password change/disable deny prior-proof full/HEAD/range/conditional player/watch requests with no Location or ETag. Suspension, source archive and publication withdrawal also deny current endpoints. No revocation of public external knowledge or private-workspace grant is claimed. |
| Exact publication/language and no redirect bypass | Later draft deselection does not rewrite the retained selected identity. Changed snapshot URL, wrong stored language or missing actual association is unavailable. Query input cannot replace the canonical watch destination. |
| Safe display and external boundary | Label HTML is escaped by Blade; fixed provider URL, sandbox and restricted CSP are asserted. Server HTTP client performs no provider request. Initial page has no iframe/provider embed; explicit local frame loading is separate from listing the video. A share-specific opaque key resets local load consent across share identities. |

Focused `SharedPublicationYoutubeTest` passed **9 tests / 271 assertions**. Full Core checks passed **342 tests / 6,454 assertions**, Pint **251 files**, PHPStan **no errors**, exit 0. Guarded `Up` passed the additive development migration, TypeScript/frontend build and all **3 existing sharing-fragment tests**. Mechanical detector returned `[]` for the two changed React pages. `git diff --check` and local evidence links pass. After the static frame-layout correction, the final focused suite again passed **9 tests / 271 assertions**; hosted CI must validate the exact combined candidate before review/merge.

Chrome observed owner sharing with both scope choices initially unchecked → separate YouTube-only opt-in → new link → owner sign-out → password admission without account. Before load, DOM contained **0 iframes and 0 YouTube thumbnail images**. **Load YouTube player** opened the guarded local document and fixed privacy-enhanced selected provider frame. The provider displayed the selected Google for Developers sample; clicking play showed playback controls and later changing spoken subtitles, demonstrating actual playback in this observed environment. Controls auto-hide, so a subsequent mute-button locator was no longer present; unloading immediately removed the frame. **Unload player** restored **0 iframes**. No external availability guarantee is inferred.

Desktop light and narrow dark views were inspected. At a requested 390px viewport, document content/client widths both measured **375px**, with no horizontal overflow. A small inline-frame baseline overflow was corrected using block layout/hidden body overflow; one confirmation pass measured wrapper body client/scroll heights both **394px**. The second pass did not redesign the interface. Viewport and original Light appearance were restored. One stale browser attachment was recovered with a fresh tab in the same Chrome instance; no product defect was hidden by that recovery.

For browser revocation, the existing viewer proof was confirmed still usable after the synthetic owner logged in. Owner then disabled this link through its UI. Opening the exact former local player path displayed the generic unavailable response and no provider frame. Automated tests separately prove both player and watch/HEAD/range/conditional denial and lack of Location. Unrelated browser tabs were untouched; the newly created synthetic sharing link ends disabled.

## Review and disposition

Root review covers default-false migration compatibility, non-colliding legacy command fingerprints, independent immutable scope, current viewer guard, exact owner/association/language/snapshot identity, safe derived destinations, escaped shell/CSP/sandbox, explicit load/unload, key reset and bounded cache/denial responses. Completion advisor preflight returned parent runtime unavailable; no independent consultation is claimed. No blocking finding remains within this contribution, subject to final exact-head CI.

This contributes to #15's selected-media authority and future-retrieval revocation criteria; it does not mark its entire linked ACC/PDF register accepted. Remaining owner-change/fresh-viewer/media/PDF browser matrix and final criterion/package reconciliation are still required. #15, Sprint 07 and M-05 remain open. No access statistics, production deployment or general manual-application workflow is included.
