# Resume trash move outcome — 2026-12-30

## Selected continuation

The saved-resume library now gives a reviewed trash move its own synchronous
request guard, focused validation feedback and network/HTTP uncertainty state.
An uncertain move disables its confirmation and another PATCH and directs an
ordinary full-page saved-resume check. It does not infer that the draft was
moved or retry automatically. The existing library links to draft trash.

Uncertainty is keyed by resume ID, locale and expected draft revision in the
mounted library. Hiding and remounting a filtered row cannot clear the lock.
Leaving or reloading the library receives current server state. No browser
storage or cross-visit recovery state is added. A new received revision has
its own action identity. Unrelated creation and language forms keep their own
state. Known validation refusal preserves the confirmation for deliberate
correction, matching the prior behavior.

The request remains expectedVersion, trashed=true and confirmed=true. The
submit handler also checks explicit confirmation, current permission and the
synchronous pending guard; disabling the button is not the only client check.
Server ownership, version conflicts, publication/application/unfinished-PDF
exclusions and 30-day recovery remain unchanged. Recovery controls themselves
are outside this UI change. No backend, schema or storage policy changed.

## Verification

Application image source: `d6f259ff679e9d7807e5fbffd5b0061f5c041172`.
Final receiving harness: `29cf492ab099a0363b8b0e715ac4eab751bdb344`.
Its additional changes read the trash endpoint's actual JSON contract and
handle a known password-confirmation rate refusal by respecting Retry-After
before a fresh browser confirmation. The PDF journey similarly accepts a
known share-creation rate refusal only after its bounded Retry-After, reusing
the exact operation identity and request. No application image source changed.

- The pre-fix browser baseline fails because an unconfirmed trash move leaves
  another PATCH enabled. The local failure log is retained.
- Eighteen new configurations pass across Chromium, Firefox and WebKit,
  1280/390/320 px, light/dark. They cover English/German request bodies,
  network/HTTP uncertainty, owned feedback, filter persistence, other-form
  isolation, explicit consent, pending duplicate refusal and focused validation.
- Existing Chromium trash/editor/conflict/recovery checks pass at three widths;
  adjacent other-language checks pass in six width/theme configurations.
  Core types, production build and both Docker builds pass. Selected automated
  axe rules report zero violations and no horizontal overflow in the tested
  uncertainty states. Desktop/light and narrow/dark screenshots were inspected.

The actual browser/Laravel/MySQL journey additionally moves the independently
written German draft with explicit UI confirmation, receives its versioned
trash item and future recovery deadline, verifies the trashed editor and another
owner's recovery request are refused, and recovers through the ordinary button.
It checks preserved German wording at revision 4, unchanged English wording and
revision, and removal from the recoverable list. Existing profile/source,
publication, sharing, cross-owner and PDF receiving checks remain in the journey.

Final owned run `dc157dd57b774ef8a7aa0400557be090` passes the
[Core receiving checks](Evidence/live-resume-trash-20261230.json) and
[PDF byte/text/authority checks](Evidence/resume-trash-pdf-20261230.json).
The exact Core image is
`sha256:b779ac9494688798664d566ea871f6d8cee774440bb5777a4091b0a23d85eec1`;
Forge is
`sha256:fb7f923bedf81881d1cfdf65b4b9f42a7694f9b729336980e8a3dbbd87f9ea5d`.
The final run honors a 56-second password-confirmation refusal and a separate
56-second share-creation refusal. It changes no limit, session, clock or database
state to bypass either control. The owned stack stopped; volumes/private
evidence were retained. Published evidence contains no credentials or tokens.

![Desktop light trash-move feedback](Evidence/resume-trash-desktop-light.png)
![Narrow dark trash-move feedback](Evidence/resume-trash-mobile-dark.png)

The first live attempt stopped because the harness treated the JSON trash
response as an Inertia HTML page. That harness contract was corrected; the
product endpoint was not changed. A subsequent attempt reached final password
confirmation but timed out; its invocation also had an incorrect revision label,
so it is not accepted candidate evidence. The next run passes Core receiving
but stops when PDF share receiving assumes success without checking the response.
The final invocation obtains the revision directly from Git and explicitly
checks sharing status. All earlier private failure logs remain retained.
Controlled fixtures inject response loss;
the actual receiving journey does not inject a post-commit network failure.
This does not establish server idempotency, browser-close recovery, full manual
or assistive acceptance, selected-host readiness or production deployment.

## Reproduction

```powershell
node Application/tools/browser-qa/core-resume-trash-outcome.test.cjs
./Application/tools/check-live-journeys.ps1 -SourceRevision (git rev-parse HEAD) -CoreImage <sha256:core-image> -ForgeImage <sha256:forge-image>
```

CI includes the new Chromium fixture and the real reviewed trash/recovery path.
The delivery PR requires its own CI result. Normal development stacks/images
are untouched; owned QA stacks stop with private evidence and volumes retained.

[PR #241](https://github.com/Farhad-V/Web-Resumefolio/pull/241) passed
[CI 52841025834](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52841025834)
and merged as `235ea368aa7e4516b1ddd1f30637fab507448aaa`.
[Post-merge CI 52844566795](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52844566795)
is tracked separately from this continuation's local evidence and delivery CI.
