# I13-T01a — Private UTF-8 text admission

First vertical slice of #13. It uses #41's bounded raw-byte receiver, storage
policy, quota accounting, operation identities and cleanup protocol. It does not
complete I13-T01 or #13. Supported here: nonempty plain UTF-8 TXT/Markdown, at most
the selected 2-MiB text ceiling. Image decode/re-encode/dimension validation,
audio/video codec checks, PDF validation, YouTube, protected delivery/ranges,
resume associations and reference-aware artifact retirement remain future slices.

## Flow and contract

1. Authenticated owner reserves text capacity with the existing operation UUID.
2. Existing raw PUT receives bytes into the private generated reservation key.
   Actual size and concurrent ledger/headroom admission remain authoritative.
   A completed transport is quarantine, not usable-artifact admission.
3. POST `/media/text` accepts only `reservationId`, `expectedVersion`, `name`
   (1–120 characters, basename ending `.txt`/`.md`) and nullable `locale` (`en,de`).
   No client MIME, digest, path, owner, artifact state or reference is accepted.
4. The ledger transaction locks global account → current actor → owner account →
   reservation. It rechecks current session/factor authority, owner, finalized
   state/version, category, actual size, cleanup state and exact payload inode.
   It opens only that generated regular file and bounds the read to 2 MiB + 1.
5. Admission checks UTF-8, rejects binary/control content, and requires detected
   `text/plain` (with the libmagic very-short-text exception for valid text under
   four bytes). HTML, PDF, scripts/other detected formats cannot become plain
   text by changing the display extension. Markdown remains inert text; there is
   no HTML renderer or executable preview in this slice.
6. In the same transaction, create immutable content metadata/digest, add the
   actual artifact reference, and protect the reservation. No bytes are copied
   or counted again. Metadata/state and its reference either all commit or all
   roll back. Subsequent ordinary release/reconciliation cannot remove the
   admitted bytes. No external process/network call runs under the lock.

Successful first admission returns 201; the same reservation, original admission
version, name and locale returns the existing artifact with 200. Changed replay
inputs conflict. Rejected/unknown/incomplete bytes stay unavailable and charged
until the existing safe cleanup/reconciliation path confirms actual removal.

## Persistence and compatibility

`artifacts` implements the selected binary UUID/owner, unique private key,
SHA-256, actual size, detected MIME, nullable locale, lifecycle state and bounded
version fields. This slice adds display `name`, unique `reservation_id` and
`reservation_version` to bind admission/replay to the existing ledger. The owner
FK on `(reservation_id,owner_id)` prevents cross-owner backing storage.

`storage_references.consumer_type` gains trusted internal `artifact`. There is
no HTTP operation for registering/removing it. Ordinary draft/rendition reference
removal remains unchanged and cannot remove artifact protection. Older cleanup
code already treats all references/protected reservations conservatively. The
migration refuses rollback while artifacts or their references exist; it does
not remove usable files to make a rollback appear successful.

## Library and browser behavior

GET `/workspace/media` returns owner-only public metadata, 20-item file pages,
and the latest 20 pending text uploads with their actual total count. It returns
no raw content, private key/path, owner ID or content digest. Pending uploads are
explicitly unavailable, even after transport completion. Unprotected pending
uploads can be deliberately discarded through the existing guarded release
operation; protected admitted files have no deletion control here.

The upload UI uses a fresh Core-session CSRF token supplied through an always
Inertia prop, raw File PUT and JSON admission. It does not trust browser MIME,
automatically retry uncertain writes, or report reserve/receive as final success.
It reloads current file/pending projections after either outcome; a lost response
instructs the owner to inspect saved state before another attempt. Current public
session/factor and encrypted-history/no-store boundaries remain authoritative.

The existing workspace light/dark system and native form controls are retained.
The library labels its currently supported types and unavailable future actions.
No upload, admission or library metadata action publishes or associates a file.
