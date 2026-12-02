# I13-T01b — Private JPEG/PNG/WebP admission

Extends merged I13-T01a / PR #92 with static raster admission, not public delivery
or whole #13 acceptance. T06's selected ceilings remain: image 10 MiB, 12 million
pixels, owner/global allocation and physical reserve. Audio/video/PDF/YouTube,
private byte/range delivery, resume associations and artifact retirement remain
separate work. Upload and image admission never publish or select a resume file.

## Validation and representation

POST `/media/images` accepts only the existing admission shape:
`reservationId`, `expectedVersion`, basename `name` (1–120 characters, extension
`jpg,jpeg,png,webp`), nullable `locale` (`en,de`). The ticket must belong to the
current admitted owner, be image-category, finalized, unchanged and not cleaning
up. Extension, detected MIME and raster header must agree. Actual source bytes
must fit the current policy and the fixed image ceiling; positive dimensions
satisfy `width <= floor(12000000 / height)` without overflow.

PNG animation control / WebP animation flags are rejected rather than silently
flattening frames. The bounded worker actually decodes and re-encodes accepted
images, preserving alpha, applying Exif orientation and stripping metadata and
trailing payloads. JPEG quality is 90, PNG compression 6, WebP quality 85. The
normalized representation is not a byte-identical original or a color-management
certification. Its actual MIME, dimensions, byte count and SHA-256 are verified.

PNG `eXIf` and WebP `EXIF` orientation extraction follows the container structure
described by the [PNG specification](https://www.w3.org/TR/png-3/#eXIf) and
[WebP container specification](https://developers.google.com/speed/webp/docs/riff_container).
The worker bounds TIFF directory/offset reads and uses PHP's Exif reader for
JPEG. Both little-/big-endian directory formats are recognized; unsupported or
malformed orientation metadata defaults to the unrotated pixel matrix, while
invalid raster decoding still fails admission.

## Durable stage before effects

The `image_admissions` row binds owner, actual artifact, original reservation and
version/digest, separately allocated output reservation and private worker receipt.
It has `preparing,complete,failed` states; an unfinished receipt is not a lease.
Compound owner FKs bind source/output/artifact. `artifacts` gains nullable paired
dimensions with a database 12-megapixel check. Existing text rows stay unchanged.

Under the existing global → actor → owner-account → reservation lock:

1. Recheck current session/factor authority, source ownership/state/version,
   current limits, exact inode/actual size, extension/MIME/header and animation.
2. Reserve up to the effective image per-file limit for the normalized output;
   the original already consumes used capacity. Create a quarantined candidate,
   durable journal and source reference. Commit before processing or output writes.
3. Outside the transaction, hash-check the protected source and normalize it.
4. Receive the output through the existing bounded receiver/receipt. Its trusted
   completion callback atomically verifies the output digest, makes the artifact
   point to the normalized bytes, adds output protection and completes the journal
   within the receiver's final transaction. No finalized-but-unprotected output
   window is exposed to concurrent cleanup.

Original and normalized bytes remain protected and charged. Unused output
allowance is released by actual receiver accounting. Source retirement is not
inferred from successful conversion; I13-T03 must reclaim eligible bytes through
attributable lifecycle rules. No hidden staging copies are written outside the
ledger; codec stdin/stdout and bounded in-memory output do not create disk files.

## Processor and failure bounds

One kernel-owned processing slot bounds image conversion independently of the
existing two receiving slots. A fixed PHP CLI worker has a 192-MiB memory limit,
15-second process timeout and 10-MiB captured-output ceiling. Default process-library
output buffering is disabled. A bounded callback captures bytes in memory and
signals limit violations for termination outside the callback. It receives only
stdin bytes, no user paths or arguments, no Laravel bootstrap or inherited
application/request environment. URL loading is disabled, PHP filesystem access
is restricted to its worker directory and subprocess/limit-changing functions
are disabled. These controls are not claimed as a complete native-code sandbox.
Docker adds GD WebP support and Exif. `IMAGE_PHP_BINARY` must name an absolute
executable CLI; its Docker default is `/usr/local/bin/php`, avoiding FPM binaries.

Exact completed replay returns the same artifact (200 versus first 201). Changed
name/locale/source-version conflicts. Preparing/failed attempts cannot silently
allocate a second output or restart conversion, including after nominal expiry.
Known failures attempt output cleanup only through the ledger; failed/unknown
cleanup stays charged. A private worker receipt may mark only its own unfinished
candidate failed, including after revocation, and cannot undo a completed result.
Every output write/finalization rechecks current authority. No incomplete or
uncertain normalization becomes usable or public.

The migration refuses rollback while image admissions exist. It does not erase
protected originals, normalized outputs or uncertainty to make rollback succeed.

## Interface

The existing My Files upload accepts text and supported static images, exposes
real reserve/upload/validation phases and private normalized metadata/dimensions,
and labels unsupported later tools. The owner sees latest unavailable image
validations separately from usable files, with no blind retry. Source/output
reservations and worker receipts are not exposed as public file paths. Tiny file
sizes use exact bytes instead of rounding to zero KiB. Light/dark design tokens
and native controls remain unchanged.
