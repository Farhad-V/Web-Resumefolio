# Sprint 06 final acceptance and explicit carry-forward

**Proposed carry-forward option, not an executed closeout.** The owner must first choose between finishing all remaining #40 requirements within Sprint 06 and this explicit unfinished carry-forward. No issue closure, checkbox acceptance or Sprint reassignment is authorized by this draft alone. The verified concurrency work is independently recorded in [I40-T01c](I40-T01c-Live-Publication-Contention.md).

Assessed 2026-12-04 from merged `595c01ce5d1a7affd4d9f095e4021b3c2669f2aa` plus this closeout candidate. This decision takes effect only after its PR review and passing CI/merge. It completes the selected Sprint 06 owner PDF and atomic-publication outcomes, closes #14's owner/private package, and explicitly carries unfinished #40 requirements into Sprint 07. It does **not** close #40 or mark its submitted-history/reconciliation obligations Done.

## Accepted Sprint 06 outcomes

| Work | Evidence and observed result | Final disposition |
| --- | --- | --- |
| I14-T01 | [Saved EN/DE draft PDFs](I14-T01a-Generated-Draft-Pdfs.md), [retained-publication PDFs](I14-T01b-Publication-Pdfs.md); GeneratedDraftPdfTest/GeneratedPublicationPdfTest verify exact revision/language, real multipage accents/page flow, escaped text, bounded render failure, capacity denial and revocation during generation | Done for owner/private generation |
| I14-T02 | [Uploaded variants](I14-T02-Uploaded-Draft-Pdfs.md); UploadedDraftPdfTest/PrivatePdfArtifactTest verify separate languages/resumes, validated bytes, safe replacement, retained prior material, quota/type/size/locale/stale denial | Done for private uploaded variants |
| I14-T03 | [Four-mode private configuration/retrieval](I14-T03a-Pdf-Download-Choices.md), [generated/uploaded provenance](I14-Pdf-Provenance.md), PdfDownloadSettingsTest and private delivery tests; exact available candidate only, no fallback, full/HEAD/range/conditional owner authorization, old publication bytes preserved | Done for owner/private output; employer byte delivery remains #15 |
| I40-T01 | AtomicPublicationTest plus [real commit/kill/lost-result evidence](I40-T01b-Atomic-Publication-Durability.md). This candidate adds actual live SQL contention for matching and different commands, as described below | Done for atomic owner publication |
| I40-T02 publication portion | Exact immutable text/file/YouTube associations and protected references remain after later drafts/publications and attempted retirement; prior file bytes remain available | Publication portion accepted; actual submitted sets remain unfinished under #16/#40 |
| I40-T03 publication portion | [Quiescent worker fencing](I40-T03a-Publication-Pdf-Recovery.md), SQL/audit rollback, late-token rejection, process kill before render/after admission/lost result, exact counters and retained bytes | Tested publication settlement accepted; remaining reconciliation/capture obligations are carried, not accepted |

No new Sprint 07 feature is added by this candidate. The already merged text-sharing slice in PR #113 remains separate evidence; it does not turn private owner tests into complete employer media/PDF acceptance. This corrects the earlier sequencing mistake: remaining work is assigned explicitly before more Sprint 07 implementation is selected.

## Last Sprint 06 verification gap — live competing publishers

Two new tests extend AtomicPublicationDurabilityTest with separate real PHP processes and committed synthetic fixtures in the exact guarded `resumefolio_core_test` database, with zero outer transaction nesting. Worker A stops after all publication/audit writes but before commit. Worker B begins its command while A still holds that transaction. The parent observes B's own same-account connection executing a `FOR UPDATE` read through `information_schema.PROCESSLIST` before releasing A. A bounded condition wait establishes actual SQL contention; an arbitrary sleep is not the pass oracle.

- Matching owner/operation/inputs: one 201 result and one 200 replay of the same publication identity.
- Different operation/confirmed identity against the same reviewed draft: A commits; B receives 409 for stale review, with no second publication or mixed identity/contact fields.
- Both cases preserve the prior publication text, exact selected PDF identity/SHA-256/download bytes, one attributable protected reference, current pointer/version, publication/audit counts, user used/reserved counters and unrelated sentinel bytes.
- Cleanup stops both workers first, then removes only the unique synthetic owner's dependent rows and attributed reservation files under the existing global/account counter locks. No development profile/resume/file is edited or removed.

Focused durability/concurrency checks passed **4 tests / 172 assertions**, including the previous two process-kill/lost-response cases. Production code/schema, public routes and user data are unchanged. This establishes the selected two-command contention cases, not arbitrary workload stress or host/power-failure durability.

Final local Core checks passed **273 tests / 4,751 assertions**, Pint **227 files**, PHPStan **no errors**, exit 0. Hosted CI must identify the exact candidate before this option can be reviewed for adoption. Local logs are `.local/s6-concurrency-focused.log` and `.local/s6-completion-core.log`.

## #14 linked-criterion ownership ledger

All locators linked from #14 remain in its authoritative register. A private implementation pass below is not a blanket end-to-end pass for a criterion with an employer/submission clause.

