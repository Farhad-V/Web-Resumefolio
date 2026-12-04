# I12 private draft evidence

Closeout update, 2026-12-04: [Sprint 05 closeout](Sprint-05-Closeout.md) records
acceptance of I12-T01/T02/T03 on an identified merged revision, exact criterion
scope and existing draft/publication tests. Historical pending statements below
describe the earlier candidate; actual submitted-set work remains #16/#40.

Candidate: branch `feat/12-independent-resume-drafts`, based on merged workspace
revision `e67b24b42b9396a7f1d207fe109278e2ad12463a`. The PR and exact-head CI identify
the submitted revision; no merged acceptance is asserted here. Environment:
local Docker, PHP 8.4 / Laravel 13 / MySQL 8.4, React 19 / Inertia 3; synthetic
transactional test database and separately guarded local demo database.

## Requirements and executed checks

| Criterion / slice | Expected and observed result |
| --- | --- |
| I12-T01 / PRP-D01 valid/invalid profile edits | Existing OwnershipTest remains green in the candidate suite: owner editing, field/size validation, stale conflict and cross-user/admin denial. No duplicate profile implementation added. |
| I12-T02 / PRP-D01 reuse; PRP-D02 selected composition | A real named resume copies only selected own profile entries; ordered draft content persists. List shows actual records. Missing locale returns 404. |
| PRP-D03 independent drafts; PRP-D04 override precedence | Two resumes and two locale variants retain independent wording. Source changes and read-only comparison do not mutate drafts. Applying one selected linked entry leaves the unselected override intact; a forged selection of a protected override is rejected without mutation. |
| PRP-D04 omitted/new/deleted content | Unselected deletion remains in the draft; selected additions append; selected removal deletes only the intended unchanged linked entry. |
| PRP-D07 manual English/German | Manually authored German persists independently from English. Missing language is unavailable; no fallback or translation. |
| PRP-D09 validation and truthful saves; I12-T03 bounded lifecycle | Invalid locale/source IDs, duplicate selections, injected ownership and oversized text fail. Stale draft/source apply, stale creation/save and version ceiling fail without overwriting content. Preview is read-only. Save/apply create no publication event. |
| G3 resource/session boundary | Owner-only list/read/update/compare/apply/variant routes, including direct IDs and administrator denial. Revoked service writer is denied inside the actor lock; revoked HTTP session and missing administrator factor redirect to login; anonymous routes deny entry. |

Nine new acceptance tests cover these paths in `ResumeDraftTest`. The initial
seven tests failed on absent routes (129 tests / 1,514 assertions / seven failures).
The first implementation passed 129 tests / 1,678 assertions, Pint and PHPStan.
TypeScript caught an incorrect form method; it was corrected to the installed
Inertia `setDefaults` API. Additional negative checks initially expected different
session/factor response codes; inspection confirmed the established login redirect
and the assertions were corrected. Final Core verification passed **131 tests /
1,696 assertions**, Pint (139 files) and PHPStan. The rebuilt Core and Forge
frontend stages passed TypeScript and production Vite compilation. Exact-head
hosted integration CI is recorded on the PR.

## Browser checks

The existing ordinary synthetic demo account was retained. A newly labelled
“Sample developer resume — draft demo” contains English/German demonstration
drafts; no prior profile entries or user edits were removed or reset.

Executed through the real browser and local web routes:

- Start from an empty actual resume list, select two existing sample profile
  entries and create an English draft; copied wording is present.
- Tailor the second entry; comparison link is withheld while unsaved. Save makes
  comparison available and reports the actual saved result.
- Compare: the independent second entry is labelled protected and its checkbox
  disabled. Explicitly apply only the first entry; the independent second entry
  remains unchanged. Changed-source content is additionally exercised by MySQL
  feature tests; the user demo profile was not altered for that scenario.
- Create the empty German variant, manually enter German text, save and reload;
  the German wording persists. Both language links appear on the saved list.
- Inspect comparison at 1280×900 and 320×780: one main landmark and no horizontal
  document overflow; stacked comparison at the narrow viewport. Inspect the narrow
  editor in light mode, then restore the original dark setting and viewport.
- The labelled demo remains available at `/workspace/resumes`.

This is bounded browser evidence, not actual 200% zoom, a full browser matrix,
screen-reader certification, whole #11/#12 acceptance, G5 acceptance or publication
testing. #11's separate actual zoom/compatibility work remains open. #12 remains
open for review and its remaining applicable criteria; #40 owns atomic publication
and independent submitted history.
