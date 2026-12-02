# I13-T03 artifact retirement evidence

Candidate: `feat/13-safe-artifact-retirement`, based on PR #94 merge
`4efbc1dd04847b0350d3987502909982d076b02a`. The PR records the exact head and
required hosted CI. This candidate is not yet merged or whole-package acceptance.

Environment: guarded local Docker; PHP 8.4 / Laravel 13 / MySQL 8.4 with actual
GD image admission; synthetic isolated test database. Process tests use real
commits, independent PHP workers, kernel locks and SIGKILL. Browser checks use
only read-only removal previews and cancellation in the retained local demo.

| Criterion / risk | Actual observed result |
| --- | --- |
| I13-T03 / AFO-D07 reference-safe retirement | Own unreferenced text retires once; a complete image releases both original/output allocations. An unrelated retained file stays byte-identical and usable. Real draft association blocks retirement even after its storage projection is removed. |
| Historical/unknown reference preservation | Publication, submission and rendition reference markers, legacy protection and unknown protected ownership deny retirement without removing artifact refs. These tests establish the storage-reference boundary; actual publication/submission product workflows remain pending. |
| AFO-D04/D07 exact accounting and retry | Preview does not create a receipt or change bytes. Repeated original-version requests return one completed result and one retirement event. Failed unlink remains charged/unavailable; retry releases only after confirmed cleanup. Changed inode bytes are preserved and remain charged across retries. |
| AFO-D06 / G3 authority | Foreign owner/admin previews and mutations deny. Stale versions conflict and revoked sessions deny writes while bytes remain intact. Existing identity/factor/session tests remain green. |
| Interrupted image fencing | Active processor and receiving locks deny cleanup. A genuinely killed image parent becomes reclaimable after kernel ownership ends. Its journal is failed, worker receipt cleared, source/output allocation reclaimed; stale completion/replay cannot restore the deleted artifact. |
| Kill between unlink and SQL commit | A child process pauses after actual unlink in the uncommitted settlement transaction. An independent parent observes the durable deleting fence and charged intent, kills the child, then retries twice. It confirms one refund and one retirement event. |
| Selection race | Two separate PHP processes race an actual draft selection against retirement. Observed result is coherent: committed selection retains its bytes, or committed retirement rejects selection. Deterministic API tests cover selection before and after retirement as well. |
| Interrupted uploads | Existing killed-copy/receiver and reconciliation regressions pass. Their owner preview/apply routes are now exposed in the pending-upload controls. No age-only image restart is introduced. |

Seven initial tests failed against the missing retirement routes: **165 tests /
2,217 assertions / 7 failures**. The first implementation passed those behavioral
checks; PHPStan identified two redundant null-safe accesses, corrected without
changing its configuration. Expanded final validation passes **169 tests /
2,317 assertions**, Pint **162 files**, PHPStan with no errors and the Core
frontend type check/production build. The unchanged Forge frontend stage uses its
verified cached build. Migration succeeds through the guarded helper in retained
development and isolated test schemas.

The additions are eight API/lifecycle tests plus three real-commit/process tests.
Durability fixtures stop child processes and remove only their attributed synthetic
rows/files/account contribution. They do not reset shared demo data.

## Browser observations and limits

The existing selected synthetic text fixture shows held-reference feedback with
no permanent-removal button. The unselected synthetic WebP shows a review naming
the file, both remaining allocations, irreversible-removal warning and Cancel.
Cancel dismisses that review; all four retained private files remain listed.
No permanent deletion or user data mutation was performed in the browser.

Dark/light controls work and the original dark setting is restored. At the
observed 1280-pixel DOM width the library has one main landmark and no horizontal
overflow. A bounded screenshot/DOM pass checked the review and cancellation
states. Narrow layout/full compatibility and G5 remain unverified; the previously
observed viewport-tool limitation is not counted as a pass. Browser completion
of permanent deletion and crash/retry UI states is not claimed; those effects are
demonstrated through API and real-process tests.

Remaining #13 work includes other media admission formats and production
publication/viewer delivery. This slice preserves reference markers but does not
implement #40's publication/history semantics or erase retained historical data.
#13 stays In Progress.
