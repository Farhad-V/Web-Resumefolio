# TECH-0154 — MVP journey, screen and state inventory

Revision: 1 — 2026-12-12 (Europe/Berlin). Candidate: `1da62bc5ddc1018c766c8d615d1ac5a157411490`.
Disposition: source/document review complete for this inventory; owner review pending. Not a new functional/usability/accessibility acceptance. No backend changes, real application operations or deployment were performed.

## Authority and reading rules

The existing SRS, MVP scope, criterion register and accepted ADRs remain authoritative. Existing requirement/criterion/PBI IDs are retained. The selected visual direction is floating glass D with light/dark modes. #154 records coverage; #155 consolidates rules; #156/#157 implement connected synthetic prototypes; #158 observes owner tasks; #159 records approval and backend handoff.

Evidence classes: **Present** = source route/page/handler exists, not fresh runtime proof. **Confirmed gap** = directly supported by cited source. **Question** = design interpretation to resolve. **Verification pending** = requires execution/owner observation, not presumed broken. Historical scoped acceptance remains valid within its recorded limits; new changes require affected rechecks.

Source paths below are repository-relative. Screen/journey references are local inventory locators, not new requirements or product features. No REQ ID is created by this inventory.

## Actors and boundaries

| Actor | Entry and permitted purpose | Boundary |
| --- | --- | --- |
| Invited account holder | Activation/sign-in/recovery, own workspace and professional content | No public signup or cross-owner access |
| Owner preparing materials | Profile, independent EN/DE draft, chosen files and PDFs | Saving/applying is not publication or sharing |
| Owner tracking applications | Company/role, progress, next step, manual follow-up and exact history | No automatic employer send or calendar event |
| Recipient | Link-scoped entry and selected publication/downloads | No owner workspace, private history or inferred named-employer identity |
| Forge collaborator | Separate receiving context, permitted repositories and issue/board actions | Browser/API access is not native Git write authority |
| Authorized administrator | Invitations, selected account state/duty/session operations | Administrative duty grants no general private-content access |

## Journey and screen inventory

Common states A–J and universal interaction checks are defined below. Every row includes accessible feedback, keyboard operation, narrow/enlarged layouts and long content. Route examples use parameters, never credentials/private data.

