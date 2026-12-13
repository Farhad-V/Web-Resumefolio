# 2. Design Goals and Principles

[Introduction](../01-Introduction.md) · [Users](03-Users.md) · [Shared rules](../Design-System/01-Design-System-Specification.md)

| Principle | Design decision | Review question |
| --- | --- | --- |
| Make context clear | Identify resource, language and meaningful version/state | Can users tell what they are editing or viewing? |
| Preserve tailoring | Compare/select/apply source changes; protect independent wording | Can one change be applied without overwriting other choices? |
| Separate outcomes | Save, publish, share, PDF availability and capture are distinct | Does the user understand what completed? |
| Protect history | Retrieve exact submitted material, not today's resume | Can the original be found after edits? |
| Predictable actions | One primary action per decision group; explicit target/consequence where needed | Is the next step apparent? |
| Support recovery | Distinguish invalid, denied, stale, pending, unavailable and unknown | Can users recover without an unsafe duplicate? |
| Include different input/viewport needs | Semantic controls, visible focus, keyboard alternatives and reflow | Is the task usable without precision pointing? |
| Respect boundaries | Separate Core, Forge and recipient contexts | Does navigation avoid implying broader authority? |

## Constraints

- React/Inertia within independent Laravel applications; server owners enforce validation and authority.
- English interface; independent manually maintained EN/DE professional content. No automatic translation.
- Glass D and both themes are selected. Numerical tokens are the prototype starting point; complete visual/task approval is pending.
- Existing [SRS](../../../02-Requirements-Engineering/01-Software-Requirements-Specification/README.md) meanings remain unchanged. [Feedback](../Screen-And-Interaction-Design/09-Interaction-And-Feedback.md) and [accessibility](../Inclusive-Design/10-Accessibility.md) provide detailed checks.

Review [P01–P09](../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md#prototype-review-tasks) under #158. Changes to required behavior need impact assessment in CR-0160; visual preference does not waive functional requirements.
