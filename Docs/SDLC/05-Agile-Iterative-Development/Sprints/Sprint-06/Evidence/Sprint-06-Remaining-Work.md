# Sprint 06 retained completion contract

**Owner decision, 2026-12-04:** finish all remaining #40 requirements as Sprint 06 work before closing the Sprint. No unfinished #40 requirement is carried to Sprint 07. The earlier conditional carry-forward proposal is rejected and removed. #14/#40 remain open and assigned to Sprint 06 until their applicable completion evidence and review support closure. Already merged #15 text sharing is preserved, but no additional #15 media/PDF feature is selected while this work remains.

## Verified foundation

Merged `595c01ce5d1a7affd4d9f095e4021b3c2669f2aa` includes owner EN/DE draft/publication PDFs, uploaded variants, four private download modes, immutable atomic publications, protected historical references and new-worker interrupted-PDF fencing. The [preliminary Sprint review](../02-Sprint-Review.md) and its evidence links remain attributed inputs, not whole-Sprint completion.

[I40-T01c live contention evidence](I40-T01c-Live-Publication-Contention.md) adds two actual competing publication processes: matching commands create once/replay, and different commands reject the stale loser without mixed material. Focused durability/contention checks passed **4 tests / 172 assertions**; final local Core passed **273 tests / 4,751 assertions**, Pint **227 files**, PHPStan **no errors**. Hosted CI and review must identify the exact candidate before accepting that contribution.

## Required remaining work — all stays in Sprint 06

| Work | Required observable outcome | Evidence required before closure |
| --- | --- | --- |
| I40-T02 actual-material identity | Persist an owner-attributed application/submission context and exact selected resume/PDF/cover-letter/supporting material, language/mode, provenance and SHA-256; a live URL/current pointer is not a historical copy | Exact admitted bytes and authored text remain retrievable and identical after source/profile/PDF edits, publication withdrawal and attempted retirement; foreign/admin/direct-ID and current-session denial |
| I40-T02 correction/resubmission | Corrections append an attributed event and retain the original set; a new actual submission gets its own identity | Original/corrected/resubmitted material and provenance remain distinct; stale and changed-operation inputs conflict |
| I40-T03 durable incomplete capture | Durable pinned intent and truthful pending/failed state precede any successful immutable event; application progress stays independent of capture | Failures before/after commit, same-command retry and real process termination cannot report a complete uncaptured set, duplicate effects or rewind history |
| I40-T03 reference/outbox finalization | Reserve/protect exact referenced artifacts before linking; commit business result and durable reconciliation work together; idempotently settle references | Retirement races and marker loss cannot remove pending/accepted history; outbox retry and lost result do not change bytes or double-settle |
| I40-T03 remaining uncertainty/cleanup | Reconcile legacy/changed ownership, attributable abandoned attempts/orphans/expired tickets under explicit ownership proof; never infer safety only from age | Unknown or live owners stay held; known safe settlement rechecks canonical identity/references and counters; interrupted cleanup replays safely and preserves unrelated data |
| #14/#40 acceptance | Reconcile the original task/criterion registers against actual evidence on the final revision | No broad PDF/BRL/PRP/APP criterion is accepted merely because a related owner-only test passed; complete all requirements attributable to these packages and retain other packages' distinct viewer/release gates |

Necessary application/submission persistence and capture interfaces are implemented under #40 in Sprint 06 to satisfy this decision; the general manual-application workflow/UI remains #16's later work. This boundary cannot substitute placeholder IDs or claim completion without a real attributable context and exact protected material. Current selected SQL/retention/access rules and the owner-selected independent manual progress policy remain controlling.

## Tracking and completion rules

Implementation progress: PR #114's live contention checks merged as `614f6846d3f35d7948744183d112a3b09db64177`, with candidate and post-merge CI passing. Exact actual-material capture, correction/resubmission, durable incomplete state, owner/admin/current-session enforcement and reference/outbox settlement then merged in PR #115 as `f99651d36e89e61a045c97c07c21ef8c42f17a07`; candidate CI **294 Core tests / 5,187 assertions** and both applications' checks passed, followed by passing post-merge CI. [Capture evidence](I40-T02-Actual-Material-Capture.md) records the contribution. [Withdrawal evidence](I40-T02b-Publication-Withdrawal.md) records the next candidate's passing local integration/browser checks. Legacy/changed-worker cleanup and final criterion/checklist reconciliation remain required within Sprint 06; these contributions do not close this ledger or the whole package.

No issue closure, task check-off, Sprint reassignment, milestone closure, tag or deployment is performed by this ledger. Keep Sprint 06 open until the remaining implementation, tests, evidence, CI and review are complete. Then record exact merged revision/post-merge checks, reconcile #14/#40 checklists and Kanban, and close only the requirements actually satisfied. If a concrete blocker remains, report it rather than changing the agreed Sprint boundary.