| Ref | User goal; entry → screens/actions → exit | Current source provision | Essential states / prototype obligations | Trace and owner |
| --- | --- | --- | --- | --- |
| J01 | Accept invitation → activate → sign in → permitted workspace; return through recovery when needed | `ActivateAccount`, `AuthForm`; `/activate`, `/login`, `/forgot-password`, `/reset-password`, `/two-factor-challenge` | A,C,D,I,J; valid/consumed/expired invitation; generic credential/recovery feedback; one-use reset; safe permitted return | ACC-D01-AC01; MVP-AC09; UI spec 8.1/flow 5.1; #10/#156 |
| J02 | Identify next task → dashboard summary → application/material/Forge destination → useful return | `Workspace`, `WorkspaceShell`; `/workspace`; current profile summary and navigation | A,B,D,G,I; first-use versus missing/unavailable source; follow-up/material summaries must be distinguishable from generic links; see F01/F02 | EIF-D02-AC01; MVP-AC01; wireframe 6.1; #11/#156 |
| J03 | Build reusable private profile → add/edit/reorder/remove entries → save source | `PrivateProfile`; `/profile`, `/profiles/{id}` PATCH | B,C,D,E,I,J; save current version; source editing must not silently change existing drafts/publications | PRP-D01-AC01; screen 8.3/flow 5.2; #12/#156 |
| J04 | Create a resume → select profile entries or start empty → choose EN/DE draft → edit and save | `ResumeIndex`, `ResumeEditor`; `/workspace/resumes`, POST `/resumes`, `/resumes/{id}/drafts/{locale}` | B,C,D,E,I,J; nothing selected automatically; independent language text; save/unsaved/context visible; empty/long/reordered content | PRP-D01-AC01; screen 8.3; #12/#156 |
| J05 | Review profile changes → compare current profile with saved draft → select changes → apply → return to saved draft | `ResumeSource`; draft `/source`, POST `/apply` | B,C,D,E,I,J; protected independent text; add/replace/remove review; no selection; stale source/draft; no automatic translation/publication | PRP-D01-AC01; flow 5.2; #12/#156 |
| J06 | Add private supporting material → upload/save link → observe admission → inspect/select/remove → return to material task | `MediaLibrary`, `YoutubePreview`, `YoutubeLibrary`; `/workspace/media`, `/media/*`, reservation/reconciliation routes | A–J as applicable; category limits; transfer/admitted/usable distinct; quota denial, interrupted validation, protected removal, explicit third-party player load; PDF download-only | MVP-AC02/MVP-AC07; screen 8.5; #13/#41/#156 |
| J07 | Select draft files/links → generate or associate language PDF → set download choices → inspect exact saved variant | `ResumeEditor` plus `GeneratedDraftPdfs`, `UploadedDraftPdfs`, `PdfDownloadChoices` | B–J as applicable; shared selection limit, no auto-selection; dirty-draft guards; generated/uploaded/missing variant; failed/replaced processing; saved variant versus published bytes | PDF-D01-AC01; MVP-AC05; flow 5.4; #14/#156 |
| J08 | Review exact draft → preview candidate/name/contact/material → confirm publication → inspect retained revision → withdraw if chosen | `PublicationReview`, `PublicationShow`, `PublicationPdfReconciliation`; draft `/publication`, POST `/publications`, revision `/withdrawal` | C–J as applicable; explicit confirmation, stale candidate, PDF pending/unavailable/retry, exact retained version; cancel keeps publication unchanged | PDF-D01-AC01; MVP-AC06; screen 8.4/flow 5.2; #14/#40/#156 |
| J09 | Configure sharing for retained revision → choose allowed content/downloads → create/change password/link → recipient entry | `PublicationSharing`; revision `/sharing`, `/shares` POST/PATCH | B–J as applicable; link/password/download/publication separate; withdrawn state; new password effect; no automatic copying/sending; downloaded bytes cannot be recalled | MVP-AC02; screen 8.4/flow 5.3; #15/#156 |
| J10 | Open recipient link → satisfy link-scoped access → read selected material/language → permitted download → leave | `SharedPublication`; `/shared`, `/shared/access`, `/shared/view`, protected files/PDF/player endpoints | A,C,D,F,G,I,J; invalid/disabled/changed link; unavailable selected language/PDF; no fallback to unrelated content; no owner controls; explicit external-player consent | MVP-AC02; screen 8.6/flow 5.3; #15/#156 |
| J11 | Create/find opportunity → edit company/role/letter/next step/date/timezone → select/change resume → record progress → inspect history | `ApplicationIndex`, `ApplicationDetails`, `ApplicationResume`, `ApplicationProgress`; `/workspace/applications`, `/applications/{id}/*` | B–J as applicable; archived/read-only, no associated resume, invalid date/timezone, stale version; confirm manual event; offer outcome; no send/reminder implication | APP-D01-AC01; MVP-AC01; screen 8.7/flow 5.5; #16/#156 |
| J12 | From opportunity → choose exact actual material → save incomplete preparation or review → confirm capture → retrieve immutable record/correction | `SubmissionContexts`, `SubmittedMaterials`, `SubmissionEvent`; resume `/submissions`, `/submission-contexts/{id}`, `/events/{id}` | B–J as applicable; missing exact bytes, unconfirmed/failed capture, restore/reconcile, explicit actual-material confirmation, retained earlier record after later edits | APP-D01-AC01; MVP-AC06; screen 8.7/flow 5.5; #16/#40/#156 |
| J13 | Inspect own account/security → recent authentication → manage sessions/factors → sign out/recover | `PrivateAccount`, `TwoFactorSetup`, `AuthForm`; `/account`, `/security/two-factor`, `/user/confirm-password` | B,C,D,E,G,I,J; expired recent-auth, TOTP/recovery code, current session effects and failure feedback; avoid unsafe storage/private URL content | MVP-AC09; flows 5.1/screen 8.10; #10/#24/#156 |
| J14 | Administrator invites account or changes permitted account status/duty/session authority → confirm meaningful target/effect → observe result | `InviteAccount`, `AccountAdministration`; `/admin/invitations`, `/admin/accounts` and action routes exist | A–E,G,I,J; self restrictions, last-admin/state rules per contract, stale target, denied private-data access; lifecycle/audit completeness still separately owned | MVP-AC09; screen 8.10; #10/#24/#156 |
| J15 | From Core → check Forge access → separate receiving sign-in → permitted repository list/filter → return to Core/sign out independently | Core `WorkspaceSection`; Forge `Welcome`, `WorkspaceAccess`, `Workspace`; `/identity/start`, `/identity/callback`, `/workspace` | A–J as applicable; no entitlement/grant, unknown/denied/expired OAuth state, no matches versus unavailable; no merged sessions | MVP-AC03; screen 8.8/flow 5.6; #39/#157 |
| J16 | Request private repository → observe pending/unknown/failed/ready → open repository → choose revision/path → inspect files/history | Forge `RepositoryCreation` inside `Workspace`; create/status web routes exist behind gates; files/history scoped APIs exist; repository browsing pages absent | A–J as applicable; received request is not ready repository; original retry identity; owner-only status; immutable revision/path, empty repository, reader/writer/owner; F03/F04 | GIT-D01-AC01; MVP-AC04; screen 8.8; #20/#39/#157 |
| J17 | In repository → list/create/edit issue → fixed board → keyboard move/assignee/priority/due date → confirm or resolve conflict | Scoped list/create/update issue APIs exist; Forge issue/editor/board pages absent | A–J as applicable; stable issue/version, revoked grant, stale move; non-drag action; separate issue/Git authority; no advanced Sprint/review/release UI | PKS-D01-AC01; MVP-AC10; screen 8.9/flow 5.6; #19/#22/#157 |
| J18 | From repository → understand/create/revoke Git credential → authorized client clone/fetch/pull/push → inspect allowed/denied result | Git credential/authority/broker endpoints and synthetic/native evidence exist; end-user credential/transport guidance screens absent from Forge page inventory | C,D,F,G,H,I,J; wrong repository, expired/revoked credential, pending native operation/quota; no secret exposure or fake transport success | MVP-AC04/MVP-AC07; flow 5.6; #20/#39/#157 |

