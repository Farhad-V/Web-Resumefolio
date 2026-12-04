# I14-T01b — publication PDF evidence

Base: merged main `4262148f2e4e63cdb9e54d388a5c9bbade30725b`. Branch: `feat/14-publication-pdfs`. Checked 2026-12-03 in guarded local Docker project `rf-local-f8256550`. This is owner-only generation/delivery from an immutable publication, not full #14/#40 or employer acceptance.

## Acceptance contributions

| Criterion contribution / invariant | Check | Result |
| --- | --- | --- |
| I14-T01 / selected revision | Publish DE text with explicit name/contact, change private draft, generate from old publication; extract actual PDF text; original snapshot remains equal | Pass |
| I14-T01 / trusted template | Script/image markup and file URL remain literal extracted text; fixed isolated renderer reused; generation checks owning transaction is not held | Pass |
| I14-T03 / separate variant | `generated`/`both` allow; `neither`/`uploaded` deny without attempt; no draft/uploaded PDF substitution | Pass |
| #40 receipt/history contribution | Matching replay/new request reuses available artifact and charge; pending attempt blocks duplicate; operation bound to a different publication conflicts | Pass |
| Private exact output | Owner full/HEAD/range and no-store response; foreign/admin generation denied, foreign retrieval denied, revoked-session replay/download denied | Pass |
| Protected references | Retained association blocks retirement after storage-marker removal; identical bytes remain retrievable | Pass |
| Failure/capacity | Renderer failure persists failed receipt, releases unwritten reservation; explicit new retry succeeds; quota denial creates no attempt | Pass |
| Revocation during render | No available association or admitted artifact; unresolved reservation charge remains | Pass |
| Atomic attachment | Inject exception after publication association INSERT; transaction rolls back association, failed attempt persists, protected admitted bytes remain charged; publication route denies them | Pass for injected pre-commit failure; no hard-kill recovery claim |
| EN/DE page flow | Real multipage rendering/text extraction retains accents and last entry across at least five pages per language | Pass |

The initial acceptance check failed with HTTP 404 before the endpoint existed. First implementation test run found two test issues: MySQL JSON key order differs from in-memory object order, and the changed-operation check hit the existing account rate limit. Semantic array comparison and a synthetic clock advance corrected those assertions without changing production limits. The interruption check initially kept exception handling disabled for its later expected 404; restoring the handler corrected the test. The temporary focused runner initially had a CRLF tail after its passing tests; its line endings were normalized and the runner then exited 0. Formatter execution encountered existing container file/temporary-directory permissions; formatting only the changed files with a dedicated temporary directory resolved the environment issue.

## Browser and PDF inspection

Used the connected in-app browser and existing synthetic account/resume **Atomic publication — QA demo**, `01a23d79-b753-7835-aae8-5b3c98ed1303`. Existing user data and prior publications were retained. Saved generated-only choice and explicitly published version 5 as publication 3, `01a23db6-7fbb-731e-acbf-f5f3cc8d53cb`, with `Synthetic Publication Müller` / `publication-pdf@fixture.invalid`. Generation visibly changed from disabled processing button to ready status and exact download.

Downloaded synthetic PDF `publication-en-3-01a23db6-8a95-7374-807d-a82b38d6c30f.pdf`, artifact `01a23db6-8b42-7428-ba7f-3e2b806a911a`, SHA-256 `4e124820dff9d0b76ccf0d8f0b03863f9b75dfb1d2d01171009f70521c49cd2f`. Poppler rendered page 1 for visual inspection: confirmed name/contact, title, English/publication number, retained text and page number were legible with no clipping. At 320 CSS pixels the dark-mode PDF section and download link wrapped without horizontal overflow. Viewport reset and task tab closed. A nonfocusable-heading keyboard attempt timed out; using the actual download link allowed the intended layout observation.

## Final validation and limits

Final Core `app-entrypoint check` passed **249 tests / 4,214 assertions**, Pint **214 files**, PHPStan **no errors**, exit 0. Focused publication checks passed **10 tests / 184 assertions**, exit 0. Guarded migrations and frontend TypeScript/production build succeeded; no existing rows were removed. Forge source is unchanged; hosted combined CI is the cross-application gate and its exact candidate/result is linked in the PR and issue.

See [implementation contract](../../../../04-System-Design/03-Low-Level-Design/I14-Publication-Pdfs.md). Employer viewer/download authorization, actual-submitted-set capture, operator processing/orphan settlement, process/host-kill recovery and maximum-load resource acceptance remain pending. A failed attempt can retain protected admitted bytes and charge; no automatic cleanup/refund or success is inferred. #14/#40 remain In Progress; whole-package boxes remain unchecked.
