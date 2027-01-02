# 1. Introduction to UI/UX Design

Design reference for the selected MVP: private professional materials, controlled sharing, manual applications and basic ProjectForge collaboration. The original UX/UI-first pause was superseded by the [#159 owner-directed transition](https://github.com/Farhad-V/Web-Resumefolio/issues/159#issuecomment-8033340637) on 2026-12-24; #159 closed on 2027-01-01. Actual implementation may continue in its approved scope, but this is not blanket UX acceptance or release approval.

## Scope

| Included | Deferred |
| --- | --- |
| Invited access, profile, independent EN/DE drafts, files/PDFs, publication/sharing and exact submitted history | Personal mail/calendar, AI and automatic translation |
| Authorized repositories, Git guidance, issues and fixed Kanban | Advanced review/releases, product Sprint planning and user workflow/deployment execution |
| Own account/security and permitted administration | Unrestricted administrator access to private content |

## Reading guide

Documents are grouped by concept. Each category keeps its own diagram source/SVG/PNG sets; validation evidence is under `Validation-And-Handoff/Evidence`. Interactive demos remain under `Prototypes`.

| Question | File |
| --- | --- |
| Principles and users? | [02 — Principles](UX-Foundations/02-Design-Goals-And-Principles.md), [03 — Users](UX-Foundations/03-Users.md) |
| Navigation and tasks? | [04 — Navigation](Journeys-And-Navigation/04-Information-Architecture.md), [05 — Flows](Journeys-And-Navigation/05-User-Flows.md) |
| Layout and visual rules? | [06 — Wireframes/prototype](Screen-And-Interaction-Design/06-Wireframes-And-Prototypes.md), [Specification](Design-System/01-Design-System-Specification.md), [Component catalogue](Design-System/02-Visual-Component-Catalogue.md), [Usage guidance](Design-System/03-Usage-Guidance.md) |
| Screen and feedback behavior? | [08 — Screens](Screen-And-Interaction-Design/08-Screen-Specifications.md), [09 — Feedback](Screen-And-Interaction-Design/09-Interaction-And-Feedback.md) |
| Accessibility and languages? | [10 — Accessibility](Inclusive-Design/10-Accessibility.md), [11 — Responsive/localization](Inclusive-Design/11-Responsive-And-Localization.md) |
| Review and handoff? | [12 — Usability](Validation-And-Handoff/12-Usability-Testing.md), [13 — Handoff](Validation-And-Handoff/13-Handoff-To-Development.md) |
| Coverage and sources? | [14 — Trace method](Validation-And-Handoff/14-Traceability.md), [15 — Assets](15-Appendices.md), [16 — Inventory](Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md), [18 — Trace mappings](Validation-And-Handoff/18-Mvp-Journey-Source-Trace.md), [19 — Current review](Validation-And-Handoff/19-Current-Mvp-Review.md) |

## Authority and status

The [SRS](../../02-Requirements-Engineering/01-Software-Requirements-Specification/README.md), [criterion register](../../02-Requirements-Engineering/03-Requirements-Traceability-Matrix/02-Criterion-Coverage.md) and [frontend ADR](../ADR/ADR-007-React-Inertia-Frontend.md) govern scope, behavior and architecture. Preserve requirement IDs and distinguish private draft, publication, eligible sharing and immutable submitted material.

Floating glass D and light/dark modes are selected. #154/#155 remain in Review; #156/#157 record prototype engineering and #158 retains independent owner task validation. #159 is closed as a transition, not blanket UX acceptance. Source presence, prototype observation and real functional acceptance are separate evidence. [CR-0160](https://github.com/Farhad-V/Web-Resumefolio/issues/160) holds change/impact history; previous file versions remain in Git.

<!-- Compatibility targets for existing SDLC links. -->
<a id="1-sources-and-experience-boundaries"></a>
