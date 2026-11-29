# Sprint 02 Planning

[Review](02-Sprint-Review.md) · [Retrospective](03-Sprint-Retrospective.md) · [Delivery plan](../../03-Sprint-Delivery-Plan.md#sprint-02)

## Sprint Planning

**Exit checks passed; owner acceptance pending.** Farhad selected isolated Docker setup for both independent applications and application-owned transactional SMTP. Personal dashboard Gmail remains after MVP in [#17](https://github.com/Farhad-V/Web-Resumefolio/issues/17), dependent on #4.

## Current Sprint Backlog

| Issue | State | Evidence / next check |
| --- | --- | --- |
| [#37](https://github.com/Farhad-V/Web-Resumefolio/issues/37) | Done; accepted by Farhad | [Repeatable Docker setup](Evidence/PBI-030.md) |
| [#5](https://github.com/Farhad-V/Web-Resumefolio/issues/5) | Review | [Delivery, failure/retry and unknown-outcome evidence](Evidence/PBI-005.md); owner acceptance pending |

## Scope and Exclusions

Preserve separate application keys, sessions, database users/schemas and private roots. Use synthetic data and safe local targets. No shared database/session, live server change or deployment is implied. Provider mail/calendar and the other deferred product capabilities remain outside MVP.

## Planned Acceptance Checks

| Locator | Expected result | Current execution |
| --- | --- | --- |
| S02-T01 | Both locked applications install/build from a clean checkout | Passed; #37 evidence |
| S02-T02 | Migrations and basic checks use independent development/test stores | Passed; #37 evidence |
| S02-T03 | Both application entry/health responses work | Passed; #37 evidence |
| S02-T04 | Controlled system messages have separately recorded SMTP acceptance and recipient receipt | Passed; Resend accepted both previews and Farhad confirmed receipt |
| S02-T05 | Failed connection, throttling and retry have truthful outcomes without duplicate business actions | Passed for SMTP setup: connection/535 rejection, controlled 451, single retry and unknown/no-resend |

Use [Project Setup](../../01-Project-Setup.md), [Test Strategy](../../02-Test-Strategy.md) and exact current RTM criteria. Follow #37 → #5; independent SMTP investigation may proceed where its inputs exist. Resend and its verified domain are selected; the private profile is configured and controlled delivery/receipt are confirmed. Keep credentials outside source and shared evidence.

## Handoff

Technical exit checks are complete. Farhad accepted #37 on 2026-11-29; #5 and Sprint 02 await owner acceptance of the linked Review and Retrospective. M-03/M-04 remain open for their broader outcomes.
