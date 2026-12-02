# Sprint 04 engineering review

Goal: bounded storage admission and an isolated identity/native-Git trust boundary.
Date: 2026-12-02. [Final criterion-linked evidence](Evidence/S04-Final-Acceptance.md).
The exact final candidate/merge and hosted CI disposition are recorded on #38/#41.

| Commitment | Result |
| --- | --- |
| I41-T01 atomic selected reservations | Implemented and tested: independent Core/Forge accounting, concurrent global/repository limits, protected/temporary bytes and physical reserve |
| I41-T02 bounded receiving/work | Implemented and tested: request/process/output/kernel allocation bounds; selected inode and durable-journal admission limits |
| I41-T03 reconciliation | Implemented and tested: held uncertainty, once-only settlement, preserved refs/bytes, explicit retained-lock/quarantine denial |
| I38-T01 independent identity | Real synthetic Core/Forge SSO/status/claim positive and negative journeys pass |
| I38-T02 actual native Git | Real clients and persisted authority pass over isolated HTTPS and the actual host broker/XFS path |
| I38-T03 G2 disposition | Previous peer-process bypass reproduced, corrected with required enforced AppArmor mediation, and denied on retest while own Git works |

The native admission-time revocation policy is retained. G2 is assessed for the
identified isolated host configuration; deployment must preserve and verify that
configuration. Public Git remains disabled. No product release or production
rollout is claimed.

#20 owns real repository provisioning/locator, immutable installation of the native
policy and authenticated production transport integration; #39 owns deployed
identity integration. Future media/profile stories must use the accepted admission
contracts and test their own consumer behavior. G5 workload/browser/accessibility/
PDF evidence remains due before release, with its then-current application and
host configuration. These existing integration/release requirements remain open;
they do not require unfinished Sprint 05 products to exist to accept Sprint 04's
foundation. No requirement was removed.

This is an engineering evidence review under the user's completion instruction;
no separate human walkthrough or meeting is asserted. Final closure requires the
PR's exact-head CI and root review, followed by passing merged-main CI and issue/
Kanban reconciliation.
