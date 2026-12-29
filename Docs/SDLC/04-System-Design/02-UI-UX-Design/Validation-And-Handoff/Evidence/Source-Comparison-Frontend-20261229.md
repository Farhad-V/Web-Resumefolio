# Profile-to-resume comparison continuation — 2026-12-29

The owner instructed checking and merging PR #228 after successful CI, then
independently prioritizing the next frontend slice. [PR #228](https://github.com/Farhad-V/Web-Resumefolio/pull/228)
passed [CI 52590037342](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52590037342)
and was merged as `3fe838e51c9343f8fe99d7a15d9ba113b661929d`. Draft preparation
occurred separately while CI ran; the final implementation and checks use the
merged revision as their base. The delivery PR identifies the exact feature head.

## Selected priority and delivered behavior

After profile editing and resume discovery, the next boundary is reviewing
profile wording before applying it to a language-specific resume. The inline
editor comparison previously retained its last successful payload after a
failed refresh. A deterministic pre-change browser reproduction loaded a
comparison, returned a synthetic HTTP 503 on refresh, and demonstrated that
the old Apply button remained enabled.

The inline panel now invalidates its previous comparison as refresh begins.
Failure leaves Apply disabled; a new successful refresh is required. Known
local wording stays visible while source wording is unavailable. Existing
independent-wording and saved-version guards remain. Applying inside the editor
still changes only the working draft and requires a separate save.

The full comparison page now provides:

- Workspace-aligned resource/language and draft/profile revision context.
- Clear add, replace, remove, protected-independent and unchanged categories,
  with opaque side-by-side reading surfaces that stack on narrow screens.
- Optional display of unchanged entries. Unchanged and protected entries are
  never selectable; hiding unchanged entries cannot hide a selected mutation.
- Explicit selection counts and action effects. Nothing is selected automatically.
  The action updates the **saved private language draft**, distinct from the
  inline editor's local-only action; it does not publish.
- Selection limited to 100 eligible identities and projected draft capacity
  checked before submission, accounting for selected additions and removals.
- Pending-operation locks and version/error handling that requires deliberate
  saved-state reload before applying again. No automatic replay is introduced.

The versioned `POST /resumes/{id}/drafts/{locale}/apply` contract, backend
ownership/override enforcement and publication/history rules are unchanged.
No PHP, schema, private-content browser storage, new dependency or production
configuration was added. The existing floating-glass palette, system font and
English interface are retained in Operate mode. The action group follows the
review content rather than covering comparison controls.

## Verification

| Check | Result |
| --- | --- |
| Pre-change inline refresh regression | Failed at the intended assertion: a failed refresh left old Apply enabled |
| Four semantic unit tests | Passed: independent priority, exact null/unchanged classification, eligible unique selection/non-mutation and resulting capacity |
| Core TypeScript / production build | Passed |
| Chromium, Firefox, WebKit | All 18 combinations of 1280/390/320 widths and light/dark passed |
| Full-page review | Keyboard selection, unchanged/protected disabled controls, exact CSRF/version/selected-ID request, pending lock, conflict/reload reset, empty and capacity-boundary cases passed |
| Inline actual editor | HTTP failure invalidation, retained local wording, protected/stale refusals, successful refresh and local-only apply with unsaved status passed |
| Existing editor/trash regression | Passed at all three widths, retaining throttling, editor conflict, trash confirmation and recovery behavior |
| Render/axe | No tested page errors or page-level horizontal overflow; zero automated A/AA tagged violations in the populated full-page review; desktop/mobile light/dark render inspected |

The focused browser suite renders real React/Inertia pages through Vite. Server
responses are synthetic: it does not establish a live Laravel/MySQL source-apply
transaction, production delivery, full WCAG conformance, previous-major/native
assistive coverage or observed user acceptance. The inline case uses the actual
resume editor component, not a substitute editor model. Existing server
authority remains decisive.

Unit and focused Chromium regressions are wired into CI. Reproduce:

```powershell
node --test Application/Core/resources/js/tests/sourceComparison.test.mjs
node Application/tools/browser-qa/core-resume-source.test.cjs
# Optional RF_SOURCE_ENGINE=firefox or webkit with installed Playwright engines.
# Optional RF_SOURCE_SHOTS=<local directory> captures review images.
```

## Review images

Synthetic fixture wording only; actual comparison-page components.

![Source comparison desktop](Source-Comparison-20261229/desktop.png)

![Source comparison mobile dark mode](Source-Comparison-20261229/mobile-dark.png)
