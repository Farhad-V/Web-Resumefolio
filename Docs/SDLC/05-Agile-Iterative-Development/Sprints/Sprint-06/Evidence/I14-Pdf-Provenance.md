# I14 — generated/publication PDF provenance correction

Checked 2026-12-04 against PR #107 merge `0bba2b0181dc9f74d05c5a701cc8f48662fab05b`. The uploaded-PDF picker and write guard excluded generated draft previews but omitted the newly introduced generated publication PDFs. A same-owner generated publication artifact could therefore be selected and labelled as an uploaded variant.

The regression reproduced through the real generation/admission and uploaded-selection endpoints: expected 422, actual 200. This corrects the earlier no-blocking-findings assessment for that integration seam. The fix excludes generated publication artifacts in both the paginated uploaded picker and server mutation guard, matching the existing generated-preview rule. General private library/supporting-file access and retained publication downloads remain available; no existing data is relabelled or removed.

The regression now demonstrates 422 rejection, unchanged draft version, empty uploaded history, omission from uploaded-picker props and successful exact retained publication download. Focused publication checks passed **11 tests / 205 assertions**, exit 0. Final Core checks passed **250 tests / 4,235 assertions**, Pint **214 files**, PHPStan **no errors**, exit 0. Exact candidate/CI result is linked in the follow-up PR and #14. Existing uploaded-PDF success/replacement tests provide the positive-path regression gate. Guarded rebuild succeeded; no schema/frontend source changed.

Root review owns this determined correction; no new architecture/delegation is needed. #14/#40 remain In Progress pending their broader acceptance work. This fixes a classification seam and does not add employer access or claim interrupted-operation settlement.
