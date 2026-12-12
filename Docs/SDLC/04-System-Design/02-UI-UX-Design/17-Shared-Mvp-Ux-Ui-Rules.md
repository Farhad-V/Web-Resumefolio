# TECH-0155 — Shared MVP UX/UI design and interaction rules

Revision 1 — 2026-12-12 (Europe/Berlin). Source candidate: `1da62bc5ddc1018c766c8d615d1ac5a157411490`.
Scope: Sprint UX-01 design deliverable for owner review and connected prototypes. No product-code or backend changes. Selected visual direction is D; numerical normalization and new component details below are prototype rules to validate, not an assertion that the owner approved every token or every screen passes.

## 1. Precedence and current decisions

Existing SRS/RTM and ADR-005/006/007 retain behavior, scope, architecture and requirement IDs. TECH-0154 provides J01–J18, states A–J and findings F01–F10. This document consolidates the shared treatment used by #156/#157; #158 supplies observed task results; #159 records explicit UX/UI approval and implementation handoff.

Owner-selected: floating transparent glass surfaces, visible luminous background objects, light and dark modes. Preserve A/B/C alternatives as exploratory history. Glass D selection is distinct from approval of complete journeys. Earlier pending statements in prototype/design documents are historical where superseded by PR #149/#150 and their recorded observations. Exact current rules and limitations are stated here; old observations must not be rewritten into new passes.

No new font package, icon library, paid asset, backend capability or service is selected. Use the existing system sans for task UI. Proposed brand typography outside this scope remains unselected; a new family requires explicit asset/license/loading review. Public/auth/recipient screens share interaction/token semantics but need their own context-appropriate layouts, not an owner sidebar everywhere.

## 2. Visual foundation

### Material and layers

Background: lavender/blue in light; near-black blue/violet in dark. Luminous coral/violet spheres/ring establish depth outside and behind surfaces. These are decorative, non-focusable, aria-hidden and pointer-inert. They never convey availability, validation, progress or identity.

Three content layers:
1. Scene: fixed behind the application, clipped to viewport; never creates horizontal scrolling.
2. Glass shell: translucent header/sidebar/main regions with restrained reflective rim and soft offset shadow. Preserve readable tint; no stacks of nested glass panels.
3. Reading/control regions: opaque panel fill for dense lists, forms and confirmation detail. Data/selection meaning must not depend on seeing objects through text.

Use the existing Core 80% reading surfaces as the initial glass baseline. Blur support is optional enhancement: no-blur and reduced-transparency use opaque panels; forced colors suppress decoration and use system colors. Never lower text opacity or reading-surface opacity to chase greater transparency without retesting actual combinations.

### Semantic palette — observed Core values for prototype reuse

| Role / current variable | Light | Dark | Contract |
| --- | --- | --- | --- |
| Panel / --surface-panel | #faf8ff | #211b30 | Opaque text/form/detail surface |
| Primary text / --text-primary | #20233e | #faf7ff | Titles, body, labels |
| Secondary text / --text-muted | #474b69 | #e0d9ed | Supporting copy; retain readable contrast |
| Group boundary / --border-line | #b7aecb | #766888 | Nonessential structure; not sole control boundary |
| Interactive boundary / --border-interactive | #4f486d | #b6a8ce | Recognizable control perimeter |
| Focus / --focus-ring | #3b428c | #e0c3ff | Focus independent of selected/hover state |
| Hover / --surface-hover | #e2d9f2 | #413250 | Supplement visible control affordance |
| Selection / --surface-selected | #d3c4ed | #4d3b64 | Pair with checked/current text/semantics |
| Action background | #494285 | #e5d7ff | Primary task action |
| Action foreground | #ffffff | #2d1f42 | Label on primary action |
| Action hover | #373265 | #cdb5f1 | Retest label/background pair |
| Text selection | #cbb8eb | #59446f | Check selected foreground too |
| Glass reading surface | rgba(250,248,255,.8) | rgba(35,29,53,.8) | Conservative reading bounds below |

Source: Core workspace-glass.css; Forge must receive its own application-scoped implementation later. Sharing visual rules does not share session keys, identity state or private data. Semantic danger/status values remain inherited from each app's existing theme and must be assessed in the actual glass scope; no new success/warning colors are selected here.

