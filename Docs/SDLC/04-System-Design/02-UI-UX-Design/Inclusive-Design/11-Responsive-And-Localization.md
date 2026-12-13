# 11. Responsive and Localization

[Accessibility](10-Accessibility.md) · [Usability testing](../Validation-And-Handoff/12-Usability-Testing.md)

## Layout priorities

| Surface | Wide | Narrow/enlarged |
| --- | --- | --- |
| Shell/dashboard | Persistent navigation and task summaries | Accessible menu; stack summaries and retain context |
| Draft editor | Useful comparison/preview beside editing | Editing/validation first; explicit comparison/publication access |
| Publication/capture | Group target, material and confirmation | Exact target/consequence before confirmation |
| Files/history | Clear item/state and mutable-versus-historical groups | Wrap content; retain actions/state/identity |
| Recipient | Focused presentation/downloads | Reflow selected content and permitted choices |
| Repository/board | Useful file/revision or issue context | Usable detail/list/navigation alternative and keyboard move |
| Dialog/status | Contextual review/result | No hidden focus/errors/actions |

Check 320px reflow, representative 390/1440px layouts, enlargement and long content under [10](10-Accessibility.md). Values are in [Design system specification](../Design-System/01-Design-System-Specification.md). Do not remove essential information to fit; document genuine two-dimensional exceptions. Resize must not save, change selection/language or repeat an operation.

## Language and data meaning

| Context | Rule |
| --- | --- |
| Interface | English; content-language changes do not switch UI copy |
| Professional content | Independent manually maintained EN/DE; no automatic translation |
| Artifact/publication | Actual selected language/version and eligibility; no unrelated fallback |
| Recipient | Choices limited to permitted selection; no private variant enumeration |
| Follow-up/due date | Preserve date-only versus instant meaning and applicable timezone |
| Numbers/units | Formatting must not alter size/quota meaning; sort/filter underlying values |

Identify content language semantically. EN/DE are left-to-right; future RTL needs separate verification. Never reconstruct historical material from a new preference/current publication.

![Responsive and language contexts](Diagrams/responsive-language-context.svg)

[Source](Diagrams/responsive-language-context.puml) · [PNG](Diagrams/responsive-language-context.png)

## Review cases

Long German text in English UI; missing PDF variant; many selected files; enlarged multi-error form; timezone/date boundaries; narrow board; pending resize; focused controls near sticky elements. Record actual client/viewport/zoom/input setup, result and limits using [12](../Validation-And-Handoff/12-Usability-Testing.md).