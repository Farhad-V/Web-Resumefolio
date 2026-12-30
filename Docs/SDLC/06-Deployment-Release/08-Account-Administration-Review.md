# Deliberate account administration — 2026-12-30

## Selected continuation

After the guarded copy recovery, the next independently executable frontend
slice is the administrator's account-authority workflow. The former page sent
status, duty and session changes immediately. These operations revoke the
selected account's sessions, so the operator needs the exact target and effect
before sending the request. This addresses part of the previously untested
administration/error/transient-state matrix; it does not replace owner or
assistive-user acceptance.

The page now follows the existing workspace/account styling. A single inline
review freezes the selected account, version and proposed operation. It names
the account, shows the status transition or duty/session effect, and requires
an acknowledgment before confirmation. Other actions lock during review and
submission. Cancel sends nothing and restores focus. Self status/duty changes
remain unavailable; invited accounts retain only their existing legal choices.

Changed or missing target props disable confirmation. A known version refusal
focuses its error and requires another deliberate review; updated props refresh
the status selection. Unknown network/HTTP outcomes lock further writes until
the operator reloads saved accounts. Requests are not retried automatically.
API payloads, expected-version checks and server authorization remain intact.

The real journey also found a server continuation defect: successful
self-revocation redirected back into administration, where the ended session
correctly received 403. The controller now explicitly logs out, invalidates the
receiving session, regenerates its CSRF token and redirects to sign-in after the
successful self effect, following the existing private-session controller's
pattern. Target sessions/generations and the audit are still changed by the
same locked service; other-account operations keep the actor signed in.

## Evidence and limits

Application images and final verification code were built from
`62a3f4962c537beda17fe7bceb405888f77741cd`. Exact Core/Forge image IDs are in the
[redacted live result](Evidence/live-administration-20261230.json).
Run `095be40e4ef041c39577b8b708deb067` had fresh synthetic users, independent
keys/databases/private volumes and random loopback ports. Mail remained
array-only, external identity/native Git stayed disabled, and normal development
or prior recovery volumes were not changed. The wrapper stopped its own stack
in `finally` and retained volumes/private evidence.

| Layer | Result |
| --- | --- |
| Initial regression | The old UI sent one POST before review; the new assertion failed for that exact behavior |
| Browser fixture matrix | 18 Chromium/Firefox/WebKit × 1280/390/320 × light/dark states passed: exact payload, acknowledgment, cancel/focus, all-row pending locks, stale error, uncertain outcome/reload, self/invited/empty states, reflow and zero automated WCAG-tagged violations |
| Focus correction | A WebKit failure showed error focus scheduled before render; moving it to a post-render effect passed the final three-engine matrix |
| Related UI regression | Six Chromium account/security cases passed; TypeScript and production Vite build passed |
| Server regression | Before the fix, the self-revocation test expected `/login` but received `/admin/accounts`; final administration suite passed seven cases / 63 assertions |
| Broader related server checks | Exact-image final run: 46 administration/session/authentication cases / 594 assertions; full Core Pint (285 files) and PHPStan passed |
| Real browser/Laravel/MySQL | Two real password plus one-use recovery-code sign-ins, ordinary admin denial, unchanged state on cancel, concurrent version refusal, focused error/explicit reload, reactivation, duty assignment/removal, mandatory factor setup for a newly assigned administrator, target session revocation, unaffected other admin and current-admin logout all passed |
| Actual rendered admin page | Zero automated WCAG-tagged violations; color-contrast remained an incomplete/manual rule |

Fixture transport responses are synthetic and prove interaction states; the
separate live journey intercepts no requests and proves actual receiving-server
effects. An earlier broader local selection included the invitation delivery
test, which requires Mailpit and could not connect in this array-mail quality
stack. It was not counted as passed or changed/skipped in the test source. The
related final selection excludes invitation delivery; the standard full CI
runner retains its Mailpit configuration and full suite.

Real screen-reader/native-zoom/physical-device/previous-major checks, complete
accessibility/user acceptance, selected-host operations and final privacy/license
and release decisions remain open. No production rollout or stable release is
claimed. Earlier failed live attempts remain separate under private quality
runs; they are not counted as successful final evidence.

## Reproduction

Build both application images from the intended committed source using the
repository Dockerfile and record their exact IDs. Existing guarded local image
prerequisites from the [Docker workflow](../../../Application/docker/README.md)
are required by the quality helper. From the repository root:

```powershell
./Application/tools/check-live-administration.ps1 -SourceRevision (git rev-parse HEAD) -CoreImage <sha256:core-image> -ForgeImage <sha256:forge-image>
```

The wrapper creates an independent empty run, uses `Seed -Fixture administration`,
starts the selected exact images, executes the live journey and copies only its
redacted result to `.local/live-verification-results`. Fresh synthetic recovery
codes are consumed by the ordinary second-factor handler; authentication/session
guards and rate limits are not bypassed. Passwords, codes and cookies stay under
ignored `.local/quality-<run>` and must not be published.

The UI matrix uses `node Application/tools/browser-qa/core-account-administration.test.cjs`;
set `RF_SECURITY_ENGINE` to `chromium`, `firefox` or `webkit` for each installed
pinned engine. CI runs its Chromium case and the real administration wrapper
after the existing real Core/PDF journey. Full CI is the new delivery PR's
integration gate.

Synthetic review screenshots: [desktop light](Evidence/Account-Administration-20261230/desktop-light.png)
and [320px dark](Evidence/Account-Administration-20261230/mobile-dark.png).

## Integration status

[PR #231](https://github.com/Farhad-V/Web-Resumefolio/pull/231) passed
[CI 52642343766](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52642343766)
and merged as `f52f8d3da27ea9d001e6f42cac8fcf93e7b8c5ca`.
[Post-merge CI 52645133793](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52645133793)
is the separate integration record for that merged base. The new delivery PR
holds this administration slice's own CI gate.
