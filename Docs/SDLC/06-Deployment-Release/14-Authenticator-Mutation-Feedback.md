# Authenticator mutation feedback — 2026-12-30

## Selected continuation

The [recovery-code response slice](13-Recovery-Code-Response-Handling.md)
explicitly left Inertia preparation/disable outcomes outside its scope. This
continuation handles those existing requests without changing their server
contracts or authentication policy.

A synchronous action reference now guards preparation and reviewed disable.
Only network/HTTP exception events belonging to that active request trigger
the action-specific uncertain state. The form clears the code input, focuses
feedback, prevents further factor writes and links to a full-page saved-status
check. It assumes neither success nor failure and never resends automatically.
The existing workspace warning remains available alongside the focused message.

Confirmed successful responses focus the page heading and close the review.
Preparation still uses POST with an empty payload; disable still uses DELETE
with an empty payload after the existing explicit acknowledgment. Pending work
blocks navigation, while uncertainty allows checking saved state. Cancelling
a review changes only local UI state. Recovery-code uncertainty retains its
separate wording and behavior.

No server controller, password/factor gate, role policy, limiter, recovery-code
implementation, database schema or credential was changed.

## Verification

Application and live-harness source:
`381542c6aa8efbe6a37c7f55d55efb57701c4596`. Exact images, run and receiving
checks are in the [redacted live result](Evidence/live-factor-mutations-20261230.json).

- The initial fixture lacked an unset/off state; it was corrected before the
  meaningful baseline run. That baseline then failed because preparation
  unlocked another write after a lost response. Failed logs remain private.
- Eighteen new configurations pass across Chromium, Firefox and WebKit,
  1280/390/320 px, light/dark. They separately exercise preparation and disable
  under network/HTTP failure, exact methods/payloads, disabled mutation controls,
  focused feedback and the saved-status link, pending preparation and explicit
  successful preparation/disable responses.
- Thirty-six adjacent account/security and recovery-code configurations pass
  across the same matrix. Core types, production build and both Docker builds
  pass. Selected automated axe rules report zero violations and no horizontal
  overflow in the tested uncertain-disable states. Desktop/narrow screenshots
  were inspected.
- The first hosted run, [CI 52804699664](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52804699664),
  failed an existing private-profile validation-focus assertion before reaching
  the new mutation fixture. PrivateProfile used a one-shot animation-frame
  callback from `onError`, which could run before its summary was committed.
  A focused effect now observes committed errors. The original assertion and
  its two-second timeout remain unchanged; all eighteen private-profile
  configurations pass across the three engines, and fresh Core types/build
  pass. This later focus-only correction is verified separately and is not in
  the images of the authenticator receiving record below.
- Unmocked browser/Laravel/MySQL run `18a35159be28474fa9e670d1b0d4a5f6` retains
  the earlier password/factor and reviewed code-rotation checks. A direct
  administrator disable request is HTTP 403 and its factor remains enabled.
  The administrator then removes the synthetic second administrator's duty
  through the existing reviewed UI. That ordinary target signs in with its
  original password and recovery code, confirms its password, and deliberately
  disables its own factor through the reviewed UI. Saved factor state becomes
  disabled, an ordinary password sign-in succeeds, and administration remains
  HTTP 403. Real preparation then shows the saved pending setup key while
  `enabled` remains false and confirmation is still required. The original
  administrator remains admitted.

Controlled fixtures intercept uncertain responses; the live journey does not.
No network loss after a committed real change was injected. No raw setup key,
QR image, recovery code, cookie or fixture credential is published. The pending
setup key remains in the existing authorized Inertia response; this slice does
not redesign or establish a complete privacy review of that existing response.
Published screenshots use an already-enabled synthetic fixture without keys.

The independent quality stack stopped with volumes/private evidence retained.
Migrations ran only through the guarded helper, and the normal development
stack/images were not replaced. Full authenticator setup confirmation with a
physical device, complete manual/assistive accessibility, selected-host
operations and owner acceptance remain separate. No deployment/release claim
is made.

![Desktop light mutation feedback](Evidence/factor-mutations-desktop-light.png)
![Narrow dark mutation feedback](Evidence/factor-mutations-mobile-dark.png)

## Reproduction and integration

```powershell
node Application/tools/browser-qa/core-factor-mutations.test.cjs
./Application/tools/check-live-administration.ps1 -Authentication -SourceRevision (git rev-parse HEAD) -CoreImage <sha256:core-image> -ForgeImage <sha256:forge-image>
```

CI includes the new Chromium fixture and extended real authentication journey.
The new delivery PR requires its own CI result.

[PR #237](https://github.com/Farhad-V/Web-Resumefolio/pull/237) passed
[CI 52796988551](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52796988551)
and merged as `8217ce6d84d3b22e4b3dc26ea804f473214bea20`.
Its separate post-merge integration run is
[CI 52803321346](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52803321346),
which completed successfully.
