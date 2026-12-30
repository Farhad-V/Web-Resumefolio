# Other-language creation outcome — 2026-12-30

## Selected continuation

The [primary creation slice](16-Resume-Creation-Outcome.md) left the library's
existing-resume language action outside its scope. This continuation gives each
missing-language action its own synchronous request guard, focused validation
and network/HTTP uncertainty feedback. It disables another POST for that
operation and directs a full-page saved-resume check without assuming success
or failure or retrying automatically.

The initial baseline failed on the old enabled button after response loss. A
second focused check found that row-local uncertainty disappeared when search
hid and remounted a row. Uncertainty is now keyed by resume ID/locale in the
mounted library, so filtering cannot clear it. Other forms keep their own
request state; the primary creation form is not marked uncertain by a row's
failed request. Leaving/reloading the library still receives normal server state.

The POST remains locale, expectedSourceVersion and an empty selectedEntryIds
array. No entries are copied automatically. Existing retained/reclaimed-locale
exclusions, source-version/ownership checks and language limits remain intact.
No backend, schema or storage policy changed. This does not add server
idempotency or persistence across leaving the library.

## Verification

Application and harness source: `f9b7c40a3314eda601dfd0d9e3b9e711cb38e7a3`.
Exact images/run and receiving checks are in the
[redacted Core result](Evidence/live-other-language-20261230.json).

- Eighteen new configurations pass across Chromium, Firefox and WebKit,
  1280/390/320 px, light/dark. They cover empty English/German payloads,
  network/HTTP uncertainty, owned feedback, primary-form isolation, retained
  locks through hide/remount filtering, pending duplicate refusal and focused
  source-version validation.
- Thirty-six adjacent primary-creation/library configurations pass across the
  same matrix. Core types, production build and both Docker builds pass.
  Selected automated axe rules report zero violations and no horizontal
  overflow in tested uncertainty states. Desktop/narrow screenshots were
  inspected. Both meaningful failing baselines remain in private local logs.
- The unmocked browser/Laravel/MySQL journey now creates the empty German draft
  through the actual library button instead of an HTTP-only creation. It
  verifies an empty German draft under the same resume ID, one resume with
  both languages, and unchanged English wording/revision. The later independent
  German edit and profile/source/publication/authority checks remain intact.

Final owned run `814a6b6df4814b8e8d19adc76207e316` passes Core and
[PDF receiving](Evidence/other-language-pdf-20261230.json), including byte/text,
owner/language refusal, idempotency and revoked-viewer checks. The PDF request
honored its 56-second Retry-After with the same operation identity. The stack
stopped with volumes/private evidence retained.

Controlled fixtures intercept uncertain responses; the live journey does not.
No real network loss after a committed language creation was injected. Complete
manual/assistive acceptance, browser-close recovery and selected-host gates
remain separate. No release or production deployment is claimed.

Published records contain no credentials, cookies or share tokens. Owned test
stacks stop with volumes/private evidence retained, migrations use the guarded
helper and normal development stacks/images remain untouched.

![Desktop light language feedback](Evidence/other-language-desktop-light.png)
![Narrow dark language feedback](Evidence/other-language-mobile-dark.png)

## Reproduction and integration

```powershell
node Application/tools/browser-qa/core-other-language-outcome.test.cjs
./Application/tools/check-live-journeys.ps1 -SourceRevision (git rev-parse HEAD) -CoreImage <sha256:core-image> -ForgeImage <sha256:forge-image>
```

CI includes the new Chromium fixture and UI-based language receiving assertions.
The new delivery PR requires its own CI result.

[PR #240](https://github.com/Farhad-V/Web-Resumefolio/pull/240) passed
[CI 52832270972](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52832270972)
and merged as `90b30dc1b8668f05bacccfa2208895b274c3a08a`.
[Post-merge CI 52836163232](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52836163232)
also completed successfully.
