# Light and dark website modes

Closeout update, 2026-12-04: [Sprint 05 closeout](Sprint-05-Closeout.md) supersedes
historical open-status statements below. Shared-shell zoom/keyboard evidence from
merged PR #102 is credited; full cross-engine/assistive acceptance remains #26.

Owner instruction: "the website should have dark and white modes." Implemented as
a continuation of PR #90. Exact final head/CI is recorded on #11 and the PR.

## Behavior

- Appearance offers keyboard-operable Light/Dark toggle buttons with pressed-state
  semantics, on Core public/auth/private pages and the current Forge entry page.
- Semantic surface/text/control/action/error/focus colors cover both palettes.
  QR codes retain an explicit white canvas. Native controls use the selected color
  scheme; no animation is required to change modes.
- A head initializer selects a valid stored light/dark value before the app renders,
  otherwise system preference. Storage exceptions are contained. The current-page
  switch still works when storage is unavailable; storage then cannot guarantee
  persistence across a full reload.
- Core uses `resumefolio-core-theme`; Forge uses `resumefolio-forge-theme`, in their
  own origin storage. No account/session/auth state is shared or changed. Same-app
  tabs synchronize, while the independent apps can retain different preferences.

## Browser observations

Actual local browser checks passed:

| Check | Observation |
| --- | --- |
| Core sign-in Light/Dark | White surface + dark text in Light; dark surface + light text and reversed primary action in Dark; both selected states correct |
| Keyboard selection | Enter on a mode button changes the palette and pressed state |
| Reload/navigation | Light remained after reload; Dark remained after Core navigation to recovery and reload; authenticated workspace reload retained Light |
| Same-app tabs | Changing Core to Light in another Core tab updated the original tab |
| App separation | Forge retained Dark while Core remained Light; Forge Light and Dark each survived reload |
| Private pages | Actual workspace/header/sidebar/profile panel and private-profile textarea used dark semantic colors; switching to Light restored original light surfaces |
| Narrow layout | Actual Core width 320: Appearance controls, recovery form and authenticated profile fit without horizontal overflow |
| Logout | Dark selection remained on the public landing page after actual sign-out |

The local browser account/profile/session/audit fixture was attributed and removed;
its profile was never saved or published. Temporary viewport override was reset.
No live server or production deployment was changed.

Computed browser colors and independent luminance calculations gave these ratios:
Light primary text/white **15.55:1**, Light secondary/page **6.02:1**, Dark primary
text/panel **14.92:1**, Dark secondary/page **10.37:1**, Dark primary action text/
background **12.79:1**, Dark control border/page **6.22:1**. These measurements cover
the named normal-state pairs, not whole-product WCAG conformance or every disabled,
hover, error or assistive-technology combination.

Both Docker frontend stages passed TypeScript and production Vite compilation.
Final hosted CI rebuilds and checks both applications on the submitted revision.
I11-T02's actual browser zoom/cross-browser/assistive verification remains open;
this theme addition does not turn reflow evidence into a zoom or G5 pass.
