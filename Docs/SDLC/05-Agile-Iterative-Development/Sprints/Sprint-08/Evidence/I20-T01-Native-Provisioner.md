# I20-T01 — Native provisioning adapter implementation

Candidate: this PR, based on f550ae491e98b4553e6edd3fa34bb4eba92bbc57.
The base PR #140 and exact merged revision passed CI run 48845904090.

## Expected and observed local results

| Check | Expected | Actual |
| --- | --- | --- |
| Native initializer/coordinator/adapter contracts | New bare main; no inherited templates/hooks/configuration; protected launch construction; durable intent and replay fencing; failed quota/quiescence retains uncertainty | 19 Python tests passed in network-disabled, read-only Docker with isolated temporary storage |
| SQL reservation/receipt/activation | Provision-purpose capacity reservation; signed receipt bound to operation/repository/filesystem/epoch/project; settlement once; uncertainty retains capacity; fresh owner/Core and unchanged epoch required for activation | Forge 117 tests / 867 assertions passed, including eight new receipt tests |
| PHP formatting/static analysis | Selected Laravel rules; no static errors | Pint 113 files passed before adding protocol support; PHPStan clean. Final formatter check is required by submission helper/CI |
| PHP -> Python -> PHP protocol | Exact PHP-issued ticket accepted by coordinator; actual Git initialized once; signed Python receipt settles once; explicit activation succeeds; SQL records removed by rollback | 9 checks passed; fixture run 62b9dead252640e0bf8d971d6240302f; cleanup completed |
| Host XFS/systemd/AppArmor positive execution | Kernel allowance/project inheritance, real gated native launch, quiescence, allocation readback and peer denial | NOT RUN for this new provisioner; quota/authority and host interactions are simulated locally |

The first protocol installer invocation shown in the chat refused to overwrite
existing files. Inspection found the prepared bridge and CI hook already present;
verification resumed directly without replacing them. One formatter follow-up
corrected argument spacing; no behavioral test failure is hidden by that fix.

## Review and scope

Root review checked purpose/signature/resource binding, durable intent before
side effects, one-use queued gate/fence reuse, uncertain-state retention, SQL
accounting and separate activation checks. It corrected an integration mismatch:
native ioctl filtering also blocks reading XFS project attributes, so the root
adapter performs those reads; the worker checks project mutation remains denied.
No independent review or real host acceptance is claimed. Hosted candidate and
post-merge CI remain pending at preparation of this record.

This delivers an internal disabled provisioning adapter. #20 / I20-T01 remain
incomplete pending the execution/assignment entry, intended host checks and full
user journey. Native transfers, file/history UI and deployment remain separate.
No server mutation, public endpoint, global credential or browser bearer is added.