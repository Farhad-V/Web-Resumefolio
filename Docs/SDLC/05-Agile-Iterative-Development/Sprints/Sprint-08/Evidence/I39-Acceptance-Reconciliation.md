# I39 — Acceptance reconciliation

## Candidate and decision

Reviewed implementation baseline: e348154ec0b2180cf7456d02ad76a60c5494f4f3.
This document supersedes earlier evidence notes listing subsequently delivered
API work as pending. It is an acceptance inventory, not blanket criterion or
deployment acceptance. Keep #39 open/In Progress until the remaining acceptance
items below are resolved.

The three I39 task definitions in the Sprint Delivery Plan control this inventory.
Milestone M-07 contains additional native Git, browsing and board outcomes; those
are not all requirements of this one issue.

## Delivered implementation and evidence

| I39 slice | Merged contribution | Evidence and limits |
| --- | --- | --- |
| T01 receiving identity | PR #126: independent Forge receiving session, immutable actor and current Core checks | I39-T01a-Receiving-Workspace.md; real OAuth/PKCE and admission journeys. Production configuration acceptance remains to be consolidated. |
| T02 repository and content contracts | PR #128 repository list; #129 Files/History; #131-133 Core consumers and connected verification | I39-T02a-Scoped-Repository-List.md; I39-T02b-Files-History-API.md; I39-Core-Consumer-Connected.md; I39-Core-Files-History-Consumer.md. |
| T02 issue contracts | PR #134 list/storage; #135 create/outcomes/events; #136 versioned updates | I39-Scoped-Issue-List.md; I39-Idempotent-Issue-Create.md; I39-Idempotent-Issue-Update.md. Includes strict schemas, actor-bound cursors, 8 MiB responses, stale versions and durable idempotency. |
| T03 connected verification | PR #137 real Core issue-token issuance and real Forge HTTP list/create/update/replay/denial | I39-Connected-Issue-API.md: 198 main checks, 21 entitlement-denial checks, 21 Core-unavailability checks. Existing 63 content and 23 Core-consumer checks also passed. |

Prior implementation verification reached Core 370 tests / 7,301 assertions and
Forge 97 tests / 786 assertions, including real two-process SQL concurrency checks.
Those are prior executed results, not a fresh run of this reconciliation candidate.
Review decisions and individual candidate/merge revisions remain in the PRs and
scoped evidence. No independent review or consultation is asserted.

## Concrete contract correction

Selected API Specification section 5.10/T07 requires a two-second connect timeout
and ten-second API response timeout. Core RepositoryClient used five seconds.
This candidate changes that response timeout to ten seconds while retaining
bounded responses, TLS checks, disabled redirects and no automatic retries.
Existing regression checks must pass before accepting this correction.

## Remaining acceptance work

1. Verify this timeout correction and record CI on its exact merged revision.
2. Consolidate applicable criterion IDs, configuration assumptions and actual
   expected/observed results across T01/T02/T03; do not mark every broad criterion
   referenced by #39 accepted merely because its domain name appears here.
3. Identify the exact outstanding production identity/configuration and G2/G3
   evidence from the selected baseline. Internal HTTP identity/issue fixtures and
   the synthetic TLS/native transport seam do not establish deployment acceptance.
   Attribute native-storage/transfer gates to #20 and its dependencies where
   appropriate; preserve any identity-specific requirements owned by #39.
4. Update #39's stale current-execution summary and checklist only from the reviewed
   reconciliation and actual acceptance results.

No new product feature is added merely to complete this inventory. Safe file/history
browser views are assigned to I20-T03. Issue UI and the fixed board have their own
backlog owners. A further Core issue consumer/browser feature is not automatically
an additional #39 blocker simply because an earlier scoped evidence file listed it
as future integration; establish its necessity from the controlling requirements.

## Verification record for this candidate

Fresh Core verification passed: 370 tests / 7,301 assertions, Pint across 264
files and PHPStan with no errors. Local log: .local/i39-acceptance-core.log.
The first attempt encountered two users and 30 audit events from interrupted
fixture run a424dca4-b8a0-48dc-8111-051e70d747f6. Their manifest and ownership
were verified; the existing run-specific cleanup removed them, and checks passed.
Hosted CI and post-merge CI remain pending.