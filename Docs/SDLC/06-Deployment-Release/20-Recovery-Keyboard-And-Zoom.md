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
- Native zoom could leave a focused control outside the visible viewport. The
  first hosted CI failed that strict check at 400%; a local bounded geometry
  probe also reproduced an offscreen pagination link. Recovery now reveals an
  offscreen keyboard-focused task control with nearest, instant scrolling after
  the focus frame. It never changes focus, retries an operation or traps later
  user scrolling. The regression waits for stable in-view geometry across frames
  without scrolling/focusing the control from test code.

Production change and final regression source:
`5ce64022b106c1f03b01a45bf1a97a4211c8defb`.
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
passed the regular keyboard matrix but failed native 400% control visibility;
it was not merged. The corrective head requires its own new CI result.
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
