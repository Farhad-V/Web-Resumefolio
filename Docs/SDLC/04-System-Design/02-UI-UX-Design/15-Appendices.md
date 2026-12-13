# 15. Appendices

[Introduction/index](01-Introduction.md) · [Requirement/source trace](18-Mvp-Journey-Source-Trace.md)

## Design assets

Editable PlantUML, SVG for documents and PNG for viewers. Wireframes are structural; selected D's [interactive prototype](Prototypes/I144/layout-alternatives.html) has its own coverage record.
| View | Owning chapter | Source | SVG | PNG |
| --- | --- | --- | --- | --- |
| Roles and principal tasks | [Chapter](03-Users.md) | [PlantUML](Diagrams/users-role-tasks.puml) | [SVG](Diagrams/users-role-tasks.svg) | [PNG](Diagrams/users-role-tasks.png) |
| Navigation and experience boundaries | [Chapter](04-Information-Architecture.md) | [PlantUML](Diagrams/information-architecture.puml) | [SVG](Diagrams/information-architecture.svg) | [PNG](Diagrams/information-architecture.png) |
| Tailor, save and publish | [Chapter](05-User-Flows.md) | [PlantUML](Diagrams/user-flow-publication.puml) | [SVG](Diagrams/user-flow-publication.svg) | [PNG](Diagrams/user-flow-publication.png) |
| Protected recipient viewing | [Chapter](05-User-Flows.md) | [PlantUML](Diagrams/user-flow-sharing.puml) | [SVG](Diagrams/user-flow-sharing.svg) | [PNG](Diagrams/user-flow-sharing.png) |
| Manual submission capture | [Chapter](05-User-Flows.md) | [PlantUML](Diagrams/user-flow-submission.puml) | [SVG](Diagrams/user-flow-submission.svg) | [PNG](Diagrams/user-flow-submission.png) |
| Repository issue/board interaction | [Chapter](05-User-Flows.md) | [PlantUML](Diagrams/user-flow-repository.puml) | [SVG](Diagrams/user-flow-repository.svg) | [PNG](Diagrams/user-flow-repository.png) |
| Dashboard wireframe | [Chapter](06-Wireframes-And-Prototypes.md) | [PlantUML](Diagrams/wireframe-dashboard.puml) | [SVG](Diagrams/wireframe-dashboard.svg) | [PNG](Diagrams/wireframe-dashboard.png) |
| Draft editor wireframe | [Chapter](06-Wireframes-And-Prototypes.md) | [PlantUML](Diagrams/wireframe-draft-editor.puml) | [SVG](Diagrams/wireframe-draft-editor.svg) | [PNG](Diagrams/wireframe-draft-editor.png) |
| Recipient wireframe | [Chapter](06-Wireframes-And-Prototypes.md) | [PlantUML](Diagrams/wireframe-recipient.puml) | [SVG](Diagrams/wireframe-recipient.svg) | [PNG](Diagrams/wireframe-recipient.png) |
| Application detail wireframe | [Chapter](06-Wireframes-And-Prototypes.md) | [PlantUML](Diagrams/wireframe-application.puml) | [SVG](Diagrams/wireframe-application.svg) | [PNG](Diagrams/wireframe-application.png) |
| Repository issue/board wireframe | [Chapter](06-Wireframes-And-Prototypes.md) | [PlantUML](Diagrams/wireframe-repository.puml) | [SVG](Diagrams/wireframe-repository.svg) | [PNG](Diagrams/wireframe-repository.png) |
| Design system responsibilities | [Chapter](Design-System/03-Usage-Guidance.md) | [PlantUML](Diagrams/design-system-layers.puml) | [SVG](Diagrams/design-system-layers.svg) | [PNG](Diagrams/design-system-layers.png) |
| Screen outcomes and recovery | [Chapter](08-Screen-Specifications.md) | [PlantUML](Diagrams/screen-outcome-states.puml) | [SVG](Diagrams/screen-outcome-states.svg) | [PNG](Diagrams/screen-outcome-states.png) |
| Interaction feedback and safe action | [Chapter](09-Interaction-And-Feedback.md) | [PlantUML](Diagrams/interaction-feedback-route.puml) | [SVG](Diagrams/interaction-feedback-route.svg) | [PNG](Diagrams/interaction-feedback-route.png) |
| Accessibility review | [Chapter](10-Accessibility.md) | [PlantUML](Diagrams/accessibility-review.puml) | [SVG](Diagrams/accessibility-review.svg) | [PNG](Diagrams/accessibility-review.png) |
| Responsive/language contexts | [Chapter](11-Responsive-And-Localization.md) | [PlantUML](Diagrams/responsive-language-context.puml) | [SVG](Diagrams/responsive-language-context.svg) | [PNG](Diagrams/responsive-language-context.png) |
| Usability session and retest | [Chapter](12-Usability-Testing.md) | [PlantUML](Diagrams/usability-session-cycle.puml) | [SVG](Diagrams/usability-session-cycle.svg) | [PNG](Diagrams/usability-session-cycle.png) |
| Development handoff | [Chapter](13-Handoff-To-Development.md) | [PlantUML](Diagrams/development-handoff.puml) | [SVG](Diagrams/development-handoff.svg) | [PNG](Diagrams/development-handoff.png) |
| Requirement-to-evidence chain | [Chapter](14-Traceability.md) | [PlantUML](Diagrams/uiux-traceability.puml) | [SVG](Diagrams/uiux-traceability.svg) | [PNG](Diagrams/uiux-traceability.png) |
## Retained supporting records

- [Source apply/publication](../01-High-Level-Design/Diagrams/Appendix/ui-source-apply-publication.svg).
- [Outcome/recovery rationale](../01-High-Level-Design/Diagrams/Appendix/ui-outcome-recovery-route.svg).

Current behavior is in [flows](05-User-Flows.md)/[screens](08-Screen-Specifications.md); historical future-domain examples do not expand scope.

## Rendering

Using the existing local PlantUML/Graphviz setup:

```powershell
java -jar path/to/plantuml.jar -tsvg Diagrams/name.puml
java -jar path/to/plantuml.jar -tpng Diagrams/name.puml
```

Update source, SVG and PNG together. Check dark background, readable labels, clipping and layout. Rendering is distinct from product/usability acceptance. Prior versions and change/impact decisions remain in Git and [CR-0160](https://github.com/Farhad-V/Web-Resumefolio/issues/160).