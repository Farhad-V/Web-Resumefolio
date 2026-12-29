# 13. Handoff to Development

[Usability](12-Usability-Testing.md) · [Traceability](14-Traceability.md)

## Current phase gate

**Current owner direction, 2026-12-29:** The owner instructed independent execution of the proposed continuation: finalize ProjectForge work, reconcile the implementation backlog, implement missing application integration, verify both applications and prepare release evidence. Main-application feature work may resume within that selected MVP scope. This instruction authorizes continued implementation; it does not record observed usability acceptance, satisfy unexecuted native/host gates, or establish a production release.

**Earlier owner direction, 2026-12-18 (history):** Complete the Core and ProjectForge prototyping pages and features, verify connected journeys, resolve UX/UI findings and obtain the owner's review before resuming main-application feature work. Prototype operations remain synthetic and light mode is the default. The current instruction above supersedes that implementation pause; acceptance evidence remains separate.

**Earlier owner amendment, 2026-12-14 (history):** Continue page-by-page design and implementation using the existing README demo direction, starting with resumes. A complete new wireframe/prototype package was no longer a prerequisite to that authorised work. Usability review and owner acceptance remained open; this did not approve release or deployment. [Change and verification](../../../02-Requirements-Engineering/01-Software-Requirements-Specification/07-Change-And-Baseline/Changes/CR-RESUME-001.md).

Existing issue identities and unverified acceptance states are retained: Core/Forge prototypes (#156/#157), usability review (#158), then owner handoff (#159). Continue to attribute implementation, simulated checks, actual integration evidence and owner observations separately.

## Available inputs

| Input | Record/status |
| --- | --- |
| Journeys/screens/states/findings | [16 — Inventory](../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md), in Review |
| Selected glass direction/shared rules | [Design system specification](../Design-System/01-Design-System-Specification.md), in Review; complete journey approval pending |
| Layout exploration | [A/B/C/D prototype](../Prototypes/I144/layout-alternatives.html); coverage in README |
| Connected prototype coverage | [Review candidate and J01–J18 checks](Evidence/Connected-Prototype-Review.md); #156/#157 owner review pending |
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