| Exact linked locators | Accepted #14 contribution | Remaining accountable requirement |
| --- | --- | --- |
| PDF-D01-AC01; PDF-D01-AC02; PDF-D01-AC03 | Exact selected owner revision, real text/font/page-flow examples, explicit failed/incomplete output | Full release resource/accessibility envelope remains #26 |
| PDF-D02-AC01; PDF-D02-AC02 | Separate EN/DE association; invalid/over-limit/incomplete rejection | Employer serving remains #15 |
| PDF-D02-AC03 | Private replacement does not alter another language/resume or retained publication | Actual submitted-copy preservation remains #16/#40 |
| PDF-D03-AC01; PDF-D03-AC02; PDF-D03-AC03 | Four modes, explicit unavailable language/variant, independent owner configuration and private candidate authorization | Every employer page/direct/HEAD/range/conditional path remains #15 |
| PDF-D04-AC01; PDF-D04-AC02; PDF-D04-AC03 | No employer package acceptance is asserted by closing #14 | #15 owns password/link scope and selected-only viewer disclosure; PR #113 accepts text only |
| PDF-D05-AC01; PDF-D05-AC02; PDF-D05-AC03 | Private owner/direct-resource authorization is demonstrated | #15 owns complete viewer byte authorization and variant eligibility |
| PDF-D06-AC01; PDF-D06-AC02; PDF-D06-AC03 | No general link-control acceptance is asserted by closing #14 | #15 owns password change/disable across every viewer path; PR #113 contributes text-generation checks |
| PDF-D07-AC01; PDF-D07-AC02 | Explicit reviewed publication and exact retained generated/uploaded identity with truthful states | #15 owns complete live viewer availability behavior |
| PDF-D07-AC03 | Prior publication preservation is demonstrated | Actual submitted material remains #16/#40 |
| PDF-D08-AC01; PDF-D08-AC02; PDF-D08-AC03 | No claim that a live link proves actual submission or recalls received bytes | Complete downloaded-copy/viewer wording remains #15; actual capture/replacement remains #16/#40 |
| PDF-D09-AC01; PDF-D09-AC02; PDF-D09-AC03 | Defined private admission/render/replacement/authority failures preserve usable material and safe state, with protected response handling | Viewer failures remain #15; broad error/security/workload qualification remains #25/#26 |
| PDF-D10-AC01; PDF-D10-AC02 | Reference-aware private publication protection is demonstrated | Link removal remains #15; actual submitted-reference lifecycle remains #16/#40 and account erasure #24 |

MVP-AC05 receives measured multipage EN/DE/mode/missing-language evidence, not a release-wide T06/T09/G5 upgrade. MVP-AC06 receives publication transaction/process/contention/replay evidence; actual submitted-set capture/crash recovery remains open. Withdrawn/deferred clauses are not reactivated. No release gate or milestone is closed from issue counts.

## Explicit unfinished work carried by #40

Move #40's active Sprint field to **Sprint 07**, retaining **Open / In Progress** and its original outcome, full criterion register and unfinished checkboxes. I40-T01 may be checked after review; I40-T02 and I40-T03 remain unchecked because their broader obligations are incomplete.

| Outstanding requirement | Accountable work / dependency | Acceptance still required |
| --- | --- | --- |
| Actual submission identities and immutable attributable material sets | #40 with #16's manual application/submission record | Exact resume/PDF/cover-letter bytes, language/mode/context/digests; later source edits or retirement cannot replace submitted material |
| Interrupted actual capture and correction/resubmission history | #40 with #16; BRL-D05 and APP clauses remain open | No completed set before durable capture, safe same-command replay, preserved original/correction provenance and process-failure evidence |
| Remaining legacy/changed worker ownership settlement, uncertain output adoption and attributable orphan/expired-ticket cleanup | #40 with existing storage/lifecycle owners #41/#24/#28 | No ownership inferred from age, no premature deletion/refund; implement and verify any selected settlement/reclamation path before accepting it |
| Complete employer selected media/PDF delivery | #15, consuming accepted #14/private-publication foundation | Current link/generation, language, selection, availability and download choice enforced on all byte/range/cache paths |
| Broader measured resources/host lifecycle and integrated gates | #25/#26/#27/#28 | Actual required environment/workload/compatibility evidence; no blanket pass from these bounded tests |

These requirements are **carried unfinished, not removed, renamed as complete, or newly deferred outside MVP**. #40 stays open until its full outcome is demonstrated. Closing the Sprint records the completed iteration and transparent carry-forward; it does not assert that every original PBI in that iteration is complete.

## Review and tracking actions

Only if the owner selects this carry-forward option, and after applicable CI/review/merge: close #14 as completed and set its card Done; check its three owner/private task slices and completion-evidence entries with this scope ledger linked. Keep #40 open, check only I40-T01, move its active Sprint to 07 and retain its incomplete history/reconciliation requirements. Record actual merged revision and post-merge CI on both issues. Sprint 06 would then have no active unfinished card assigned to it; Sprint 07 would retain explicit accountability. If the owner selects completion of all #40 work in Sprint 06 instead, none of these tracking changes may be made on the strength of this option. No tag, release, deployment or new Sprint 07 implementation is performed by this draft.
