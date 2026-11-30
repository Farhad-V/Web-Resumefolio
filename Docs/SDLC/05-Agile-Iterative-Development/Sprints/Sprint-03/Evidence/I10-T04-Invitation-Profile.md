# I10-T04 — Invitation to private profile journey

Date: 2026-11-30. Application revision: `33917b97b60a53467bd508af06ec1f004b632a12` (merged PR #68). Test candidate: `test/10-invitation-profile-journey`, the revision containing this record. Related issue: [#10](https://github.com/Farhad-V/Web-Resumefolio/issues/10).

## Executed scope and results

`InvitationProfileJourneyTest` exercises one continuous Laravel HTTP integration journey against the guarded synthetic MySQL database `resumefolio_core_test` and Core Mailpit. It uses no mail/queue fake or invitation-token reflection. The administrator and recipient are disposable synthetic test accounts; database changes roll back after the test. Only the local capture inbox receives mail.

| Step | Expected and observed outcome |
| --- | --- |
| Administrator admission | Password login followed by a recovery-code second factor succeeds after encrypted database-session reload |
| Invitation | Protected POST creates an invited account with no password and queues delivery |
| Actual email delivery | Real encrypted database job is consumed; SMTP delivers exactly one matching message to Core Mailpit, addressed only to the intended synthetic recipient |
| Receiving link | Activation token is extracted from that delivered message and matches the stored SHA-256 digest; activation form is available without exposing a token in Inertia props |
| One-use activation | Recipient becomes active with the chosen password and an empty owner profile, without administrator duty or Forge entitlement; activation does not sign in |
| Replay | Reusing the delivered token with a different password is denied; the accepted password hash remains unchanged |
| Login | Recipient password login reaches workspace and retains authenticated identity after encrypted database-session reload |
| Private profile | Owner reads the empty profile, saves a synthetic professional entry, reloads the session and reads the saved entry at version 2; persisted content and attributable audit event agree |

Observed validation: **Core 64 tests / 819 assertions passed**, including this new journey (78 additional assertions over the previous suite); Pint passed for 88 files and PHPStan reported no errors. Environment: repository Docker helper, PHP 8.4.28, Laravel 13.44.1, MySQL 8.4.13. Production application source is unchanged.

## Acceptance limits

This is the requested invitation → delivered email → one-use activation → login → private profile integration scenario. It contributes to ACC-D01-AC01/AC02, invitation administration under ACC-D09-AC01/AC02, and the bounded MVP-AC09 private-admission outcome. It does not establish full criterion-row acceptance.

The test drives real server HTTP routes and persisted sessions; it does not automate browser JavaScript fragment extraction, browser CSRF enforcement or an external email provider. This initial partial record is superseded for acceptance by [I10-T04 Core identity acceptance](I10-T04.md), which records the extended recovery/TOTP/cross-user/revocation checks and closure rule. This record alone does not complete G3 or authorize deployment.
