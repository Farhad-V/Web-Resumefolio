# I13-T01a private text admission evidence

Candidate: `feat/13-private-media-admission`, based on merged PR #91 revision
`4b44fa09fb4943e67c5010c01737206bf8ad664d`. The submitted PR identifies the exact
head and hosted CI. Local environment: PHP 8.4/Laravel 13/MySQL 8.4, React 19/Inertia
3; guarded synthetic test database and independent local development demo data.

## Criterion contribution and outcomes

| Check | Expected / actual result |
| --- | --- |
| I13-T01 / T06 / MVP-AC02 private admission, text portion | Raw transport alone creates no usable artifact. Valid UTF-8 TXT/Markdown is validated and admitted with actual size/MIME/digest. Binary, invalid UTF-8, controls, disguised HTML/PDF and unsupported extensions fail. Non-text media portions remain unimplemented. |
| AFO admission/accounting; existing #41 | No duplicate byte accounting: actual used bytes remain charged once after admission/replay. Existing per-file/account/global/headroom and concurrency tests run in the full Core suite; their limits are not raised. |
| I13-T01 incomplete/unknown | Reserved/stale tickets fail admission. Changed inode identity fails; no artifact/reference is created and bytes remain charged. Pending upload projections explicitly remain unusable. |
| I13-T02 privacy contribution | Foreign users and administrators cannot admit another owner's ticket or see its library records. Metadata contains no raw storage key/owner; public storage and unimplemented direct-content routes return 404. This is not protected byte/range delivery acceptance. |
| I13-T03 reference contribution | Admitted artifact and its durable storage reference commit together. Ordinary reservation release conflicts, protecting usable bytes. Full artifact retirement/consumer reference reconciliation remains unimplemented. |
| Repetition | Exact replay returns one existing artifact and one reference; changed name/locale/admission version conflicts with no duplicate bytes. |
| G3 current authority | Anonymous admission/library access denied; incomplete administrator factor denied; revoked writer rechecked under ledger lock and denied. |

Initial three tests failed against the missing library/admission implementation
(134 tests / 1,716 assertions / three failures). Six new feature tests now pass
in the full Core suite: **137 tests / 1,788 assertions**. The first implementation
run reached a missing frontend component before it was copied into the test
container; that wiring was completed. Pint then identified formatting in the new
test. The test was formatted, the repository-wide Pint check passed (143 files),
and PHPStan completed with no errors. Both application frontend stages passed
TypeScript/production builds through the guarded local helper.

## Real browser evidence

The retained ordinary synthetic demo account was used, without deleting/resetting
its profile or resume drafts. Two new local fixture files contain synthetic data:

- `private-media-demo.txt`: explicitly labelled demo wording, uploaded through
  reserve → private raw PUT → admission. The library confirmed the saved private
  file and its selected English locale. Reload retained the metadata.
- `private-media-invalid.txt`: synthetic HTML/script markup with a misleading
  TXT extension. Admission rejected the detected type, retained an unavailable
  quarantined upload, and preserved the valid saved file. Reload retained those
  distinct states. The fixture content was never rendered as HTML or executed.

At 1280×900 (dark) and 320×780 (light), the library showed one main landmark and
no horizontal document overflow. Existing workspace selection, native file chooser,
disabled/pending upload controls, error feedback, saved and pending states were
observed. Original dark mode and viewport were restored. The valid demo file and
the small rejected/unavailable fixture remain deliberately labelled in local
development; no production upload or external service was used.

These are bounded text-admission results, not full #13, image/audio/video/PDF,
Markdown rendering, direct/range retrieval, per-resume disclosure, artifact
retirement, 200% zoom, full browser/screen-reader matrix or G5 acceptance.
