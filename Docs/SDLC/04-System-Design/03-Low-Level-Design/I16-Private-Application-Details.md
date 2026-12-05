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

This is I16-T01a, not whole-package acceptance. Cross-resume listing/current association is refined in [I16-T01b](I16-Application-Overview-And-Association.md). Manual progress transitions and attributable immutable progress history remain #16 follow-up work. #40 supplies already accepted immutable actual-material capture; #16 still needs its final independent-progress/incomplete-capture integration acceptance. General lifecycle administration and release-wide qualification retain their named owners.
