# Private-profile save outcome — 2026-12-30

## Selected continuation

After the [authenticator continuation](14-Authenticator-Mutation-Feedback.md),
the next frontend priority returns to reusable resume content. A profile save
with an unconfirmed response previously unlocked another PATCH. The focused
baseline failed on that enabled save button.

PrivateProfile now guards its active save synchronously and handles only its
own network/HTTP exception events. It retains the user's entries, focuses an
uncertainty summary and reports `Save status unknown`, without claiming the
server rejected or committed the save. Entries can still be edited locally;
saving remains locked until the user deliberately reloads saved state. Editing
or clearing field feedback cannot clear the uncertainty lock.

The existing unsaved-navigation confirmation remains. Its unknown-save wording
does not falsely assert that the changes were never saved. Cancelling reload
keeps the local entries and sends no GET; accepting reload receives the saved
version and replaces those local entries, as the summary warns. A later new
edit can then use that known version. There is no automatic resend, merge,
background persistence or browser-close recovery claim.

Server validation, ownership, expected-version checks, capacity limits and
publication/source isolation remain unchanged. No backend or database schema
was changed.

## Verification

Application images were built from
`985ea100001f68ac0455fcdbc4bc2f3b8312dc8f`; final live-harness source is
`4f784f066f3045bdef72e59a949d17c95bdff4a6`. The later commit only corrects the
German draft's checked source revision after adding the real profile conflict.
Exact images and run identity are in the
[redacted Core result](Evidence/live-profile-outcome-20261230.json).

- Eighteen new configurations pass across Chromium, Firefox and WebKit,
  1280/390/320 px, light/dark. They separately cover network/HTTP uncertainty,
  exact PATCH payload/version, retained editable wording, focused feedback,
  blocked duplicate submission, truthful confirmation text, cancelled reload
  without a request, accepted reload and fresh-version editing.
- Eighteen existing private-profile configurations pass with their original
  focus assertion and timeout. Core types, production build and both Docker
  image builds pass. Selected automated axe rules report zero violations and
  no horizontal overflow in tested uncertainty states. Desktop/narrow synthetic
  screenshots were inspected.
- The real browser/Laravel/MySQL journey exercises a second authenticated
  session saving the profile before the browser's stale save. The browser
  keeps its unsaved wording, the server's saved entries stay unchanged, focus
  reaches the conflict feedback and deliberate reload receives the saved
  revision. Resume creation, independent wording, another-language draft,
  publication/view isolation, selected source updates, cross-owner refusal,
  share disable and session revocation remain part of the unmocked journey.

Final owned run `7b9780c22c544ffbb390914cf9c74ad9` passes both Core and
[PDF receiving](Evidence/profile-outcome-pdf-20261230.json). The latter verifies
actual private/publication PDF bytes and extracted text, exact language/owner
refusals, idempotent replay and viewer refusal after revocation. A throttled PDF
request honored the supplied 55-second Retry-After with the same operation
identity. The stack stopped with its volumes and private evidence retained.

The first extended run passed the profile conflict but then sent the old source
revision when creating the German draft. The unchanged server guard refused it.
The harness now uses revision 3, which the deliberate reload had already checked;
no guard was relaxed. Failed-run evidence is retained privately.

Controlled fixtures intercept uncertain responses; the live conflict journey
does not. A real network loss after a committed profile save was not injected.
Published records contain no fixture credentials, cookies, share tokens or raw
private captures. Owned stacks stop with volumes/evidence retained. The normal
development stack and tags remain untouched; migrations use the guarded helper.
Complete assistive/manual acceptance and selected-host quality/recovery gates
remain separate. No release or production deployment is claimed.

![Desktop light unknown save](Evidence/profile-outcome-desktop-light.png)
![Narrow dark unknown save](Evidence/profile-outcome-mobile-dark.png)

## Reproduction and integration

```powershell
node Application/tools/browser-qa/core-profile-save-outcome.test.cjs
./Application/tools/check-live-journeys.ps1 -SourceRevision (git rev-parse HEAD) -CoreImage <sha256:core-image> -ForgeImage <sha256:forge-image>
```

CI includes the new Chromium fixture and extended real Core journey, followed
by the existing PDF checks. The new delivery PR requires its own CI result.

[PR #238](https://github.com/Farhad-V/Web-Resumefolio/pull/238) passed
[CI 52808006881](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52808006881)
and merged as `d328ded0fe98e5333fd6f0d40d6628e45de292a5`.
Its separate post-merge integration run is
[CI 52811469345](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52811469345).
