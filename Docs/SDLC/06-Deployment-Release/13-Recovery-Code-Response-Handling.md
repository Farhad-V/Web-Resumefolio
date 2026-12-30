# Recovery-code response handling — 2026-12-30

## Selected continuation

After the [invitation request continuation](12-Invitation-Request-Feedback.md),
the next bounded frontend gap was the JSON response that displays recovery codes
after authenticator confirmation or reviewed rotation. The old form unlocked
another rotation after a lost response, even though the server could already
have replaced the codes. The focused baseline test failed because the confirm
button remained enabled after an aborted response.

`TwoFactorSetup` now uses a synchronous in-flight guard, focuses its error
summary, and separates pending work from an uncertain completed response.
Network failure, unexpected HTTP status or malformed successful data blocks
another code request and the other factor mutations in that mounted form.
The message asks the user to remain signed in and offers an ordinary full-page
link to check saved authenticator status. It never automatically repeats a
rotation or claims an unreceived code set can be displayed.

Recognized refusal responses (401/403/419/422/423/429) keep the existing
verification/password-confirmation guidance and allow deliberate correction.
The confirmation input clears after every attempt. Pending requests still block
navigation; uncertainty permits checking saved state. Cancelling the review
only changes local UI state. Displayed recovery codes remain in component memory.

No server authentication, password gate, factor requirement, rate limiter,
recovery-code implementation, token generation, storage policy or database schema
was changed. Preparation/disable requests made through Inertia retain their
existing behavior; this slice hardens the confirmation/rotation JSON path.

## Verification

Exact application and live-harness source:
`b436cd481e9bd06b374901fa4191ef08c3faafa0`. Exact images and receiving checks
are in the [redacted live result](Evidence/live-factor-response-20261230.json).

- Eighteen new configurations pass across Chromium, Firefox and WebKit,
  1280/390/320 px, light/dark. They separately cover network loss, HTTP failure
  and malformed successful data; disabled replay/mutation controls, focused
  feedback and the saved-status link; a known validation refusal followed by
  deliberate retry; pending duplicate lock; and successful memory-only display.
- The eighteen existing account/security configurations pass across the same
  matrix, retaining reviewed changes, cancellation/focus, password confirmation
  and mandatory administrator policy. An intermediate check exposed the
  distinction between a pending label and an uncertain lock; the final review
  shows a disabled confirmation rather than indefinite active work.
- Selected automated axe rules report zero violations and no horizontal
  overflow in the tested uncertainty states. Desktop/narrow screenshots were
  inspected. Core types, production build and both Docker image builds pass.
- Real local browser/Laravel/MySQL run `0e0afe37667f40fbb45054eff821e449` passes
  the existing password/factor refusal and success journey, then reviewed code
  rotation after actual password confirmation. One newly displayed code admits
  a fresh sign-in; consumed original and newly displayed codes are refused in
  another pending sign-in. The original verified session remains admitted.
  Actual new codes are absent from history and local/session storage.

Controlled browser fixtures intercept requests to exercise uncertain timing.
The real journey uses ordinary server handlers without interception, factor
bypasses, direct credential repair, limiter clearing or reconstructed codes.
Only synthetic actors in an independent guarded quality stack are used. The
owned stack stopped with volumes and private evidence retained. Actual codes,
cookies and fixture credentials are absent from published evidence and error
diagnostics. The ordinary development stack/images were not replaced.

![Desktop light uncertain response](Evidence/factor-response-desktop-light.png)
![Narrow dark uncertain response](Evidence/factor-response-mobile-dark.png)

These are bounded automated/local results. A real network loss after a committed
server rotation was not injected into the live journey. Complete authenticator
setup/disable acceptance, physical/assistive accessibility, selected-host
operations and owner acceptance remain separate. No deployment/release claim
is made.

## Reproduction and integration

```powershell
node Application/tools/browser-qa/core-factor-response.test.cjs
./Application/tools/check-live-administration.ps1 -Authentication -SourceRevision (git rev-parse HEAD) -CoreImage <sha256:core-image> -ForgeImage <sha256:forge-image>
```

The extended authentication journey and new Chromium fixture run in CI. The new
delivery PR requires its own CI result.

[PR #236](https://github.com/Farhad-V/Web-Resumefolio/pull/236) passed
[CI 52773827680](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52773827680)
and merged as `4cb4c59c064d40edcedec2c20074a8ff92ffa5d5`.
Its separate post-merge integration run is
[CI 52794770622](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52794770622).
