# 13. Handoff to Development

[Usability](12-Usability-Testing.md) · [Traceability](14-Traceability.md)

## Current phase gate

**Owner amendment, 2026-12-14:** Continue page-by-page design and implementation using the existing README demo direction, starting with resumes. A complete new wireframe/prototype package is no longer a prerequisite to this authorised work. Usability review and owner acceptance remain open; this does not approve release or deployment. [Change and verification](../../../02-Requirements-Engineering/01-Software-Requirements-Specification/07-Change-And-Baseline/Changes/CR-RESUME-001.md).

Previous gate retained as history: complete Core/Forge prototypes (#156/#157), usability review (#158), then owner handoff (#159), with backend development paused. The explicit owner amendment above replaces that blanket pause; existing issue identities and unverified acceptance states are retained.

## Available inputs

| Input | Record/status |
| --- | --- |
| Journeys/screens/states/findings | [16 — Inventory](../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md), in Review |
| Selected glass direction/shared rules | [Design system specification](../Design-System/01-Design-System-Specification.md), in Review; complete journey approval pending |
| Layout exploration | [A/B/C/D prototype](../Prototypes/I144/layout-alternatives.html); coverage in README |
| Connected prototype coverage | #156/#157 pending |
| Requirements/source/evidence | [18 — Trace](18-Mvp-Journey-Source-Trace.md) and existing RTM |

## Handoff checklist

| Include | Detail |
| --- | --- |
| Task/authority | Requirement IDs, actor/resource/action, entry and safe denied/expired state |
| Design | Screen/flow revision, order/labels, language/version/material and action hierarchy |
| Operation | Existing route/service or missing contract; inputs, validation, version/request identity and result |
| States/recovery | Relevant A–J, permitted preservation, status/retry/confirmation |
| Inclusive use | Keyboard/focus, announcements, reflow, long EN/DE content and token/asset decisions |
| Verification | Planned checks, actual results/revision, limits and follow-up owners |

## Responsibility map

React/Inertia presents tasks/native controls; Laravel owners enforce current authority/validation. Publication, exact history, private delivery and Git retain their owning contracts. Visual reuse does not merge Core/Forge sessions/data. Trusted Blade PDF output needs separate accessibility assessment.

![Handoff flow](Diagrams/development-handoff.svg)

[Source](Diagrams/development-handoff.puml) · [PNG](Diagrams/development-handoff.png)

## Implementation review

After the phase gate, map actions to existing backend behavior before adding work. Assess contract/data/security/dependency impact; reuse/refine existing owning issues where possible. Retest affected normal/error/recovery paths and shared controls, then link candidate-specific results in the RTM. A design merge is not product acceptance or deployment authorization.

[API](../../03-Low-Level-Design/05-API-Specification.md) · [Database](../../03-Low-Level-Design/04-Database-Design.md) · [Frontend ADR](../../ADR/ADR-007-React-Inertia-Frontend.md)
