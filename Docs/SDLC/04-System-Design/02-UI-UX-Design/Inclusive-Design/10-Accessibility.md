# 10. Accessibility

[Feedback](../Screen-And-Interaction-Design/09-Interaction-And-Feedback.md) · [Responsive/localization](11-Responsive-And-Localization.md)

## Target and scope

WCAG 2.2 AA is the planned target under the governing Q-D25/SRS disposition. Assess complete journeys, including authentication, errors, dialogs, recipients and repository work. Web and PDF require separate assessment; no conformance is claimed here.

## Checklist

| Area | Check |
| --- | --- |
| Structure | Meaningful title, headings, landmarks, lists/tables and current resource |
| Names/language | Explicit labels, matching visible/accessibility names, document/content language |
| Keyboard | All essential actions, skip navigation, logical order; no trap/hover/drag-only task |
| Focus | Visible indicator; modal entry/return; meaningful destination after navigation/removal; unobscured by sticky UI |
| Forms/authentication | Help/error associations, field-linked summary, correction, password-manager/paste compatibility under selected security policy |
| Status | Relevant announcements; persistent pending/unknown/conflict; no color-only meaning |
| Media | Appropriate alternatives/captions/descriptions and usable playback where applicable |
| Motion | Respect reduced motion; assess automatic/flashing content; meaning remains without animation |
| PDF | Reading order, structure, language, text/alternatives and navigation as applicable |

## Visual checks

Apply the relevant WCAG criterion and exceptions to rendered states.

| Check | Reference |
| --- | --- |
| Ordinary/qualifying large text contrast | 4.5:1 / 3:1 — 1.4.3 |
| Applicable control/graphic contrast | 3:1 — 1.4.11 |
| Text resizing | 200% without loss — 1.4.4 |
| Reflow | Equivalent 320 CSS-pixel width; assess two-dimensional exceptions — 1.4.10 |
| Target size | 24×24 CSS pixels or permitted exception — 2.5.8 |

Prototype rules use practical 44px controls; that does not alter standard exceptions. Test both themes, errors/placeholders/focus/selection, spacing overrides, long EN/DE text and narrow/enlarged layouts. Token calculations or a 390px screenshot alone are insufficient.

## Review and findings

![Accessibility review](Diagrams/accessibility-review.svg)

[Source](Diagrams/accessibility-review.puml) · [PNG](Diagrams/accessibility-review.png)

Combine automated checks with manual keyboard, assistive, contrast and reflow review. Record criterion, candidate, role/start state, browser/OS/input/assistive settings, steps, expected/observed result, evidence and limits. Retest affected components/journeys after fixes; keep untested criteria visible.

[Usability observations](../Validation-And-Handoff/12-Usability-Testing.md) and accessibility criterion results are distinct. #26 retains release-wide qualification; #158 covers prototype review. [Shared rules](../Design-System/01-Design-System-Specification.md) record glass/motion fallback and pending runtime checks.

## References

[WCAG 2.2](https://www.w3.org/TR/WCAG22/) · [ARIA practices](https://www.w3.org/WAI/ARIA/apg/practices/read-me-first/) · [Keyboard](https://www.w3.org/WAI/WCAG22/Understanding/keyboard.html) · [Reflow](https://www.w3.org/WAI/WCAG22/Understanding/reflow.html) · [SRS quality requirements](../../../02-Requirements-Engineering/01-Software-Requirements-Specification/03-Requirements-Specification/14-Quality-Security-And-Recovery-Requirements.md)

<!-- Compatibility targets for existing SDLC links. -->
<a id="5-accessibility-and-responsive-behavior"></a>
