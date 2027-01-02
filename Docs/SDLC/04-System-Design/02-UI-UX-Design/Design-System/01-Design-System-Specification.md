# Design system specification

TECH-0155 · Review pending · Selected direction: floating glass D. The [current source review](../Validation-And-Handoff/19-Current-Mvp-Review.md) records independent Core/Forge implementation variants and priority findings.
[Journey inventory](../Journeys-And-Navigation/16-Mvp-Journey-Screen-State-Inventory.md) · [Sources and history](../Validation-And-Handoff/18-Mvp-Journey-Source-Trace.md)

[View the component catalogue online](https://farhad-v.github.io/Web-Resumefolio/design-system/) · [Open the source catalogue](Catalogue/index.html)

The catalogue is a review candidate. Component examples require review before use across application screens.

## Visual direction

- Lavender/blue scene in light mode; dark blue/violet scene in dark mode.
- Luminous coral/violet objects behind translucent shell surfaces; opaque areas for dense text, forms and confirmations.
- Decorative objects are non-interactive and convey no status. Avoid nested glass panels.
- Retain 80% reading surfaces. Use opaque fallback for reduced transparency/no blur, and system colors in forced-color mode.
- Use the existing system sans. No new font, library or paid asset is selected.

## Palette

Floating Glass is the single visual system for Core, ProjectForge and connected prototypes. Light is the default color mode; dark is an accessibility/preference variant of the same layout, not an alternative design theme. Separate application deployments retain independent preference keys. Dense content and document output remain opaque.

| Role | Light | Dark |
| --- | --- | --- |
| Opaque panel | #faf8ff | #211b30 |
| Primary text | #20233e | #faf7ff |
| Secondary text | #474b69 | #e0d9ed |
| Group boundary | #b7aecb | #766888 |
| Interactive boundary | #4f486d | #b6a8ce |
| Focus | #3b428c | #e0c3ff |
| Hover | #e2d9f2 | #413250 |
| Selection | #d3c4ed | #4d3b64 |
| Primary action background | #494285 | #e5d7ff |
| Primary action text | #ffffff | #2d1f42 |
| Action hover | #373265 | #cdb5f1 |
| Text selection | #cbb8eb | #59446f |
| Glass reading surface | rgba(250,248,255,.8) | rgba(35,29,53,.8) |

Keep existing semantic error/status colors until their actual combinations are reviewed. Pair status colors with text.

## Type and layout

Prototype values to validate:

| Element | Rule |
| --- | --- |
| Body | 1rem; line-height about 1.5; prose measure 65–75ch |
| Page heading | 2rem desktop / 1.75rem narrow |
| Section heading | 1.25rem |
| Metadata | Normally .875rem; essential information remains readable |
| Spacing | .5rem label/help; .75–1rem controls; 1.5–2rem sections |
| Forms | Usually at most 48rem; wider only for useful comparison |
| Shape | Shell 1.25–1.65rem; reading groups .75–1rem; controls .65–.75rem |
| Actions | One primary action per decision group; practical 44px control height |

Screen order: purpose/resource → language/version/state → main action/content → supporting detail → persistent result/recovery.

## Navigation

| Context | Rule |
| --- | --- |
| Core | Overview, Profile, Resumes, My Files, Applications, ProjectForge, Account & security; authorized administration only |
| Application detail/progress/resume selection | Keep Applications current on `/applications/...` |
| Resume editor/publication | Keep Resumes current; identify language and revision |
| Resume-scoped actual-material capture | Identify application and associated resume; provide a clear application return path; finalize active-section treatment in #156 |
| Forge | Repository list → detail → Files/History/Issues/Board; preserve repository/revision/path |
| Recipient | Selected content/downloads only; no owner sidebar or private history |
| Long forms | Section links with focusable heading targets and scroll margin |

Narrow layouts use accessible navigation disclosure. Route changes orient focus to content; dialogs/removals return focus to a useful surviving control. Core and Forge remain independent applications.

## Controls and feedback

| Pattern | Required behavior |
| --- | --- |
| Links | Real destination, meaningful name, visible focus, current-location cue |
| Buttons | Operation verb; accurate pending label; normal/hover/focus/disabled states |
| Inputs | Persistent label, stable ID, help/error association, appropriate type |
| Errors | Persistent summary with field links; aria-invalid/aria-describedby; retain permitted input |
| Selection | Native checkbox/radio/select; clear selected/disabled meaning; no automatic material selection |
| Groups | fieldset/legend for related decisions; preserve disabled behavior |
| Disclosures | Keyboard-operable; never hide essential consequences or errors |
| Confirmation | Exact target/language/version/material and consequence before confirm; safe cancel |
| Status | Text and suitable announcements; pending/conflict/unknown must persist |
| Lists/boards | Real item destinations; empty/no-match/unavailable distinct; keyboard alternative to dragging |
| Downloads | Exact eligible representation; no unrelated language/material fallback |

Use [feedback rules](../Screen-And-Interaction-Design/09-Interaction-And-Feedback.md) and inventory states A–J. Unknown effect requires recorded-outcome checking, not blind repetition. Preserve inputs only within existing privacy/session rules; no new private-content browser storage.

## Keep outcomes distinct

| Action | Meaning |
| --- | --- |
| Save/apply | Update selected private source/draft; other drafts/publication remain separate |
| Generate/associate PDF | Exact language/input/variant; availability is a separate state |
| Publish | Confirm reviewed material; later edits stay private |
| Share | Configure publication access; does not send material |
| Record progress/follow-up | Manual tracking; no delivery or calendar/reminder implication |
| Capture actual material | Confirm exact sent files/text/time; preserve immutable history |
| Request repository | Received/pending/ready/Git availability are separate |
| Change issue/board | Stable identity/version; issue authority is not Git write |
| Administer account | Exact permitted target/action; no general private-content authority |

## Responsive, language and motion

- Check 320px reflow, representative 390/1440px layouts, 200% text resizing and long EN/DE content. Document justified two-dimensional exceptions and alternatives.
- Stack editing/validation before supporting comparison. Keep selected target before confirmation. Do not truncate essential names, versions or errors; sticky content must not hide focus.
- English interface; independently maintained EN/DE professional content. No automatic translation or silent missing-language fallback. Preserve date/timezone meaning.
- Keep Appearance visible. Light is the default even when the system requests dark. Apply a valid saved manual choice before render; synchronize same-app tabs; keep current-page changes working if storage fails. System reduced motion is independent of the selected color mode.
- Use one slow decorative scene. Pause all objects; retain manual choice; honor system reduced motion. Ordinary status updates still work.
- Existing scene uses 22-second movement, 16px/-25px translation. Core shell currently changes near 48rem/70rem; validate against content rather than device names.

## Verification and handoff

Calculated ratios, light/dark: primary text 14.54/15.67; secondary 8.04/12.12; action text 8.75/11.18. Secondary text on the 80% glass has conservative bounds of 5.02/6.18 over black/white extremes, assuming opaque text and no extra opacity/blending. These are calculations, not rendered accessibility acceptance.

Check actual text/placeholder/error/control/focus/selection combinations and complete tasks under [Accessibility](../Inclusive-Design/10-Accessibility.md). Core React reduced-motion runtime behavior still needs its own check; prototype emulation is separate evidence.

#156/#157 build connected synthetic prototypes; #158 records observations, assistance, fixes and retests; #159 is closed following the [#159 owner-directed transition](https://github.com/Farhad-V/Web-Resumefolio/issues/159#issuecomment-8033340637), not blanket UX approval. Mark simulation clearly; separately approved implementation may continue under existing requirements and gates.