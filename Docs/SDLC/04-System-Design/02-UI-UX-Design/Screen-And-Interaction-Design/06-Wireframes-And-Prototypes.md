# 6. Wireframes and Prototypes

[Flows](../Journeys-And-Navigation/05-User-Flows.md) · [Design system](../Design-System/03-Usage-Guidance.md)

## View online

- [Open all 18 journey mockups](https://farhad-v.github.io/Web-Resumefolio/)
- [Try the interactive A/B/C/D prototype](https://farhad-v.github.io/Web-Resumefolio/layout-alternatives.html)
- [Prototype index and source locations](../Prototypes/README.md)

Fictional review content; full journey approval remains pending.

## MVP wireframes

Structural references; use [screen specifications](08-Screen-Specifications.md) for states and behavior.

### 6.1 Dashboard

![Dashboard](Diagrams/wireframe-dashboard.svg)

[Source](Diagrams/wireframe-dashboard.puml) · [PNG](Diagrams/wireframe-dashboard.png)

Prioritize actual follow-up, material state and permitted Forge entry. Distinguish no data from unavailable summaries.

### 6.2 Draft Editor and Explicit Publication

![Draft editor](Diagrams/wireframe-draft-editor.svg)

[Source](Diagrams/wireframe-draft-editor.puml) · [PNG](Diagrams/wireframe-draft-editor.png)

Identify language/version; separate editing, selected updates and publication. Narrow layouts prioritize editing/validation before supporting comparison.

### 6.3 Protected Recipient View

![Recipient](Diagrams/wireframe-recipient.svg)

[Source](Diagrams/wireframe-recipient.puml) · [PNG](Diagrams/wireframe-recipient.png)

Access entry precedes protected content. Only eligible selection/downloads; no owner navigation or unrelated language fallback.

### 6.4 Application Detail and Actual Submitted Materials

![Application](Diagrams/wireframe-application.svg)

[Source](Diagrams/wireframe-application.puml) · [PNG](Diagrams/wireframe-application.png)

Separate editable tracking, confirmed manual progress events and immutable actual-material history. Incomplete capture remains visibly incomplete.

### 6.5 ProjectForge Issue and Board

![Repository issue/board](Diagrams/wireframe-repository.svg)

[Source](Diagrams/wireframe-repository.puml) · [PNG](Diagrams/wireframe-repository.png)

Keep issue/version, permitted assignee, Low/Normal/High priority, optional due date and keyboard state movement. Issue authority does not grant Git write.

## Existing interactive prototype

[Open A/B/C/D alternatives](../Prototypes/I144/layout-alternatives.html) · [Coverage/checks](../Prototypes/I144/README.md)

D's floating-glass direction is selected. The prototype covers representative Core/Forge layout, themes, filtering and creation-form interactions with fictional data. Complete connected journeys remain #156/#157; #158 observes owner tasks and #159 records approval.

Remaining coverage follows [J01–J18](../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md#journeys), including authentication, profile, files/PDFs, publication/sharing, account/admin and repository detail/history/issues.

## Review checklist

- Resource, language/version and main action are clear.
- Relevant empty/invalid/denied/conflict/pending/unknown states and safe next steps exist.
- Keyboard, focus, both themes, reflow and long content work within the artifact's scope.
- Simulation is identified; approval/evidence links to the exact artifact.

Visual/control rules live in [Design system specification](../Design-System/01-Design-System-Specification.md); accessibility checks live in [10](../Inclusive-Design/10-Accessibility.md).
