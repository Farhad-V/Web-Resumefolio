# I40-T03a — interrupted publication-PDF recovery evidence

Base: merged PR #108 `4de47372ba4b20c925d8c92c6372ad28f2300ea7`; branch `feat/40-publication-pdf-recovery`. Checked 2026-12-04 in guarded local Docker Core. This is explicit owner fencing of new ownership-recorded PDF attempts, not full #40 recovery/history acceptance.

## Acceptance contributions

| Criterion / invariant | Executed check and observation | Result |
| --- | --- | --- |
| I40-T03 / BRL-D06-AC02/03 | Durable processing intent; actual generator lock held from before commit; live recovery denied even after synthetic time advance | Pass |
| Replay/idempotency | Live matching retry returns original processing receipt; recovered operation replays failed; successful committed operation replays available without another attempt or charge | Pass |
| Canonical ownership | Legacy null identity, absent/replaced/symlinked guard file denied without changing attempt | Pass |
| G3 owner scope | Foreign ordinary/admin, wrong attempt IDs, extra inputs and revoked session denied | Pass |
| Atomic fence | Inject audit exception after state write; processing/token and audit roll back; explicit recovery retry commits once | Pass |
| I40-T03 / AFO-D07-AC01/03 | Separate committed process killed before render; recovery marks failed while used/reserved counters remain exact; explicit new generation succeeds | Pass |
| Protected material contribution | Separate process killed after real renderer/receiver/PDF admission but before association; admitted bytes remain usable/private and charged, no publication download appears, uploaded relabelling denies | Pass |
| Lost-result boundary | Separate process killed after attachment commit but before returning result; recovery returns terminal available, replay does not duplicate or rewind | Pass |
| Historical independence | All three process cases retain prior publication PDF byte-for-byte, unrelated sentinel bytes and the newer current pointer | Pass for publication history, not actual submitted sets |
| Owner UI/form | Recovery route redirects with saved outcome; new generation remains a separate command; Chrome Enter recovery → failed outcome → separate Enter retry → exact download/reload | Pass for tested owner journey |

Focused recovery checks passed **10 tests / 189 assertions**, exit 0. Seven feature tests use synthetic transactional fixtures; three durability tests use real commits, a separate PHP process, explicit barriers and SIGKILL. The latter assert zero outer transaction level and target only `resumefolio_core_test`. Controlled capacity snapshots avoid treating local free-space variation as workload acceptance; actual renderer, byte admission, protected storage and SQL outcomes are exercised.

The first acceptance test failed with expected conflict versus actual HTTP 404 before recovery existed. Initial process cases reached their expected product outcomes, but test teardown omitted `resume_download_settings`, causing a foreign-key cleanup error and leaving three attributed synthetic owners. An ignored guarded repair checked the exact test database, all three owner UUIDs, one known synthetic resume and two publication records per owner before cleaning only those fixtures and their counters/files. The corrected teardown includes the dependent settings rows; tests were rerun successfully. No development/user account, file or resume was removed. New assertions scope records to their fixture actor instead of depending on an otherwise empty test database. A final live-replay check also passed without weakening recovery exclusion.

## Final validation and browser checks

Final Core `app-entrypoint check` passed **260 tests / 4,433 assertions**, Pint **219 files**, PHPStan **no errors**, exit 0. Final guarded Up rebuilt current source and passed TypeScript/production build; additive dev/test migrations succeeded with no existing-row rewrite. Forge source is unchanged; hosted combined CI remains the cross-application gate. Existing publication/draft PDF, uploaded-variant and media-retirement regressions passed in the full suite.

Chrome used the existing synthetic demo account and a new task-owned resume **Publication recovery — QA demo 20261204**, `01a240aa-31b9-786a-b9b6-71bb803579da`. An ignored dev-guarded fixture used actual services to create one reviewed publication and deliberately prepare a quiescent ownership-recorded processing intent; it did not kill a live development server or alter prior user resumes/files. Actual process-kill proof comes from the separate test processes above.

The initial publication `01a240aa-31f9-78e9-ad1f-4e97bb5cb94a` showed uncertainty and a labelled recovery action. Enter activated it; the button disabled while pending, then the saved status explained failed outcome and preserved charges. A separate **Try publication PDF again** Enter action produced a ready download. The 18,528-byte PDF downloaded as `publication-en-1-01a240aa-d268-7418-bad7-941b82cfc662.pdf`, SHA-256 `ad8587d378db232cd98b8fbd11f199c1dfd565296071ee5ffc6eb7170984b755`. Reload retained the result. The task tab closed; appearance was unchanged. No new zoom, full layout or cross-engine claim is made by this journey.

Guarded readback confirmed the original attempt failed while its **15,728,640-byte reservation remained reserved with zero materialized bytes**. The separately generated result was available with protected 18,528 bytes; exactly one recovery audit event referenced the original rendition `01a240aa-3216-7aed-9a86-c452ed7b2e55`. The synthetic demonstration remains available and its deliberately preserved charge is not force-refunded.

The [implementation contract](../../../../04-System-Design/03-Low-Level-Design/I40-Publication-Pdf-Recovery.md) defines the ownership proof and charge-preserving fence. Read-only consultation was unavailable; root owns the final review. PR/issue links identify the exact head and hosted CI. #14/#40 remain In Progress; employer access, actual submitted sets, legacy/changed-lock settlement, automatic cleanup/adoption and full resource/host lifecycle acceptance remain pending.