Calculated opaque-pair ratios: primary text 14.54:1 light / 15.67:1 dark; secondary text 8.04:1 / 12.12:1; action labels 8.75:1 / 11.18:1. Alpha-compositing bounds for secondary text on the 80% reading surfaces, over arbitrary black/white extremes: 5.02:1 light / 6.18:1 dark. Calculations assume these sRGB values, opaque text and no extra opacity/blend/filter affecting text/surface. They do not certify rendered text, disabled/hover/error/placeholder/selection/control combinations or all backgrounds. Measure the actual states in #158.

### Type, spacing and shape

Prototype normalization (not a new product requirement): system sans; base 1rem, body line-height about 1.5; metadata normally .875rem and never essential information hidden as tiny text. Page heading 2rem desktop / 1.75rem narrow, section heading 1.25rem, field-group/title 1rem–1.125rem. Use weight/size for hierarchy; avoid uppercase decorative labels and gradient text. Existing fluid dashboard/library title rules are recorded implementation differences to normalize in prototypes, not silently changed now.

Use .25rem increments: .5rem label/helper grouping; .75–1rem controls/related actions; 1.5–2rem task sections; 2–2.5rem major sections. Reading measure 65–75ch; form width generally <=48rem unless a real two-column comparison needs more. Never force short data/UI labels to fill prose measure.

Shell corner family approximately 1.25–1.65rem; reading groups .75–1rem; controls .65–.75rem. Compact tags may be pills, page structure may not become equal-card grids. Use clear full boundaries where controls need them; decorative rim/shadow is not an adequate input boundary. One primary action per decision group, not one primary action for an entire multi-task page.

## 3. Navigation and screen composition

Each screen: purpose/current resource → meaningful state/language/revision → main task/action → supporting material → persistent outcome/recovery. Resource lists lead to detail and operation screens. Return links identify destination and preserve permitted context; no secrets or professional text in URLs.

Core desktop navigation: Overview, Private profile, Resumes, My Files, Applications, ProjectForge, Account & security; administration appears only with current authorized context. Narrow layout uses a semantic disclosure/navigation with current location visible. Do not hide essential options only to fit.

Resolve F06: canonical `/applications/{id}` detail/progress/resume selection must keep Applications current. Resume-scoped draft/publication pages keep Resumes current. Resume-scoped actual-material capture must show both application and associated-resume context, a clear application return link, and consistent breadcrumb/section selection established in #156. Do not change backend resource ownership to fix navigation.

Forge: separate branded/receiving context and explicit return to Core; repository list → repository overview → Files / History / Issues / Board. Selected repository and resolved revision/path remain visible. Credential/Git guidance is a separate task, not implied by an issue edit button. Every repository list entry offers an actual detail destination in the prototype; pending requests remain separate from active repositories.

Recipient: minimal published-content layout; selected language/download choices only. No owner sidebar, private draft/history links or forced product-account sign-in under the link-scoped contract. Auth and administration likewise keep task-appropriate chrome and clear return context.

Long editors/capture forms use meaningful section headings and native section links. Focusable heading targets get scroll margin and visible focus; do not make a decorative tab-looking element with no real destination. On navigation, main heading/content receives useful focus; modal close/removal returns it to a meaningful surviving control.

## 4. Component interaction contracts

| Pattern | Required treatment and states |
| --- | --- |
| Link | Real destination, meaningful label, visible focus/hover, current location via aria-current; underline inline text links; announce a new context/tab when used |
| Button | Native button, operation verb and actual target; normal/hover/focus/disabled/pending; pending label names action; don't turn navigation into a mutation |
| Input/textarea | Persistent explicit label; stable id; helper/error association; appropriate type; required/optional wording; no placeholder-only instructions; invalid state exposed semantically |
| Select/checkbox/radio | Native semantics and label; visible current choice; disabled reason where relevant; keyboard support; no silently selected private materials |
| Error summary | Persistent alert after failed submit, concise per-field links targeting actual controls; aria-invalid and aria-describedby on relevant fields; focus summary when needed, not every keystroke. F07 is an implementation gap to resolve in prototypes/later handoff |
| Field group | fieldset/legend for related decisions, disabled behavior preserved; do not place a primary save inside a sub-group if it saves the whole resource |
| Disclosure | Labeled keyboard-operable summary, expanded state, meaningful content order; format/limit detail may expand, essential consequence/error cannot be hidden |
| Confirmation | Exact resource/language/version/selection and consequence before confirm; safe cancel/return; native dialog only if interruption is justified; focus containment/return if modal |
| Status | Text and appropriate role/status/alert; pending/unknown/conflict persists; do not rely on color, animation or transient toast |
| List/table | Resource identity, meaningful metadata/status, real item destination, permitted actions and pagination; keep no-match/empty/unavailable separate |
| Board | Stable issue, status/priority/assignee/due context; pointer movement optional, keyboard state selector/action mandatory; stale update requires current-state review |
| Preview/download | Exact selected representation and availability; explicit download versus preview; no alternate language/unrelated fallback; PDF accessibility evaluated separately |

