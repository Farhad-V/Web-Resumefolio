# I40-T01c — live publication contention evidence

Base: merged `595c01ce5d1a7affd4d9f095e4021b3c2669f2aa`; branch `test/sprint-06-publication-concurrency`. Checked 2026-12-04 in guarded local Docker Core/MySQL 8.4. This closes the missing deterministic live-contention verification for I40-T01; it does not accept all #40 or close Sprint 06.

| Criterion / risk | Executed observation | Result |
| --- | --- | --- |
| I40-T01 concurrent matching command | Two separate PHP processes, real commits, same operation/input; A owns an uncommitted publication transaction and B reaches a locking SQL read before A is released; one 201 result and one 200 replay reference the same publication | Pass |
| I40-T01 concurrent different command | B supplies a different operation and confirmed name/contact against the same reviewed draft; A commits, B gets 409 stale review; no mixed or duplicate publication | Pass |
| Exact protected set | Saved winner identity/contact/text, selected PDF identity/SHA-256 and actual download bytes match the independently prepared fixture | Pass |
| Atomic effects and old history | Exactly two owner revisions/audits including the original, one new artifact association/reference, current pointer/version 2, original publication text unchanged | Pass |
| Storage independence | Used/reserved counters and unrelated sentinel bytes remain identical | Pass |

The first worker pauses after publication/audit writes with transaction level 1. Its process is not simulated. The second reports its own database connection ID; the parent observes a live `FOR UPDATE` statement for that same-account connection through `information_schema.PROCESSLIST` while the first transaction remains held. The original committed publication/pointer are still visible. Only then does the parent release the first worker and collect both actual results. Bounded condition polling is used to establish the state; elapsed time is not the success oracle. No production service/locking code is changed.

Both parent and worker require the exact `resumefolio_core_test` database and zero initial transaction nesting. Fixtures use a unique synthetic owner and actual private PDF admission. Cleanup stops both workers first, then removes only that owner's dependent rows/reservation files and subtracts its exact user-account contribution under global/account locks. No development profile/resume/file is edited or removed. Controlled capacity snapshots match the existing durability fixtures; this is not disk-pressure or host-crash qualification.

Focused AtomicPublicationDurabilityTest passed **4 tests / 172 assertions**: the two existing process-kill/lost-result cases plus two new live-contention cases. Final Core `app-entrypoint check` passed **273 tests / 4,751 assertions**, Pint **227 files**, PHPStan **no errors**, exit 0. Logs: `.local/s6-concurrency-focused.log`, `.local/s6-completion-core.log`. Hosted CI/PR identify the exact final candidate.

No new frontend route, application/submission workflow, data migration or browser pass is claimed. Actual submitted-set capture/history and remaining reconciliation obligations stay open on #40. The owner explicitly requires all remaining #40 work to stay in Sprint 06, as recorded in the [retained completion contract](Sprint-06-Remaining-Work.md); a passing concurrency test is not permission to move or close the card. Other packages retain their distinct integrated workload/host/release gates.
