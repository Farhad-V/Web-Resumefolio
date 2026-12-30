# Resume creation outcome — 2026-12-30

## Selected continuation

After [profile save recovery](15-Profile-Save-Outcome.md), the next frontend
priority is the primary new-resume form. An unconfirmed creation response
previously re-enabled another POST, although a draft could already exist.
The focused baseline failed on that enabled submit button. An initial harness
language selector was corrected before the meaningful baseline was recorded.

The form now guards its active request synchronously and handles only its own
network/HTTP exception events. Pending or uncertain creation disables its name,
language, entry checkboxes and submit button while retaining their values.
Focused feedback directs the user to a full-page saved-resume check and makes
no success/failure assumption. Nothing is retried automatically or persisted
outside the mounted form. Known validation remains correctable, focuses the
summary and links the title field to its feedback.

The existing four-field POST contract, source-version/ownership checks,
100-resume cap, independent language content and explicit source selection stay
intact. No backend, schema or storage policy changed. Other-language creation
for an existing resume keeps its existing behavior and is outside this slice.

## Verification

Application image source: `e15cd5673631f6b86d32b0b94b65408551b91c06`.
Final live-harness source: `4e3da6920dbe5092bb18b04af8b92599bb09f1c4`; the later
commit only adds exact receiving assertions. Exact images/run are in the
[redacted Core result](Evidence/live-resume-create-20261230.json).

- Eighteen new configurations pass across Chromium, Firefox and WebKit,
  1280/390/320 px, light/dark. They cover separate network/HTTP uncertainty,
  exact title/language/source-version/selected-entry payload, disabled replay,
  retained choices, focused saved-state guidance and pending/validation behavior.
- Eighteen existing library configurations pass across the same matrix,
  preserving search, intersecting filters, ordering, exact language links and
  empty/100-item states. Core types, production build and both Docker builds
  pass. Selected automated axe rules report zero violations/overflow in the
  tested uncertainty states. Desktop/narrow screenshots were inspected.
- The unmocked browser/Laravel/MySQL journey verifies exactly one confirmed
  creation with the expected title, locale and explicitly copied text. Existing
  profile/resume conflict, deliberate reload, independent wording, separate
  German draft, publication/view isolation, cross-owner refusal and revocation
  checks remain in the journey. PDF receiving remains a separate result.

Final owned run `e82bd49e87cc4ab99aa938b6e5964a51` passes Core and
[PDF receiving](Evidence/resume-create-pdf-20261230.json), including actual PDF
bytes/extracted text, language/owner refusals, idempotent replay and revoked
viewer refusal. A throttled PDF request honored its 56-second Retry-After with
the same operation identity. The stack stopped with volumes/evidence retained.

Controlled fixtures intercept uncertain responses; the live journey does not.
No real network loss after a committed creation was injected. Client locking
does not add server idempotency or prevent intentional creation after checking
saved state. Full browser-close recovery, manual/assistive acceptance and
selected-host gates remain separate. No release/deployment is claimed.

Published records contain no credentials, cookies or share tokens. Owned test
stacks stop with volumes/private evidence retained, migrations use the guarded
helper and normal development images/stacks remain unchanged.

![Desktop light creation feedback](Evidence/resume-create-desktop-light.png)
![Narrow dark creation feedback](Evidence/resume-create-mobile-dark.png)

## Reproduction and integration

```powershell
node Application/tools/browser-qa/core-resume-create-outcome.test.cjs
./Application/tools/check-live-journeys.ps1 -SourceRevision (git rev-parse HEAD) -CoreImage <sha256:core-image> -ForgeImage <sha256:forge-image>
```

CI includes the new Chromium fixture and exact receiving assertions. The new
delivery PR requires its own CI result.

[PR #239](https://github.com/Farhad-V/Web-Resumefolio/pull/239) passed
[CI 52813323513](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52813323513)
and merged as `43bbe85091e065cf24aad655345ae60ea5321d91`.
Its separate post-merge integration run is
[CI 52830235764](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52830235764).
