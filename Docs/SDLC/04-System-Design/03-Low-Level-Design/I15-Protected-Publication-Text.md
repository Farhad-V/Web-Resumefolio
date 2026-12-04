# I15-T01a — protected retained-publication text sharing

## Selected boundary

Based on PR #112 merge `d49753a821210f17b3ba98eca11df26ad2b9cee7`, an admitted owner explicitly creates a password-protected share of one exact owned retained publication. The shared representation is its title, confirmed display name/contact method, locale/revision and ordered text entries. Draft updates, newer publications and other resumes/languages do not retarget it. Files, PDF variants, YouTube URLs and private resource/operation identifiers are excluded from the viewer projection. Their existing routes still require owner login; no public byte-delivery route is added.

This is the selected I15-T01a vertical slice, not all of #15. It consumes the bounded dependency accepted by the [Sprint 06 review](../../05-Agile-Iterative-Development/Sprints/Sprint-06/02-Sprint-Review.md). Full selected-file/PDF viewer delivery, download-mode enforcement and range/cache/revocation integration remain I15-T02/T03 work. No employer identity, application submission or actual submitted-set capture is inferred from viewing.

## Owner command and persistence contract

Owner management lives at `/resumes/{id}/publications/{publicationId}/sharing`; POST `.../shares` creates, PATCH `.../shares/{shareId}` changes password or disables. Normal auth/current account/session/factor controls and owner-only target resolution apply, including no implicit administrator content authority. Input allowlists reject extra controls. Passwords follow existing T02/AccountPassword policy (15–128 characters, confirmation, selected common-password rejection). Owner create/change rate limits are six/ten commands per minute.

Every command locks current owner → active owned resume → exact owned publication → share. Stable owner/operation identity and a keyed request fingerprint make matching create replay return the same saved link without another record/audit. Changed inputs conflict. Token retrieval is restricted to that current owner boundary. At most 20 active shares per publication keeps the management list bounded; disable an existing share before creating another at that limit.

The additive `publication_shares` table stores a 32-byte cryptographic random token's SHA-256 lookup digest, its Laravel-encrypted recoverable value for owner command replay/listing, and only the password hash. Share IDs and foreign keys use the existing binary UUID scheme. Publication/resume identity is immutable. Password change or disable requires expected generation, increments it, and records the audit in the same SQL transaction. Stale/lost-result owner updates require reload; they cannot apply twice using an old generation. Disable is terminal for that link; creating another is a separate explicit command. Rollback refuses to drop a table containing share records. No existing row or file is rewritten/deleted.

## Viewer admission, privacy and revocation

Owner link format is `/shared#<opaque-token>`. Fragments are not sent as request URLs. The generic `/shared` page reads the fragment into its password form and removes it with `history.replaceState`; admission POSTs `shareToken` plus password to `/shared/access` under normal web CSRF protection. No token in a request path/query or private content in the unauthenticated gate is required. Token/password are excluded from flashed old input and audit metadata. Production request-body logging must not be added for these credential endpoints.

Failed admission gives a generic unavailable/incorrect response, with five failures per token/IP and thirty per IP over 15 minutes using the existing application RateLimiter pattern. Successful admission regenerates the session and stores proof for only one share ID/generation with start/last-seen timestamps. It never logs in an owner, grants workspace authority or treats a password holder as a verified employer. There is no expiry option in this slice: active links remain eligible until explicitly disabled, subject to current account/resume availability.

Every `/shared/view` request rechecks server-side proof: 30 minutes idle / eight hours absolute, current active owner, nonarchived/nondeleted owned resume, exact retained publication, active share and matching generation. It uses the same owner-first transaction order as changes. Successful admission/read linearizes under those locks; a later password change/disable denies subsequent requests, while already admitted/copied responses cannot be recalled. Login state does not bypass this viewer check. Leaving clears viewer proof only. There are no viewer file, preview, range or PDF endpoints to bypass the boundary.

Responses use existing protected-response middleware: private/no-store, no-referrer, nosniff and encrypted Inertia history. The standalone viewer has no workspace navigation or owner data props. React renders the shared text as text, not arbitrary HTML. Light/dark appearance uses the existing global control; owner management uses the incumbent workspace shell.

## Evidence and retained limits

[I15-T01a evidence](../../05-Agile-Iterative-Development/Sprints/Sprint-07/Evidence/I15-T01a-Protected-Publication-Text.md) records runtime, browser and failure observations. Atomic row/audit rollback is injected; no process-kill or distributed-session/cache stress claim is made for this new share protocol. Existing RateLimiter deployment semantics and trusted local SQL/session configuration remain the baseline. Read-only design/completion consultation was unavailable; root owns the contract and final verification. #15 stays In Progress and #14/#40 retain their outstanding requirements.
