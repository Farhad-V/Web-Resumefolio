# Recovery keyboard and native zoom — 2026-12-31

## Findings and correction

Three bounded keyboard findings were reproduced on the actual React recovery page:

- Recovering from a paginated trash URL changes the receiving URL. Workspace
  navigation focus overwrote the newly received success focus. Recovery feedback
  now explicitly opts into destination focus; the shell prioritizes its alert,
  then status, and otherwise retains normal workspace-content focus. Only the
  recovery page opts in. Keyboard navigation onward to the saved-resume index
  verifies the normal fallback still works.
- Under the tested WebKit defaults, ordinary task links were skipped by Tab:
  Shift+Tab from recovery returned to Sign out instead of All resume drafts.
  Recovery navigation, saved-state/error links and pagination now explicitly
  participate with tabIndex=0, preserving document order and native key behavior.
  No positive tab order, custom key trap or stylesheet redesign was introduced.
- Native 400% exposed delayed hash scrolling after Skip to content. The router
  scrolled the workspace region again after Tab had already focused recovery,
  leaving that button offscreen. A diagnostic trace identified the region as
  the later scroll target, not the button. The skip link now owns focus and its
  one immediate in-page scroll; its href fallback and modified clicks remain.
  The temporary per-control scrolling compensation was removed. The test waits
  for stable in-view geometry without scrolling/focusing the control itself.

Production change and final regression source:
`3c9a2455e8ba98880a7359bc51184ffb1db6db3a`.
Request bodies, source/version checks, ownership, retention, storage and server
policies remain unchanged.

## Fresh local verification

[The structured result](Evidence/recovery-keyboard-zoom-20261231.json) records:

- Eighteen keyboard/reflow configurations: Chromium, Firefox and WebKit;
  widths 1280, 640 and 320 CSS pixels; light/dark. Tab and Shift+Tab reach the
  skip link, recovery action, saved-state links and pagination in normal order.
  Enter and Space activate recovery; pending duplicates remain blocked.
- Paged validation, newer-revision conflict, network and HTTP uncertainty retain
  owned feedback focus. Interactive focus targets remain fully inside the
  viewport with a visible outline; larger feedback regions remain visible and
  scrollable. Successful recovery focuses status, then Tab reaches its saved
  link; Enter opens the actual index component with ordinary destination focus.
- Six native Chromium zoom configurations: 100%, 200%, 400%, light/dark. The
  same keyboard cases pass without horizontal scrolling. Native factors are
  read back from chrome.tabs.getZoom; no CSS zoom, pinch scaling or viewport-size
  substitution is used in this matrix.
- The six native configurations also pass in isolated Ubuntu/Playwright Docker
  QA with read-only application/test mounts, no network and no database. The old
  version fails in that same environment; the owned skip-link correction passes.
- The adjacent recovery-outcome and trash/editor/conflict/recovery tests pass.
  Core type checking and production build pass. Selected axe WCAG-tagged checks
  report zero violations in the tested receiving state.

| Native browser factor | CSS viewport | devicePixelRatio | visualViewport.scale |
| --- | --- | --- | --- |
| 1 / 100% | 1280 × 900 | 1 | 1 |
| 2 / 200% | 640 × 450 | 2 | 1 |
| 4 / 400% | 320 × 225 | 4 | 1 |

The QA helper uses an isolated persistent bundled Chromium profile and a
loopback-only extension. It resizes a real browser window rather than emulating
a device viewport, then changes native per-tab zoom. It never uses a personal
browser profile. The native screenshots below are original compositor viewport
captures, not resized or cropped images.

![Native 200% light keyboard focus](Evidence/recovery-native-200-light.png)
![Native 400% dark keyboard focus](Evidence/recovery-native-400-dark.png)

## Evidence boundaries and harness findings

The original paged-focus and WebKit-link failures remain in private local logs.
Initial [CI 52984568459](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52984568459)
passed regular keyboard checks but failed native 400% visibility. The bounded
wait/per-control compensation in [CI 52986748822](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52986748822)
did not resolve it. [Diagnostic CI 52988149473](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52988149473)
showed recovery focused near y=88, then a later scroll of the workspace region
moving it to y=466 outside a 225px-high viewport. The old version reproduces in
Linux locally; the actual skip-link fix passes. No failed head was merged and
the final head requires a new successful CI result.
Firefox reported a solid 1.8px outline for the authored 2px feedback rule; the
visibility assertion allows that rounding without changing production styling.
Chrome reports 400% as 3.9999999999999996; the readback assertion uses bounded
floating-point tolerance. Early emulated-viewport/full-page captures clipped or
blanked native-zoom pixels and are not accepted visual evidence. Removing device
emulation and capturing the actual compositor surface produced the inspected
1280 × 900 native viewport images. No image editing was used.

This is keyboard-event automation and inspected headless-browser rendering,
not an observed human or screen-reader acceptance session. Firefox/WebKit
results are keyboard/reflow checks; their native browser-zoom controls were not
exercised. Complete assistive/device/previous-major-browser and final-host gates
remain separate. No production deployment is performed.

The actual Laravel/MySQL CI journey additionally reuses only its own previously
authenticated test session in the isolated zoom browser. At native 400% it
recovers with Space, checks focused success, follows the saved link with Enter
and opens the recovered German draft with Tab/Enter. Existing exact wording,
revision, English isolation, ownership and PDF checks remain. Hosted completion
belongs to this delivery PR's own CI result; adding assertions alone is not a
claim of a completed server execution.

## Reproduction

```powershell
node Application/tools/browser-qa/core-resume-recovery-accessibility.test.cjs
$env:RF_RECOVERY_NATIVE_ZOOM='1'
node Application/tools/browser-qa/core-resume-recovery-accessibility.test.cjs
Remove-Item Env:RF_RECOVERY_NATIVE_ZOOM
```

RF_LIBRARY_ENGINE selects firefox/webkit for keyboard/reflow checks. Native
zoom deliberately uses pinned bundled Chromium. CI runs regular and native
matrices plus the real server receiving journey. API references:
[Playwright extension contexts](https://playwright.dev/docs/chrome-extensions),
[Chrome per-tab zoom](https://developer.chrome.com/docs/extensions/reference/api/tabs#method-setZoom),
[Chromium viewport capture](https://chromedevtools.github.io/devtools-protocol/tot/Page/#method-captureScreenshot).
