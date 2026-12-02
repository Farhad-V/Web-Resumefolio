# I13-T02 — Owner delivery and independent draft selections

Extends merged text and image admission (PRs #92/#93). Applies to currently
admitted TXT/Markdown, JPEG, PNG and WebP. This is owner workspace delivery;
employer/viewer links, immutable publication associations, PDF/audio/video and
artifact retirement remain separate work. Neither retrieval nor association
publishes a file or grants another account access.

## Owner delivery

| Route | Contract |
| --- | --- |
| GET `/media/{artifactId}` | Current owner session, usable artifact, bounded public metadata projection; no path/digest/reservation/owner identifiers |
| GET/HEAD `/media/{artifactId}/content` | Current owner, canonical protected bytes, inline preview or `?download=1` attachment |
| GET/HEAD `/resumes/{id}/drafts/{locale}/media/{artifactId}/content` | Same checks plus active owned resume/draft and current exact selected-media association |

Every request uses existing authentication, session-generation/revocation and
second-factor middleware. The service revalidates request-scoped authority under
the actor lock. It resolves only owner-scoped usable rows, protected canonical
reservations and inode-bound handles, then verifies complete length and SHA-256
before emitting any bytes. Missing, changed, uncertain or unsupported payloads
fail closed. Images serve the normalized representation, never the original
quarantined source. Another account, including an administrator, receives no
foreign metadata or bytes. Resume-scoped paths additionally deny omitted files,
other language drafts, archived/deleted resumes and deleted drafts.

The current small-format transport buffers a verified representation in memory,
bounded to 2 MiB for text and 10 MiB for images. No temporary delivery copy,
public storage URL, signed bypass URL or external redirect is created. This does
not implement the production Nginx employer-delivery interface, large-media
streaming or an admission protocol for publication/viewer races.

Content uses the admitted MIME (Markdown is `text/plain; charset=UTF-8`), safe
inline/attachment disposition with an ASCII fallback, `nosniff`, `no-store,
private`, no-referrer and a restrictive sandbox CSP. A strong digest ETag supports
If-Range but never authorizes a request. HEAD runs the same authorization and
integrity checks, ignores Range and emits no body. No cached 304 bypass exists.

Single byte ranges support bounded, open-ended and suffix forms, including large
decimal values without integer overflow. Responses use 206 with exact length and
Content-Range; unsatisfiable ranges use an empty 416 and `bytes */size`. Unknown
units, multipart and malformed syntax may be ignored with full 200; no multipart
amplification is implemented. A nonmatching/weak/date If-Range falls back to full
200. This bounded policy follows [HTTP range semantics (RFC 9110)](https://www.rfc-editor.org/rfc/rfc9110.html#section-14).
Each later full/range request rechecks current authority. Already admitted or
downloaded bytes cannot be recalled.

## Draft selection

The selected `resume_artifacts` shape stores owner, resume, locale, purpose,
artifact and zero-based position. Compound FKs bind the exact owned draft locale
and artifact. This slice writes only `selected_media`; uploaded/generated PDF
purposes remain unavailable. New drafts start empty, including a new language.

PATCH of the existing private draft accepts optional `selectedArtifactIds`, a
distinct ordered list of at most 20 UUIDs. Missing means preserve existing
selection for compatibility; an explicit empty list removes it. Files must belong
to the owner, be usable, have the draft language or neutral locale, and pass the
same protected payload/inode/digest checks as delivery. A mismatch fails without
changing draft text, version or associations.

One actor → resume → draft → sorted-artifact transaction checks expectedVersion,
validates all candidates, replaces associations and their draft storage references,
saves entries and increments the draft version once. Storage accounting is
unchanged: existing artifact protection/charges remain. Removal releases only this
draft's selection/reference; it neither deletes the library artifact nor changes
other resumes/languages/publications/submissions. Ordinary source apply and older
text-only saves retain independent media selections. Rollback refuses to drop
nonempty selections rather than discarding protected associations.

The editor uses the incumbent light/dark controls, a paged eligible library,
explicit selected order, move/remove controls and a shared Save private draft
action. Dirty state blocks file-page navigation until saved. Saved-file links
resolve the actual persisted draft selection. The library offers owner-only Open
and Download actions and clearly describes Markdown's plain-text behavior.
