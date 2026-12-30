# Delivered email recovery rehearsal — 2026-12-30

## Selected continuation

The [authentication form continuation](09-Authentication-Form-Recovery.md)
explicitly left successful delivery/reset-by-email outside its new live journey.
This slice exercises the actual encrypted queue, local SMTP capture, delivered
link and browser reset together. It adds no production mail provider or rollout.

`quality-local.ps1 Up -MailCapture` creates a fresh, separate Core Mailpit with
the repository's pinned image. It has no published ports, joins only the
internal quality bridge, disables forwarding/version checks and leaves Forge
on array mail. The already allocated Core loopback port is pinned before Core
is recreated with the exact `APP_URL`; tests open the received link as delivered
and do not substitute its origin.

The capture bridge refuses unmarked/restored/non-test targets, a nonlocal mail
configuration, out-of-scope fixture users/recipients or unexpected queued job
types. It dispatches one bounded ordinary worker pass with one try, then requires
no pending/failed jobs and verifies the intended sole recipient and sender.
Raw messages/tokens are retained only in the private ignored run directory.
Capture runs cannot be used as paired snapshot/restore fixtures. Existing
array-mail quality runs retain their behavior.

## Production-built browser finding

The first delivered-link run found a real privacy defect: native
`history.replaceState` cleared the reset fragment, but Inertia's delayed initial
page resolution could restore its captured URL afterward. Vite's ordinary
synchronous fixture did not expose this timing. A controlled delayed resolution
reproduced the exact synthetic fragment returning to the address bar.

AuthForm now clears the immediate native URL while preserving history state,
then uses `router.replace` with preserved component state/scroll to synchronize
Inertia's canonical URL. The reset token remains usable in component memory
for a deliberate validation retry; it is absent from the settled current URL,
current browser history entry and local/session storage. The existing
no-referrer policy, server validation, password hashing, token consumption,
session revocation and factor requirements remain intact.

## Verification

Application images and final verification source were built at
`eb4da287fa05053e342d5171733af2384449365a`. Exact image IDs and the pinned
capture image are in the [redacted result](Evidence/live-email-recovery-20261230.json).
Final mail run: `dcc7d6e283974f969e8896afec962b56`.

| Check | Observed result |
| --- | --- |
| Initial production-built run | Delivered email arrived, but the fragment was restored; this failed run was not counted as successful evidence |
| Controlled regression | Delayed initial component resolution restored `#token=synthetic-reset-only...` before the fix |
| Three-engine matrix | 18 Chromium/Firefox/WebKit × 1280/390/320 × light/dark configurations, five modes / 90 tagged scans: passed, including settled URL/history privacy, token-bearing exact POST and validation retry |
| Ordinary account | Encrypted queue/SMTP delivered the exact loopback link; a mismatched confirmation failed; the same retained token then completed the real browser reset |
| Session/password effects | Old session denied; new password admitted; old password denied |
| Link replay | Consumed delivered link refused; the existing new-password session remained admitted |
| Unknown recipient | Identical public recovery response, no captured email |
| Factor-enabled account | Second delivered reset succeeded; sign-in still required the second factor; the original valid recovery code completed it and admin receiving access remained allowed |
| Mail delivery | Exactly two scoped recovery messages; no pending/failed queue jobs; correct single recipient/sender, no exposed capture port or relay |
| Target boundaries | Capture helper refused an unmarked environment without dispatch; capture snapshot rejected before creating a snapshot directory |
| Default-mode regression | Fresh run `6fe9eab95bd248d3915a235ad7d8c1ad` retained array mail/no capture service and passed the real password/factor/confirmation journey |
| Code/build | TypeScript, production build, Node syntax, PHP syntax and PowerShell parse passed |

Both final runs stopped only their owned projects; volumes, private credentials,
messages and failed-attempt evidence were retained. Core/Forge keys, databases
and storage stayed separate. No real user mail or external SMTP delivery was
used. Request interception, token reconstruction, direct password/token-table
repair, clock/rate-limit clearing and automatic retry of uncertain SMTP sends
were not used.

This establishes the selected local capture-to-browser recovery path. It does
not establish production-provider delivery/TLS/DNS configuration, expired-link
timing or the full invitation/activation lifecycle. Full assistive/physical
accessibility, selected-host operations, owner acceptance and final operating,
privacy/license/release decisions remain separate.

The subsequent [invitation activation rehearsal](11-Invitation-Activation-Rehearsal.md)
adds bounded local capture-to-activation evidence. It does not broaden this
earlier run's scope or establish production-provider delivery.

## Reproduction and integration

Build both application images from a committed source with the repository
Dockerfile and retain exact IDs. With the guarded local image prerequisites:

```powershell
./Application/tools/check-live-email-recovery.ps1 -SourceRevision (git rev-parse HEAD) -CoreImage <sha256:core-image> -ForgeImage <sha256:forge-image>
```

The wrapper owns a fresh quality run, seeds synthetic actors, selects the exact
images, executes the browser journey and stops its project in `finally`. Only
`live-email-recovery-result.json` is copied to `.local/live-verification-results`.
Do not publish `received-mail-private.json`, fixture credentials, cookies, SQL,
tokens or the ignored run directory. CI invokes this journey after the existing
administration/authentication suites; the delivery PR retains its own CI gate.

[PR #233](https://github.com/Farhad-V/Web-Resumefolio/pull/233) passed
[CI 52726599363](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52726599363)
and merged as `ecbf38d61b73492f3e25fd100a6a059c0f28e8b1`.
[Post-merge CI 52729014638](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52729014638)
is the separate integration record for the merged base.
