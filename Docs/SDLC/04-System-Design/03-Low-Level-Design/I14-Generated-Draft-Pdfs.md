# I14-T01a — private saved-draft PDF previews

## Selected boundary

This slice renders the owner's saved EN/DE draft text as an immutable, separately labelled private preview. It is not a published rendition, uploaded-PDF mode, share capability or generated-download configuration. #40 supplies publication-bound integration later. The renderer does not embed supporting files, images or external video players.

`POST /resumes/{id}/drafts/{locale}/pdfs` accepts only `expectedVersion` and a canonical UUID `operationId`, under the existing current-account/session/factor middleware and six-request/minute generation throttle. The owner-scoped resume/draft must exist in the requested language; there is no language fallback. Stale new commands return conflict. Reusing the same operation resolves the original attempt without rendering or charging again; changing its draft/version conflicts.

## Capture and state

The existing global → actor → account storage lock precedes owned resume/draft capture. A maximum-PDF reservation under current policy is made before rendering. The durable `generated_draft_pdfs` row stores exact title, language, saved draft version and ordered text entries, a canonical input hash, renderer identity, reservation and hashed internal worker receipt. Input hashing rebuilds object key order because MySQL JSON storage may reorder properties. No source body or worker secret is returned in the public result.

States are `processing`, `available` and `failed`, enforced by schema checks with coherent artifact/receipt nullability. SQL owner-scope foreign keys and operation uniqueness prevent association with another owner's draft, reservation or artifact. Completion verifies the worker receipt and captured input identity before attaching the exact usable PDF artifact. A draft edit during rendering does not rewrite the capture: the output retains its source version and is shown as an earlier version. There is no mutable “current PDF” pointer in this slice.

The synchronous worker commits its attempt before starting external processing. An interrupted request does not trigger an automatic retry or a timer-based refund. Unconfirmed processing is shown explicitly and generation is disabled in that draft until its state is resolved. Hard parent-process loss/reconciliation is a remaining protected-output lifecycle boundary, not a completed automatic repair feature. Known failures retain a failed attempt and preserve previous outputs. Unwritten reservations release only through the existing guarded protocol; revoked authority, protected or uncertain bytes remain charged until eligible reconciliation.

## Renderer and admission

Pinned Dompdf 3.1.6 renders only `resources/views/pdf/draft.blade.php`. The template HTML-escapes every title/text field; user-supplied HTML, CSS, paths and renderer options are not accepted. The fixed worker does not bootstrap Laravel and receives no application/database environment secrets. Remote fetches, embedded PHP and PDF JavaScript are disabled; the only resource protocol is local files within the renderer's bundled font directory. The trusted template references DejaVu Sans for EN/DE accents.

Initial engineering ceilings: 1 MiB rendered HTML input, 128 MiB PHP heap, 512 MiB process address space, 10 CPU seconds, 15-second supervisor deadline, 64 descriptors, 32 MiB per temporary file, 30 output pages and the existing 15-MiB maximum PDF allowance (current policy may be lower). These are implementation bounds, not production throughput or complete maximum-workload acceptance. A processor slot bounds concurrent PDF work. Rendering and QPDF admission use the same PDF processing lock in separate phases, avoiding recursive lock acquisition. The parent reaps/kills a failed worker and cleans its task-owned temporary font/cache directory; unknown hard parent loss remains outside that normal cleanup guarantee.

Rendered bytes use the existing bounded receiver, reservation accounting, QPDF structural/profile validator and protected artifact storage. Both the artifact's own reference and a `rendition` reference protect available output; library retirement cannot erase a retained preview. The source/profile/draft/publication state is not changed. Older outputs keep their original bytes; future retention release needs an explicit owning lifecycle operation.

## UI and retrieval

The existing editor gains a Private draft PDFs section with saved-language/version context, disabled generation while there are unsaved edits, generation feedback, failed/unconfirmed states and exact-version links. At most the latest 100 results are listed; older successful files remain in the paginated My Files library. Counts do not impose a new lifetime generation quota.

Downloads reuse owner-authorized private media delivery, including current session rechecks, canonical byte verification, attachment disposition, no-store/private headers, HEAD and bounded ranges. An artifact ID is not a public capability. Renderer output cannot be used as an employer publication through this feature.

## Upstream references

The [Dompdf security guidance](https://github.com/dompdf/dompdf/wiki/Securing-dompdf) requires private library placement, controlled options, encoded input, validated resources and disabled embedded scripts. [Dompdf 3.1.6](https://github.com/dompdf/dompdf/releases/tag/v3.1.6) is pinned in the Core lockfile. Licensing/dependency records are in `Application/docker/DEPENDENCIES.md`; no upstream package source is modified.
