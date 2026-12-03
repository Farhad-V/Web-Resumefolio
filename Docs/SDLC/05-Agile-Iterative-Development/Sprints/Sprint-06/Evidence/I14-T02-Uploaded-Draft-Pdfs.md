# I14-T02 — uploaded PDF variant evidence

Base: merged main `187ebc2c2a7b085382efd61f773539b09c79cab0`. Candidate branch: `feat/14-uploaded-pdf-variants`. Checked 2026-12-03 in the guarded local Docker project. This accepts the private owner draft association/replacement contribution, not publication-bound modes or full #14 acceptance.

## Contract and results

Final Core `app-entrypoint check`: **225 tests / 3,649 assertions**, Pint **198 files**, PHPStan **no errors**, exit 0. This includes six new uploaded-variant tests. The guarded local Up succeeded; Core TypeScript and production frontend builds passed. The first full run passed 224 tests before an additional retained-file reselection regression was added; its import-order formatting finding was corrected, then the final complete check above passed. Forge source is unchanged; the PR's combined hosted CI remains the cross-application gate.

| Criterion contribution | Executed evidence | Result |
| --- | --- | --- |
| PDF-D02: independent EN/DE association | Real reserve → receive → QPDF admission → owned draft selection; empty German draft has no English fallback; independent saved selection | Pass |
| PDF-D02/D09: safe replacement | New selection retains byte-identical old PDF; stale, wrong/neutral language, failed validation, changed bytes, foreign file and generated-preview identities cannot replace it | Pass |
| Upload failure and allowance | Existing admission rejection and capacity/oversize denial leave the prior selected file intact | Pass through public test requests; not a new upload engine |
| Private access and retained material | Other users/admins/missing locale/revoked requests denied; old/current associations block retirement even with missing rendition markers; original download bytes remain | Pass for owner scope |
| Draft isolation | Supporting-file selection remains independent; current reselect is a no-op; retained-file reselection has one current history row; no extra reservation/artifact from association | Pass |
| Form navigation | Ordinary requests without Referer return to the exact draft on success and handled conflict/validation failure | Pass |

The initial focused acceptance test failed with HTTP 404 before the action existed. Test setup initially used malformed header bytes that admission rejected before artifact creation; it was corrected to a structurally valid active-content PDF to exercise a durable failed artifact. A dense fixture setup hit the existing shared account command throttle; the test advances its clock after fixture creation, leaving production limits unchanged.

## Browser checks

Chrome local synthetic account; task-owned resume **Uploaded PDF replacement — QA demo**, `01a23c4c-b693-79ef-a152-2885c1854143`. Existing user resumes/files were preserved. Three synthetic PDFs were admitted through the existing guarded local service for browser selection. The browser file chooser refused automated file access because the extension's file-URL permission was disabled; actual file-picker upload is **unverified** in this run. No permission/security setting was changed.

- English first selection saved at version 2; replacement saved by Enter at version 3 and retained the earlier version's download.
- Earlier PDF downloaded as `uploaded-qa-first.pdf` (611 bytes; SHA-256 `1b106640c50f32186eedd5088475cfd15f76b9de4cf98c2513c9806a32598e7a`). Unsaved draft edits disabled replacement. Text saving after replacement succeeded at version 4, preserving current/earlier PDF history.
- A new German draft showed no selected PDF and only the German upload candidate. Selection saved independently at version 2 and survived reload.
- At observed 320 CSS pixels in light mode, labels, radio, button and download wrapped without horizontal overflow. A visible keyboard focus outline was observed. Dark mode and viewport were restored and the temporary QA tab closed.

## Boundaries

This does not accept employer download modes, publication/history resolution, automatic retention release, physical overwrite or full #14/G5 completion. Metadata records the owner's language choice; the implementation does not infer a document's actual language. The [implementation contract](../../../../04-System-Design/03-Low-Level-Design/I14-Uploaded-Draft-Pdfs.md) records transaction and retention behavior.
