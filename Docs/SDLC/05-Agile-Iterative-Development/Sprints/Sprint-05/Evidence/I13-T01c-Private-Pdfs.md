# I13-T01c private PDF evidence

Candidate: `feat/13-private-pdf-admission`, based on PR #95 merge
`ec1139a0373a9bb2b63c42b5118566a42222a430`. The PR records exact head and hosted
CI. No unmerged candidate, complete #13 package or production release is accepted
by this record.

Environment: guarded local Docker; PHP 8.4 / Laravel 13 / MySQL 8.4, QPDF 11.3.0,
React 19 / Inertia 3. Tests use synthetic isolated schemas and generated PDFs.

| Criterion / boundary | Actual evidence |
| --- | --- |
| I13-T01 / AFO-D03 / T06 limit | A real, structurally valid PDF exactly 15 MiB is admitted. A reservation one byte over is rejected. Actual category, header/MIME/EOF framing, source version and current policy checks guard admission. |
| AFO-D05 / PRP-D09 validation | Real QPDF checks accept ordinary and object-stream PDFs; fake/truncated/trailing-payload, escaped action names, compressed JavaScript objects, embedded attachments and encrypted PDF (empty user password) fail. No invalid candidate becomes usable. |
| AFO-D04/D07 allocation | One source reservation/reference is charged once; completion preserves exact bytes/digest. Replay has no extra allocation. Failed validation stays charged until explicit retirement. Selection holds retirement; unselection permits confirmed cleanup. |
| AFO-D06 / G3 authority | Foreign owner/admin, stale/incomplete tickets and revoked sessions deny admission. Revocation after actual parsing denies completion. Existing owner full/HEAD/range, foreign and revoked delivery checks remain green. |
| Protected PDF delivery | Full bytes are identical, range prefix matches, HEAD is empty, MIME is PDF and disposition is attachment even without a download flag. Private cache controls remain; public storage paths do not serve the file. |
| Interruption and stale completion | A separate PHP parent commits a preparing PDF journal and protected source. The observer sees the committed state, active slot denies retirement, SIGKILL releases ownership, then retirement completes once without parser restart. Old receipts cannot restore it. |
| Bounded/unavailable parser | A flooding synthetic executable is stopped before its sleep completes; the output cap rejects admission and preserves the failed candidate. Missing parser returns unavailable, with no usable artifact or extra allocation. |

Docker was initially stopped; that first attempt was an environment failure, not
a product-test result. After starting the retained runtime, baseline verification
showed **174 tests / 2,331 assertions / 4 expected failures** at the absent PDF
endpoint (405); the pre-existing size-limit check passed. The first integrated
run caught a missing closure capture for completion's session context, corrected
before acceptance. Expanded tests passed **180 tests / 2,449 assertions**.
Pint passes **169 PHP files**. PHPStan found one redundant catch-path condition;
after removing it, fresh PHPStan and Pint both pass. Both Core and Forge frontend
type checks and production builds pass through the guarded local helper.

Ten new API/parser tests and one added real-process interruption case extend the
existing lifecycle harness. Fixtures include real QPDF compression/encryption
transformations and an exact-size PDF with valid cross-references. Process/SQL
tests use real commit/kill boundaries; cleanup removes only their own attributed
synthetic records and allocation contribution.

## Browser checks

Using the retained ordinary demo account, the real reserve → PUT → PDF validation
flow admitted `private-pdf-demo.pdf` (611 bytes, neutral language) and displayed
PDF document / Download only / Private. The PDF has no Open action. A generated
active-content fixture, `private-pdf-rejected-demo.pdf`, was rejected with the
expected feedback and remains private/unavailable. Reload preserves both states
and all existing text/image demo files. No prior profile/resume content was edited
or removed. Both labelled fixtures remain for demonstration.

A browser tool call stalled during download verification and returned an expired
continuation. Saved state was inspected before further actions; upload was not
repeated. Browser download completion remains **unverified**. HTTP attachment
headers, original bytes and ranges are directly tested. Light/dark screenshots
and computed DOM checks pass at the observed 1280-pixel width, with one main
landmark and no document overflow; original dark appearance restored. Narrow
layout/full compatibility and G5 remain unverified. No production Nginx delivery,
malware/sanitization certification, generated/uploaded-resume PDF workflow or
publication/history acceptance is claimed. #13 remains In Progress.
