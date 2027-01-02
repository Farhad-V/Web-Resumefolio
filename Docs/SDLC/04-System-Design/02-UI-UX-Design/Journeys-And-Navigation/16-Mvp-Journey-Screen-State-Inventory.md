# MVP journey and screen inventory

TECH-0154 · Historical source snapshot: `1da62bc5ddc1018c766c8d615d1ac5a157411490` · Review pending.

**Current source dispositions:** [19 — Current MVP review](../Validation-And-Handoff/19-Current-Mvp-Review.md) covers the 33 current receiving-screen components and reconciles F01–F10; the original findings below are retained as history.
[Design rules](../Design-System/01-Design-System-Specification.md) · [Requirements and source links](../Validation-And-Handoff/18-Mvp-Journey-Source-Trace.md)

## Journeys

**Present** means source exists, not a new test pass. Shared states A–J are listed below.

The 2026-12-18 [connected prototype review package](../Validation-And-Handoff/Evidence/Connected-Prototype-Review.md) records current J01–J18 simulation coverage and developer checks. The findings below retain their original main-application/source context; prototype corrections do not close backend acceptance or owner-review gates.

| ID | Journey | Existing screens | Main design need | Owner |
| --- | --- | --- | --- | --- |
| [J01](https://farhad-v.github.io/Web-Resumefolio/#J01) | Invitation → activation/sign-in/recovery → workspace | ActivateAccount, AuthForm | Valid, expired and denied access; safe return | #10, #156 |
| [J02](https://farhad-v.github.io/Web-Resumefolio/#J02) | Dashboard → next application/material/repository task | Workspace | Actual follow-up and material summaries | #11, #156 |
| [J03](https://farhad-v.github.io/Web-Resumefolio/#J03) | Profile → edit/reorder entries → save | PrivateProfile | Source versus independent draft clearly identified | #12, #156 |
| [J04](https://farhad-v.github.io/Web-Resumefolio/#J04) | Create resume → select entries → edit EN/DE draft → save | ResumeIndex, ResumeEditor | Independent languages; empty and unsaved states | #12, #156 |
| [J05](https://farhad-v.github.io/Web-Resumefolio/#J05) | Compare profile/draft → select changes → apply | ResumeSource | Protect independent wording; handle stale versions | #12, #156 |
| [J06](https://farhad-v.github.io/Web-Resumefolio/#J06) | Upload file/save video link → inspect → select/remove | MediaLibrary, YoutubePreview | Admission, usable, failed and interrupted states | #13, #41, #156 |
| [J07](https://farhad-v.github.io/Web-Resumefolio/#J07) | Select draft material → generate/associate PDF → choose downloads | ResumeEditor and PDF components | Exact saved language/variant; no automatic selection | #14, #156 |
| [J08](https://farhad-v.github.io/Web-Resumefolio/#J08) | Review candidate → confirm publication → inspect/withdraw | PublicationReview, PublicationShow, PublicationPdfReconciliation | Separate save, publication and PDF availability | #14, #40, #156 |
| [J09](https://farhad-v.github.io/Web-Resumefolio/#J09) | Publication → configure password/link/downloads | PublicationSharing | Exact sharing scope and access-change consequences | #15, #156 |
| [J10](https://farhad-v.github.io/Web-Resumefolio/#J10) | Recipient entry → selected content/downloads → leave | SharedPublication | No owner controls or unrelated-language fallback | #15, #156 |
| [J11](https://farhad-v.github.io/Web-Resumefolio/#J11) | Create application → details/resume → progress/history | ApplicationIndex, ApplicationDetails, ApplicationResume, ApplicationProgress | Clear next action, date/timezone and manual progress | #16, #156 |
| [J12](https://farhad-v.github.io/Web-Resumefolio/#J12) | Application → exact material → review/confirm → historical record | SubmissionContexts, SubmittedMaterials, SubmissionEvent | Incomplete capture, correction and immutable history | #16, #40, #156 |
| [J13](https://farhad-v.github.io/Web-Resumefolio/#J13) | Own account → authentication/session/factor controls | PrivateAccount, TwoFactorSetup, AuthForm | Current-session effects and expired authentication | #10, #24, #156 |
| [J14](https://farhad-v.github.io/Web-Resumefolio/#J14) | Admin → invitation/account duty → recorded result | InviteAccount, AccountAdministration | Target/consequence review; restricted private access | #10, #24, #156 |
| [J15](https://farhad-v.github.io/Web-Resumefolio/#J15) | Core → separate Forge admission → repository list → return | WorkspaceSection; Forge Welcome, WorkspaceAccess, Workspace | Entitlement, grants, no results and unavailable authority | #39, #157 |
| [J16](https://farhad-v.github.io/Web-Resumefolio/#J16) | Create repository → pending/ready → files/history | Workspace, RepositoryCreation; scoped APIs | Repository detail/files/history UI missing | #20, #39, #157 |
| [J17](https://farhad-v.github.io/Web-Resumefolio/#J17) | Repository → issue create/edit → fixed board/move | Scoped issue APIs | Issue/editor/board UI missing; keyboard movement | #19, #22, #157 |
| [J18](https://farhad-v.github.io/Web-Resumefolio/#J18) | Repository → Git credentials/guidance → client transfer | Credential/authority endpoints | End-user guidance UI and real-host acceptance pending | #20, #39, #157 |

## Shared states

| ID | State | Required response |
| --- | --- | --- |
| A | Loading/returning | Preserve location and focus |
| B | Empty/no matches/no eligible selection | Distinguish each from service failure; offer next action |
| C | Invalid | Link errors to fields; retain permitted valid input |
| D | Denied/expired/hidden/revoked | Safe feedback and allowed access/return route |
| E | Conflict | Review current version before another change |
| F | Pending/partial | Show known stage and same-operation status |
| G | Unavailable | Explain unavailable dependency/material and recovery |
| H | Unknown effect | Check recorded outcome before repeating |
| I | Confirmed | Name the exact saved/published/recorded result |
| J | Edited/cancelled/archived/replaced/withdrawn | Explain retained state and permitted next action |

Apply relevant states to each operation; detailed behavior remains in [screen specifications](../Screen-And-Interaction-Design/08-Screen-Specifications.md). Check keyboard/focus, feedback, both themes, reflow and long EN/DE content throughout.

## Findings, in review order

Finding IDs retain the prefix `TECH-0154-`.

| ID | Finding and source | Classification | Response |
| --- | --- | --- | --- |
| F01 | Dashboard links to applications but has no actual follow-up items; Workspace/WorkspaceController | Confirmed gap | #156 designs summaries; #159 assesses data integration |
| F02 | Dashboard lacks draft/language/saved/publication summaries shown in its wireframe | Confirmed gap | #156 |
| F03 | Forge repository rows have no detail links; browsing pages absent despite files/history APIs | Confirmed gap | #157 prototype; #20/#39 implementation later |
| F04 | New native provisioner lacks intended-host execution acceptance | Runtime acceptance pending | #20; #157 must show honest pending/ready states |
| F05 | Forge issue/editor/board pages absent despite issue APIs | Confirmed gap | #157 prototype; #22/#19 implementation later |
| F06 | WorkspaceShell marks Applications current only on its list route | Confirmed gap; resume-scoped capture location needs a decision | #155/#156 |
| F07 | Shared DraftErrors lacks field-linked error messages | Confirmed shared-component gap | #155/#156; verify in #158 |
| F08 | Earlier design/handoff/prototype notes conflict with later selected-D records | Documentation gap | #155 reconciles current guidance; preserve history |
| F09 | Recent layout checks do not establish complete independent owner-task success | Verification pending | #158 |
| F10 | Account/admin functionality exists, but #24 lifecycle/audit acceptance remains open | Partial delivery | #156 review; #159 map remaining work |

## Prototype review tasks

| ID | Task | Alternate path |
| --- | --- | --- |
| P01 | Enter workspace and find the next useful task | Expired access |
| P02 | Maintain different EN/DE drafts; apply one source update | Protected wording/stale comparison |
| P03 | Add material, choose PDF and publish reviewed content | Missing variant/cancel publication |
| P04 | Share and retrieve a selected revision as recipient | Disabled link/missing language |
| P05 | Track follow-up and retrieve exact submitted material | Unknown capture/later draft edit |
| P06 | Open/create repository; inspect revision/history | Pending creation/empty repository |
| P07 | Edit issue and move it without dragging | Stale version/revoked grant |
| P08 | Understand Git access and recover from denial | Revoked/wrong-repository credential |
| P09 | Perform own security and authorized account duties | Expired authentication/stale target |

Decide during prototype review: first-use versus returning-user priorities; version/material vocabulary; application/resume return paths; disclosures versus always-visible consequences; honest simulation of gated Forge capabilities.

Scope remains the existing MVP. Provider mail/calendar, AI, advanced planning/review/releases and user workflow/deployment execution stay deferred. Owner observations remain #158. The [#159 owner-directed transition](https://github.com/Farhad-V/Web-Resumefolio/issues/159#issuecomment-8033340637) supersedes the earlier development pause; preserve current implementation/release gates and require independent owner observations rather than assuming blanket UX approval.
