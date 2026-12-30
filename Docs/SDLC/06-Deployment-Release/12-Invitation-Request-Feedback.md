# Invitation request feedback — 2026-12-30

## Selected continuation

The [activation rehearsal](11-Invitation-Activation-Rehearsal.md) covered the
recipient's form. This continuation hardens the administrator's existing
invitation form while preserving its labels, workspace style, email-only POST,
72-hour lifetime and ordinary-account authority rules.

A focused browser test first failed on the original form because its recipient
could still be edited during a pending send. The form now disables the entire
fieldset and synchronously rejects duplicate submissions. Server validation
keeps the submitted email available for deliberate correction, links the input
to its error and focuses an error summary. Successful queuing clears the email
and focuses the existing status message, which still explicitly says delivery
has not been confirmed.

Network and non-Inertia HTTP failures lock the form against resubmission. The
focused message asks the administrator to check saved accounts before another
invitation; its ordinary link opens `/admin/accounts` under the existing server
authorization. There is no automatic resend or optimistic delivery claim.

## Canonical receiving finding

The first production-built journey failed after the same authenticated session
read saved accounts between invitation requests. Laravel's `back()`/validation
fallback selected `/admin/accounts`, so the invitation field's error did not
return to its own form. The independent server regression reproduced this with
`_previous.url` set to `/admin/accounts`: expected `/admin/invitations`, actual
`/admin/accounts`.

Successful invitation creation now explicitly redirects to `/admin/invitations`.
The existing named POST-route validation mapping includes `invitations.store`.
The new test covers an earlier session URL, an untrusted Referrer, JSON 422,
successful queuing, duplicate-email refusal and exactly one invitation/job.
Laravel validation, error bags, administrator/second-factor admission, rate
limits, encrypted jobs and one-try delivery policy remain intact.

## Verification

Final application and live-harness source:
`7a5b51de049295ee246b897a818a02c15db587e6`. Exact image IDs and the owned run
are recorded in the [redacted live result](Evidence/live-invitation-request-20261230.json).

The unmocked journey uses real administrator password plus original second
factor, creates an invitation, checks saved accounts, deliberately submits the
duplicate and receives focused field-linked feedback without changing the saved
account. The ordinary queue delivers exactly one message to isolated local
Mailpit. The original delivered URL then completes validation retry, one-use
activation and ordinary password sign-in. Administrator receiving stays HTTP
403, ProjectForge stays `not_entitled`, consumed-link replay is refused, and a
reviewed disable before dispatch prevents a second invitation's delivery.

Eighteen controlled sender-form states pass across Chromium, Firefox and WebKit,
1280/390/320 px, and light/dark. They cover keyboard submission, exact email-only
payload, pending duplicate lock, validation retry, successful reset/status focus,
and separate network/HTTP uncertain-outcome locks. Selected automated axe rules
report zero violations with no horizontal overflow in those states. Intercepted
timing fixtures are separate from the real receiving journey above.

Chromium regression also passes the six administration configurations, thirty
existing authentication mode/configurations and six activation configurations.
Core types and both production image builds pass. The affected backend
redirect/authentication/concurrency/session suite passes 33 tests and 449
assertions. Changed PHP formatting passes on all three files and PHPStan reports
no errors. The final live run is `4c99f63ac89341538c38f80f768bb434`; it captures
one activation message and passes all recorded checks. Its owned stack and the
unit stack `5f7f6fe70602460c978bd522489ae716` are stopped with volumes retained.

Synthetic screenshots inspected at desktop and narrow width:

![Desktop light invitation feedback](Evidence/invitation-request-desktop-light.png)
![Narrow dark invitation feedback](Evidence/invitation-request-mobile-dark.png)

The failed live attempt and baseline server failure are retained privately. The
baseline reused unchanged application images and copied only the new regression
test into its owned test container; the final image contains both the test and
the fix. Database transactions preserve the independent fixture between checks.
No normal development image/stack was replaced, no migrations were run outside
the guarded helper, and no mail token, fixture credential or raw capture is
published. Owned quality stacks stop with evidence/volumes retained.

These are local automated results. Production mail delivery, full assistive and
physical accessibility, invitation reissue, expiry timing in a real browser,
selected-host operations and owner acceptance remain separate. No release or
production deployment is claimed.

## Reproduction

```powershell
node Application/tools/browser-qa/core-invitation-request.test.cjs
./Application/tools/check-live-email-recovery.ps1 -Invitation -SourceRevision (git rev-parse HEAD) -CoreImage <sha256:core-image> -ForgeImage <sha256:forge-image>
```

CI includes the new Chromium fixture and extended real invitation journey. The
new delivery PR requires its own CI result.

[PR #235](https://github.com/Farhad-V/Web-Resumefolio/pull/235) passed
[CI 52740672467](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52740672467)
and merged as `537e0457d1682992c545ce9882c36f256e95f2ed`.
Its separate post-merge integration run is
[CI 52771706842](https://github.com/Farhad-V/Web-Resumefolio/actions/runs/52771706842).