## State and recovery catalogue

| Code | State and required next action | Expected outcome — not an observed pass |
| --- | --- | --- |
| A | Loading/entering/returning | Name affected context, preserve orientation/focus; loading is not committed success |
| B | Empty/no matches/no eligible selection | Distinguish authorized empty, filtered empty and unavailable; offer allowed next task |
| C | Invalid input | Associate errors with controls; retain permitted unrelated input; repair without blind repetition |
| D | Denied/hidden/expired/revoked | Safe feedback, allowed return/authentication route, fresh authority check; no private existence leak |
| E | Stale/conflict | Show current-state review path; don't overwrite newer data or publish unseen material |
| F | Pending/partial/processing | Name known stage and stable operation; preserve actual existing usable/protected state |
| G | Dependency/service/material unavailable | Distinguish unavailable from absent/empty; bounded status/recovery action |
| H | Lost response/unknown effect | Explain uncertainty, resolve same recorded operation; no false rollback/success or automatic duplicate |
| I | Confirmed result | Name exact resource/language/version/effect; save/publish/share/progress/capture remain separate |
| J | Edited/cancelled/archived/replaced/withdrawn | State what's retained/unchanged; confirm consequential effects; no history rewrite or unsafe intent storage |

Universal presentation requirements: meaningful landmarks/headings; location/current resource; visible language/revision where meaningful; primary/secondary action; labels/help/error association; keyboard/non-drag alternatives; focus entry/return/summary; status announcements; both themes; pause/reduced motion; no-blur/readable surfaces; mobile/desktop and enlargement; long English/German content; safe session expiration. State applicability follows the operation, not a requirement to invent nonexistent backend states.

## Confirmed source findings and prioritized response

Priorities here are review order by task impact, not invented risk scores or new product requirements. Local finding IDs remain within TECH-0154; no duplicate issue created.

