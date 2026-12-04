# Sprint 05 acceptance closeout

Assessed 2026-12-04 on merged revision `0bba2b0181dc9f74d05c5a701cc8f48662fab05b` (PR #107). Scope: usable private workspace/shell, owner profile and independent EN/DE drafts, and private media admission/selection/retirement. This is completion of that Sprint's owner-foundation outcomes, not acceptance of sharing, actual submitted sets or release-wide G5.

## Decision and evidence

| Card / task | Evidence and observed outcome | Disposition |
| --- | --- | --- |
| #11 I11-T01 | PR #90 actually merged as `e67b24b42b9396a7f1d207fe109278e2ad12463a`; WorkspaceTest covers admitted/private context, owned counts, safe Forge origin and truthful unavailable states. E1/E2 record real pending/failure/recovery, theme and keyboard behavior. | Accept owner shell |
| #11 I11-T02 | E3 records actual native Chrome 200% zoom, shared-shell disclosure/skip focus, keyboard operations and 320px reflow. Source-equivalence comparison of WorkspaceShell.tsx, ThemeSwitch.tsx, app.tsx, app.css and app.blade.php from PR #102 merge `7e6e3040b9f1d65532024b844b3107ad81cb18d3` through the assessed merge has no differences. | Accept bounded shell navigation/zoom; full engine/assistive matrix stays #26 |
| #12 I12-T01/T02 | PR #91 merged as `4b44fa09fb4943e67c5010c01737206bf8ad664d`; OwnershipTest and ResumeDraftTest cover actual owner editing, selected source copy/apply, omissions, overrides, distinct resumes and manual languages. | Accept private profile/drafts |
| #12 I12-T03 | Existing ResumeDraftTest exercises source edits/read-only comparison/explicit selected apply, invalid/stale saves, direct-ID/admin/session denial; saving/applying emits no publication. AtomicPublicationTest separately exercises explicit confirmed publication, stale review, retained earlier text/files after later edits, EN/DE pointers and rollback. See E4/E6 and exact scope ledger. | Accept draft lifecycle/separate publication intent; actual submitted sets remain #16/#40 |
| #13 I13-T01 | PRs #92/#93/#96/#97/#98 plus integrated #100 cover selected TXT/Markdown, JPEG/PNG/WebP, PDF, MP3/MP4/WebM and canonical YouTube, with bounded validation/quarantine, current quota and real bytes. | Accept selected-format admission |
| #13 I13-T02 | #94/#100 cover private owner/admin/session/locale/direct/full/HEAD/range boundaries, independent selection and no upload/publication coupling. E3 checks real browser/keyboard interaction. Retained-device failure #99 was repaired through merged #101 and verified without replacing bytes. | Accept private delivery/association |
| #13 I13-T03 | #95 and durability tests cover actual associations, marker loss, kill/retry, committed deletion fence, protected bytes and exact attributable settlement. E6 adds retained publication/file/YouTube retirement denial after draft deselection. | Accept private/reference-safe retirement; submitted-set policy and uncertain publication settlement remain #16/#40 |

Fresh guarded Docker rebuild succeeded. Final Core check on the assessed merged source passed **249 tests / 4,214 assertions**, Pint **214 files**, PHPStan **no errors**, exit 0. [Merged-revision hosted CI](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/47295940336) passed both applications. No new runtime tests, source change, migration or user-data edit is introduced by this documentation closeout. Existing acceptance tests were read before rerunning them.

The earlier issue text incorrectly treated PR #90 as unmerged and PR #102 as waiting for merge. Both are merged. The attempted extra native browser inspection was stopped when the tool could not confidently identify Chrome's current URL; that stopped attempt supplies no new browser pass. The follow-up resumed with availability discovery only. E3 already provides the actual zoom evidence on the unchanged shared shell; no browser policy is bypassed and no CSS/viewport resize is substituted for native zoom. Repeating completed playback/keyboard/zoom checks is unnecessary without a source change or new failure.

## Evidence index

- **E1**: [Shell contract](../../../../04-System-Design/03-Low-Level-Design/I11-Private-Workspace-Shell.md) and [I11 runtime evidence](I11-T01.md), plus WorkspaceTest.
- **E2**: [Light/dark behavior and measured contrast](I11-Themes.md).
- **E3**: [Merged PR #102 media/keyboard/native-zoom evidence](I13-G5-Media-Compatibility.md). This exercises the same shared shell; it is bounded browser evidence, not WCAG/cross-engine certification.
- **E4**: [Independent profile/draft evidence](I12-Drafts.md), OwnershipTest and ResumeDraftTest.
- **E5**: [Integrated media](I13-Integrated-Media-Acceptance.md), [retained-device reconciliation](I99-Retained-Media-Device-Reconciliation.md), format evidence in this folder, IntegratedPrivateMediaTest, StorageReservationTest and ArtifactRetirementDurabilityTest.
- **E6**: [Merged reviewed publication evidence](../../Sprint-06/Evidence/I40-T01a-Atomic-Publication.md), AtomicPublicationTest and [publication contract](../../../../04-System-Design/03-Low-Level-Design/I40-Atomic-Publication.md).

## Remaining owners — obligations preserved

- **#14 / PR #108**: generated/uploaded publication-PDF distinctions, including the open provenance correction, remain Sprint 06 work. They do not reopen private upload admission.
- **#15**: password-link/employer authorization, selection and disabled-download enforcement on every direct route remain pending. Owner-only tests are not employer acceptance.
- **#16/#40**: actual submitted-set capture, preserved cover-letter/application history and interrupted/uncertain publication/capture settlement remain pending. Publication history is not submitted history.
- **#26**: independent browser/engine and assistive checks, physical audible output, maximum-size/duration media and release-wide workload/WCAG/resource measurements remain unverified. Existing bounded contrast/keyboard/zoom observations are input, not a full G5 pass.
- **#19/#20/#22/#24/#28/#39**: board/repository/collaboration, audit/lifecycle administration, release operator walkthrough and Core/Forge API behavior retain their existing owners.

These are already distinct backlog obligations; their ownership is clarified, not newly deferred or waived. Sprint 05 closes only the owner-foundation tasks above. Milestones M-04/M-05 and release gates are not declared complete by closing these cards.

## Linked-criterion scope ledger

Each exact locator linked by #11/#12/#13 is retained below. A scoped pass covers only the named owner-foundation behavior; clauses assigned to another existing issue stay pending there. No deferred/withdrawn clause is reactivated and no broad criterion is upgraded to an end-to-end MVP pass by this closeout.

| Criterion | Linked cards | Scoped evidence and remaining owner |
| --- | --- | --- |
| AFO-D01-AC01 | #13 | Storage policy/current-authority baseline belongs to completed #41; full administrative content/audit surfaces remain #24. |
| AFO-D01-AC02 | #13 | Storage policy/current-authority baseline belongs to completed #41; full administrative content/audit surfaces remain #24. |
| AFO-D01-AC03 | #13 | Storage policy/current-authority baseline belongs to completed #41; full administrative content/audit surfaces remain #24. |
| AFO-D02-AC01 | #13 | Application/physical admission limits and non-secret setup baseline belong to #41; deployment envelope acceptance remains #26/#28. |
| AFO-D02-AC02 | #13 | Application/physical admission limits and non-secret setup baseline belong to #41; deployment envelope acceptance remains #26/#28. |
| AFO-D02-AC03 | #13 | Application/physical admission limits and non-secret setup baseline belong to #41; deployment envelope acceptance remains #26/#28. |
| AFO-D03-AC01 | #13 | Format/size/pixel/byte boundaries and client-size distrust pass format-specific tests/E5. |
| AFO-D03-AC02 | #13 | Format/size/pixel/byte boundaries and client-size distrust pass format-specific tests/E5. |
| AFO-D03-AC03 | #13 | Format/size/pixel/byte boundaries and client-size distrust pass format-specific tests/E5. |
| AFO-D04-AC01 | #13 | Quota/charge/replay/concurrent-admission contribution passes StorageReservationTest and E5; workload-wide capacity remains #26. |
| AFO-D04-AC02 | #13 | Quota/charge/replay/concurrent-admission contribution passes StorageReservationTest and E5; workload-wide capacity remains #26. |
| AFO-D04-AC03 | #13 | Quota/charge/replay/concurrent-admission contribution passes StorageReservationTest and E5; workload-wide capacity remains #26. |
| AFO-D05-AC01 | #13 | Supported admitted samples, invalid-type quarantine and explicit failures pass E5/E3; full maximum-duration/engine compatibility remains #26. |
| AFO-D05-AC02 | #13 | Supported admitted samples, invalid-type quarantine and explicit failures pass E5/E3; full maximum-duration/engine compatibility remains #26. |
| AFO-D05-AC03 | #13 | Supported admitted samples, invalid-type quarantine and explicit failures pass E5/E3; full maximum-duration/engine compatibility remains #26. |
| AFO-D06-AC01 | #13 | Private owner/admin/direct/range denial passes E5; legitimate employer/collaboration contexts remain #15/#19. |
| AFO-D06-AC02 | #13 | Private owner/admin/direct/range denial passes E5; legitimate employer/collaboration contexts remain #15/#19. |
| AFO-D06-AC03 | #13 | Private owner/admin/direct/range denial passes E5; legitimate employer/collaboration contexts remain #15/#19. |
| AFO-D07-AC01 | #13 | Durable incomplete/failed media, associated output and reference protection pass E5/ArtifactRetirementDurabilityTest; submitted capture remains #16/#40. |
| AFO-D07-AC02 | #13 | Durable incomplete/failed media, associated output and reference protection pass E5/ArtifactRetirementDurabilityTest; submitted capture remains #16/#40. |
| AFO-D07-AC03 | #13 | Durable incomplete/failed media, associated output and reference protection pass E5/ArtifactRetirementDurabilityTest; submitted capture remains #16/#40. |
| AFO-D08-AC01 | #13 | Failed replacement and private association independence pass E5; immutable publication contribution E6; actual submitted-copy replacement remains #16/#40. |
| AFO-D08-AC02 | #13 | Failed replacement and private association independence pass E5; immutable publication contribution E6; actual submitted-copy replacement remains #16/#40. |
| AFO-D08-AC03 | #13 | Failed replacement and private association independence pass E5; immutable publication contribution E6; actual submitted-copy replacement remains #16/#40. |
| AFO-D09-AC01 | #13 | Explicit private complete/failed/incomplete states and safe feedback pass E5; release threshold warning policy/measurement remains #24/#26. |
| AFO-D09-AC02 | #13 | Explicit private complete/failed/incomplete states and safe feedback pass E5; release threshold warning policy/measurement remains #24/#26. |
| AFO-D09-AC03 | #13 | Explicit private complete/failed/incomplete states and safe feedback pass E5; release threshold warning policy/measurement remains #24/#26. |
| AFO-D10-AC01 | #13 | Actor/target/outcome and secret-safe admission audit contribution covered by existing identity/storage/media tests; protected audit administration remains #24. |
| AFO-D10-AC02 | #13 | Actor/target/outcome and secret-safe admission audit contribution covered by existing identity/storage/media tests; protected audit administration remains #24. |
| AFO-D10-AC03 | #13 | Actor/target/outcome and secret-safe admission audit contribution covered by existing identity/storage/media tests; protected audit administration remains #24. |
| AFO-D11-AC01 | #13 | Attributed retirement, marker/reference protection and kill/retry boundaries pass E5; actual submitted-reference integration remains #16/#40. |
| AFO-D11-AC02 | #13 | Attributed retirement, marker/reference protection and kill/retry boundaries pass E5; actual submitted-reference integration remains #16/#40. |
| AFO-D11-AC03 | #13 | Attributed retirement, marker/reference protection and kill/retry boundaries pass E5; actual submitted-reference integration remains #16/#40. |
| AFO-D12-AC01 | #13 | Candidate/configuration and unexecuted limitations recorded E5; release operator walkthrough remains #28; deferred AC03 stays deferred. |
| AFO-D12-AC02 | #13 | Candidate/configuration and unexecuted limitations recorded E5; release operator walkthrough remains #28; deferred AC03 stays deferred. |
| BRL-D01-AC01 | #12 | Private direct-ID/admin denial passes E1/E4/E5; board collaboration/lifecycle authority remains #19/#24. |
| BRL-D01-AC02 | #12 | Private direct-ID/admin denial passes E1/E4/E5; board collaboration/lifecycle authority remains #19/#24. |
| BRL-D01-AC03 | #12 | Private direct-ID/admin denial passes E1/E4/E5; board collaboration/lifecycle authority remains #19/#24. |
| BRL-D02-AC01 | #12 | Independent drafts and selected source apply pass E4; actual submitted-copy source-removal semantics remain #16/#40. |
| BRL-D02-AC02 | #12 | Independent drafts and selected source apply pass E4; actual submitted-copy source-removal semantics remain #16/#40. |
| BRL-D02-AC03 | #12 | Independent drafts and selected source apply pass E4; actual submitted-copy source-removal semantics remain #16/#40. |
| BRL-D03-AC01 | #12 | Private selected associations pass E5; PDF settings #14 and employer selected/direct retrieval #15 remain. |
| BRL-D03-AC02 | #12 | Private selected associations pass E5; PDF settings #14 and employer selected/direct retrieval #15 remain. |
| BRL-D03-AC03 | #12 | Private selected associations pass E5; PDF settings #14 and employer selected/direct retrieval #15 remain. |
| BRL-D04-AC01 | #12 | Sharing disable/password/session/copy-possession semantics remain #15. |
| BRL-D04-AC02 | #12 | Sharing disable/password/session/copy-possession semantics remain #15. |
| BRL-D04-AC03 | #12 | Sharing disable/password/session/copy-possession semantics remain #15. |
| BRL-D05-AC01 | #12 | Actual submitted-copy preservation, identification and incomplete capture remain #16/#40. |
| BRL-D05-AC02 | #12 | Actual submitted-copy preservation, identification and incomplete capture remain #16/#40. |
| BRL-D05-AC03 | #12 | Actual submitted-copy preservation, identification and incomplete capture remain #16/#40. |
| BRL-D06-AC01 | #12 | Validated/stale/repeated private saves and interrupted media processing pass E4/E5; atomic publication contribution passes E6; actual submitted capture remains #16/#40. |
| BRL-D06-AC02 | #12 | Validated/stale/repeated private saves and interrupted media processing pass E4/E5; atomic publication contribution passes E6; actual submitted capture remains #16/#40. |
| BRL-D06-AC03 | #12 | Validated/stale/repeated private saves and interrupted media processing pass E4/E5; atomic publication contribution passes E6; actual submitted capture remains #16/#40. |
| BRL-D08-AC01 | #12 | Private association removal and attributed cleanup pass E5; preserved actual submitted references remain #16/#40. |
| BRL-D08-AC02 | #12 | Private association removal and attributed cleanup pass E5; preserved actual submitted references remain #16/#40. |
| BRL-D08-AC03 | #12 | Private association removal and attributed cleanup pass E5; preserved actual submitted references remain #16/#40. |
| BRL-D10-AC01 | #12 | Manual EN/DE availability passes E4/E6; application event/date/timezone/history ordering remains #16. |
| BRL-D10-AC02 | #12 | Manual EN/DE availability passes E4/E6; application event/date/timezone/history ordering remains #16. |
| BRL-D10-AC03 | #12 | Manual EN/DE availability passes E4/E6; application event/date/timezone/history ordering remains #16. |
| EIF-D01-AC01 | #11 | Shell contract mapped in I11 LLD/E1; system interface/version adoption remains with #8/#28/#39. |
| EIF-D01-AC02 | #11 | Shell contract mapped in I11 LLD/E1; system interface/version adoption remains with #8/#28/#39. |
| EIF-D01-AC03 | #11 | Shell contract mapped in I11 LLD/E1; system interface/version adoption remains with #8/#28/#39. |
| EIF-D02-AC01 | #11 | Shell states, labels, keyboard, focus, contrast and reflow pass E1/E2/E3; independent engine/assistive matrix remains #26. |
| EIF-D02-AC02 | #11 | Shell states, labels, keyboard, focus, contrast and reflow pass E1/E2/E3; independent engine/assistive matrix remains #26. |
| EIF-D02-AC03 | #11 | Shell states, labels, keyboard, focus, contrast and reflow pass E1/E2/E3; independent engine/assistive matrix remains #26. |
| EIF-D03-AC01 | #11 | Owner/direct-reference shell denial passes WorkspaceTest/OwnershipTest; employer and collaboration grants remain #15/#19/#24. |
| EIF-D03-AC02 | #11 | Owner/direct-reference shell denial passes WorkspaceTest/OwnershipTest; employer and collaboration grants remain #15/#19/#24. |
| EIF-D03-AC03 | #11 | Owner/direct-reference shell denial passes WorkspaceTest/OwnershipTest; employer and collaboration grants remain #15/#19/#24. |
| EIF-D04-AC01 | #11 | Private file validation/interruption contribution passes E5 and format tests; PDF variants #14, employer paths #15, actual submitted capture #16/#40 remain. |
| EIF-D04-AC02 | #11 | Private file validation/interruption contribution passes E5 and format tests; PDF variants #14, employer paths #15, actual submitted capture #16/#40 remain. |
| EIF-D04-AC03 | #11 | Private file validation/interruption contribution passes E5 and format tests; PDF variants #14, employer paths #15, actual submitted capture #16/#40 remain. |
| EIF-D06-AC01 | #11 | Native Git transfer/client outcomes belong to #20/#38/#39; shell navigation grants no repository authority. |
| EIF-D06-AC02 | #11 | Native Git transfer/client outcomes belong to #20/#38/#39; shell navigation grants no repository authority. |
| EIF-D06-AC03 | #11 | Native Git transfer/client outcomes belong to #20/#38/#39; shell navigation grants no repository authority. |
| EIF-D08-AC01 | #11 | Core shell pending/failure/GET recovery and safe feedback pass E1; Core/Forge remote API settlement remains #39/#40. |
| EIF-D08-AC02 | #11 | Core shell pending/failure/GET recovery and safe feedback pass E1; Core/Forge remote API settlement remains #39/#40. |
| EIF-D08-AC03 | #11 | Core shell pending/failure/GET recovery and safe feedback pass E1; Core/Forge remote API settlement remains #39/#40. |
| EIF-D09-AC01 | #11 | Shell non-secret origin/setup contract documented E1; release operator walkthrough remains #28. |
| EIF-D10-AC01 | #11 | EN/DE authored content and retained publication revisions pass E4/E6; follow-up timezone/submitted-set semantics remain #16/#40. |
| EIF-D10-AC02 | #11 | EN/DE authored content and retained publication revisions pass E4/E6; follow-up timezone/submitted-set semantics remain #16/#40. |
| EIF-D10-AC03 | #11 | EN/DE authored content and retained publication revisions pass E4/E6; follow-up timezone/submitted-set semantics remain #16/#40. |
| PRP-D01-AC01 | #12, #13 | Private validated owner profile and selected reuse pass OwnershipTest/ResumeDraftTest and E4. |
| PRP-D01-AC02 | #12, #13 | Private validated owner profile and selected reuse pass OwnershipTest/ResumeDraftTest and E4. |
| PRP-D01-AC03 | #12, #13 | Private validated owner profile and selected reuse pass OwnershipTest/ResumeDraftTest and E4. |
| PRP-D02-AC01 | #12, #13 | Selected/omitted content, distinct resumes and invalid source denial pass ResumeDraftTest and E4. |
| PRP-D02-AC02 | #12, #13 | Selected/omitted content, distinct resumes and invalid source denial pass ResumeDraftTest and E4. |
| PRP-D02-AC03 | #12, #13 | Selected/omitted content, distinct resumes and invalid source denial pass ResumeDraftTest and E4. |
| PRP-D03-AC01 | #12, #13 | Independent content/selection overrides and explicit source comparison pass ResumeDraftTest and E4. |
| PRP-D03-AC02 | #12, #13 | Independent content/selection overrides and explicit source comparison pass ResumeDraftTest and E4. |
| PRP-D03-AC03 | #12, #13 | Independent content/selection overrides and explicit source comparison pass ResumeDraftTest and E4. |
| PRP-D04-AC01 | #12, #13 | Private source preview/selected apply and override protection pass E4; explicit publication/retention contribution passes E6; actual submitted copies remain #16/#40. |
| PRP-D04-AC02 | #12, #13 | Private source preview/selected apply and override protection pass E4; explicit publication/retention contribution passes E6; actual submitted copies remain #16/#40. |
| PRP-D04-AC03 | #12, #13 | Private source preview/selected apply and override protection pass E4; explicit publication/retention contribution passes E6; actual submitted copies remain #16/#40. |
| PRP-D05-AC01 | #12, #13 | Private admitted evidence/descriptive labels and invalid-item feedback pass E5; repository hosting/reference operations remain #20. |
| PRP-D05-AC02 | #12, #13 | Private admitted evidence/descriptive labels and invalid-item feedback pass E5; repository hosting/reference operations remain #20. |
| PRP-D05-AC03 | #12, #13 | Private admitted evidence/descriptive labels and invalid-item feedback pass E5; repository hosting/reference operations remain #20. |
| PRP-D06-AC01 | #12, #13 | Independent private selections and scoped direct reads pass E5; employer-selected disclosure remains #15. |
| PRP-D06-AC02 | #12, #13 | Independent private selections and scoped direct reads pass E5; employer-selected disclosure remains #15. |
| PRP-D06-AC03 | #12, #13 | Independent private selections and scoped direct reads pass E5; employer-selected disclosure remains #15. |
| PRP-D07-AC01 | #12, #13 | Manual EN/DE independence and missing-locale denial pass ResumeDraftTest and E4/E6. |
| PRP-D07-AC02 | #12, #13 | Manual EN/DE independence and missing-locale denial pass ResumeDraftTest and E4/E6. |
| PRP-D07-AC03 | #12, #13 | Manual EN/DE independence and missing-locale denial pass ResumeDraftTest and E4/E6. |
| PRP-D08-AC01 | #12, #13 | Owner draft/media representation and bounded layout pass E3-E5; PDF representation remains #14, full supported-client acceptance #26. |
| PRP-D08-AC02 | #12, #13 | Owner draft/media representation and bounded layout pass E3-E5; PDF representation remains #14, full supported-client acceptance #26. |
| PRP-D08-AC03 | #12, #13 | Owner draft/media representation and bounded layout pass E3-E5; PDF representation remains #14, full supported-client acceptance #26. |
| PRP-D09-AC01 | #12, #13 | Private invalid/stale/over-limit edits, safe text and incomplete uploads pass E4/E5; publication failure contribution passes E6. |
| PRP-D09-AC02 | #12, #13 | Private invalid/stale/over-limit edits, safe text and incomplete uploads pass E4/E5; publication failure contribution passes E6. |
| PRP-D09-AC03 | #12, #13 | Private invalid/stale/over-limit edits, safe text and incomplete uploads pass E4/E5; publication failure contribution passes E6. |
| PRP-D10-AC01 | #12, #13 | Private unlink/reference-safe retirement passes E5; actual submitted-copy retention remains #16/#40. Withdrawn AC03 stays withdrawn. |
| PRP-D10-AC02 | #12, #13 | Private unlink/reference-safe retirement passes E5; actual submitted-copy retention remains #16/#40. Withdrawn AC03 stays withdrawn. |
| USR-D01-AC01 | #11 | Private selected composition, independent drafts and private evidence selection pass E4/E5; employer disclosure remains #15. |
| USR-D01-AC02 | #11 | Private selected composition, independent drafts and private evidence selection pass E4/E5; employer disclosure remains #15. |
| USR-D01-AC03 | #11 | Private selected composition, independent drafts and private evidence selection pass E4/E5; employer disclosure remains #15. |
| USR-D02-AC01 | #11 | Saved PDF configuration and variants belong to #14; employer retrieval/password/revocation belong to #15. |
| USR-D02-AC02 | #11 | Saved PDF configuration and variants belong to #14; employer retrieval/password/revocation belong to #15. |
| USR-D02-AC03 | #11 | Saved PDF configuration and variants belong to #14; employer retrieval/password/revocation belong to #15. |
| USR-D03-AC01 | #11 | Password-link viewer admission and selected retrieval remain #15. |
| USR-D03-AC02 | #11 | Password-link viewer admission and selected retrieval remain #15. |
| USR-D03-AC03 | #11 | Password-link viewer admission and selected retrieval remain #15. |
| USR-D04-AC01 | #11 | Manual application/company/position/cover-letter/status behavior remains #16. |
| USR-D04-AC02 | #11 | Manual application/company/position/cover-letter/status behavior remains #16. |
| USR-D04-AC03 | #11 | Manual application/company/position/cover-letter/status behavior remains #16. |
| USR-D05-AC01 | #11 | Actual submitted-set identity, capture failures and resubmission policy remain #16/#40. |
| USR-D05-AC02 | #11 | Actual submitted-set identity, capture failures and resubmission policy remain #16/#40. |
| USR-D05-AC03 | #11 | Actual submitted-set identity, capture failures and resubmission policy remain #16/#40. |
| USR-D07-AC01 | #11 | Repository issue metadata and fixed board remain #22/#19. |
| USR-D08-AC01 | #11 | Owner/private entry and admin denial pass E1/E4/E5; collaboration/membership grants remain #19/#24. |
| USR-D08-AC02 | #11 | Owner/private entry and admin denial pass E1/E4/E5; collaboration/membership grants remain #19/#24. |
| USR-D08-AC03 | #11 | Owner/private entry and admin denial pass E1/E4/E5; collaboration/membership grants remain #19/#24. |
| USR-D09-AC01 | #11 | Repository transfers and repository issue scope remain #20/#22; shell does not implement these operations. |
| USR-D09-AC03 | #11 | Repository transfers and repository issue scope remain #20/#22; shell does not implement these operations. |
| USR-D11-AC01 | #11 | Private mutation denial and safe errors pass E1/E4/E5; policy administration #41 and full audit administration #24 retain their own acceptance. |
| USR-D11-AC02 | #11 | Private mutation denial and safe errors pass E1/E4/E5; policy administration #41 and full audit administration #24 retain their own acceptance. |
| USR-D11-AC03 | #11 | Private mutation denial and safe errors pass E1/E4/E5; policy administration #41 and full audit administration #24 retain their own acceptance. |
| USR-D12-AC01 | #11 | Candidate/environment/limitations documented E1-E6; release operator walkthrough remains #28. |
| USR-D12-AC03 | #11 | Candidate/environment/limitations documented E1-E6; release operator walkthrough remains #28. |

