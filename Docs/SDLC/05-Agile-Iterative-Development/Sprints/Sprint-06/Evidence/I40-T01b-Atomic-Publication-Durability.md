# I40-T01b — atomic publication process-interruption evidence

Base: merged PR #110 `b40e792fb6ce466c2c9f8f85c4dcbd9e2dde2e6d`; branch `test/40-atomic-publication-process-interruption`. Executed 2026-12-04 in guarded local Docker Core, PHP 8.4 / MySQL 8.4. This is test-only evidence for I40-T01/T02/T03 publication invariants, not actual submitted-set acceptance.

## Executed acceptance checks

| Requirement / risk | Independent observation | Result |
| --- | --- | --- |
| I40-T01 / interrupted publication | Separate PHP worker reaches the audit insert after revision, artifact/reference and current-pointer writes, with transaction level 1; an independent connection sees only the prior committed publication; SIGKILL terminates the worker | Pass |
| Atomic rollback | After kill, only the previous revision, audit, artifact association and protected publication reference exist; current pointer/version remain original and the interrupted operation receipt is absent | Pass |
| Explicit retry | Same reviewed command after rollback creates revision 2 once, with exact selected file identity/digest and reservation reference | Pass |
| I40-T03 / lost response | Separate worker reaches transaction level 0 after publication commit without returning its result; SIGKILL then matching retry returns the saved revision without creating another | Pass |
| I40-T02 / protected history | Later publication 3 remains current after retrying publication 2's operation; original snapshot and generated PDF bytes and publication 2's uploaded selection download remain intact | Pass |
| Storage independence | Used/reserved counters and unrelated synthetic sentinel bytes remain unchanged through kill, retry and later publication | Pass |

`AtomicPublicationDurabilityTest` uses real commits without `DatabaseTransactions`. Parent and worker both require the exact `resumefolio_core_test` database and zero initial transaction nesting. An explicit stdin/stdout barrier identifies the failure boundary; the parent sends signal 9 and asserts that signal terminated the worker. Before-commit injection observes an executed SQL statement inside the actual transaction; after-commit injection is outside it. No production recovery hooks, sleeps, renderer substitutes or storage-state shortcuts are added.

The fixture creates a unique synthetic owner, an initial retained publication PDF, a separate admitted PDF selected in the next publication, and an unrelated sentinel. Cleanup stops the worker first, then removes only that fixture owner's dependent records and attributed reservation files, adjusting its contribution to global counters under lock. Development accounts, files and resumes are untouched. Capacity snapshots are controlled as in the existing recovery fixture; this is not disk-pressure or host-crash qualification.

Focused checks passed **2 tests / 84 assertions**. The first run failed one strict array-order comparison because MySQL JSON persistence reordered object keys; the comparison now checks equal content while scalar identities/digests, versions and counts remain exact. The corrected test passed; no production defect or source change was required.

Final Core `app-entrypoint check` passed **262 tests / 4,517 assertions**, Pint **221 files**, PHPStan **no errors**, exit 0. Local focused/full logs are `.local/i40-atomic-focused.log` and `.local/i40-atomic-core.log`. Hosted combined CI is recorded in the PR and issue against the exact final candidate. The earlier atomic-publication exception-injection tests remain useful; these two tests add actual process termination and connection-loss settlement at the selected boundaries. They do not prove machine/power failure, every possible crash point, concurrency stress, employer access, actual submitted sets or whole #14/#40 completion. No new browser journey is claimed for this test-only change.
