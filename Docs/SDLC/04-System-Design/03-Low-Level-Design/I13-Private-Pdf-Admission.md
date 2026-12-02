# I13-T01c — Private PDF admission

Extends merged text/image admission, owner delivery/selection and safe retirement
(PRs #92–#95). This slice accepts private non-interactive PDF evidence up to the
selected 15-MiB ceiling. It does not implement generated PDFs, uploaded-resume PDF
language slots/download modes, publication or employer/viewer access.

## Accepted profile

POST `/media/pdfs` accepts the existing shape: owned finalized `reservationId`,
`expectedVersion`, a basename ending in `.pdf` (up to 120 characters), and nullable
`locale` (`en,de`). The current effective PDF policy may lower the fixed ceiling.
Unknown inputs, stale/incomplete tickets, other categories and foreign ownership
are denied. Header, detected MIME and complete EOF framing must agree.

QPDF performs a structural check with recovery suppressed. Any nonzero result,
including warnings, fails admission. A second inspection reads JSON v2 with page,
encryption and complete object projections, excluding stream data. Admission
requires at least one page, no encryption (including empty-user-password
encryption), and no disallowed names in parsed dictionaries or name values.

The profile rejects automatic/extra actions, JavaScript, launch/remote-go-to/form
submission/import actions, forms/XFA, associated or embedded files/file specs,
collections, rich media, movies, sound, 3D, renditions and OPI. The exact deny set
lives in `PdfValidator`; ordinary manually followed URI links are not rewritten.
Compressed objects and escaped names are inspected through QPDF's canonical JSON
representation rather than raw-byte substring matching. See [QPDF JSON v2](https://qpdf.readthedocs.io/en/11.3/json.html).

Accepted bytes are preserved exactly. This is structural/content-profile
validation, not PDF sanitization, rendering, antivirus, signature verification or
a claim that downloaded documents are harmless. Repair-requiring, interactive,
encrypted, empty and resource-complex PDFs are outside this supported profile.

## Durable stage and completion

The pipeline owns one kernel PDF-processing slot. Under the existing global →
actor → owner-account lock, begin verifies current session/factor authority,
source state/version, current limit, inode identity, actual size, MIME/framing
and digest. It creates a quarantined artifact and `pdf_admissions` receipt with
private worker-token hash, protects the source and commits before parsing.
The operation refuses a caller-owned outer transaction in production.

Outside SQL locks, validation operates on the inode-bound read handle, after
hash verification. Completion rechecks current authority and private receipt,
requires the artifact/journal still quarantined/preparing, reopens the canonical
protected source and verifies its exact length and digest. Artifact usability
and journal completion commit together; the receipt verifier is cleared.

Exact completed replay returns the same usable artifact. Changed inputs,
failed/preparing attempts and retired files cannot restart validation or allocate
another copy. Known failure marks only its own preparing candidate failed; this
bookkeeping can finish after revocation without granting content authority.
An interrupted attempt stays unavailable and charged. Source bytes consume one
existing allocation; no normalization output is reserved or written.

## Parser process and byte identity

Docker adds Debian QPDF (observed executable version 11.3.0). `PDF_QPDF_BINARY`
names a trusted absolute executable, default `/usr/bin/qpdf`. QPDF needs a seekable
input; it cannot consume a PDF pipe directly. See [QPDF invocation](https://qpdf.readthedocs.io/en/11.3/cli.html#basic-invocation).
The process receives the already opened regular file as descriptor 0 and opens
the fixed `/proc/self/fd/0`, binding inspection to that held inode. It receives no
user path or option, and no caller-owned temporary copy is created.

Each fixed inspection runs through `prlimit`: address-space ceiling 256 MiB,
CPU limit 10 seconds, no file growth/core dumps, 32 descriptors, and a 15-second
parent wall-clock bound. Environment is replaced with minimal PATH/LANG. No
output-file/rewrite/stream-export option is passed. Nonblocking parent capture
caps stdout at 1 MiB and stderr at 8 KiB; raw diagnostics and parsed private data
are not returned or logged. A limit violation terminates and reaps the process.
JSON decoding is depth-bounded. These resource controls are not a complete
native-code sandbox or a universal compatibility guarantee.

Retirement acquires image → PDF → receiver slots before its durable SQL fence.
An active PDF parent excludes retirement. Once kernel ownership ends, retirement
can fence a preparing PDF journal, clear its receipt and reclaim only its
attributed source through confirmed cleanup. A stale completion cannot restore
deleted content. No timer restarts validation or frees uncertain capacity.

## Delivery and interface

Existing owner full/HEAD/single-range delivery now permits PDF up to 15 MiB and
always forces attachment disposition, even without `download=1`. Existing
authority, digest, no-store, nosniff and sandbox response controls remain. The
library labels PDFs download-only and offers no inline Open action. Resume
selection accepts usable same-language/neutral PDF evidence, keeps its reference
protected, and labels its saved link Download saved PDF. It does not fill the
separate uploaded-resume PDF purposes or publish anything.

Failed/interrupted PDFs appear with unavailable file validations and explicit
retirement controls. Legacy internal image-attempt prop names are retained for
the shared projection. Light/dark design tokens and existing upload/retry rules
remain in use. Audio/video and YouTube admission remain pending.
