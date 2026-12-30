# Invitation activation rehearsal — 2026-12-30

## Selected continuation

The [delivered recovery rehearsal](10-Delivered-Email-Recovery.md) left the
invitation lifecycle outside its browser evidence. This continuation covers
administrator invitation, isolated local SMTP delivery, the original delivered
activation link, deliberate validation retry, one-use consumption and ordinary
account admission. It adds no production provider or deployment.

`ActivateAccount` now uses the existing shared authentication form while keeping
its component name, labels, password constraints and POST contract. It submits
only token, password and confirmation. Pending inputs are disabled, duplicate
submissions are synchronously blocked, validation errors focus a linked summary,
and passwords clear after completion. An uncertain response locks resubmission
and directs the recipient to sign in or reopen the complete invitation.

The original implementation failed the focused pending-input regression. The
new fixture also found that opening a complete link on an already mounted
missing-link page performs a same-document hash navigation. Reset/activation
forms now accept a new fragment while idle, clear obsolete feedback and secrets,
and synchronize the cleaned URL with Inertia. No fragment can retarget an active
request. Tokens remain in component memory for deliberate validation retry;
settled URL/history and local/session storage do not contain the accepted token.

With no Referrer, activation validation now returns to `/activate` through the
existing named-route exception mapping. Laravel's normal error bag, JSON 422,
secret redaction, password rules, rate limits and authorization remain intact.

## Real receiving evidence

Application images were built from `2592b4d4b49a6a11617e4148c6ea696f7f11a12e`.
The final live harness source is `5f16e45b6e4ffad83105d5b87a4597ed0b4ab64f`;
its later change only narrows the invitation status selector and retains private
dispatch diagnostics. Exact image IDs and run identity are in the
[redacted result](Evidence/live-invitation-20261230.json).

The live browser journey uses real password/second-factor admission for the
synthetic administrator. It sends one invitation through the ordinary encrypted
queue to the pinned internal Mailpit and opens that exact delivered URL without
origin substitution or token reconstruction. A mismatched confirmation focuses
feedback and clears passwords; a deliberate retry succeeds using the same link.
Activation redirects to sign-in without authenticating the recipient. The new
password admits the recipient to the workspace, while administrator receiving
is HTTP 403 and ProjectForge remains `not_entitled`.

A consumed delivered link is refused without replacing the password or ending
the previously activated session. A second invitation is disabled through the
reviewed administration UI before dispatch; the bounded ordinary worker drains
the queue without delivering that invitation. Pending/failed queues must be
empty. No SQL/token repair, rate-limit reset, automatic uncertain-send replay or
authorization bypass is used.

The capture bridge preserves its default recovery-only actor/job restrictions.
An explicit invitation purpose permits only the two exact additional synthetic
addresses owned by that run and only invitation jobs. Mailpit has no published
ports or relay, Forge stays on array mail, and keys, databases and storage stay
separate. Raw messages, tokens, credentials and failed-run diagnostics remain
inside ignored private run directories. The owned stacks stop with volumes and
evidence retained; the normal development stack is untouched.

## Browser and integration checks

- Eighteen activation states: Chromium, Firefox and WebKit; 1280/390/320 px;
  light/dark. Delayed history resolution, exact payload, field errors/focus,
  pending duplicate lock, missing/unavailable links, same-document reopening and
  uncertain responses pass. Automated axe checks report zero violations and no
  horizontal overflow in those tested states.
- The five existing authentication modes pass their 90 selected browser states.
- Core TypeScript checking, production build and changed PHP formatting pass.
- The affected invitation/authentication/concurrency/session and redirect suite
  passes: 43 tests, 577 assertions on the independent test database. The suite
  uses its expected array mailer, with the explicit SMTP test using local
  Mailpit. Earlier attempts exposed test-environment setup mistakes (SMTP as
  the default for array-transport assertions, then dependencies started after
  the test process); both failed results are retained. The final run waits for
  database/Mailpit readiness before starting the process.
- Default delivered password recovery passes again on the same exact images:
  run `e3022a31106d4394accd244fc8544479`, two captured recovery messages,
  preserved second factor, old-password/session refusal and replay refusal.
  Its [redacted regression result](Evidence/invitation-recovery-regression-20261230.json)
  remains distinct from the original recovery evidence.

Two early live invitation runs stopped on an ambiguous test selector: the
workspace and invitation page both have status regions. Selecting the exact
queued message resolved the harness failure; no queue guard was relaxed and
no uncertain mail send was replayed. A separate unit fixture allocation raced a
stopping owned network; the final unit run uses its retained, ready dependencies.

Synthetic screenshots inspected at desktop and narrow width:

![Desktop light validation feedback](Evidence/activation-desktop-light.png)
![Narrow dark validation feedback](Evidence/activation-mobile-dark.png)

Fixture requests are intercepted to control pending/error timing; they are
distinct from the unmocked real SMTP/browser journey above. These checks do not
establish full assistive/physical accessibility, provider/TLS/DNS delivery,
expired-link browser timing, invitation reissue, selected-host acceptance or a
release decision. Existing backend expiry/authority tests retain their separate
scope.

## Reproduction

```powershell
node Application/tools/browser-qa/core-activation.test.cjs
./Application/tools/check-live-email-recovery.ps1 -Invitation -SourceRevision (git rev-parse HEAD) -CoreImage <sha256:core-image> -ForgeImage <sha256:forge-image>
```

The wrapper owns a fresh quality run and stops it in `finally`. Only redacted
`live-invitation-result.json` is copied into `.local/live-verification-results`.
CI runs the Chromium fixture and the real delivered invitation journey alongside
the existing recovery suite. Its new delivery PR has its own CI gate.

[PR #234](https://github.com/Farhad-V/Web-Resumefolio/pull/234) passed
[CI 52731953321](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52731953321)
and merged as `77b01e61c80841c2ceae9e416a289b406ff459ff`.
[Post-merge CI 52737253692](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52737253692)
also completed successfully before this continuation was submitted.