| Finding | Evidence | Classification and impact | Response / owner |
| --- | --- | --- | --- |
| TECH-0154-F01 | `Workspace.tsx` Applications & follow-up contains explanatory text/link only; `WorkspaceController::index` provides profile summary, not application tasks. Dashboard wireframe includes application/status/next action/follow-up rows. | Confirmed design-to-implementation gap; users cannot identify their actual follow-up from the dashboard. Review first. | #156 designs populated/empty/unavailable task summaries; #159 records later data/integration changes under existing owners. No backend change now. |
| TECH-0154-F02 | Dashboard professional-material section contains section links, while wireframe shows draft/language/saved and separate publication states. | Confirmed summary coverage gap, not missing resume functionality. | #156 determine compact, understandable summaries and route to exact material; backend needs assessed at #159. |
| TECH-0154-F03 | Forge `Workspace.tsx` repository rows contain heading/role only; web routes/page inventory have no repository detail/files/history pages. Scoped `/api/v1/repositories/{repository}/files` and `/history` exist. | Confirmed UI/navigation gap blocking repository browsing from the list; API presence is separate. Review first. | #157 prototype clickable repository/detail/revision/file/history flow; later #20/#39 integration. |
| TECH-0154-F04 | Native provisioner evidence explicitly excludes new provisioner's real host XFS/AppArmor execution; create-entry evidence and source gates separate request/status from activation. | Confirmed incomplete runtime acceptance; not a UX-only defect and not to be disguised by a success mock. | #157 designs honest received/pending/ready/uncertain states; #20 retains runtime activation/transfer work after #159. |
| TECH-0154-F05 | Forge page inventory contains Welcome/WorkspaceAccess/Workspace; issue APIs exist but issue editor and board pages do not. | Confirmed missing user-facing issue/board journey. | #157 prototype list/detail/edit and fixed board with keyboard movement; #22/#19 retain functional delivery. |
| TECH-0154-F06 | `WorkspaceShell` Applications active match checks only `/workspace/applications`; details/progress/resume use `/applications/...`, and resume-scoped material capture matches Resumes. | Confirmed location-cue gap; canonical application detail pages lose active Applications cue. Resume-scoped context choice is a question, not automatically a bug. | #155 define location/breadcrumb rule; #156 test the whole application/material journey. |
| TECH-0154-F07 | Shared `DraftErrors` outputs paragraphs and reload link without field anchors/associations; shared `textControl` contains style only. UI screen rules require associated errors and correction focus. | Confirmed absence in this shared component; not a claim every page/assistive technology fails. | #155 define error contract; #156 prototype field links/associations and safe conflict/reload; #158 verify actual behavior. |
| TECH-0154-F08 | Central design-system/handoff still state visual values unselected/prototype pending; I144 README retains earlier pending statements alongside later selected-D observations. | Confirmed stale current-state documentation; historical evidence should remain but needs explicit supersession. | #155 consolidate current rules and links, preserve chronology and limitations. |
| TECH-0154-F09 | #145 evidence is bounded shell/library/application screen review; SDLC usability chapter records no sessions there. | Verification pending for connected independent owner tasks, not proof Core features fail. | #156/#157 connected prototypes → #158 owner observation/retest → #159 explicit approval. |
| TECH-0154-F10 | #24 remains open, while account/admin routes and state/duty/session controls already exist. | Partial delivery/verification pending; calling account administration entirely absent would be incorrect. | #156 inventory includes existing screens; #159 compares remaining lifecycle/audit obligations with current contracts before new backend work. |

## Questions to resolve in prototype/design review

1. Where should a user go first on an empty workspace, versus a returning user with follow-up due? Existing scope requires meaningful next actions; no new onboarding feature is assumed.
2. How do we show draft text, generated/uploaded PDFs, published revision and actual submitted record without forcing users to understand internal processing vocabulary?
3. What is the clearest route between an application, its associated resume and its exact-material capture? Decide active navigation and return context without changing resource ownership.
4. Which details belong in progressive disclosures and which must remain visible for safe confirmation/recovery? Do not hide pending/unknown consequences.
5. How should gated/unimplemented Forge states be shown in a prototype so the owner can judge the intended workflow without mistaking simulation for working storage/Git?

These questions refine presentation within the existing task scope. Any answer that changes required behavior/contracts is a Modified change with impact assessment in CR-0160 before implementation.

## Requirement trace and evidence interpretation

Existing criterion IDs referenced in the matrix are read from `02-Criterion-Coverage.md` and are trace anchors, not assertions that every clause is implemented or passed. Broad cross-product criteria remain scoped. A generated appendix preserves their exact current rows and every criterion ID appearing in those rows. This inventory does not replace the full 480-row RTM or accept its pending criteria.

