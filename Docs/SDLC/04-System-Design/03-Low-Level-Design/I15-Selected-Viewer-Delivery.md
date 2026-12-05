# I15-T02a — selected-file and PDF viewer delivery

## Explicit scope and compatibility

Existing #113 links promised text-only access. Adding file delivery must not silently expand their authority. The additive `publication_shares.files_enabled` column defaults false, including existing rows. New owner links remain text-only unless the owner explicitly checks the selected-file/PDF option. This immutable per-link choice is visible in the owner listing. Password rotation does not upgrade it. A changed scope under the same creation operation conflicts; the original two-input text-only command digest remains compatible with existing receipts.

The share stays pinned to its original immutable publication, language, selection and saved generated/uploaded/both/neither PDF policy. Later draft edits, download settings or a new publication do not repoint or expand it. To change the shared selection/policy, publish a reviewed revision and explicitly share it; disable old links separately. Withdrawal of the original publication denies that share immediately on future requests.

## Selected identity and delivery

One common viewer guard rechecks proof expiry, current owner state, source lifecycle, publication withdrawal, link state and generation. It never uses an owner login as viewer authority. The page exposes only selected filenames/MIME and scoped delivery URLs; no private owner/source IDs, reservation keys or producer inputs are returned.

`GET|HEAD /shared/files/{artifactId}` admits only exact non-PDF `selected_media` identities with matching owner, publication association, language and immutable snapshot manifest (name, MIME, length, digest). Supported real admitted text, normalized images, MP3, MP4 and WebM use the existing bounded response builder. React escapes labels/text and native image/audio/video controls use the same guarded URLs.

`GET|HEAD /shared/pdfs/{generated|uploaded}/{artifactId}` requires the saved publication mode, exact enabled variant, owner/language and publication association. Uploaded identity comes from the original selected uploaded manifest. Generated identity comes from that publication's available generation receipt and `generated_pdf` association. A draft preview, orphan, another publication/language or disabled variant cannot substitute. Generic evidence delivery refuses all PDFs, preventing a second route around PDF settings. Missing/processing/failed/unavailable variants remain explicit, with no silent fallback.

Delivery performs short SQL authority/metadata resolution, verifies the canonical private file outside SQL using the existing immutable-artifact verifier, then repeats the complete authority/selection check before returning an already verified open stream. If revocation occurs during verification, the descriptor closes without emission. Publication consumer associations protect bytes during this interval. This follows the selected same-host immutable-file protocol; it is not protection against arbitrary external filesystem mutation. Requests accepted before revocation may already be streaming; received bytes cannot be recalled.

The existing response builder retains full/HEAD/single-range/If-Range behavior, MIME/disposition, digest ETag and sandboxed content. Conditional headers are never evaluated before authorization; matching cache validators cannot yield an unauthorized 304. Success and defined denial responses run through `ProtectIdentityResponses`: private no-store, no-referrer and nosniff. Invalid/unknown/changed file outcomes use bounded generic messages without paths, hashes or body bytes. Only successful viewer delivery refreshes idle activity.

## Verification and remaining package work

Real guarded test uploads and outputs cover enabled variants, all four modes, exact image/audio/video/text bytes, ranges/HEAD, unselected/other-share/owner-login denial, legacy text scope, changed-operation conflict, corruption/wrong language, and password/disable/withdrawal/archive/suspension/idle/absolute expiry. An injected callback changes the real link generation after actual digest verification and proves final denial before streaming. Original text-sharing/session and publication/history suites remain required regression checks.

This focused contribution leaves YouTube viewer delivery, broader owner-change/fresh-viewer integration and final #15 criterion/package acceptance pending. It adds no access analytics, public storage URLs, external delivery service or deployment. Parent runtime consultation is unavailable; root owns this bounded contract and review. Execution results belong in the Sprint 07 evidence record and exact PR CI.
