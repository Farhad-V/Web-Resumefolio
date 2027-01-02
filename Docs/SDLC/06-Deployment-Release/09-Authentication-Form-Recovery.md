# Authentication form recovery — 2026-12-30

## Selected continuation

After the administration workflow, the next frontend slice covers sign-in,
recovery requests, password reset, second-factor challenge and password
confirmation. The former recovery-code refusal did not identify its input as
invalid; errors lacked deliberate focus, pending inputs remained editable and
standalone auth pages lacked useful network-failure recovery.

Auth forms now associate each field with its own server error and focus the
error summary after rendering. Switching factor methods clears the old codes
and errors, then focuses the selected input. An in-flight guard and disabled
fieldset prevent duplicate submission or edits during a pending request.
Passwords/codes are cleared after completion or an unknown transport outcome.
Unknown outcomes stop further writes until an explicit fresh GET; reset-link
errors offer a new-link action. Missing links never expose a usable reset form.

The existing public/auth appearance, autocomplete, request bodies and native
input constraints remain. Reset fragments are consumed into component memory
and removed from the URL; secrets are not added to browser storage. The existing
`no-referrer` policy stays enabled.

Follow-up: the [delivered-link rehearsal](10-Delivered-Email-Recovery.md)
subsequently exposed a delayed production Inertia write restoring the fragment.
It records the stronger URL/history fix and actual delivered-link evidence;
the initial fragment assertions here were bounded by the synchronous fixture.

## Actual receiving-server finding

The first real invalid-code journey returned to `/login` rather than the
challenge. With Referrer suppressed, Laravel's default previous-page fallback
can still reference the last full-page visit while Inertia has navigated to a
later auth step. The server regression reproduced that exact wrong destination.

The ordinary exception renderer now sets a fixed local redirect target only
for validation errors on the five named auth POST routes. It then falls through
to Laravel's normal rendering. JSON 422 behavior, errors/error bags, secret
redaction, rate limits, credentials, factor verification and session authority
remain intact. No arbitrary return URL or Referrer is trusted, and no-referrer
was not removed. Invalid/expired pending contexts still fail the existing
receiving checks; successful requests follow their existing destinations.

## Verification

The UI matrix ran at `15594c6bce50d7d4fdbc7f772fecf5d85e942f11`.
The subsequent receiving fix and final application images are from
`ac5c2765c4554fc5bf11c10e0c4d096f21206df9`; the UI/matrix source is unchanged.
The [redacted live result](Evidence/live-authentication-20261230.json) records
exact images and run `367884c3680149aaa79e0982eb0d29d9`.

| Layer | Observed result |
| --- | --- |
| Initial UI regression | Recovery-code refusal lacked `aria-invalid=true`; the new assertion failed for that exact behavior |
| Rendered matrix | 18 Chromium/Firefox/WebKit × 1280/390/320 × light/dark configurations, five modes each: 90 WCAG-tagged scans with zero automated violations |
| Interaction checks | Field-specific descriptions, focus, factor switch, exact request bodies, pending duplicate lock, fragment privacy, missing/expired link and unknown-outcome explicit GET restart passed |
| Related UI/build | Six account/security cases, TypeScript, production build, Node syntax and PowerShell parse passed |
| Receiving regression | Without Referrer, invalid factor previously redirected to `/login`; canonical-form tests cover public forms, password confirmation, untrusted previous/Referrer destinations, JSON errors and redacted old input |
| Final server/code checks | Exact-image run: 31 authentication/concurrency/session/redirect cases, 418 assertions; PHPStan for app and bootstrap; full Core Pint, 286 files |
| Real browser/Laravel/MySQL | Invalid password, valid password, invalid recovery code, method switch, valid one-use recovery code, admitted admin receiving access, invalid/valid password confirmation and refusal of the consumed code in a new pending sign-in all passed |
| Real rendered error page | Zero automated tagged violations and zero incomplete rules in this bounded scan |

The real journey intercepts no requests. It uses fresh synthetic actors and
ordinary password/recovery-code handlers, without clearing rate limits or
weakening checks. An existing verified session remained admitted after the
separate invalid replay. Passwords/codes were absent from local/session storage.

Core/Forge keys, databases and storage were separate; HTTP used random loopback
ports. Mail remained array-only and identity/native activation stayed disabled.
The real and unit stacks were stopped, retaining volumes/private evidence;
normal development services and earlier recovery runs were untouched. Earlier
failed real runs are separate evidence and were not counted as passes.

Fixture responses prove UI states, including reset/forgot variants. This new
live journey does not claim successful mail delivery or a new end-to-end
password-reset-by-email rehearsal. Those backend paths retain their existing
standard-CI tests. Automated scans do not replace screen readers, native zoom,
physical devices, previous-major browsers, complete acceptance or final-host
operating/privacy/license/release decisions.

## Reproduction and integration

Build both application images from a committed source with the repository
Dockerfile and retain their exact IDs. With the guarded local image prerequisites
available, run from the repository root:

```powershell
./Application/tools/check-live-administration.ps1 -Authentication -SourceRevision (git rev-parse HEAD) -CoreImage <sha256:core-image> -ForgeImage <sha256:forge-image>
```

The existing identity fixture runner creates its own empty quality stack and
uses the synthetic administration actors. Its default administration scenario
is retained; `-Authentication` selects this separate journey/result. Cleanup
remains in `finally`. Only redacted result JSON is copied to
`.local/live-verification-results`; private credentials/cookies/SQL remain in
ignored `.local/quality-<run>`.

Run `node Application/tools/browser-qa/core-auth-forms.test.cjs` with
`RF_SECURITY_ENGINE` set to each pinned installed engine. CI runs its Chromium
matrix and the new real receiving journey after the existing administration
journey. The new delivery PR's own CI remains its integration gate.

Synthetic screenshots: [desktop light](Evidence/Authentication-Forms-20261230/desktop-light.png)
and [320px dark](Evidence/Authentication-Forms-20261230/mobile-dark.png).

[PR #232](https://github.com/Farhad-V/Web-Resumefolio/pull/232) passed
[CI 52647517773](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52647517773),
merged as `c85d3729c431705006a5dad241c380c38c8530bd`, and passed
[post-merge CI 52718905218](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52718905218).
This next slice makes no production deployment or stable-release claim.
