# I40-T01a — reviewed atomic publication evidence

Base: merged main `9497b04fee186d2a875ed000e5aa38d49229aa23`. Candidate branch: `feat/40-atomic-publication`. Checked 2026-12-03 in the guarded local Docker project. This is explicit owner publication, immutable selected material and replay/rollback evidence; full #40, actual-submission history and employer access are not accepted here.

## Automated and build results

Final Core `app-entrypoint check`: **239 tests / 4,030 assertions**, Pint **207 files**, PHPStan **no errors**, exit 0. The nine new publication tests independently passed **156 assertions**. Guarded Up applied the final schema successfully; frontend TypeScript and production build passed. Forge source is unchanged; hosted combined CI remains the cross-application gate.

| Criterion contribution / invariant | Executed evidence | Result / boundary |
| --- | --- | --- |
| I40-T01 / PRP-D07 / Q-D06–07 | Separate review; explicit accepted confirmation, display name/contact method and meaningful saved content; exact text/source/language frozen in revision | Pass for owner publication |
| Exact review / stale changes | Changed download choice, draft or current publication invalidates a reviewed token; changed receipt inputs conflict; a second operation cannot reuse an obsolete review | Pass |
| Atomic commit | Inject an exception immediately after the current-pointer SQL write, before transaction commit; new revision/artifact association/reference/event roll back, old pointer remains; explicit retry succeeds once | Pass for injected pre-commit interruption; no process/host-kill claim |
| Lost-response/replay seam | Same owner/operation/input returns the original revision after later edits/publication without duplicate revisions or pointer rewind | Pass |
| Retained actual material contribution | Later draft text/file/YouTube changes and second publication leave first snapshot intact; old selected PDF remains byte-identical; actual publication association still blocks retirement after reference-marker loss | Pass for publication history, not actual-submission capture |
| Uploaded/generated distinction | Enabled admitted uploaded PDF captured with exact identity; existing draft-generated PDF is not promoted to a publication rendition; missing availability is explicit | Pass; publication PDF rendering remains pending |
| Owner authority and language | Foreign user/admin review/commit denied; foreign history/file access denied; missing locale and revoked session denied; German publication does not invalidate or mix English review/pointer | Pass |
| Controlled owner history read | Exact publication/file association; full, HEAD, byte range and private/no-store output; changed canonical file bytes reject new publication | Pass for owner delivery |
| Normal form outcome | Ordinary success redirects to the exact immutable revision; stale confirmation redirects to fresh review with a session error and preserves history | Pass for server contract; warning display verified in browser |

The initial acceptance test failed with HTTP 404 before publication existed. The first local migration hit MySQL's generated foreign-key identifier length limit. A shorter explicit name corrected it. An ignored guarded repair checked that the two newly created task-owned tables were empty and the migration unrecorded before removing only those two tables, then guarded Up succeeded. Existing application/user data was preserved; no volume reset occurred.

Browser QA found a real stale-review feedback defect: the server rejected the operation correctly, but remounting a fresh candidate cleared the form-hook warning. The page now also displays the server's shared errors; the two-tab browser check then passed with visible warning and reset confirmation. A newly added test initially lacked a model import, which was restored. The multi-request feature harness did not expose flashed errors in its subsequent GET despite the POST session error being present, so the automated check asserts the actual redirect/session error and unchanged history. Actual client warning display is covered by the browser result below; no automatic test pass is claimed for that cross-request rendering detail.

## Browser evidence

Chrome was disconnected. The connected in-app browser was used with the existing synthetic demo account. New task-owned resume: **Atomic publication — QA demo**, `01a23d79-b753-7835-aae8-5b3c98ed1303`. Existing user resumes/files were preserved.

- Reviewed an initial saved selection, then explicitly selected `uploaded-qa-first.pdf` and the existing synthetic YouTube documentation link. Saving produced draft version 2; review showed the exact text, one 611-byte supporting file and selected canonical video URL without loading a player.
- Display name `Synthetic Publication Person` and contact `publication-demo@fixture.invalid` were entered deliberately. Publish stayed disabled until the explicit version-2 confirmation. Enter activation produced publication 1, ID `01a23d7a-0749-7164-a9e6-0be6de5b16f0`.
- Its retained file downloaded as `uploaded-qa-first (1).pdf`; SHA-256 `1b106640c50f32186eedd5088475cfd15f76b9de4cf98c2513c9806a32598e7a`, matching the original synthetic fixture.
- Later draft text edits and file/video deselection left publication 1 current and unchanged. Two-tab interleaving saved a newer draft while an older confirmation remained open. The old confirmation was denied; after the UI correction, a visible alert explained the changed review and loaded version 5 with unchecked confirmation and cleared identity fields.
- Fresh explicit confirmation created publication 2, ID `01a23d7d-5c0d-7ac0-a203-bf8627415504`. History marked it Current and retained publication 1. Opening publication 1 still showed the original text, retained file and original YouTube selection; the later text was absent.
- At observed 320 CSS pixels in light mode, labels, fields, confirmation and action wrapped without horizontal overflow. A visible field focus outline was observed. Dark mode/viewport restored; all task-created test tabs closed.

## Acceptance boundary

The [implementation contract](../../../../04-System-Design/03-Low-Level-Design/I40-Atomic-Publication.md) records the exact transaction, replay and owner-delivery semantics. No employer/public sharing, publication-bound generated PDF, actual submitted-set capture, withdrawal, outbox/external dispatch, hard-kill recovery or full maximum-media contention/capacity acceptance is claimed. Local file hashing under owning locks is bounded by the existing selection/file limits but was tested with small fixtures; production-scale transaction hold behavior remains unverified. #14 and #40 remain In Progress pending their remaining integration/acceptance work.
