# I16-T01a — private current application details

## Selected slice

Extend the real application created for #40's actual-material workflow. Do not introduce a second application identity or rewrite an existing submission event. Company/opportunity creation remains the existing owner-selected resume action. This slice adds editing of current company, role, optional opportunity URL, authored cover letter, next action and date-only follow-up with an IANA timezone.

The existing `applications` columns are reused without a migration. `cover_letter` is current authored preparation; it is not the separately attested `material.actualCoverLetter`. No automatic copying between the two occurs. Saving details never sends, changes progress, captures material, changes sharing, fetches the opportunity URL or creates a reminder/calendar event.

## Browser contract

`GET /resumes/{resumeId}/submission-contexts/{applicationId}/details` returns a private owner-only Inertia form, or JSON `{application}` with the same bounded detail fields. The actual-material page links to this separate form so saving one form cannot silently submit another's unsaved preparation.

`PATCH` on that route accepts only:

- `expectedVersion`: required integer 1–9,007,199,254,740,991.
- `company`, `opportunityTitle`: required non-whitespace strings, at most 255 characters.
- `opportunityUrl`: present, nullable HTTP(S) URL, at most 2,048 characters. It is recorded only.
- `coverLetter`: present, nullable plain text, at most 100,000 characters; retain authored leading/trailing whitespace and line breaks. Null clears to an empty stored string.
- `nextAction`: present, nullable string, at most 2,048 characters.
- `followUpDate` and `followUpTimezone`: present; both null or both valid. Date is strict `YYYY-MM-DD`; zone is a valid timezone, at most 64 characters. Store the date unchanged, including daylight-saving boundaries; no invented UTC instant.

Other keys, including status/outcome/owner/resume changes, reject with 422. JSON succeeds with `{saved:true}`; normal browser save redirects to current saved details with visible confirmation. JSON stale/archived writes conflict with 409; a browser conflict returns field feedback and explicit reload navigation while preserving typed input. Current-session middleware retains its established login redirect on revocation. Foreign/mismatched/deleted context is unavailable.

## Atomicity and compatibility

Reuse the current session/account authority lock and exact owned resume/application lookup. Within one local transaction, compare the shared application version, update only whitelisted current-detail columns, increment once and record `application.details_saved` with application ID only. No private letter is copied to audit metadata. Archived applications are read-only.

The creation operation ID/fingerprint is untouched: replay of original create returns the same existing application without rewinding edited details. Detail, preparation and capture share the version guard, so an older reviewed capture cannot commit after an edit; explicit fresh review is required. Existing completed events/manifests/digests/bytes remain unchanged. No file verification or remote I/O is added under the transaction.

## Boundaries

This is the historical I16-T01a slice. Cross-resume listing/current association is refined in [I16-T01b](I16-Application-Overview-And-Association.md); [final manual progress](I16-Manual-Progress.md) adds nullable preparation and immutable progress/history with independent actual-material integration. Final package review is recorded in the Sprint 07 closeout. General lifecycle administration and release-wide qualification retain their named owners.

## Subsequent MVP increment — reversible application archive

`PATCH /applications/{applicationId}/archive` accepts only `expectedVersion` (positive JS-safe integer) and `archived` (boolean). Both associated and unassociated application details expose the same explicit Archive/Restore control. The current authorized owner can perform the operation on a non-deleted application. A stale version conflicts (409); a same-state request at the current version returns the saved state without incrementing or adding an audit event. Processing captures block a state change. JSON returns `{application: {id, version, archived}}`; browser success redirects to canonical details with saved-state feedback, and conflict returns feedback and reload navigation. The form does not discard unsaved details when an archive action is selected.

The existing account/application transaction locks serialize this change with other writes. Only `archived_at`, `version`, and `updated_at` change; `application.archived` / `application.restored` audit records contain the application ID only and are atomic with the state. Archived records remain readable in the archived inventory and historical material/progress views; current edits, new capture and association changes remain guarded. The active follow-up filter excludes archived records. Restoring permits ordinary editing again without reviving or replacing any old grant, review, or submission event. This increment does not delete applications, reclaim files, or implement the separate 30-day trash policy.

Feature checks cover owner-only access, invalid/stale/no-op requests, session revocation, deleted rows, pending capture conflict, audit rollback, and unchanged recorded document content/history. Chromium exercises the actual Inertia details component at desktop and mobile widths against controlled HTTP responses; this is complementary to the real database/authorization feature checks.