Prototype target convention: 44 CSS-pixel minimum practical control height, generous spacing for adjacent actions. This supplements the governing accessibility chapter; it does not change standard exceptions or imply every existing control passes. Match visible labels/accessibility names. Use authored consistent SVG or an existing licensed icon source, with text labels for critical tasks; decorative shapes have no semantic load.

## 5. Outcome vocabulary and recovery

Use TECH-0154 state catalogue A–J, not a universal backend enum. Messages name the known effect and safe next action without exposing processing internals/private paths.

| State | Example interaction meaning |
| --- | --- |
| Invalid | Correct the highlighted field; keep permitted unrelated input and focus repair path |
| Conflict | The resource changed; review current saved state before another confirmed change |
| Denied/expired | Access cannot be used; return/sign in through permitted route and recheck authority |
| Pending | Request received; named operation remains in progress; observe its status |
| Unknown | Response could not be confirmed; check the same operation before retrying |
| Unavailable | Required content/service unavailable; do not show zero results as if empty |
| Confirmed | Name what is now saved/published/recorded/ready, with exact resource context |

Never turn a timeout into false failure/rollback or a queued effect into success. UI prevents accidental repeat while server request identity remains its correctness mechanism. Prototype state controls simulate known outcomes without sending real mutations. When returned to real implementation later, status/retry follows the existing operation contract and current authority.

Safe input preservation is scoped to current task/session rules; no new localStorage draft autosave, private content in query strings or cross-account recovery promise. Theme/motion preferences contain appearance choices only. Warn before consequential navigation away from unsaved input where the task contract permits, without blocking ordinary safe navigation or pretending every input is durably saved. Cancellation requested is not proof an admitted effect stopped.

## 6. Preserve product meaning

| User decision | Visible review and distinct outcome |
| --- | --- |
| Edit/save profile or draft | Exact source/draft and language; keep other drafts/publication unchanged |
| Apply profile changes | Compare source/draft versions and chosen fields; independent authored text protected |
| Generate/associate PDF | Exact language/input/variant; available bytes distinct from saved draft/publication |
| Publish | Reviewed candidate, selected material, explicit separate confirmation; later edits remain private |
| Configure sharing | Publication/link/password/download choice each explicit; no automatic sending |
| Manual progress | Status/next action/follow-up are tracking, not delivery, reminder or material capture |
| Record actual material | Exact sent files/text/time/context, reviewed completeness and explicit confirmation; immutable historical record independent of current publication |
| Request repository | Request received/pending/ready/Git availability separate; request key retained on uncertainty |
| Change issue/board | Stable issue/version; issue grant not native Git write |
| Account duties | Exact target/consequence/current authority; administrator role not general private-content access |

This table refines presentation of existing requirements. If a design response changes the permitted result or data/API contract, classify and assess a Modified change in CR-0160 before implementation. No new product feature is created by a prototype affordance.

## 7. Responsive, theme, language and motion rules

Initial Core breakpoints: shell changes near 48rem; wider content reduces columns near 70rem. These are observed values, not a rule that device names determine layout. Prototype layouts must work at available widths with real long content; check 320 CSS-pixel reflow, representative 390 mobile and 1440 desktop, 200% text resizing/enlargement and relevant spacing overrides. Two-dimensional board/table exceptions need explicit rationale and usable alternatives; do not assume all boards are exempt.

At narrow widths: editing/validation before supporting comparison, exact selected target before confirmation, persistent outcome near its task, collapsible global navigation. Controls wrap; metadata/hashes/long filenames cannot force page overflow. Do not truncate essential resource/language/version/error information. Sticky controls must not obscure focus or confirmation.

Appearance remains visible above decorative/isolation layers; saved valid theme wins over system, applied before rendering; no saved choice follows system; same-app tabs synchronize where supported; storage failure leaves current-page switching working. Core and Forge use independent origin/app keys. Do not introduce user/account preference persistence without a separate contract.

