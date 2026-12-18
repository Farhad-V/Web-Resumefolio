# Connected prototype review candidate

2026-12-18 · Core #156 · ProjectForge #157 · Usability #158 · Handoff #159

Candidate: branch `ux/complete-connected-prototypes`, identified by the accompanying PR. The implementation uses fictional, memory-only data. Reload resets the examples. Main-application feature development remains paused until the owner reviews this candidate and approves the handoff.

Open the [local connected prototype](http://127.0.0.1:8760/layout-alternatives.html) or the [GitHub Pages preview](https://farhad-v.github.io/Web-Resumefolio/layout-alternatives.html) after the candidate's preview deployment. Every journey sheet offers a direct entry to its connected screen. A/B/C/D layout comparison is retained separately from connected feature behavior.

## Coverage and developer verification

All rows describe proposed prototype interactions, not production implementation or owner task success.

| Journey | Connected interaction and checked boundary |
| --- | --- |
| J01 | Invitation/sign-in/recovery review; valid/denied/expired states; second-factor challenge and consumed-recovery denial. No credentials or email are used. |
| J02 | Same application/draft summaries as the working screens; exact record/language navigation, empty follow-up and summary retry with keyboard focus. |
| J03 | Profile field/experience edits and ordering; save/discard; navigation warns about unsaved edits; existing independent drafts are not overwritten. |
| J04 | Named independent drafts from saved content or no sections, chooser, EN/DE isolation, entry editing/reordering and explicit save. |
| J05 | Explicit source comparison/apply; stale comparison, custom wording and omitted entries remain protected. |
| J06 | Ready/checking/rejected/interrupted sample files, same-record retry, selection/removal, HTTPS video-link validation and local-only preview. |
| J07 | Exact saved previews; generated/uploaded sample variants, language/revision checks, processing/invalid/unavailable denial, explicit selection and PDF download. |
| J08 | Exact publication review; unknown effect requires reconciliation, unavailable effect permits same-snapshot retry; withdrawal keeps private drafts separate. |
| J09 | Independent access/protection/download review and confirmation; saving/publishing does not silently enable recipient access. |
| J10 | Wrong/missing credential and withdrawal hide content/downloads; valid sample shows only the selected snapshot, without the owner shell. |
| J11 | Create/edit, follow-up date/timezone, independent progress events, unsaved stay/discard, archive/restore and retained records. |
| J12 | Explicit resume/optional cover/attachment/context capture, unknown reconciliation and immutable corrections; earlier title/content remains after later edits. |
| J13 | Reauthentication versus action confirmation, factor setup/removal, selected-session/password effects, single-use recovery and expired challenge restart. |
| J14 | Member denial; exact invitation/suspend/restore/session target review, stale reload, versioned action history and no private-content administration. |
| J15 | Independent Forge admission and Core return; entitlement denial, unavailable authority and no-grant states remain distinct. |
| J16 | Granted repositories, same-request uncertain creation/retry, pending versus ready-empty, exact revision/file content and clickable history. |
| J17 | Scoped issue create/edit and non-drag board moves, stale reload, unsaved stay/discard across inner/outer navigation, access withdrawal clears content. |
| J18 | Separate repository and sample-credential scope; a broader credential cannot widen a read-only grant; revoked/mismatched/unavailable paths are explicit. |

## Executed checks

- 85 Node domain tests: workspace/account/media, independent resumes and PDF variants, application/history/publication, Forge scope/history/board states.
- 5 Python preview regressions: cross-platform output, inline/external JavaScript syntax, runtime allowlists, light initialization, versioned runtime links and all 18 connected journey links.
- Local Chrome interaction checks covered creation/empty drafts, save versus unsaved edits, exact PDF association/publication handoff, unknown capture/publication, archived history, source review, factor recovery, account concurrency, Forge history/unsaved/stale/revoked access and uncertain creation.
- All 25 published HTML pages were checked at emulated 320px and 390px for light defaults, theme switching and reset; meaningful form naming and duplicate IDs were inspected. Inert, explicitly hidden catalogue examples are visual specimens, not unnamed interactive fields.
- Narrow-screen defects found and corrected: publication outcome selector overflow, administration select sizing, sub-16px workspace inputs, and inconsistent parent/embedded theme controls. New journey routing respects unsaved-input guards. Text-encoding scan is clean.
- A browser-generated 1,044-byte sample PDF was downloaded; its `%PDF-1.4` header, `%%EOF` marker and cross-reference offset were verified. Domain checks cover German Latin encoding and multi-page text output.

These are developer checks on synthetic paths. Physical mobile devices, assistive-technology participant sessions, independent owner task outcomes and whole-product accessibility qualification were not performed. There is no claim of production persistence, authentication, file admission, native Git transfer, real sharing links or provider calls. Sample PDFs are text renditions, not the approved production template renderer. The standalone Playwright/Poppler script is available as a repeatable smoke path; the current UI paths were exercised through browser automation rather than a new test framework.

## Owner review using the existing protocol

Use [P01–P09 and alternate paths](../../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md#prototype-review-tasks) and [the usability protocol](../12-Usability-Testing.md). Start with fictional data and give a goal without prescribing clicks. Record where help was needed, whether outcomes were understood, and concrete changes requested. No owner approval is inferred from this checklist or a successful CI run.

| Review group | Goal |
| --- | --- |
| P01 | Enter the workspace, recover from expired access and find the next useful task. |
| P02 | Maintain different language drafts and selectively accept a source update without losing custom wording. |
| P03 | Add sample material and choose the correct saved PDF variant, including a failed/unavailable option. |
| P04 | Publish and share one reviewed revision; inspect its recipient boundary and withdrawal. |
| P05 | Plan follow-up, capture submitted material and recover exact older evidence after later edits. |
| P06 | Create/open a repository, reconcile uncertainty and inspect exact earlier content. |
| P07 | Edit and move an issue, including stale data and unsaved navigation. |
| P08 | Determine whether a sample Git request is allowed and explain why a denied request cannot proceed. |
| P09 | Recover account entry and perform a precise permitted account duty without exposing private work. |

## Main-application handoff after approval

Map approved controls to the existing owning contracts, not to the prototype's outcome selectors or iframe bridge:

| Area | Owning implementation boundary |
| --- | --- |
| Profile and independent drafts | #12; preserve explicit source apply, current version checks and separate language/material identity. |
| Private media and admission | #13/#41; actual bytes, validation, quotas, processing and recovery replace fixture outcomes. |
| PDFs/publication/history | #14/#40; retain exact artifacts and atomic publication, with the real renderer and private storage. |
| Recipient access | #15; real authorization, revocation and protected retrieval replace sample credentials. |
| Applications and submissions | #16; persist manual progress separately from exact submitted materials and idempotent capture. |
| Account/security/lifecycle | #10/#24/#176; existing real identity policy remains controlling, including lost-factor/operator review. |
| Forge entry/native Git/issues/board | #39/#20/#22/#19; keep independent authority/stores and intended-host acceptance before enablement. |
| Integrated quality/release | #25/#26/#27/#28/#29; prototype verification does not satisfy runtime, workload, operating or release gates. |

The next step is owner disposition under #158/#159: approve the reviewed baseline or record requested corrections. No backend resumption, issue closure or release authority is claimed by this document.
