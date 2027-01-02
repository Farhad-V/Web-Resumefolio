# Private profile frontend continuation — 2026-12-29

The owner asked to resume frontend development and delegated prioritization.
This slice improves the private profile, the source of reusable entries for
resume creation. It refines the existing floating-glass workspace in Operate
mode; the selected system sans, palette, independent application boundaries and
English interface are retained. The form's reading surfaces are opaque.

## Delivered behavior

- Workspace-aligned header, private-content guidance, entry count and direct
  resume-draft destination.
- Entry outline with text previews and keyboard-operable jump controls; compact
  horizontal navigation on narrow screens.
- Add, reorder and remove operations retain a useful focus target and announce
  the change. Character counts and existing 100-entry/2,000-character limits are
  visible; adding at the entry limit is disabled.
- Saved revision, unsaved, pending and error states are distinct. Successful
  saves adopt the acknowledged version and canonical entries as the new form
  defaults. A stale flash message is not shown as a new save while editing.
- In-app navigation/sign-out asks before discarding edits; navigation during a
  pending write is blocked. Browser unload uses the native unsaved-change guard.
- Version conflicts retain local text and require deliberate saved-state reload
  before resubmission. Validation errors have a focusable summary, field links,
  invalid-state/help associations and retained input. Index-based field errors
  clear after edits/reordering; version-conflict errors remain.

The request remains `PATCH /profiles/{id}` with `expectedVersion` and `entries`.
No PHP, schema, authority, publication behavior or private-content browser
storage was added. Existing backend ownership and version validation remain
authoritative.

## Verification

The pre-change browser reproduction failed because the saved/unsaved revision
state was absent. The final focused regression uses the real React/Inertia
page and workspace shell through Vite, with synthetic HTTP responses. It is
frontend integration evidence, not a live Laravel/MySQL end-to-end save test.

| Check | Result |
| --- | --- |
| Core `npm run types:check` | Passed |
| Core `npm run build` | Passed |
| Chromium, Firefox, WebKit | Three widths (1280/390/320), light/dark: 18 combinations passed |
| Save/authority-facing contract | Exact request fields, CSRF header, expected versions, pending-write lock, acknowledged revision, preserved conflict and deliberate reload passed against synthetic responses |
| Editing and focus | Keyboard outline/error links, add/move/remove focus, sign-out/navigation cancellation, field validation and empty-state recovery passed |
| Entry limit | 100-entry fixture disables adding; removing an entry permits adding again in each engine |
| Reflow/console/axe | No tested page overflow or page errors; zero automated A/AA tagged axe violations in populated and reloaded states |
| Visual review | Rendered desktop and mobile, light/dark examined; mobile outline sizing corrected after the first capture |

The focused Chromium suite is wired into CI. Local invocation:

```powershell
node Application/tools/browser-qa/core-private-profile.test.cjs
# Optional: RF_PROFILE_ENGINE=firefox or webkit (installed Playwright engines).
# Optional: RF_PROFILE_SHOTS=<local output directory> captures review images.
```

This does not establish full WCAG conformance, manual assistive-device/native
zoom coverage, browser-history back/forward preservation, user acceptance or
production deployment. The separate copied-file restore limitation in the
[quality/recovery report](../../../../06-Deployment-Release/05-Quality-And-Recovery-Evidence.md)
is unaffected.

## Review images and continuation

Synthetic content only; these captures show the actual components used by the
frontend regression, not live user records.

![Private profile desktop](Private-Profile-20261229/desktop.png)

![Private profile narrow dark mode](Private-Profile-20261229/mobile-dark.png)

Next frontend priority: improve finding and choosing saved resume drafts in
the resume library, then review the profile-to-editor journey and account/error
surfaces. Owner visual acceptance remains separate from automated success.