Detailed source baseline: UI/UX 04 information architecture, 05 user flows (5.1–5.6), 06 wireframes (6.1–6.5 and additional coverage), 08 screen specifications (8.3–8.10 and common states), 09 interaction, 10 accessibility, 11 responsive/localization, 12 usability, 13 handoff and 14 traceability. Requirement authority is current SRS/RTM plus selected ADR-005/006/007. Existing backlog #10–#16/#19/#20/#22/#24/#25/#26/#28/#39/#40/#41 retains implementation and acceptance ownership.

Evidence reuse: Sprint 03 identity and Sprint 05–07 Core accepted packages remain scoped evidence. Sprint 08 API/JWKS/provisioning records establish their identified slices, not complete Forge UI/runtime readiness. #151/#152/#153 UI evidence is separate from fresh complete owner tasks. Older I39 criterion-review JWKS-missing statements are historical to its stated candidate; later I39-Jwks-Rotation supersedes that specific gap. Do not reopen it as unimplemented.

## Prototype acceptance scenarios and observations to collect

| Case | Goal without prescribing clicks | Alternate state and observation | Owner |
| --- | --- | --- | --- |
| P01 | Enter an invited workspace and find the next useful task | expired access; distinguish denial/unavailability and regain permitted context | #156/#158 |
| P02 | Build an English draft and a different German draft; apply one profile update | protected independent text/stale comparison; understand which version changed | #156/#158 |
| P03 | Add material privately, create/select a PDF and publish reviewed content | unavailable selected variant, cancelled publication; understand private versus published | #156/#158 |
| P04 | Share a selected revision and retrieve it as recipient | changed/disabled link, missing language; no owner controls or unrelated fallback | #156/#158 |
| P05 | Track an application, prepare a follow-up and record exact submitted material | incomplete/unknown capture and later draft edit; distinguish tracking from sending/history | #156/#158 |
| P06 | Open permitted repository, request another and inspect its revision/history | pending creation, unavailable authority and empty repository; no readiness assumption | #157/#158 |
| P07 | Create/edit an issue and move it without dragging | stale version/revoked grant; understand which change succeeded | #157/#158 |
| P08 | Understand native Git access and recover from denial | revoked/wrong-repository credential; no secret capture or actual Git run in prototype | #157/#158 |
| P09 | Perform own security and authorized account duties | recent-auth expiry/stale target; no assumption of private-content admin authority | #156/#158 |

Record exact prototype revision, role/grants, start state, browser/viewport/zoom/input/assistive setup, task, expected/observed outcome, assistance, finding and retest. No sessions, quantitative success rate, full contrast matrix or accessibility certification are asserted by this desk review.

## Coverage, exclusions and exit disposition

All current top-level Core/Forge page components are enumerated in the source appendix, along with literal web/API route declarations. Reusable PDF/media controls are accounted for in J06/J07; recipient/auth/error states can share a page component and are not omitted because they lack separate files. Route existence is not proof of configured access or usable behavior.

Excluded from this UX/UI Sprint: personal Gmail/calendar/provider synchronization, advanced planning/Sprints as product features, advanced review/merge/releases, AI, user workflow/YAML execution and deployment. Existing deferred requirement history remains intact.

TECH-0154 output is ready for owner review. Criteria linking, journey coverage and findings have a reviewable baseline; task acceptance is not checked off before owner review. TECH-0155 can use the inventory while open questions remain explicit. #156–#159 are subsequent backlog work. No new backend or frontend product code was changed.

## Change record

Unique ID: TECH-0154. Title: Map all MVP journeys, screens and states against the existing SDLC. Description: source-grounded inventory and prioritized design/implementation/verification dispositions above. Change Type: Modified (task deliverable and status), 2026-12-12. Reason: execute owner-authorized Sprint UX-01 work. Related requirements: exact existing IDs in trace appendix; scope retained.
Analysis impact: current actor/task/state coverage and confirmed gaps become explicit.
Architecture impact: no change; independent ownership and access boundaries preserved.
Design impact: inventory informs canonical rules #155 and connected prototypes #156/#157.
Implementation impact: none now; #159 assesses later UI/backend adaptation using existing owners.
Testing impact: prototype/owner check cases identified; no fresh functional or usability pass.
Scope/cost/schedule/dependencies: no new product scope, purchase or quantified estimate; priority review order and dependencies retained, remaining effort/Sprint timing subject to planning. CR-0160 preserves task descriptions/version changes. Original requirements and completed evidence are not overwritten.