English UI, independently maintained English/German professional text; annotate content language where appropriate. Switching interface appearance/viewport never changes content language, saves, publishes or repeats a request. Missing eligible language/PDF stays explicit. Date and timezone preserve stored meaning; manual follow-up creates no calendar/reminder.

Motion: reuse one slow scene movement, never animate every card/form. Existing scene 22-second alternate 16px/-25px translation is an observed baseline. Pause/Resume stops all objects; manual preference survives same-app navigation and syncs same-origin tabs; system reduced motion disables decorative movement and shows a meaningful unavailable/policy-controlled toggle state. Pausing motion must not prevent ordinary status updates. No-blur/reduced-transparency and forced-color alternatives remain functional.

Runtime limitation: prototype reduced-motion emulation has recorded evidence; the Core React system-preference branch still needs its own runtime check. CSS/hook presence is not that evidence. Do not claim cross-browser preference support without observed configurations.

## 8. Prototype and review coverage

Each connected Core/Forge prototype must expose safe scenario fixtures for A–J where applicable, mark simulated effects, and include realistic empty/populated/long/archived/revoked/stale/unavailable/unknown variants. Provide task goals P01–P09 from TECH-0154 for #158 without prescribing exact clicks to the owner.

Review together: normal task, one consequential alternate path, keyboard/focus, feedback semantics, both themes, narrow/enlarged layouts and long text. Record prototype revision, role/start state, environment/input setup, expected/observed result, help needed, impact, owning correction and retest. Check body/placeholder/control/focus/status combinations on rendered surfaces. Existing reference thresholds are in the canonical accessibility chapter; isolated palette ratios are supporting calculations only.

No new rendered UI was produced by this document. It cannot establish field associations, working navigation, disabled states, assistive behavior, actual motion support or whole-product accessibility. Those are implementation/review outputs of #156/#157/#158 and later real integration checks under #25/#26.

## 9. Canonical-document reconciliation and receiving handoff

The prepared documentation installer copies this document and TECH-0154 inventory/appendix into the UI/UX chapter and adds dated current-disposition links to chapters 06, 07, 13 and 14 plus the I144 prototype README. It preserves existing content/anchors/diagrams. The addendum supersedes earlier blanket 'unselected visual direction/no prototype' statements only for selected D and its recorded covered paths; full connected prototype and owner approval remain pending. A branch/diff is reviewable before commit; applying documentation does not approve the design.

Receiver responsibilities:
- #155 supplies shared rules; no screen invents its own palette, authority, retry or historical semantics.
- #156 owns Core connected prototype and resolves F01/F02/F06/F07 through visible tasks.
- #157 owns Forge connected prototype and makes F03/F04/F05 limitations explicit.
- #158 observes and retests complete owner tasks; contrast/motion/assistive/browser coverage limits remain explicit.
- #159 records owner approval, remaining blockers, exact baseline and screen/action-to-existing-backend/test gaps before backend resumes.

TECH-0154 unresolved questions remain design-review inputs rather than new requirements. A rule is assessed using its journey/resource context; historical Core acceptance is not revoked by a redesign. Real backend/native Git/privacy/lifecycle acceptance cannot be substituted by a synthetic success screen.

## 10. Change and impact record

Unique ID: TECH-0155. Title: Consolidate the selected glass design system and interaction rules. Description: shared current/proposed UX/UI rules above, source-grounded numeric palette and canonical reconciliation package. Change Type: Modified; date 2026-12-12 (Europe/Berlin); reason: execute authorized Sprint UX-01 task and resolve TECH-0154-F06/F07/F08.
Related requirements: existing EIF/QSR and ACC/PRP/PDF/APP/GIT/PKS semantics through TECH-0154 trace anchors and UI/UX chapters 04–14; no new REQ or replaced legacy ID.
System analysis impact: task/state/current-location distinctions made explicit.
System architecture impact: no change; independent receiving contexts and contracts retained.
System design impact: consolidated tokens/layout/component/state/accessibility/prototype handoff.
Implementation impact: documentation/prototype guidance only; no application/backend changes now.
Testing impact: numeric contrast calculations added; rendered task/state/assistive checks and owner approval remain pending.
Scope/cost/schedule/dependencies: no new feature/service/purchase; refinement and verification effort need planning, no quantified estimate or new dates. Depends on inventory #154 (in Review), feeds #156–#159; no implicit approval of #154 or its open design questions. CR-0160 preserves task/history; scope is Review until owner disposition.