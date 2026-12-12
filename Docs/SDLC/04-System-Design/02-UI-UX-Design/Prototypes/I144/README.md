# UI/UX layout alternatives — issue #144

Open layout-alternatives.html in a browser.

Preserved alternatives:
- A: Persistent sidebar.
- B: Compact top navigation.
- C: Task-first workspace.

Each alternative includes Core dashboard and ProjectForge repository views,
light/dark controls and responsive layouts.

This is an exploratory prototype using fictional content and simulated actions.
It does not connect to application services or save product data.
Rendered verification and owner selection remain pending.
No alternative is approved for implementation yet.

Related issues: #144, #145 and #146.

## D: Floating glass proposal

Owner-requested translucent, floating surfaces inspired by the supplied reference.
Includes a lavender/blue layered background, blurred navigation/content surfaces,
more opaque reading/form areas, light/dark modes, gentle hover and background
motion, reduced-motion/transparency preferences and a no-blur fallback.
A/B/C remain available unchanged in the selector; D is the initial preview.
No live application changes or product acceptance is claimed. Visual, contrast,
keyboard and responsive verification of D remain pending.
## Owner direction and prototype checks

The owner selected D's floating glass visual direction.
Browser checks covered desktop/mobile, both themes, filtering, clearing results,
and creation-form focus/return focus. No horizontal overflow was observed.
Reduced-motion rules were inspected; runtime preference testing and measured
contrast across the moving backgrounds remain pending.
This is prototype verification, not application or full accessibility acceptance.
## Readability and motion correction

Strengthened D reading surfaces and placeholder text; added Pause/Resume.
Browser inspection confirmed all four objects pause and resume.
Chrome reduced-motion emulation changed the control to disabled
"Reduced motion enabled"; emulation was removed afterward.

Computed reading surfaces use 80% opacity. Conservative alpha-compositing
bounds for secondary text are 5.02:1 light and 6.18:1 dark against arbitrary
black/white backdrops. These are calculated bounds, not screenshot measurements
or whole-interface accessibility certification.

A/B/C remain preserved. Application screens remain unchanged.