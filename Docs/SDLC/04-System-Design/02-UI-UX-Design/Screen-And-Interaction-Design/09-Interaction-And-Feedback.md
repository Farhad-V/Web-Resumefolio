# 9. Interaction and Feedback

[Screens](08-Screen-Specifications.md) · [Accessibility](../Inclusive-Design/10-Accessibility.md)

## Feedback by outcome

| Outcome | Message and safe next step |
| --- | --- |
| Loading | Identify region; preserve orientation; do not show missing data as empty |
| Empty/no matches | Explain authorized absence/filter result and permitted create/clear action |
| Invalid | Field-linked correction/summary; retain safe unrelated values |
| Denied/expired/hidden | Bounded feedback and permitted sign-in/return route; no private disclosure |
| Conflict | Explain changed state; preserve permitted intent and review current version |
| Pending/partial | Name known stage/result; observe the same operation |
| Unavailable/failed | Identify capability and contract-defined recovery; retain confirmed state |
| Unknown effect | Persist uncertainty; resolve recorded outcome before a repeat |
| Confirmed | Name exact resource and operation completed |

Use inline errors, a linked form summary when needed, and persistent task notices for consequential unresolved outcomes. Toasts are supplementary. Announce status without stealing focus. Wording must match the owning API result; a timeout is not proof of rollback.

![Feedback flow](Diagrams/interaction-feedback-route.svg)

[Source](Diagrams/interaction-feedback-route.puml) · [PNG](Diagrams/interaction-feedback-route.png)

## Confirmation and cancellation

| Operation | Review context |
| --- | --- |
| Apply source changes | Draft/source versions, selected fields, protected independent text |
| Publish | Candidate/language/material and separate publication effect |
| Change sharing | Actual setting and future-access consequence |
| Capture actual material | Opportunity, exact selection and completeness |
| Remove protected material/administer account | Permitted target, effect and retention/recovery limits |

Routine reversible editing needs no repeated confirmation. Prefer inline review unless interruption is justified. Cancel before dispatch leaves the target unchanged; requested cancellation after dispatch does not prove the effect stopped.

## Focus and correction

| Event | Behavior |
| --- | --- |
| New task/route | Orient to content/heading and current location |
| Invalid form | Associated errors; summary focus when needed for correction |
| Modal | Useful initial focus, contained keyboard interaction and safe return |
| Item removal | Focus meaningful surviving control |
| Background update | Announce without disruptive focus changes |
| Board move | Keyboard alternative and announced confirmed result |

Use persistent labels/help. Preserve inputs only within privacy/session policy, never private drafts or secrets in unsafe URLs/storage. Prevent accidental repeated activation while pending; server request identity still governs repeat safety. Back/refresh/status lookup must not issue another mutation.

Motion/control/responsive rules live in [Design system specification](../Design-System/01-Design-System-Specification.md). [Task review](../Validation-And-Handoff/12-Usability-Testing.md) verifies invalid/conflict/denied/cancel/pending/unknown cases alongside keyboard and narrow layouts.
