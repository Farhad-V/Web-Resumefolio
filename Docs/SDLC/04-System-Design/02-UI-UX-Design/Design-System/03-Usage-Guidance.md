# Usage guidance

[Wireframes](../Screen-And-Interaction-Design/06-Wireframes-And-Prototypes.md) · [Screens](../Screen-And-Interaction-Design/08-Screen-Specifications.md)

## Current specification

**[Design system specification](01-Design-System-Specification.md) is the authoritative UI reference for this review baseline.** It contains palette, type/spacing/shape, navigation, controls, outcome vocabulary, responsive/localization and motion rules. Use that specification when composing the components and screens described here.

| Decision | Status |
| --- | --- |
| Floating glass D; light/dark modes | Selected direction |
| Core semantic values and system sans | Prototype starting point documented in the specification |
| Connected journeys and numerical refinements | Owner review pending under #156–#159 |
| New font, icon/component package or paid asset | None selected by this work |

## Reuse layers

![Design system layers](Diagrams/design-system-layers.svg)

[Source](Diagrams/design-system-layers.puml) · [PNG](Diagrams/design-system-layers.png)

Foundations → accessible controls → product patterns → screens. Share visual contracts without merging Core/Forge sessions, data or authority. Keep draft/publication/exact history and permitted selection distinct.

## Component review

Use the [visual catalogue](https://farhad-v.github.io/Web-Resumefolio/design-system/) ([source](Catalogue/index.html)) to inspect each component’s parts, variants and states in light and dark before applying it across screens. Check completeness, readability and narrow layout. The visual plates do not establish native behavior or accessibility acceptance. Record findings under #158 and approval/handoff under #159.

## Applying the rules

1. Select the journey and screen/state requirements from [16](../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md) and [08](../Screen-And-Interaction-Design/08-Screen-Specifications.md).
2. Use [Design system specification](01-Design-System-Specification.md); record the reason for any page-specific variant.
3. Check keyboard/focus, feedback, actual contrast combinations, long content and reflow using [10](../Inclusive-Design/10-Accessibility.md)/[11](../Inclusive-Design/11-Responsive-And-Localization.md).
4. Record shared-component impact and affected retests through [13](../Validation-And-Handoff/13-Handoff-To-Development.md)/[14](../Validation-And-Handoff/14-Traceability.md).

Use native semantics and text for unfamiliar actions. Keep private media behind its owning access policy. SRS/API contracts govern business meaning; styling or component visibility cannot override them.
