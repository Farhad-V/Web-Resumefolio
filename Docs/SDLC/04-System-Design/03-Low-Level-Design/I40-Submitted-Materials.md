# I40 — exact actual-material capture and protected history

## Scope and selected decision

The owner requires all remaining #40 work within Sprint 06. Implement real owner-attributed application/submission context, exact actual material, correction/resubmission and recovery; do not carry it to Sprint 07. General application progress/workflow remains #16, but its minimal persistent context is needed here. This design follows the selected T05/Q-D13 physical schema and independent manual progress policy. A read-only design consultation was unavailable; root owns this decision and verification.

Capture reuses exact already-admitted immutable private artifacts rather than copying the current live resume. The owner chooses a generated or independently uploaded resume PDF, manual EN/DE identity, optional exact cover-letter file or exact authored text (or explicitly confirms none was sent), supporting files and actual-event context/time/channel. Generated provenance comes from its recorded generation identity; it cannot be relabelled as uploaded. A URL is never the actual resume document. No external send, receipt, employer identity or progress change is inferred.

## Persistent contract

- `applications` provides real owner/company/opportunity/resume identity, optimistic version and separate current cover-letter/progress fields per the selected schema. An owner may save incomplete material preparation without a successful submission event. No general progress editor is added here.
- `submission_captures` binds actor/operation/payload digest to a pinned intent, processing/failed/complete state, hashed worker receipt and generic failure/reconciliation state. It retains the exact reviewed request rather than asking a worker to read today's source. Failed or missing material cannot create a complete event.
- `submission_capture_artifacts` reserves exact artifact/reservation identity, purpose, position and digest before verification; private artifact references plus provisional capture references protect physical bytes. Actual consumer associations are an authoritative retirement backstop even if reference projections are lost.
- `submission_events` and `submission_artifacts` preserve exact context/material, checksums/provenance, event number and optional same-application corrected-event identity. Corrections/resubmissions append, never mutate an earlier event. The application's progress remains independent.
- `submission_outbox` commits reference-finalization or failed-attempt release intent with the terminal capture/event. Database queue delivery is separately retryable; a lost delivery cannot discard the durable outbox. Idempotent settlement replaces provisional capture references only after verifying the actual event/association. It never unlinks source files or refunds their charges.

## Command and lock protocol

Owner/private context → save incomplete preparation → review exact selected material → explicit actual-material confirmation → capture → historical retrieval are separate operations. Review uses an authenticated encrypted receipt bound to current owner, application/resume, expected version, exact input text and artifact metadata. The final command accepts that receipt plus stable operation identity and explicit attestation; it does not trust client-supplied digests or choose a latest source implicitly.

Storage-changing metadata transactions use existing global ledger → current actor → user account → application → artifact/reservation order. Begin pins/borrows all references in one short transaction. File verification runs outside that transaction, under durable protection. Finish rechecks current authority/version, worker receipt and exact metadata, then commits the immutable event, associations, application version and outbox atomically. No physical file write occurs in this capture protocol. Matching operation replay resolves its original outcome before stale-version rejection; changed intent conflicts.

Owner recovery of an uncertain capture fences its SQL worker receipt as failed unless a complete event already exists. This is explicit cancellation, not a claim that the old reader is dead. An old read-only verifier cannot subsequently commit using the invalidated receipt. Failed-attempt settlement removes only that attempt's provisional protection after proving no accepted event; original artifact ownership/other consumers and bytes/counters remain. Complete events remain protected even before finalization or after marker loss. Queue/owner reconciliation repeats safely.

Historical retrieval rechecks current owner/application/event scope on every request and does not resolve a live publication pointer. Source draft/profile edits, archived source resumes and withdrawn publications cannot rewrite the recorded bytes/text. Private response/cache and full/HEAD/range rules reuse the existing private media path; no viewer/public route is introduced. Text is escaped, and exact cover-letter whitespace is preserved rather than trimmed by request middleware.

## Required verification before acceptance

Real byte/text identity after source edits and publication withdrawal; failed/missing material with no successful event; operation replay/mismatch and stale versions; append-only correction/resubmission; pending/accepted references versus retirement including lost projections; current owner/admin/direct-ID/session denial; revocation during verification; audit/queue/outbox failure/rollback; real process kill before/after event commit and lost result; outbox retry/settlement without duplicate effects; no automatic application progress or external-delivery claim. This document selects the protocol; it is not runtime acceptance.
